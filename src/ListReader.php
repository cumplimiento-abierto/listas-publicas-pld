<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use DateTimeImmutable;
use Generator;

interface ListReader
{
    /**
     * Reads the list one by one, without loading it in memory. After the last one, getReturn() says how many records were
     * skipped, by SkipReason value.
     *
     * @return Generator<int, Taxpayer, mixed, array<string, int>>|Generator<int, ListedParty, mixed, array<string, int>>
     * @throws UnreadableListException
     */
    public function read(string $path): Generator;

    /**
     * The date the source declares inside the file, if any.
     *
     * @throws UnreadableListException
     */
    public function updatedAt(string $path): ?DateTimeImmutable;
}
