<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

enum MatchReason
{
    case Rfc;
    case Curp;

    /** Both names have the same words, in any order */
    case SameWords;

    /** All the words of a name are in the other one, that has more */
    case PartOfName;

    /** All the words but one, that has a single different letter */
    case OneLetter;
}
