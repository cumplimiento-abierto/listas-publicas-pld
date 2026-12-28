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

    /** Common in Mexican documents. Only the ones that cannot be another name. */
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

    /** Kinds of company and loose words */
    private const COMPANY_FILLER = [
        'SA', 'CV', 'RL', 'SAPI', 'SAB', 'SC', 'AC', 'SPR', 'SRL', 'SOFOM', 'ENR', 'IAP', 'ART', 'SAS', 'SPA', 'GMBH',
        'LTD', 'LLC', 'INC', 'CO', 'CORP', 'LIMITED', 'COMPANY', 'COMPANIA', 'SOCIEDAD', 'ANONIMA', 'CAPITAL', 'VARIABLE',
        'THE', 'AND', 'OF', 'DE', 'DEL', 'LA', 'LAS', 'LOS', 'Y', 'EL', 'AL', 'EN', 'MI',
        'S', 'C', 'V', 'R', 'L', 'A', 'B', 'P', 'I',
    ];

    private static ?Transliterator $transliterator = null;

    /** @return list<string> */
    public static function of(string $name, bool $isIndividual): array
    {
        self::$transliterator ??= Transliterator::create('Latin-ASCII; Any-Upper');
        $name = (string) self::$transliterator?->transliterate($name);

        if (! $isIndividual) {
            $words = array_diff(self::split('/[^A-Z0-9]+/', str_replace('.', '', $name)), self::COMPANY_FILLER);

            return array_values(array_unique($words));
        }

        $words = [];
        foreach (array_diff(self::split('/[^A-Z]+/', $name), self::PARTICLES) as $word) {
            if (strlen($word) > 1) {
                $word = self::ABBREVIATIONS[$word] ?? $word;
                $words[] = (string) preg_replace('/(.)\1+/', '$1', str_replace(array_keys(self::SOUNDS), self::SOUNDS, $word));
            }
        }

        return array_values(array_unique(array_filter($words, static fn (string $word): bool => '' !== $word)));
    }

    /** @return list<string> */
    private static function split(string $separator, string $name): array
    {
        return preg_split($separator, $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }
}
