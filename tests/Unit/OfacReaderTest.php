<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use CumplimientoAbierto\ListasPublicasPld\ListedParty;
use CumplimientoAbierto\ListasPublicasPld\OfacReader;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class OfacReaderTest extends TestCase
{
    public function testReadPeopleAndCompaniesWithoutShips(): void
    {
        $this->assertEquals([
            new ListedParty(
                id: '90001',
                isIndividual: true,
                name: 'Juan PRUEBA INVENTADO',
                aliases: ['Juan FICTICIO SUPUESTO'], // the weak one is not included
                births: ['31 Jul 1965', '1970 to 1974'],
                rfcs: ['PUIJ-650731-AB1'],
                curps: ['PUIJ650731HSLRNN09'],
                countries: ['Mexico', 'Spain'],
                programs: ['SDNTK', 'ILLICIT-DRUGS-EO14059'],
            ),
            new ListedParty(
                id: '90003',
                isIndividual: false,
                name: 'COMERCIALIZADORA INVENTADA DEL NORTE, S.A. DE C.V.',
                rfcs: ['CIN010203AB1'], // OFAC also writes it without dots
                programs: ['SDNTK'],
            ),
        ], iterator_to_array((new OfacReader())->read(self::filePath('ofac.xml')), false));
    }

    public function testSaysHowManyWereSkipped(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'ofac');
        file_put_contents($path, <<<'XML'
            <sdnList>
              <sdnEntry><uid>90004</uid><lastName>BARCO INVENTADO</lastName><sdnType>Vessel</sdnType></sdnEntry>
              <sdnEntry><uid>90005</uid><lastName>XA-INVENTADA</lastName><sdnType>Aircraft</sdnType></sdnEntry>
              <sdnEntry><uid>90006</uid><lastName>SIN TIPO</lastName></sdnEntry>
              <sdnEntry><uid>90007</uid><lastName>INVENTADA</lastName><sdnType>Entity</sdnType></sdnEntry>
            </sdnList>
            XML);

        try {
            $parties = (new OfacReader())->read($path);
            $this->assertSame([1, ['barco-o-aeronave' => 2, 'tipo-desconocido' => 1]], [iterator_count($parties), $parties->getReturn()]);
        } finally {
            unlink($path);
        }
    }

    public function testUpdatedAt(): void
    {
        $this->assertSame('2026-12-18', (new OfacReader())->updatedAt(self::filePath('ofac.xml'))?->format('Y-m-d'));
    }

    #[TestWith([''])]
    #[TestWith(['<publshInformation><Publish_Date/></publshInformation>'])]
    #[TestWith(['<publshInformation><Publish_Date>02/31/2026</Publish_Date></publshInformation>'])]
    public function testUpdatedAtWithoutADate(string $information): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'ofac');
        file_put_contents($path, "<sdnList>$information</sdnList>");

        try {
            $this->assertNull((new OfacReader())->updatedAt($path));
        } finally {
            unlink($path);
        }
    }

    public function testFailsWithACutFileInsteadOfLosingPeople(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'ofac');
        file_put_contents($path, substr(self::fileContents('ofac.xml'), 0, -60));

        try {
            $read = 0;
            foreach ((new OfacReader())->read($path) as $party) {
                $read++;
            }
            $this->fail("A cut file was read as a list with $read parties");
        } catch (UnreadableListException) {
            $this->assertSame(1, $read);
        } finally {
            unlink($path);
        }
    }

    public function testFailsWithoutAFile(): void
    {
        $this->expectException(UnreadableListException::class);
        (new OfacReader())->read(self::filePath('not-found.xml'))->current();
    }
}
