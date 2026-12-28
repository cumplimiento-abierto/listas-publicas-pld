<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;

final class PublishedListTest extends TestCase
{
    public function testFileNamesAreDifferentWithoutCase(): void
    {
        $names = array_map(static fn (PublishedList $list): string => strtolower($list->fileName()), PublishedList::cases());

        $this->assertSame($names, array_unique($names), 'On Windows and macOS one list would overwrite the other');
    }

    public function testFileName(): void
    {
        $this->assertSame('69-b.csv', PublishedList::Article69B->fileName());
        $this->assertSame('ofac-consolidada.xml', PublishedList::OfacConsolidated->fileName());
    }
}
