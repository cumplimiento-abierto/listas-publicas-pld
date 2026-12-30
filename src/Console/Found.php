<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Console;

use CumplimientoAbierto\ListasPublicasPld\PartyMatch;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use DateTimeImmutable;

/**
 * A match, and the list where it is.
 *
 * @internal
 */
final readonly class Found
{
    /** @param int $key of the Inquiry */
    public function __construct(
        public int $key,
        public PublishedList $list,
        public ?DateTimeImmutable $listDate,
        public PartyMatch $match,
    ) {
    }
}
