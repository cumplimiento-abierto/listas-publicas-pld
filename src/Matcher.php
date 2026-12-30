<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

/**
 * Looks for a group of people and companies in the lists. A match is not an accusation: somebody has to review it.
 *
 * The same RFC or CURP is always a match. The lists of the SAT are only compared by RFC, the others also by name:
 * - People: all the words of the shortest name are in the other one, at least two, in any order. A repeated one counts
 *   twice. If the shortest one has three or more, one of them can have a single different letter, if it has four or more.
 * - Companies: all the words of the shortest name are in the other one, at least two and one of them not generic; or both
 *   have the same words, in singular or plural. A repeated one counts once.
 *
 * Accents, particles, abbreviations ("Ma."), kinds of company and letters that sound the same do not count.
 */
final class Matcher
{
    private const COMMON_COMPANY_WORDS = [
        'GRUPO', 'COMERCIALIZADORA', 'COMERCIAL', 'SERVICIOS', 'CONSTRUCTORA', 'CONSTRUCCIONES', 'INMOBILIARIA', 'OPERADORA',
        'CORPORATIVO', 'INDUSTRIAL', 'INDUSTRIAS', 'DISTRIBUIDORA', 'PROMOTORA', 'DESARROLLADORA', 'MEXICO', 'MEXICANA',
        'INTERNACIONAL', 'INTERNATIONAL', 'TRADING', 'GENERAL', 'GLOBAL', 'TRANSPORTES', 'CONSULTORES', 'ASESORES', 'PRODUCTOS',
        'PROYECTOS', 'DESARROLLOS', 'SOLUCIONES', 'NORTE', 'SUR', 'CENTRO', 'PACIFICO', 'GOLFO', 'BAJIO', 'NACIONAL', 'INTEGRAL',
        'INTEGRALES', 'ESPECIALIZADOS', 'AGRICOLA', 'AGROPECUARIA', 'GANADERA',
    ];

    /** @var array<array-key, Subject> */
    private array $subjects = [];

    /** @var array<array-key, array<string, string>> */
    private array $words = [];

    /** @var array{0: array<string, list<array-key>>, 1: array<string, list<array-key>>} companies and people that have a word */
    private array $byWord = [[], []];

    /** @var array<string, list<array-key>> */
    private array $byId = [];

    /** @param iterable<array-key, Subject> $subjects the keys identify each one in the results */
    public function __construct(iterable $subjects)
    {
        foreach ($subjects as $key => $subject) {
            $this->subjects[$key] = $subject;
            $this->words[$key] = NameWords::of($subject->name, $subject->isIndividual);
            foreach (array_keys($this->words[$key]) as $word) {
                $this->byWord[(int) $subject->isIndividual][$word][] = $key;
            }
            foreach ([$subject->rfc, $subject->curp] as $id) {
                $id = MexicanId::normalize((string) $id);
                if ('' !== $id && ! in_array($id, Taxpayer::SHARED_RFC, true)) {
                    $this->byId[$id][] = $key;
                }
            }
        }
    }

    /**
     * Looks for everybody in a whole list. The same subject can have many matches: in the lists of the SAT each row is a
     * different procedure, and all of them count.
     *
     * @param iterable<ListedParty|Taxpayer> $parties what a ListReader returns
     * @return array<array-key, non-empty-list<PartyMatch>> by the key of each subject, the strongest first
     */
    public function search(iterable $parties): array
    {
        $found = [];
        foreach ($parties as $party) {
            foreach ($this->match($party) as $key => $match) {
                $found[$key][] = $match;
            }
        }

        $strongestFirst = static fn (PartyMatch $a, PartyMatch $b): int => $b->strength <=> $a->strength;
        foreach ($found as $key => $matches) {
            usort($matches, $strongestFirst);
            $found[$key] = $matches;
        }
        uasort($found, static fn (array $a, array $b): int => $strongestFirst($a[0], $b[0]));

        return $found;
    }

