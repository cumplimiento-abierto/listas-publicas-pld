<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use DateTimeImmutable;
use Generator;

/**
 * Reads the lists of the SAT. They are written in Windows-1252; the values are returned in UTF-8.
 */
final class SatReader implements ListReader
{
    private const RFC_PATTERN = '/^[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}$/u';

    private const RFC_OF_ANOTHER_ROW = '/[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}/iu';

    /** The header is the first row, or the third one after two lines of legends */
    private const HEADER_MAX_ROW = 10;

    private const MONTHS = [
        'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6, 'julio' => 7,
        'agosto' => 8, 'septiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12,
    ];

    /**
     * Rows whose RFC does not identify anybody are skipped: see SkipReason. A row that does not have the columns of the header
     * means that the file is cut or damaged; a cut in the last column or between two rows is not noticed.
     *
     * @return Generator<int, Taxpayer, mixed, array<string, int>>
     * @throws UnreadableListException
     */
    public function read(string $path): Generator
    {
        $file = $this->open($path);

        try {
            $header = $this->readHeader($file, $path);
            $names = array_map($this->normalize(...), $header);
            $rfcColumn = (int) array_search('rfc', $names, true);
            $nameColumn = $this->findColumn($path, $names, 'nombre', 'razon social', 'contribuyente');
            $situationColumn = $this->findColumn($path, $names, 'situacion', 'supuesto', 'motivo');
            $publicationColumns = $this->findPublicationColumns($names);
            $dateColumns = [];
            $skipped = [];
            $number = 0;

            while (null !== ($row = $this->readRow($file, $path))) {
                if ('' === implode('', $row)) { // an empty line is not a record
                    continue;
                }
                $number++;
                if (count($row) !== count($header)) {
                    throw new UnreadableListException("The file $path is cut or damaged: the row $number does not have the columns of the header");
                }

                $rfc = mb_strtoupper($row[$rfcColumn] ?? '');
                $reason = $this->skipReason($rfc);
                if (null !== $reason) {
                    $skipped[$reason->value] = ($skipped[$reason->value] ?? 0) + 1;
                    continue;
                }

                $situation = $row[$situationColumn] ?? '';
                $dateColumns[$situation] ??= $this->findDateColumns($names, $this->normalize($situation));

                yield new Taxpayer(
                    $rfc,
                    $row[$nameColumn] ?? '',
                    $situation,
                    $this->latestDate($row, $dateColumns[$situation]),
                    array_combine($header, $row),
                    $this->publications($row, $publicationColumns),
                );
            }

            return $skipped;
        } finally {
            fclose($file);
        }
    }

    /**
     * Only 69-B and 69-B Bis have a date, in the legend of the file.
     */
    public function updatedAt(string $path): ?DateTimeImmutable
    {
        $file = $this->open($path);
        try {
            $legend = $this->readRow($file, $path)[0] ?? '';
        } finally {
            fclose($file);
        }

        if (1 !== preg_match('/actualizada al (\d{1,2}) de ([a-z]+) de (\d{4})/i', $legend, $match)) {
            return null;
        }

        $month = self::MONTHS[strtolower($match[2])] ?? 0;

        if (! checkdate($month, (int) $match[1], (int) $match[3])) {
            return null;
        }

        return (new DateTimeImmutable('today'))->setDate((int) $match[3], $month, (int) $match[1]);
    }

    /**
     * @return resource
     * @throws UnreadableListException
     */
    private function open(string $path)
    {
        $file = is_file($path) ? fopen($path, 'rb') : false;
        if (false === $file) {
            throw new UnreadableListException("The file $path cannot be opened");
        }

        return $file;
    }

    /**
     * @param resource $file
     * @return non-empty-list<string>
     * @throws UnreadableListException
     */
    private function readHeader($file, string $path): array
    {
        for ($i = 0; $i < self::HEADER_MAX_ROW && null !== ($row = $this->readRow($file, $path)); $i++) {
            if ([] !== $row && in_array('rfc', array_map($this->normalize(...), $row), true)) {
                return $row;
            }
        }

        throw new UnreadableListException("The file $path does not have a header with the RFC column");
    }

    /**
     * @param resource $file
     * @return list<string>|null
     * @throws UnreadableListException
     */
    private function readRow($file, string $path): ?array
    {
        $row = fgetcsv($file, null, ',', '"', '');
        if (false === $row) {
            return null;
        }

        $row = array_map(strval(...), $row);
        if (! mb_check_encoding($row, 'UTF-8')) {
            $row = mb_convert_encoding($row, 'UTF-8', 'Windows-1252');
        }

        // some cells have more than one line, but not with another taxpayer: a quote that was not closed took the next rows
        foreach ($row as $cell) {
            if (1 === preg_match(self::RFC_OF_ANOTHER_ROW, (string) strstr($cell, "\n"))) {
                throw new UnreadableListException("The file $path is damaged: a quote that is not closed hides other rows");
            }
        }

        return array_map(trim(...), (array) preg_replace('/^\x{FEFF}|\s+/u', ' ', $row));
    }

