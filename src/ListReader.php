<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use DateTimeImmutable;
use Generator;

interface ListReader
{
    /**
     * Reads the list one by one, without loading it in memory.
     *
     * @return Generator<int, Taxpayer>|Generator<int, ListedParty>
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
