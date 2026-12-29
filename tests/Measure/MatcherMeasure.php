<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Measure;

use CumplimientoAbierto\ListasPublicasPld\ListDownloader;
use CumplimientoAbierto\ListasPublicasPld\ListedParty;
use CumplimientoAbierto\ListasPublicasPld\Matcher;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use CumplimientoAbierto\ListasPublicasPld\Subject;
use CumplimientoAbierto\ListasPublicasPld\Taxpayer;
use Generator;

/**
 * Repeats the figures of the README with the real lists (it uses the network): how many people and companies are
 * mistaken for somebody else, and how many of the listed people are found when their name is written in another way.
 *
 * It only prints numbers, and deletes each file as soon as it is read: the lists have personal data.
 */
final class MatcherMeasure
{
    /** The biggest list of the SAT with both people and companies */
    private const TAXPAYERS = PublishedList::FirmDebts;

    private const SANCTIONS = [PublishedList::OfacSdn, PublishedList::OfacConsolidated, PublishedList::UnitedNations];

    /** Of people, and as many of companies */
    private const SAMPLE = 60_000;

    private const SEED = 'listas-publicas-pld';

    public function run(): void
    {
        $start = microtime(true);

        $parties = $this->download(...self::SANCTIONS);
        $listed = array_values(array_filter($parties, static fn (object $party): bool => $party instanceof ListedParty));
        $taxpayers = array_filter($this->download(self::TAXPAYERS), static fn (object $row): bool => $row instanceof Taxpayer);
        $people = $this->sample($taxpayers, true, $listed);
        $companies = $this->sample($taxpayers, false, $listed);
        unset($taxpayers);

        $this->printFalseAlarms($people, $companies, $listed);
        $this->printFound($listed);
        $this->printSameAge($listed);
        $this->printAliases($listed);

        printf("\n%d segundos, %d MB de memoria\n", microtime(true) - $start, memory_get_peak_usage() / 1024 ** 2);
    }

    /** @return list<Taxpayer|ListedParty> */
    private function download(PublishedList ...$lists): array
    {
        $records = [];
        foreach ($lists as $list) {
            $path = (string) tempnam(sys_get_temp_dir(), 'pld');
            try {
                (new ListDownloader())->download($list, $path);
                foreach ($list->reader()->read($path) as $record) {
                    // the other columns are not used and take a lot of memory
                    $records[] = $record instanceof Taxpayer ? new Taxpayer($record->rfc, $record->name, '', null, []) : $record;
                }
            } finally {
                unlink($path);
            }
        }

        return $records;
    }

    /**
     * The ones with the lowest hash: they are always the same, even if the list has a few more or a few less.
     * The ones that are really listed are left out.
     *
     * @param array<array-key, Taxpayer> $taxpayers
     * @param list<ListedParty> $listed
     * @return list<Taxpayer>
     */
    private function sample(array $taxpayers, bool $isIndividual, array $listed): array
    {
        $listedRfcs = array_flip(str_replace([' ', '-'], '', array_merge(...array_map(static fn (ListedParty $party): array => $party->rfcs, $listed))));

        $sample = [];
        foreach ($taxpayers as $taxpayer) {
            if ($isIndividual === $taxpayer->isIndividual() && ! isset($listedRfcs[$taxpayer->rfc])) {
                $sample[hash('xxh3', self::SEED . $taxpayer->rfc)] = $taxpayer;
            }
        }
        ksort($sample, SORT_STRING);

        return array_slice(array_values($sample), 0, self::SAMPLE);
    }

    /**
     * @param list<Taxpayer> $people
     * @param list<Taxpayer> $companies
     * @param list<ListedParty> $listed
     */
    private function printFalseAlarms(array $people, array $companies, array $listed): void
    {
        $byName = $byRfc = [];
        foreach ([...$people, ...$companies] as $taxpayer) {
            $isIndividual = $taxpayer->isIndividual();
            $byName[] = new Subject($taxpayer->name, $isIndividual, $isIndividual ? $this->birthYear($taxpayer->rfc) : null);
            if ($isIndividual) {
                $byRfc[] = new Subject($taxpayer->name, true, rfc: $taxpayer->rfc);
            }
        }
        $alarms = $this->falseAlarms($byName, $listed);

        printf("Falsas alarmas por cada 1,000, con %d personas y %d empresas\n", count($people), count($companies));
        $this->printPerThousand('Personas, con año de nacimiento', $alarms['sameAge'], $people);
        $this->printPerThousand('Personas, sin año de nacimiento', $alarms['people'], $people);
        $this->printPerThousand('Personas, sólo con su RFC', $this->falseAlarms($byRfc, $listed)['sameAge'], $people);
        $this->printPerThousand('Empresas', $alarms['companies'], $companies);
        $this->printPerThousand('Personas listadas, con otra de la lista', ...$this->mistakenForEachOther($listed));
    }

    /**
     * @param list<Subject> $subjects
     * @param list<ListedParty> $listed
     * @return array{companies: array<array-key, true>, people: array<array-key, true>, sameAge: array<array-key, true>}
     */
    private function falseAlarms(array $subjects, array $listed): array
    {
        $matcher = new Matcher($subjects);
        $alarms = ['companies' => [], 'people' => [], 'sameAge' => []];
        foreach ($listed as $party) {
            foreach ($matcher->match($party) as $key => $match) {
                $alarms[$party->isIndividual ? 'people' : 'companies'][$key] = true;
                if ($party->isIndividual && ! $match->isAnotherAge) {
                    $alarms['sameAge'][$key] = true;
                }
            }
        }

        return $alarms;
    }

