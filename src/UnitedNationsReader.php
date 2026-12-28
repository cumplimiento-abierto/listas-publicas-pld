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
    /**
     * @return Generator<int, ListedParty>
     * @throws UnreadableListException
     */
    public function read(string $path): Generator
    {
        foreach (XmlFile::elements($path, 'INDIVIDUAL', 'ENTITY') as $entry) {
            yield new ListedParty(
                id: (string) $entry->REFERENCE_NUMBER,
                isIndividual: 'INDIVIDUAL' === $entry->getName(),
                name: XmlFile::text($entry->FIRST_NAME, $entry->SECOND_NAME, $entry->THIRD_NAME, $entry->FOURTH_NAME),
                aliases: XmlFile::values($entry, '*[self::INDIVIDUAL_ALIAS or self::ENTITY_ALIAS][not(QUALITY="Low")]/ALIAS_NAME'),
                births: $this->births($entry),
                countries: XmlFile::values($entry, 'NATIONALITY/VALUE | INDIVIDUAL_ADDRESS/COUNTRY | ENTITY_ADDRESS/COUNTRY'),
                programs: XmlFile::values($entry, 'UN_LIST_TYPE'),
            );
        }
    }

    /** The UN generates the file every night: it says when it was generated, not when the list changed. */
    public function updatedAt(string $path): ?DateTimeImmutable
    {
        foreach (XmlFile::elements($path, 'CONSOLIDATED_LIST') as $list) {
            return DateTimeImmutable::createFromFormat('!Y-m-d', substr((string) $list['dateGenerated'], 0, 10)) ?: null;
        }

        return null;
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
