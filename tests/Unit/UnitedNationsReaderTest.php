<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use CumplimientoAbierto\ListasPublicasPld\ListedParty;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use CumplimientoAbierto\ListasPublicasPld\UnitedNationsReader;
use PHPUnit\Framework\Attributes\TestWith;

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

    public function testSkipsNobody(): void
    {
        $parties = (new UnitedNationsReader())->read(self::filePath('un.xml'));

        $this->assertSame([2, []], [iterator_count($parties), $parties->getReturn()]);
    }

    public function testUpdatedAt(): void
    {
        $this->assertSame('2026-12-27', (new UnitedNationsReader())->updatedAt(self::filePath('un.xml'))?->format('Y-m-d'));
    }

    /** The date is an attribute of the root element: to get it, the rest of the file must not be read */
    public function testUpdatedAtDoesNotLoadTheList(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'un');
        file_put_contents($path, '<CONSOLIDATED_LIST dateGenerated="2026-12-27T00:00:07.723Z"><INDIVIDUALS>this is not closed');

        try {
            $this->assertSame('2026-12-27', (new UnitedNationsReader())->updatedAt($path)?->format('Y-m-d'));
        } finally {
            unlink($path);
        }
    }

    public function testUpdatedAtFailsWithWhatIsNotAnXml(): void
    {
        $this->expectException(UnreadableListException::class);
        (new UnitedNationsReader())->updatedAt(self::filePath('header-only.csv'));
    }

    #[TestWith(['<CONSOLIDATED_LIST/>'])]
    #[TestWith(['<sdnList dateGenerated="2026-12-27T00:00:07.723Z"/>'])]
    #[TestWith(['<CONSOLIDATED_LIST dateGenerated="2026-02-31T00:00:07.723Z"/>'])]
    public function testUpdatedAtWithoutADate(string $xml): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'un');
        file_put_contents($path, $xml);

        try {
            $this->assertNull((new UnitedNationsReader())->updatedAt($path));
        } finally {
            unlink($path);
        }
    }
}