    /**
     * Almost none of the taxpayers has a foreign name, so they do not show what a change does to the Arabic or Russian ones.
     *
     * @param list<ListedParty> $listed
     * @return array{array<array-key, true>, list<ListedParty>}
     */
    private function mistakenForEachOther(array $listed): array
    {
        // without the UN: its people are also in OFAC
        $people = array_values(array_filter($listed, fn (ListedParty $party): bool => $party->isIndividual && ! $this->isFromUnitedNations($party)));
        $matcher = new Matcher(array_map(static fn (ListedParty $party): Subject => new Subject($party->name, true), $people));

        $alarms = [];
        foreach ($people as $index => $party) {
            $alarms += array_fill_keys(array_diff(array_keys($matcher->match($party)), [$index]), true);
        }

        return [$alarms, $people];
    }

    /** Its numbers are like "QDi.001" */
    private function isFromUnitedNations(ListedParty $party): bool
    {
        return str_contains($party->id, '.');
    }

    /** The RFC only has two digits: whoever could be from this century is taken as such */
    private function birthYear(string $rfc): int
    {
        $year = (int) substr($rfc, -9, 2);

        return $year + ($year > (int) date('y') ? 1900 : 2000);
    }

    /** @param list<ListedParty> $listed */
    private function printFound(array $listed): void
    {
        $names = [];
        $isMexican = [];
        foreach ($listed as $index => $party) {
            // the UN does not tell which words are surnames
            if (! $this->isFromUnitedNations($party)) {
                $names[$index] = new ListedName($party->name, $party->isIndividual, self::SEED . $party->id);
                $isMexican[$index] = in_array('Mexico', $party->countries, true) || [] !== $party->rfcs || [] !== $party->curps;
            }
        }

        $subjects = $total = $found = [];
        foreach ($this->variants($names) as [$variant, $index, $name]) {
            $subjects["$variant|$index|" . count($subjects)] = new Subject($name, $listed[$index]->isIndividual);
            foreach ($isMexican[$index] ? [0, 1] : [0] as $group) {
                $total[$variant][$group] = ($total[$variant][$group] ?? 0) + 1;
            }
        }

        $matcher = new Matcher($subjects);
        foreach ($listed as $index => $party) {
            foreach (array_keys($matcher->match($party)) as $key) {
                [$variant, $wanted] = explode('|', (string) $key);
                if ((int) $wanted === $index) {
                    foreach ($isMexican[$index] ? [0, 1] : [0] as $group) {
                        $found[$variant][$group] = ($found[$variant][$group] ?? 0) + 1;
                    }
                }
            }
        }

        echo "\nLos encuentra con el nombre escrito de otra forma (de OFAC: mexicanos, y de cualquier país)\n";
        foreach ($total as $variant => $totals) {
            $percentages = [];
            foreach ([1, 0] as $group) {
                $percentages[] = sprintf('%6.1f %% de %5d', 100 * ($found[$variant][$group] ?? 0) / max(1, $totals[$group] ?? 0), $totals[$group] ?? 0);
            }
            $this->printRow($variant, implode('  ', $percentages));
        }
    }

    /**
     * How many of the listed people are not ruled out by the year in their own RFC or CURP.
     *
     * @param list<ListedParty> $listed
     */
    private function printSameAge(array $listed): void
    {
        $total = $sameAge = 0;
        foreach ($listed as $party) {
            // without the RFC and the CURP, that are always a match
            $byName = new ListedParty($party->id, true, $party->name, births: $party->births);
            foreach ($party->isIndividual ? [...$party->rfcs, ...$party->curps] : [] as $id) {
                foreach ((new Matcher([new Subject($party->name, true, rfc: $id)]))->match($byName) as $match) {
                    $total++;
                    $sameAge += $match->isAnotherAge ? 0 : 1;
                }
            }
        }

        $this->printRow('Nacieron en el año de su RFC o CURP', sprintf('%6.1f %% de %5d', 100 * $sameAge / max(1, $total), $total));
    }

    /**
     * The other variants are written by this script, with what the rule already knows. These ones are written by the source:
     * how many aliases are found with only the main name. Many of them are nicknames, or another name altogether.
     *
     * @param list<ListedParty> $listed
     */
    private function printAliases(array $listed): void
    {
        foreach (['Personas, con un alias de su ficha' => true, 'Empresas, con un alias de su ficha' => false] as $label => $isIndividual) {
            $total = $found = 0;
            foreach ($listed as $party) {
                if ($isIndividual === $party->isIndividual && [] !== $party->aliases) {
                    $matcher = new Matcher(array_map(static fn (string $alias): Subject => new Subject($alias, $isIndividual), $party->aliases));
                    $total += count($party->aliases);
                    $found += count($matcher->match(new ListedParty($party->id, $isIndividual, $party->name)));
                }
            }
            $this->printRow($label, sprintf('%6.1f %% de %5d', 100 * $found / max(1, $total), $total));
        }
    }

    /**
     * @param array<int, ListedName> $names
     * @return Generator<int, array{string, int, string}>
     */
    private function variants(array $names): Generator
    {
        uasort($names, static fn (ListedName $a, ListedName $b): int => $b->isIndividual <=> $a->isIndividual);
        foreach ($names as $index => $name) {
            foreach ($name->variants() as [$variant, $written]) {
                yield [$variant, $index, $written];
            }
        }
    }

    /**
     * @param array<array-key, true> $alarms
     * @param list<Taxpayer>|list<ListedParty> $sample
     */
    private function printPerThousand(string $label, array $alarms, array $sample): void
    {
        $this->printRow($label, sprintf('%6.2f  (%d)', 1000 * count($alarms) / max(1, count($sample)), count($alarms)));
    }

    private function printRow(string $label, string $figures): void
    {
        echo '  ', $label, str_repeat(' ', max(1, 42 - mb_strlen($label))), $figures, PHP_EOL;
    }
}
