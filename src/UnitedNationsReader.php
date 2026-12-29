<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use DateTimeImmutable;
use Generator;
use SimpleXMLElement;

/**
 * Reads the XML of the United Nations Security Council Consolidated List.
 */
final class UnitedNationsReader implements ListReader
{
    private const ALIAS = '*[self::INDIVIDUAL_ALIAS or self::ENTITY_ALIAS]';

    /**
     * @return Generator<int, ListedParty, mixed, array<string, int>>
     * @throws UnreadableListException
     */
    public function read(string $path): Generator
    {
        foreach (XmlFile::elements($path, 'INDIVIDUAL', 'ENTITY') as $entry) {
            yield new ListedParty(
                id: (string) $entry->REFERENCE_NUMBER,
                isIndividual: 'INDIVIDUAL' === $entry->getName(),
                name: XmlFile::text($entry->FIRST_NAME, $entry->SECOND_NAME, $entry->THIRD_NAME, $entry->FOURTH_NAME),
                aliases: XmlFile::values($entry, self::ALIAS . '[not(QUALITY="Low")]/ALIAS_NAME'),
                births: $this->births($entry),
                countries: XmlFile::values($entry, 'NATIONALITY/VALUE | INDIVIDUAL_ADDRESS/COUNTRY | ENTITY_ADDRESS/COUNTRY'),
                programs: XmlFile::values($entry, 'UN_LIST_TYPE'),
                documents: $this->documents($entry),
                addresses: $this->addresses($entry),
                weakAliases: XmlFile::values($entry, self::ALIAS . '[QUALITY="Low"]/ALIAS_NAME'),
                listedOn: XmlFile::date('Y-m-d', substr((string) $entry->LISTED_ON, 0, 10)), // some have a time zone
                remarks: XmlFile::text($entry->COMMENTS1),
                url: $this->url($entry),
            );
        }

        return [];
    }

    /** The UN generates the file every night: it says when it was generated, not when the list changed. */
    public function updatedAt(string $path): ?DateTimeImmutable
    {
        return XmlFile::date('Y-m-d', substr((string) XmlFile::rootAttribute($path, 'CONSOLIDATED_LIST', 'dateGenerated'), 0, 10));
    }

    /** Not all of them have a notice, and some links go to the search page instead of the notice */
    private function url(SimpleXMLElement $entry): ?string
    {
        $url = XmlFile::text($entry->INTERPOL_LINK);

        return 1 === preg_match('~^https://www\.interpol\.int/[^\s#"\'<>]+#[\w-]+$~D', $url) ? $url : null;
    }

    /** @return list<IdentityDocument> only the people have them */
    private function documents(SimpleXMLElement $entry): array
    {
        $documents = [];
        foreach ($entry->INDIVIDUAL_DOCUMENT as $document) {
            $number = XmlFile::text($document->NUMBER);
            $note = XmlFile::text($document->NOTE);
            if ('' !== $number . $note) { // the UN leaves the element empty when it does not know any
                $documents[] = new IdentityDocument(
                    XmlFile::text($document->TYPE_OF_DOCUMENT2) ?: XmlFile::text($document->TYPE_OF_DOCUMENT), // the second is more precise
                    $number,
                    XmlFile::text($document->ISSUING_COUNTRY) ?: XmlFile::text($document->COUNTRY_OF_ISSUE), // the second is where it was issued
                    $note,
                );
            }
        }

        return $documents;
    }

    /** @return list<Address> */
    private function addresses(SimpleXMLElement $entry): array
    {
        $addresses = [];
        foreach ($entry->xpath('INDIVIDUAL_ADDRESS | ENTITY_ADDRESS') ?: [] as $address) {
            if ([] !== XmlFile::values($address, '*')) {
                $addresses[] = new Address(
                    XmlFile::text($address->STREET),
                    XmlFile::text($address->CITY),
                    XmlFile::text($address->STATE_PROVINCE),
                    XmlFile::text($address->ZIP_CODE),
                    XmlFile::text($address->COUNTRY),
                    XmlFile::text($address->NOTE),
                );
            }
        }

        return $addresses;
    }

    /** @return list<string> "1965-07-31", "1965", "BETWEEN 1960 1965", "APPROXIMATELY 1965", "Nov. 1965" */
    private function births(SimpleXMLElement $entry): array
    {
        $births = [];
        foreach ($entry->INDIVIDUAL_DATE_OF_BIRTH as $birth) {
            $text = XmlFile::text($birth->DATE, $birth->YEAR, $birth->FROM_YEAR, $birth->TO_YEAR, $birth->NOTE);
            if ('' !== $text) { // the UN leaves the element empty when it does not know the date
                $births[] = XmlFile::text('EXACT' === (string) $birth->TYPE_OF_DATE ? '' : $birth->TYPE_OF_DATE, $text);
            }
        }

        return $births;
    }
}
