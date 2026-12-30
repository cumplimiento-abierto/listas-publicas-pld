<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use Normalizer;

/**
 * An RFC or a CURP.
 *
 * @internal
 */
final class MexicanId
{
    /** Of a person. The character 17 of the CURP is a digit for those born before 2000 and a letter for the others */
    private const PATTERN = '/^[A-ZÑ&]{4}(\d{2})(\d{2})(\d{2})(?:[A-Z0-9]{3}|[HMX][A-Z]{5}([A-Z0-9])\d)?$/u';

    /** The Ñ copied from a PDF or from macOS can come as an N and a tilde. What is not UTF-8 cannot be normalized, only removed */
    public static function normalize(string $id): string
    {
        return (string) preg_replace('/[^A-ZÑ&0-9]/u', '', mb_strtoupper(Normalizer::normalize($id) ?: $id));
    }

    /** @return list<int> the years its owner could have been born in */
    public static function birthYears(string $id): array
    {
        $id = self::normalize($id);
        if (in_array($id, Taxpayer::SHARED_RFC, true) || 1 !== preg_match(self::PATTERN, $id, $match)) {
            return [];
        }

        $centuries = match (true) {
            // the RFC does not tell the century, and there are CURPs with an O or an I instead of a 0 or a 1
            in_array($match[4] ?? '', ['', 'O', 'I'], true) => [1900, 2000],
            ctype_digit($match[4]) => [1900],
            default => [2000],
        };
        $years = array_map(static fn (int $century): int => $century + (int) $match[1], $centuries);

        return array_values(array_filter(
            $years,
            static fn (int $year): bool => $year <= (int) date('Y') && checkdate((int) $match[2], (int) $match[3], $year),
        ));
    }
}