    private function skipReason(string $rfc): ?SkipReason
    {
        return match (true) {
            in_array($rfc, Taxpayer::SHARED_RFC, true) => SkipReason::SharedRfc,
            1 === preg_match(self::RFC_PATTERN, $rfc) => null,
            1 === preg_match('/^X+$/', $rfc) => SkipReason::HiddenRfc,
            default => SkipReason::InvalidRfc,
        };
    }

    /**
     * Every list of the SAT has these columns: without one, the data would be empty and nobody would notice.
     *
     * @param list<string> $names
     * @throws UnreadableListException
     */
    private function findColumn(string $path, array $names, string ...$needles): int
    {
        foreach ($needles as $needle) {
            foreach ($names as $index => $name) {
                if (str_contains($name, $needle)) {
                    return $index;
                }
            }
        }

        throw new UnreadableListException("The file $path does not have a column with any of these names: " . implode(', ', $needles));
    }

    /**
     * "Publicación página SAT presuntos", "Publicación DOF presuntos". The one of a situation that is not in the enum is only
     * in Taxpayer::$row.
     *
     * @param list<string> $names
     * @return array<int, array{Article69BSituation, PublicationMedium}>
     */
    private function findPublicationColumns(array $names): array
    {
        $columns = [];
        foreach ($names as $index => $name) {
            foreach (Article69BSituation::cases() as $situation) {
                if (str_starts_with($name, 'publicacion') && str_contains($name, $this->normalize($situation->value))) {
                    $columns[$index] = [$situation, str_contains($name, 'dof') ? PublicationMedium::Dof : PublicationMedium::SatPage];
                }
            }
        }

        return $columns;
    }

    /**
     * @param list<string> $row
     * @param array<int, array{Article69BSituation, PublicationMedium}> $columns
     * @return list<Article69BPublication>
     */
    private function publications(array $row, array $columns): array
    {
        $publications = [];
        foreach ($columns as $index => [$situation, $medium]) {
            foreach ($this->dates($row[$index] ?? '') as $date) {
                $publications[] = new Article69BPublication($situation, $medium, $date);
            }
        }
        usort($publications, static fn (Article69BPublication $a, Article69BPublication $b): int => $a->date <=> $b->date);

        return $publications;
    }

    /**
     * In 69-B each situation has its own publication columns; the other lists have only one date of interest.
     *
     * @param list<string> $names
     * @return list<int>
     */
    private function findDateColumns(array $names, string $situation): array
    {
        $columns = array_filter(
            $names,
            static fn (string $name): bool => str_starts_with($name, 'publicacion') && '' !== $situation && str_contains($name, $situation),
        );
        uasort($columns, static fn (string $a, string $b): int => str_contains($b, 'dof') <=> str_contains($a, 'dof'));

        return array_keys($columns ?: array_filter($names, static fn (string $name): bool => str_starts_with($name, 'fecha')));
    }

    /**
     * Some cells have more than one date: the most recent is the one in force.
     *
     * @param list<string> $row
     * @param list<int> $columns
     */
    private function latestDate(array $row, array $columns): ?DateTimeImmutable
    {
        foreach ($columns as $column) {
            $dates = $this->dates($row[$column] ?? '');
            if ([] !== $dates) {
                return max($dates);
            }
        }

        return null;
    }

    /** @return list<DateTimeImmutable> from "23/02/2024 - 07/05/2021", "01-12-2023 - 13/03/2023", "30/10/18" or "44014" */
    private function dates(string $cell): array
    {
        if (1 === preg_match('/^\d{5}$/', $cell)) { // days since 1899-12-30: a date that Excel saved as a number
            return [(new DateTimeImmutable('1899-12-30'))->modify("+$cell days")];
        }

        preg_match_all('~\b(\d{2})([/-])(\d{2})\2(\d{4}|\d{2})\b~', $cell, $matches, PREG_SET_ORDER);
        $dates = [];
        foreach ($matches as [, $day, , $month, $year]) {
            $year = 2 === strlen($year) ? 2000 + (int) $year : (int) $year;
            if (checkdate((int) $month, (int) $day, $year)) {
                $dates[] = new DateTimeImmutable(sprintf('%04d-%s-%s', $year, $month, $day));
            }
        }

        return $dates;
    }

    private function normalize(string $value): string
    {
        return strtr(mb_strtolower($value), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
    }
}
