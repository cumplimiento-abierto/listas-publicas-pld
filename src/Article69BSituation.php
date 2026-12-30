<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

/**
 * The situations of articles 69-B and 69-B Bis. The value is how SAT writes them.
 */
enum Article69BSituation: string
{
    /** SAT presumes that the operations do not exist: the taxpayer can still prove otherwise */
    case Presumed = 'Presunto';

    /** The taxpayer proved that the operations exist */
    case Rebutted = 'Desvirtuado';

    /** The taxpayer did not prove it: the operations have no tax effects */
    case Definitive = 'Definitivo';

    /** A court ruled for the taxpayer */
    case FavorableRuling = 'Sentencia Favorable';

    /** Without a situation if SAT writes one that is not here, or if the text is from another list */
    public static function fromText(string $text): ?self
    {
        return self::tryFrom(mb_convert_case(trim($text), MB_CASE_TITLE));
    }
}
