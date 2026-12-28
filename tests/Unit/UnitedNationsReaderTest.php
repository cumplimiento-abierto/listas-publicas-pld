<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\ListedParty;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use CumplimientoAbierto\ListasPublicasPld\UnitedNationsReader;

final class UnitedNationsReaderTest extends TestCase
{
    public function testRead(): void
    {
        $this->assertEquals([
            new ListedParty(
                id: 'HTi.901',
                isIndividual: true,
                name: 'PRUEBA IMAGINARIO FICTICIO',
                aliases: ['Prueba Süpuesto'], // the low quality one is not included
                births: ['1965-07-31', 'BETWEEN 1970 1974', 'APPROXIMATELY 1980'],
                countries: ['Haiti'],
                programs: ['Haiti'],
            ),
            new ListedParty(
                id: 'KPe.902',
                isIndividual: false,
                name: 'EMPRESA IMAGINARIA',
                aliases: ['Compañía Imaginaria'],
                countries: ["Democratic People's Republic of Korea"],
                programs: ['DPRK'],
            ),
        ], iterator_to_array((new UnitedNationsReader())->read(self::filePath('un.xml')), false));
    }

    public function testUpdatedAt(): void
    {
        $this->assertSame('2026-12-27', (new UnitedNationsReader())->updatedAt(self::filePath('un.xml'))?->format('Y-m-d'));
    }
}
