<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use DateTimeImmutable;
use Generator;

/**
 * Reads the XML of OFAC: the SDN list and the consolidated one have the same format.
 */
final class OfacReader implements ListReader
{
    private const RECORD_URL = 'https://sanctionssearch.ofac.treas.gov/Details.aspx?id=';

    /**
     * OFAC mixes the documents with other data: "Gender", "Website", "Secondary sanctions risk:", "Digital Currency Address - XBT".
     * They are the "features" of its advanced format. A new type is taken as a document, so that none is lost.
     */
    private const NOT_A_DOCUMENT = '~[:-]$|\b(Address|Date|Information)\b'
        . '|^(BIK|D-U-N-S|Equity|Gender|ISIN|Issuer|MICEX|Nationality|Phone|Registration Country|SWIFT|Target|UN/LOCODE|Website)\b~';

    /**
     * Only people and companies: see SkipReason.
     *
     * @return Generator<int, ListedParty, mixed, array<string, int>>
     * @throws UnreadableListException
     */
    public function read(string $path): Generator
    {
        $skipped = [];
        foreach (XmlFile::elements($path, 'sdnEntry') as $entry) {
            $type = (string) $entry->sdnType;
            if ('Individual' !== $type && 'Entity' !== $type) {
                $reason = 'Vessel' === $type || 'Aircraft' === $type ? SkipReason::VesselOrAircraft : SkipReason::UnknownType;
                $skipped[$reason->value] = ($skipped[$reason->value] ?? 0) + 1;
                continue;
            }

            $aliases = $weakAliases = [];
            foreach ($entry->akaList->aka ?? [] as $aka) {
                $alias = XmlFile::text($aka->firstName, $aka->lastName);
                if ('weak' === (string) $aka->category) {
                    $weakAliases[] = $alias;
                } else {
                    $aliases[] = $alias;
                }
            }

            $rfcs = $curps = $documents = [];
            foreach ($entry->idList->id ?? [] as $id) {
                $idType = XmlFile::text($id->idType);
                $number = XmlFile::text($id->idNumber);
                $name = str_replace('.', '', $idType); // OFAC writes both "R.F.C." and "RFC"
                if ('RFC' === $name) {
                    $rfcs[] = $number;
                } elseif ('CURP' === $name) {
                    $curps[] = $number;
                } elseif (1 !== preg_match(self::NOT_A_DOCUMENT, $idType)) {
                    $documents[] = new IdentityDocument($idType, $number, XmlFile::text($id->idCountry));
                }
            }

            $addresses = [];
            foreach ($entry->addressList->address ?? [] as $address) {
                $addresses[] = new Address(
                    street: implode(', ', XmlFile::values($address, '*[starts-with(local-name(), "address")]')),
                    city: XmlFile::text($address->city),
                    state: XmlFile::text($address->stateOrProvince),
                    postalCode: XmlFile::text($address->postalCode),
                    country: XmlFile::text($address->country),
                );
            }

            $id = XmlFile::text($entry->uid);

            yield new ListedParty(
                id: $id,
                isIndividual: 'Individual' === $type,
                name: XmlFile::text($entry->firstName, $entry->lastName),
                aliases: $aliases,
                births: XmlFile::values($entry, './/*[local-name()="dateOfBirth"]'),
                rfcs: $rfcs,
                curps: $curps,
                countries: XmlFile::values($entry, './/*[local-name()="country"]'),
                programs: XmlFile::values($entry, './/*[local-name()="program"]'),
                documents: $documents,
                addresses: $addresses,
                weakAliases: $weakAliases,
                remarks: XmlFile::text($entry->remarks),
                url: ctype_digit($id) ? self::RECORD_URL . $id : null,
            );
        }

        return $skipped;
    }

    public function updatedAt(string $path): ?DateTimeImmutable
    {
        foreach (XmlFile::elements($path, 'publshInformation') as $information) { // OFAC writes it like this
            return XmlFile::date('m/d/Y', $information->Publish_Date);
        }

        return null;
    }
}
