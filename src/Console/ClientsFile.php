<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Console;

use CumplimientoAbierto\ListasPublicasPld\MexicanId;
use CumplimientoAbierto\ListasPublicasPld\NameWords;
use Generator;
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
        'nombre' => ['nombre', 'nombres', 'nombrecompleto', 'nombredelcliente', 'nombrecliente'],
        'razonsocial' => ['razonsocial', 'nombreorazonsocial', 'denominacion', 'denominacionsocial', 'denominacionorazonsocial', 'nombredenominacionorazonsocial'],
        'apellidos' => [
            'apellidos', 'apellido', 'apellidopaterno', 'apellidomaterno', 'primerapellido', 'segundoapellido', 'paterno', 'materno', 'appaterno', 'apmaterno',
            'apepaterno', 'apematerno',
        ],
        'rfc' => ['rfc', 'rfcdelcliente', 'rfccliente'],
        'curp' => ['curp', 'curpdelcliente', 'curpcliente'],
        'nacimiento' => ['nacimiento', 'fechadenacimiento', 'fechanacimiento', 'fechadenac', 'fechanac', 'anodenacimiento', 'anonacimiento'],
        'tipo' => ['tipo', 'tipodepersona', 'tipopersona'],
    ];

    private const PEOPLE = ['persona', 'personafisica', 'fisica', 'pf', 'f'];

    private const COMPANIES = ['empresa', 'personamoral', 'moral', 'pm', 'm'];

    /** Two-byte letters and punctuation that nobody writes in Windows-1252, such as "Ã±" */
    private const ONLY_IN_UTF8 = '/[\xC2-\xC5][\x80-\xBF]|\xE2\x80[\x80-\xBF]/';

    private const UTF8_CHARACTERS = '/((?:[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]'
        . '|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}){1,100}+)|./s';

    /**
     * What is left of an accent when another system read it wrong: "Pe�a", "PeÃ±a" and the ones of MS-DOS, such as "Pe¤a",
     * "Mart¡nez", "RAMàREZ" and "Hern ndez", with a space that cannot be broken. After it, "de la Cruz" is not half of a word.
     */
    private const DAMAGED = '/\x{FFFD}|Ã[^A-Za-z\s]|[¤¥¢£‚µ\x{80}-\x{9F}]|(?<=\pL)¡|(?<=\p{Lu})[àé](?=\p{Lu})|(?<=\pL)\x{A0}(?!(?:del?|l[ao]s?|y|e|en)\b)(?=\p{Ll})/u';

    private static ?Transliterator $transliterator = null;

    public readonly string $separator;

    /** @var list<string> */
    public readonly array $header;

    /** @var array<int, list<string>> by their number in the spreadsheet: the header is 1 */
    public readonly array $rows;

    /** @var array<int, Inquiry> the rows that can be looked for */
    public readonly array $inquiries;

    /** @var array<string, list<int>> rows with a problem, by what it means for them */
    public readonly array $problems;

    /** Whether every row could be looked for with all of its data */
    public readonly bool $isComplete;

    /** @var array<string, non-empty-list<int>> position of the columns, by what they have */
    private readonly array $columns;

    /** @throws UsageException */
    public function __construct(string $path)
    {
        $text = is_file($path) ? @file_get_contents($path) : false;
        if (false === $text) {
            throw new UsageException("No se pudo abrir \"$path\"");
        }
        if (str_starts_with($text, "PK\x03\x04")) {
            throw new UsageException("\"$path\" es un libro de Excel, no un CSV. En Excel usa Guardar como, CSV UTF-8");
        }
        if (str_starts_with($text, "\xFF\xFE") || str_starts_with($text, "\xFE\xFF")) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-16');
        }
        $text = str_starts_with($text, "\u{FEFF}") ? substr($text, 3) : $text;
        $isUtf8 = mb_check_encoding($text, 'UTF-8') || 1 === preg_match(self::ONLY_IN_UTF8, $text);

        $this->separator = self::separatorOf($text);
        $rows = iterator_to_array(self::parse($text, $this->separator), false);
        $this->header = self::decode(array_shift($rows) ?? [], $isUtf8);
        if ($this->hidesOthers($this->header)) {
            throw new UsageException("El encabezado de \"$path\" ocupa varias líneas: cierra la comilla que falta o déjalo en una sola");
        }
        $this->columns = self::columnsOf($this->header);
        if ([] === array_intersect_key($this->columns, ['nombre' => 1, 'razonsocial' => 1, 'rfc' => 1, 'curp' => 1])) {
            // it does not say what the first line has: without the header, it has the data of a client
            throw new UsageException("La primera línea de \"$path\" debe tener los nombres de las columnas, y una debe llamarse nombre, razón social, rfc o curp");
        }

        $kept = $inquiries = $problems = [];
        $isComplete = true;
        foreach ($rows as $index => $raw) {
            if ('' === implode('', $raw)) {
                continue;
            }
            $number = $index + 2;
            $row = self::decode($raw, $isUtf8);
            $kept[$number] = $row;
            if ($this->hidesOthers($row)) {
                $problems['una celda ocupa varias líneas: si falta cerrar una comilla, lo que sigue NO se comparó'][] = $number;
                $isComplete = false;
            }

            $inquiry = $this->inquiry($row);
            $reason = $this->whyNotCompared($inquiry, $row);
            if (null !== $reason) {
                $problems["NO se comparó $reason"][] = $number;
                $isComplete = false;
                continue;
            }

            $inquiries[$number] = $inquiry;
            $isDamaged = $this->isDamaged($raw, $row, $isUtf8);
            if ($isDamaged) {
                $problems['con letras dañadas, así puede que no se encuentre'][] = $number;
            }
            foreach ($this->problemsOf($inquiry, $row) as $problem) {
                $problems[$problem][] = $number;
            }
            $isComplete = $isComplete && ! $isDamaged && ! $inquiry->hasWrongId();
        }
        $this->rows = $kept;
        $this->inquiries = $inquiries;
        $this->problems = $problems;
        $this->isComplete = $isComplete;
    }

    /** @param list<string> $row */
    private function whyNotCompared(Inquiry $inquiry, array $row): ?string
    {
        return match (true) {
            '' !== implode('', array_slice($row, count($this->header))) => 'lo que trae más columnas que el encabezado',
            ! $inquiry->hasName() && ! $inquiry->hasRfc() && ! $inquiry->hasCurp() => 'lo que no trae nombre completo, RFC ni CURP',
            default => null,
        };
    }

    /** @return list<string> the header of each column that is used */
    public function usedColumns(): array
    {
        $positions = array_merge(...array_values($this->columns));
        sort($positions);

        return array_map(fn (int $position): string => $this->header[$position], $positions);
    }

    /** @return list<string> the header of each column that could be of the client, but has another name or is repeated */
    public function ignoredColumns(): array
    {
        $ignored = array_diff_key($this->header, array_flip(array_merge(...array_values($this->columns))));

        return array_values(array_filter(
            $ignored,
            static fn (string $name): bool => 1 === preg_match('/nombre|razonsocial|denominacion|apellido|paterno|materno|rfc|curp|nacimiento/', self::key($name)),
        ));
    }

    /**
     * A quote that is not closed takes the next rows. A cell can have many lines, such as an address, but none of them looks like a row.
     *
     * @param list<string> $row
     */
    private function hidesOthers(array $row): bool
    {
        $isMultiline = false;
        foreach ($row as $cell) {
            $lines = array_slice(preg_split('/\R/u', $cell) ?: [], 1);
            $isMultiline = $isMultiline || [] !== $lines;
            foreach ($lines as $line) {
                if (substr_count($line, $this->separator) >= count($this->header) - 1 || 1 === preg_match('/(?<!\w)[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}(?!\w)/iu', $line)) {
                    return true;
                }
            }
        }

        // the first quote of another row closes this one, and its last quote is left over
        return $isMultiline && [] !== array_filter($row, static fn (string $cell): bool => 1 === substr_count($cell, '"') % 2);
    }

    /** @param list<string> $row */
    private function inquiry(array $row): Inquiry
    {
        $type = self::key($this->value($row, 'tipo'));

        return new Inquiry(
            $this->names($row),
            $this->id($row, 'rfc'),
            $this->id($row, 'curp'),
            self::year($this->value($row, 'nacimiento')),
            match (true) {
                in_array($type, self::PEOPLE, true) => true,
                in_array($type, self::COMPANIES, true) => false,
                default => null,
            },
        );
    }

    /**
     * The first name can be in the column of the company, and the one of the name can already have the surnames.
     *
     * @param list<string> $row
     * @return list<string>
     */
    private function names(array $row): array
    {
        $surnames = $this->value($row, 'apellidos');
        $company = $this->value($row, 'razonsocial');
        $name = $this->value($row, 'nombre') ?: $company;
        $isRepeated = [] === array_diff_key(NameWords::of($surnames, true), NameWords::of($name, true));

        $names = [trim("$name $surnames"), $company, $isRepeated ? $name : ''];

        return array_values(array_unique(array_filter($names, static fn (string $name): bool => '' !== $name)));
    }

    /**
     * @param list<string> $row
     * @return list<string>
     */
    private function problemsOf(Inquiry $inquiry, array $row): array
    {
        return array_keys(array_filter([
            'sin RFC NO se busca en las listas del SAT' => ! $inquiry->hasRfc(),
            'RFC mal escrito, no sirve para buscar' => $inquiry->hasRfc() && ! MexicanId::isRfc($inquiry->rfc),
            'CURP mal escrita, no sirve para buscar' => $inquiry->hasCurp() && ! MexicanId::isCurp($inquiry->curp),
            'con una sola palabra en el nombre sólo se busca como empresa' => $inquiry->hasOnlyCompanyName(),
            'sin nombre completo, en OFAC y en la ONU sólo se busca por RFC o CURP' => ! $inquiry->hasName(),
            'la fecha de nacimiento no concuerda con el RFC o la CURP, se buscó con las dos' => $inquiry->isAgeContradictory(),
            'fecha de nacimiento que no se usó, escríbela con un año posible y de cuatro números' => null === $inquiry->birthYear && '' !== $this->value($row, 'nacimiento'),
        ]));
    }

    /** @param list<string> $row */
    private function value(array $row, string $column): string
    {
        return trim(implode(' ', array_map(static fn (int $position): string => $row[$position] ?? '', $this->columns[$column] ?? [])));
    }

    /**
     * "N/A", "SIN RFC" and "0" are the same as nothing.
     *
     * @param list<string> $row
     */
    private function id(array $row, string $column): string
    {
        $id = $this->value($row, $column);

        return 1 === preg_match('/[1-9]/', $id) ? $id : '';
    }

    /** Only with the century: "31/07/65" can be 1965 or 2065 */
    private static function year(string $date): ?int
    {
        $isYear = 1 === preg_match('/(?<!\d)(?:19|20)\d{2}(?!\d)/', $date, $match) && Inquiry::isPossibleYear((int) $match[0]);

        return $isYear ? (int) $match[0] : null;
    }

    /**
     * In a UTF-8 file only the bytes that are not UTF-8 are converted: one wrong letter must not change the names of everybody.
     *
     * @param list<string> $row
     * @return list<string>
     */
    private static function decode(array $row, bool $isUtf8): array
    {
        return array_map(static fn (string $value): string => match (true) {
            ! $isUtf8 => mb_convert_encoding($value, 'UTF-8', 'Windows-1252'),
            mb_check_encoding($value, 'UTF-8') => $value,
            default => preg_replace_callback(
                self::UTF8_CHARACTERS,
                static fn (array $match): string => isset($match[1]) ? $match[0] : mb_convert_encoding($match[0], 'UTF-8', 'Windows-1252'),
                $value,
            ) ?? mb_scrub($value, 'UTF-8'),
        }, $row);
    }

    /**
     * @param list<string> $raw
     * @param list<string> $row
     */
    private function isDamaged(array $raw, array $row, bool $isUtf8): bool
    {
        foreach (array_merge(...array_values($this->columns)) as $position) {
            // "GARCÖA" is of MS-DOS, but in UTF-8 "KÖHLER" is well written
            $isDamaged = $isUtf8 ? ! mb_check_encoding($raw[$position] ?? '', 'UTF-8') : 1 === preg_match('/\p{Lu}Ö\p{Lu}/u', $row[$position] ?? '');
            if ($isDamaged || 1 === preg_match(self::DAMAGED, $row[$position] ?? '')) {
                return true;
            }
        }

        return false;
    }

    /** The one that finds more known columns in the header */
    private static function separatorOf(string $text): string
    {
        $found = [];
        foreach ([',', ';', "\t"] as $separator) {
            $rows = self::parse($text, $separator);
            $header = $rows->valid() ? $rows->current() : [];
            $found[$separator] = count(array_merge([], ...array_values(self::columnsOf($header)))) * 1000 + count($header);
        }

        return (string) array_search(max($found), $found, true);
    }

    /**
     * @return Generator<int, list<string>>
     * @throws UsageException
     */
    private static function parse(string $text, string $separator): Generator
    {
        $file = fopen('php://temp', 'w+b');
        if (false === $file || strlen($text) !== fwrite($file, $text)) {
            throw new UsageException('No se pudo leer el archivo: revisa que haya espacio en el disco');
        }

        rewind($file);
        while (is_array($row = fgetcsv($file, null, $separator, '"', ''))) {
            yield array_map(static fn (?string $value): string => trim((string) $value), $row);
        }
        fclose($file);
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
        self::$transliterator ??= Transliterator::create('NFC; Latin-ASCII; Any-Lower');
        $text = self::$transliterator?->transliterate($text);

        return (string) preg_replace('/[^a-z]/', '', (string) $text);
    }
}
