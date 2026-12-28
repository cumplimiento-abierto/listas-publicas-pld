<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

/**
 * Looks for a group of people and companies in the lists. A match is not an accusation: somebody has to review it.
 *
 * The same RFC or CURP is always a match. By name:
 * - People: all the words of the shortest name are in the other one, at least two, in any order. If the shortest one has
 *   three or more, one of them can have a single different letter.
 * - Companies: all the words of the shortest name are in the other one, at least two and one of them not generic; or both
 *   have the same words, in singular or plural.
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
                $id = $this->normalizeId((string) $id);
                if ('' !== $id && ! in_array($id, Taxpayer::SHARED_RFC, true)) {
                    $this->byId[$id][] = $key;
                }
            }
        }
    }

    /** @return array<array-key, PartyMatch> by the key of each subject */
    public function match(ListedParty $party): array
    {
        $matches = [];

        foreach ([[MatchReason::Rfc, $party->rfcs], [MatchReason::Curp, $party->curps]] as [$reason, $ids]) {
            foreach ($ids as $id) {
                foreach ($this->byId[$this->normalizeId($id)] ?? [] as $key) {
                    $matches[$key] ??= new PartyMatch($reason, $party->name);
                }
            }
        }

        foreach ([$party->name, ...$party->aliases] as $name) {
            foreach ($this->withName($name, $party->isIndividual) as $key) {
                $year = $this->subjects[$key]->birthYear;
                $matches[$key] ??= new PartyMatch(MatchReason::Name, $name, null !== $year && ! $party->couldBeBornIn($year));
            }
        }

        return $matches;
    }

    /** @return list<array-key> */
    private function withName(string $name, bool $isIndividual): array
    {
        $words = NameWords::of($name, $isIndividual);
        $shared = [];
        foreach (array_keys($words) as $word) {
            foreach ($this->byWord[(int) $isIndividual][$word] ?? [] as $key) {
                $shared[$key] = ($shared[$key] ?? 0) + 1;
            }
        }

        $isSame = $isIndividual ? $this->isSamePerson(...) : $this->isSameCompany(...);
        $keys = [];
        foreach ($shared as $key => $count) {
            if ($isSame($words, $this->words[$key], $count)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * @param array<string, string> $one
     * @param array<string, string> $other
     */
    private function isSamePerson(array $one, array $other, int $shared): bool
    {
        $shortest = min(count($one), count($other));
        if ($shared < 2 || $shared < $shortest - 1) {
            return false;
        }
        if ($shared === $shortest) {
            return true;
        }

        foreach (array_diff_key($one, $other) as $word) {
            foreach (array_diff_key($other, $one) as $candidate) {
                if (strlen($word) >= 4 && strlen($candidate) >= 4 && 1 === levenshtein($word, $candidate)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param array<string, string> $one
     * @param array<string, string> $other
     */
    private function isSameCompany(array $one, array $other, int $shared): bool
    {
        if ($shared === count($one) && $shared === count($other)) {
            return true;
        }

        // here the plurals do count: "X Service" is not in "X Services Y"
        $same = array_intersect($one, $other);

        return count($same) >= 2
            && count($same) === min(count($one), count($other))
            && [] !== array_diff($same, self::COMMON_COMPANY_WORDS);
    }

    private function normalizeId(string $id): string
    {
        return (string) preg_replace('/[^A-ZÑ&0-9]/u', '', mb_strtoupper($id));
    }
}
