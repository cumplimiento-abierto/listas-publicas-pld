<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use Transliterator;

/**
 * The words of a name that are worth comparing.
 *
 * @internal
 */
final class NameWords
{
    private const PARTICLES = ['DE', 'DEL', 'LA', 'LAS', 'LOS', 'Y', 'DA', 'DI', 'VON', 'VAN', 'EL', 'AL', 'BIN', 'IBN'];

    /** Common in Mexican documents. "Ma" is also a Chinese surname, but there are many more people called María */
    private const ABBREVIATIONS = [
        'MA' => 'MARIA', 'FCO' => 'FRANCISCO', 'FRCO' => 'FRANCISCO', 'GPE' => 'GUADALUPE',
        'HDEZ' => 'HERNANDEZ', 'HDZ' => 'HERNANDEZ', 'GLEZ' => 'GONZALEZ', 'GZZ' => 'GONZALEZ', 'RDZ' => 'RODRIGUEZ',
        'MTZ' => 'MARTINEZ', 'GTZ' => 'GUTIERREZ', 'LPZ' => 'LOPEZ',
    ];

    /** Letters that sound the same in Spanish. The order matters. */
    private const SOUNDS = [
        'SCH' => 'S', 'PH' => 'F', 'LL' => 'Y', 'CE' => 'SE', 'CI' => 'SI', 'Z' => 'S', 'V' => 'B',
        'GE' => 'JE', 'GI' => 'JI', 'QU' => 'K', 'C' => 'K', 'H' => '', 'X' => 'J',
    ];

    /** The same word written in another way, once SOUNDS were replaced */
    private const VARIANTS = [
        '/^I(?=[AEOU])|(?<=[AEOU])I(?=[AEOU])|(?<=..)I$/' => 'Y', // Iolanda, Eloi, Henri
        '/GU(?=[EI])/' => 'J', // Giyermo, Migel
        '/GUA/' => 'WA', // Gualter
        '/^M[OU]AM[AE]D$/' => 'MOAMED', // Muhammad
    ];

    /** Kinds of company and loose words */
    private const COMPANY_FILLER = [
        'SA', 'CV', 'RL', 'SAPI', 'SAB', 'SC', 'AC', 'SPR', 'SRL', 'SOFOM', 'ENR', 'IAP', 'ART', 'SAS', 'SPA', 'GMBH',
        'LTD', 'LLC', 'INC', 'CO', 'CORP', 'LIMITED', 'COMPANY', 'COMPANIA', 'SOCIEDAD', 'ANONIMA', 'CAPITAL', 'VARIABLE',
        'THE', 'AND', 'OF', 'DE', 'DEL', 'LA', 'LAS', 'LOS', 'Y', 'EL', 'AL', 'EN', 'MI',
        'S', 'C', 'V', 'R', 'L', 'A', 'B', 'P', 'I',
    ];

    private static ?Transliterator $transliterator = null;

    /** @return array<string, string> the word to compare => how it is written. "Iolanda" and "Yolanda" have the same key */
    public static function of(string $name, bool $isIndividual): array
    {
        self::$transliterator ??= Transliterator::create('Latin-ASCII; Any-Upper');
        $name = (string) self::$transliterator?->transliterate($name);

        $words = [];
        if (! $isIndividual) {
            foreach (array_diff(self::split('/[^A-Z0-9]+/', str_replace('.', '', $name)), self::COMPANY_FILLER) as $word) {
                $words[$word] = (string) preg_replace('/(?<=...)S$/', '', $word); // singular
            }

            return self::byKey($words);
        }

        foreach (array_diff(self::split('/[^A-Z]+/', $name), self::PARTICLES) as $word) {
            $written = self::sound($word);
            if (strlen($word) > 1 && '' !== $written) {
                $words[$written] = (string) preg_replace(array_keys(self::VARIANTS), self::VARIANTS, self::sound(self::ABBREVIATIONS[$word] ?? $word));
            }
        }

        return self::byKey($words);
    }

    private static function sound(string $word): string
    {
        return (string) preg_replace('/(.)\1+/', '$1', str_replace(array_keys(self::SOUNDS), self::SOUNDS, $word));
    }

    /**
     * Two words with the same key are still two: "Muhammad Mohamed".
     *
     * @param array<array-key, string> $words how each one is written => its key
     * @return array<string, string>
     */
    private static function byKey(array $words): array
    {
        $byKey = [];
        foreach ($words as $written => $key) {
            while (isset($byKey[$key])) {
                $key .= '+';
            }
            $byKey[$key] = (string) $written;
        }

        return $byKey;
    }

    /** @return list<string> */
    private static function split(string $separator, string $name): array
    {
        return preg_split($separator, $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
