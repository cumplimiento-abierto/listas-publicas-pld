<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

final readonly class PartyMatch
{
    /**
     * @param string $listedName the name or alias that matched
     * @param bool $isAnotherAge same name but born in another year: it is somebody else
     */
    public function __construct(
        public MatchReason $reason,
        public string $listedName,
        public bool $isAnotherAge = false,
    ) {
    }
}
