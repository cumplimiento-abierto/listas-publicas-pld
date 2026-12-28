<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Measure;

use Generator;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Writes in other ways the name of a listed person or company. OFAC writes the surnames in capitals: "Juan PRUEBA INVENTADO".
 */
final readonly class ListedName
{
    private const MORE_NAMES = ['Antonio', 'Carlos', 'Elena', 'Isabel', 'Luis', 'Manuel', 'Rosa', 'Teresa'];

    private const ACCENTS = ['a' => 'á', 'e' => 'é', 'i' => 'í', 'o' => 'ó', 'u' => 'ú', 'A' => 'Á', 'E' => 'É', 'I' => 'Í', 'O' => 'Ó', 'U' => 'Ú'];

    private const ABBREVIATIONS = [
        'MARIA' => 'Ma.', 'FRANCISCO' => 'Fco.', 'GUADALUPE' => 'Gpe.', 'HERNANDEZ' => 'Hdez.', 'GONZALEZ' => 'Glez.', 'MARTINEZ' => 'Mtz.',
    ];

    private const SPELLINGS = [
        '/\bY(?=[aeou])/i' => 'I', '/y\b/i' => 'i', '/gu(?=[ei])/i' => 'g', '/\bgua/i' => 'Wa', '/\bm[ou]ham+[ae]d\b/i' => 'Mohamed',
    ];

    /** @var list<string> */
    private array $names;

    /** @var list<string> */
    private array $surnames;

    private Randomizer $random;

    /** @param string $seed the same one always gives the same variants */
    public function __construct(private string $name, public bool $isIndividual, string $seed)
    {
        $words = preg_split('/\s+/', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $isSurname = static fn (string $word): bool => mb_strlen($word) > 1 && mb_strtoupper($word) === $word;
        $this->names = array_values(array_filter($words, static fn (string $word): bool => ! $isSurname($word)));
        $this->surnames = array_values(array_filter($words, $isSurname));
        $this->random = new Randomizer(new Mt19937(crc32($seed)));
    }

    /** @return Generator<int, array{string, string}> what changed, and the name */
    public function variants(): Generator
    {
        if (! $this->isIndividual) {
            yield from $this->withAnotherPlural();

            return;
        }

        [$names, $surnames] = [implode(' ', $this->names), implode(' ', $this->surnames)];

        yield ['Apellidos primero, o con acentos', "$surnames, $names"];
        yield ['Apellidos primero, o con acentos', implode(' ', array_map($this->accent(...), [...$this->names, ...$this->surnames]))];

        yield ['Con un nombre de más o de menos', $names . ' ' . $this->pick(self::MORE_NAMES) . ' ' . $surnames];
        if (count($this->names) > 1) {
            $left = $this->names;
            unset($left[$this->random->getInt(0, count($left) - 1)]);
            yield ['Con un nombre de más o de menos', implode(' ', $left) . ' ' . $surnames];
        }

        if (count($this->surnames) > 1) {
            yield ['Sin el segundo apellido', $names . ' ' . implode(' ', array_slice($this->surnames, 0, -1))];
        }

        $words = [...$this->names, ...$this->surnames];
        $abbreviated = array_map(static fn (string $word): string => self::ABBREVIATIONS[strtoupper($word)] ?? $word, $words);
        if ($words !== $abbreviated) {
            yield ['Con abreviaturas («Ma.», «Hdez.»)', implode(' ', $abbreviated)];
        }

        $spelled = (string) preg_replace(array_keys(self::SPELLINGS), self::SPELLINGS, $this->name);
        if ($this->name !== $spelled) {
            yield ['Con otra ortografía («Iolanda», «Migel»)', $spelled];
        }

        yield ['Con una letra distinta', $this->withAnotherLetter()];
    }

    /** @return Generator<int, array{string, string}> */
    private function withAnotherPlural(): Generator
    {
        $words = preg_split('/\b/', $this->name) ?: [];
        $nouns = array_keys(preg_grep('/^[a-z]{4,}$/i', $words) ?: []);
        if ([] !== $nouns) {
            $index = $nouns[$this->random->getInt(0, count($nouns) - 1)];
            $words[$index] = 1 === preg_match('/s$/i', $words[$index]) ? substr($words[$index], 0, -1) : $words[$index] . 'S';
            yield ['Empresas, con un plural de más o de menos', implode('', $words)];
        }
    }

    private function accent(string $word): string
    {
        $vowels = preg_split('/([aeiou])/i', $word, 2, PREG_SPLIT_DELIM_CAPTURE) ?: [];

        return ($vowels[0] ?? '') . (self::ACCENTS[$vowels[1] ?? ''] ?? '') . ($vowels[2] ?? '');
    }

    private function withAnotherLetter(): string
    {
        $words = [...$this->names, ...$this->surnames];
        $index = $this->random->getInt(0, count($words) - 1);
        $letters = mb_str_split($words[$index]);
        $position = $this->random->getInt(0, count($letters) - 1);
        $alphabet = array_values(array_diff(range('a', 'z'), [mb_strtolower($letters[$position])]));
        $letters[$position] = $this->pick($alphabet);
        $words[$index] = implode('', $letters);

        return implode(' ', $words);
    }

    /** @param list<string> $options */
    private function pick(array $options): string
    {
        return $options[$this->random->getInt(0, count($options) - 1)];
    }
}