    /** @return array<array-key, PartyMatch> by the key of each subject */
    public function match(ListedParty|Taxpayer $party): array
    {
        $matches = [];

        $isTaxpayer = $party instanceof Taxpayer;
        $ids = $isTaxpayer ? [[MatchReason::Rfc, [$party->rfc]]] : [[MatchReason::Rfc, $party->rfcs], [MatchReason::Curp, $party->curps]];
        foreach ($ids as [$reason, $sameIds]) {
            foreach ($sameIds as $id) {
                foreach ($this->byId[MexicanId::normalize($id)] ?? [] as $key) {
                    $matches[$key] ??= new PartyMatch($reason, $party, $party->name);
                }
            }
        }
        if ($isTaxpayer) {
            return $matches;
        }

        foreach ([$party->name, ...$party->aliases] as $name) {
            foreach ($this->withName($name, $party->isIndividual) as $key => [$reason, $words]) {
                $match = $this->matchByName($this->subjects[$key], $party, $name, $reason, $words);
                if ($match->strength > ($matches[$key]->strength ?? -1)) {
                    $matches[$key] = $match;
                }
            }
        }

        return $matches;
    }

    private function matchByName(Subject $subject, ListedParty $party, string $name, MatchReason $reason, int $words): PartyMatch
    {
        $years = $subject->birthYears();
        $possible = array_filter($years, $party->couldBeBornIn(...));
        if ([] !== $years && [] === $possible) {
            return new PartyMatch($reason, $party, $name, true, 0);
        }

        // when the list does not have the date, any year is possible
        $isSameAge = [] !== $possible && ! $party->couldBeBornIn(0);
        $strength = $words + (int) (MatchReason::SameWords === $reason) + (int) $isSameAge;

        return new PartyMatch($reason, $party, $name, false, min($strength, PartyMatch::SAME_ID - 1));
    }

    /** @return array<array-key, array{MatchReason, int}> why each one matches, and how many words are equal */
    private function withName(string $name, bool $isIndividual): array
    {
        $words = NameWords::of($name, $isIndividual);
        $shared = [];
        foreach (array_keys($words) as $word) {
            foreach ($this->byWord[(int) $isIndividual][$word] ?? [] as $key) {
                $shared[$key] = ($shared[$key] ?? 0) + 1;
            }
        }

        $compare = $isIndividual ? $this->comparePeople(...) : $this->compareCompanies(...);
        $found = [];
        foreach ($shared as $key => $count) {
            $reason = $compare($words, $this->words[$key], $count);
            if (null !== $reason) {
                $found[$key] = [$reason, $count];
            }
        }

        return $found;
    }

    /**
     * @param array<string, string> $one
     * @param array<string, string> $other
     */
    private function comparePeople(array $one, array $other, int $shared): ?MatchReason
    {
        $shortest = min(count($one), count($other));
        if ($shared < 2) {
            return null;
        }
        if ($shared === $shortest) {
            return count($one) === count($other) ? MatchReason::SameWords : MatchReason::PartOfName;
        }

        // a repeated word can have the same letter changed every time: it is still only one word
        $repeated = $shortest - $shared;
        $words = array_filter(array_count_values(array_diff_key($one, $other)), static fn (int $times): bool => $times >= $repeated);
        $candidates = array_filter(array_count_values(array_diff_key($other, $one)), static fn (int $times): bool => $times >= $repeated);
        foreach (array_keys($words) as $word) {
            foreach (array_keys($candidates) as $candidate) {
                if (strlen($word) >= 4 && strlen($candidate) >= 4 && 1 === levenshtein($word, $candidate)) {
                    return MatchReason::OneLetter;
                }
            }
        }

        return null;
    }

    /**
     * @param array<string, string> $one
     * @param array<string, string> $other
     */
    private function compareCompanies(array $one, array $other, int $shared): ?MatchReason
    {
        if ($shared === count($one) && $shared === count($other)) {
            return MatchReason::SameWords;
        }
        if ($shared < 2) { // most of them: they only share a word such as "GRUPO"
            return null;
        }

        // here the plurals do count: "X Service" is not in "X Services Y"
        $same = array_intersect($one, $other);

        $isPart = count($same) >= 2
            && count($same) === min(count($one), count($other))
            && [] !== array_diff($same, self::COMMON_COMPANY_WORDS);

        return $isPart ? MatchReason::PartOfName : null;
    }
}
