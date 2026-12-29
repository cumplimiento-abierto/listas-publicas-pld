<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use DateTimeImmutable;

/**
 * A person or company on a sanctions list.
 */
final readonly class ListedParty
{
    /**
     * @param string $id the number given by the source: uid in OFAC, reference number in the UN
     * @param list<string> $aliases without the ones the source marks as weak, too common to compare
     * @param list<string> $births as the source writes them: "31 Jul 1965", "1960 to 1965", "circa 1965"
     * @param list<string> $rfcs
     * @param list<string> $curps
     * @param list<string> $countries of nationality, citizenship and addresses
     * @param list<string> $programs the sanctions programs it is listed for
     * @param list<IdentityDocument> $documents without RFC and CURP, which have their own fields
     * @param list<Address> $addresses
     * @param list<string> $weakAliases too common to compare: they only help whoever reviews a match
     * @param DateTimeImmutable|null $listedOn when it was included in the list. OFAC does not say it
     * @param string $remarks reasons, relations and other comments, all in the same text as the source writes it
     * @param string|null $url official page of this record: the one of OFAC, or the notice of INTERPOL that the UN links to
     */
    public function __construct(
        public string $id,
        public bool $isIndividual,
        public string $name,
        public array $aliases = [],
        public array $births = [],
        public array $rfcs = [],
        public array $curps = [],
        public array $countries = [],
        public array $programs = [],
        public array $documents = [],
        public array $addresses = [],
        public array $weakAliases = [],
        public ?DateTimeImmutable $listedOn = null,
        public string $remarks = '',
        public ?string $url = null,
    ) {
    }

    /**
     * Only a known date can rule somebody out: when the list has none, or any of them is approximate, the answer is yes.
     */
    public function couldBeBornIn(int $year): bool
    {
        $could = [] === $this->births;
        foreach ($this->births as $birth) {
            preg_match_all('/(?<!\d)(?:19|20)\d{2}(?!\d)/', $birth, $years);
            if ([] === $years[0] || 1 === preg_match('/circa|approx/i', $birth)) {
                return true;
            }
            // one year of margin: the lists have mistakes, and so do the documents of the people
            $could = $could || ($year >= (int) min($years[0]) - 1 && $year <= (int) max($years[0]) + 1);
        }

        return $could;
    }
}
