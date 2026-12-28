<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

final readonly class PartyMatch
{
    public const SAME_ID = 10;

    /**
     * @param ListedParty|Taxpayer $party the record of the list
     * @param string $listedName the name or alias that matched; if there are many, the strongest one
     * @param bool $isAnotherAge same name but born in another year: it is somebody else
     * @param int $strength to review the strongest first. From 0, born in another year, to 10, the same RFC or CURP. By name, up
     * to 9: one for each equal word, one if there is no other word, and one if it was born in the same year
     */
    public function __construct(
        public MatchReason $reason,
        public ListedParty|Taxpayer $party,
        public string $listedName,
        public bool $isAnotherAge = false,
        public int $strength = self::SAME_ID,
    ) {
    }
}
