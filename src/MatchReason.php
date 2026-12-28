<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

enum MatchReason
{
    case Rfc;
    case Curp;
    case Name;
}
