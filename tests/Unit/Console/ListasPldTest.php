<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit\Console;

use CumplimientoAbierto\ListasPublicasPld\Console\Text;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class ListasPldTest extends TestCase
{
    public function testTheExecutableHasTheCommands(): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../../../bin/listas-pld') . ' list --raw', $lines, $code);

        $this->assertSame(0, $code);
        foreach (['descargar', 'buscar', 'comparar'] as $command) {
            $this->assertCount(1, preg_grep("/^$command /", $lines) ?: []);
        }
    }

    public function testEveryListHasItsOwnName(): void
    {
        $names = array_map(Text::list(...), PublishedList::cases());

        $this->assertSame($names, array_unique($names));
    }

    /** @param list<int> $rows */
    #[TestWith([[4], 'renglón 4'])]
    #[TestWith([[4, 7], 'renglones 4 y 7'])]
    #[TestWith([[1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12], 'renglones 1, 2, 3, 4, 5, 6, 7, 8, 9, 10 y 2 más'])]
    public function testRows(array $rows, string $expected): void
    {
        $this->assertSame($expected, Text::rows($rows));
    }
}
