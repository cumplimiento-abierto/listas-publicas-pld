<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Console;

use CumplimientoAbierto\ListasPublicasPld\MexicanId;
use Generator;
use SplTempFileObject;
use Transliterator;

/**
 * The CSV with the people and companies to look for. It can be as Excel saves it: in Windows-1252, or separated by semicolons.
 *
 * @internal
 */
final class ClientsFile
{
    /** How each column can be called, without accents, spaces nor dots */
    private const COLUMNS = [
        'nombre' => ['nombre', 'nombrecompleto', 'razonsocial', 'nombreorazonsocial'],
        'apellidos' => ['apellidos', 'apellidopaterno', 'apellidomaterno', 'primerapellido', 'segundoapellido'],
        'rfc' => ['rfc'],
        'curp' => ['curp'],
        'nacimiento' => ['nacimiento', 'fechadenacimiento', 'fechanacimiento', 'anodenacimiento'],
        'tipo' => ['tipo', 'tipodepersona', 'tipopersona'],
    ];

    private const PEOPLE = ['persona', 'personafisica', 'fisica', 'pf', 'f'];

    private const COMPANIES = ['empresa', 'personamoral', 'moral', 'pm', 'm'];

    public readonly string $separator;

    /** @var list<string> */
    public readonly array $header;

    /** @var array<int, list<string>> by their number in the spreadsheet: the header is 1 */
    public readonly array $rows;

    /** @var array<int, Inquiry> the rows that can be looked for */
    public readonly array $inquiries;

    /** @var array<string, list<int>> rows with a problem, by what it means for them */
    public readonly array $problems;

    /** @var array<string, non-empty-list<int>> position of the columns, by what they have */
    private readonly array $columns;

    /** @throws UsageException */
    public function __construct(string $path)
    {
        $text = is_file($path) ? @file_get_contents($path) : false;
        if (false === $text) {
            throw new UsageException("No se pudo abrir \"$path\"");
        }
        $text = self::toUtf8($text);

        $this->separator = self::separatorOf($text);
        $rows = iterator_to_array(self::parse($text, $this->separator), false);
        $this->header = array_shift($rows) ?? [];
        $this->columns = self::columnsOf($this->header);
        if (! isset($this->columns['nombre']) && ! isset($this->columns['rfc']) && ! isset($this->columns['curp'])) {
            throw new UsageException("\"$path\" no tiene una columna que se llame \"nombre\" ni \"rfc\". Tiene: " . (implode(', ', $this->header) ?: 'ninguna'));
        }

        $kept = $inquiries = $problems = [];
        foreach ($rows as $index => $row) {
            if ('' === implode('', $row)) {
                continue;
            }
            $number = $index + 2;
            $kept[$number] = $row;
            if ('' !== implode('', array_slice($row, count($this->header)))) {
                $problems['NO se comparó lo que trae más columnas que el encabezado'][] = $number;
                continue;
            }

            $inquiry = $this->inquiry($row);
            if (! $inquiry->hasName() && ! $inquiry->hasRfc() && ! $inquiry->hasCurp()) {
                $problems['NO se comparó lo que no trae nombre completo, RFC ni CURP'][] = $number;
                continue;
            }
            $inquiries[$number] = $inquiry;
            foreach ($this->problemsOf($inquiry, $row) as $problem) {
                $problems[$problem][] = $number;
            }
        }
        $this->rows = $kept;
        $this->inquiries = $inquiries;
        $this->problems = $problems;
    }

    /** @return list<string> the header of each column that is used */
    public function usedColumns(): array
    {
        $positions = array_merge(...array_values($this->columns));
        sort($positions);

        return array_map(fn (int $position): string => $this->header[$position], $positions);
    }

    /** @param list<string> $row */
    private function inquiry(array $row): Inquiry
    {
        $type = self::key($this->value($row, 'tipo'));

        return new Inquiry(
            trim($this->value($row, 'nombre') . ' ' . $this->value($row, 'apellidos')),
            $this->value($row, 'rfc'),
            $this->value($row, 'curp'),
            self::year($this->value($row, 'nacimiento')),
            match (true) {
                in_array($type, self::PEOPLE, true) => true,
                in_array($type, self::COMPANIES, true) => false,
                default => null,
            },
        );
    }

    /**
     * @param list<string> $row
     * @return list<string>
     */
    private function problemsOf(Inquiry $inquiry, array $row): array
    {
        return array_keys(array_filter([
            'sin RFC NO se busca en las listas del SAT' => ! $inquiry->hasRfc(),
            'RFC mal escrito, así no se encuentra' => $inquiry->hasRfc() && ! MexicanId::isRfc($inquiry->rfc),
            'CURP mal escrita, así no se encuentra' => $inquiry->hasCurp() && ! MexicanId::isCurp($inquiry->curp),
            'con una sola palabra en el nombre sólo se busca como empresa' => $inquiry->hasOnlyCompanyName(),
            'sin nombre completo, en OFAC y en la ONU sólo se busca por RFC o CURP' => ! $inquiry->hasName(),
            'fecha de nacimiento que no se entiende, no se usó' => null === $inquiry->birthYear && '' !== $this->value($row, 'nacimiento'),
        ]));
    }

    /** @param list<string> $row */
    private function value(array $row, string $column): string
    {
        return trim(implode(' ', array_map(static fn (int $position): string => $row[$position] ?? '', $this->columns[$column] ?? [])));
    }

    /** Only with the century: "31/07/65" can be 1965 or 2065 */
    private static function year(string $date): ?int
    {
        $isYear = 1 === preg_match('/(?<!\d)(?:19|20)\d{2}(?!\d)/', $date, $match) && (int) $match[0] <= (int) date('Y');

        return $isYear ? (int) $match[0] : null;
    }

    private static function toUtf8(string $text): string
    {
        if (str_starts_with($text, "\xFF\xFE") || str_starts_with($text, "\xFE\xFF")) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-16');
        } elseif (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }

        return str_starts_with($text, "\u{FEFF}") ? substr($text, 3) : $text;
    }

    /** The one that finds more known columns in the header */
    private static function separatorOf(string $text): string
    {
        $found = [];
        foreach ([',', ';', "\t"] as $separator) {
            $header = self::parse($text, $separator)->current();
            $found[$separator] = count(array_merge([], ...array_values(self::columnsOf($header)))) * 1000 + count($header);
        }

        return (string) array_search(max($found), $found, true);
    }

    /** @return Generator<int, list<string>> */
    private static function parse(string $text, string $separator): Generator
    {
        $file = new SplTempFileObject();
        $file->fwrite($text);
        $file->rewind();
        while (! $file->eof()) {
            $row = $file->fgetcsv($separator, '"', '');
            yield array_map(static fn (?string $value): string => trim((string) $value), is_array($row) ? $row : []);
        }
    }

    /**
     * @param list<string> $header
     * @return array<string, non-empty-list<int>>
     */
    private static function columnsOf(array $header): array
    {
        $columns = [];
        foreach ($header as $position => $name) {
            foreach (self::COLUMNS as $column => $names) {
                // only the surnames can be in many columns
                if (in_array(self::key($name), $names, true) && ('apellidos' === $column || ! isset($columns[$column]))) {
                    $columns[$column][] = $position;
                }
            }
        }

        return $columns;
    }

    /** "Año de nacimiento" => "anodenacimiento" */
    private static function key(string $text): string
    {
        $text = Transliterator::create('NFC; Latin-ASCII; Any-Lower')?->transliterate($text);

        return (string) preg_replace('/[^a-z]/', '', (string) $text);
    }
}
