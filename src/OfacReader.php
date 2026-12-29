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

            $aliases = [];
            foreach ($entry->akaList->aka ?? [] as $aka) {
                if ('weak' !== (string) $aka->category) {
                    $aliases[] = XmlFile::text($aka->firstName, $aka->lastName);
                }
            }

            $ids = ['RFC' => [], 'CURP' => []];
            foreach ($entry->idList->id ?? [] as $id) {
                // OFAC writes both "R.F.C." and "RFC"
                $ids[str_replace('.', '', (string) $id->idType)][] = (string) $id->idNumber;
            }

            yield new ListedParty(
                id: (string) $entry->uid,
                isIndividual: 'Individual' === $type,
                name: XmlFile::text($entry->firstName, $entry->lastName),
                aliases: $aliases,
                births: XmlFile::values($entry, './/*[local-name()="dateOfBirth"]'),
                rfcs: $ids['RFC'],
                curps: $ids['CURP'],
                countries: XmlFile::values($entry, './/*[local-name()="country"]'),
                programs: XmlFile::values($entry, './/*[local-name()="program"]'),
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
