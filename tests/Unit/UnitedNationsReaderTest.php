<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\Address;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use CumplimientoAbierto\ListasPublicasPld\IdentityDocument;
use CumplimientoAbierto\ListasPublicasPld\ListedParty;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use CumplimientoAbierto\ListasPublicasPld\UnitedNationsReader;
use PHPUnit\Framework\Attributes\TestWith;

final class UnitedNationsReaderTest extends TestCase
{
    private ?string $temporary = null;

    protected function tearDown(): void
    {
        if (null !== $this->temporary) {
            unlink($this->temporary);
        }
    }

    private function fileWith(string $contents): string
    {
        $this->temporary = (string) tempnam(sys_get_temp_dir(), 'un');
        file_put_contents($this->temporary, $contents);

        return $this->temporary;
    }

    public function testRead(): void
    {
        $this->assertEquals([
            new ListedParty(
                id: 'HTi.901',
                isIndividual: true,
                name: 'PRUEBA IMAGINARIO FICTICIO',
                aliases: ['Prueba Süpuesto'],
                births: ['1965-07-31', 'BETWEEN 1970 1974', 'APPROXIMATELY 1980'],
                countries: ['Haiti'],
                programs: ['Haiti'],
                addresses: [new Address(country: 'Haiti')],
                weakAliases: ['El Ficticio'],
            ),
            new ListedParty(
                id: 'KPe.902',
                isIndividual: false,
                name: 'EMPRESA IMAGINARIA',
                aliases: ['Compañía Imaginaria'],
                countries: ["Democratic People's Republic of Korea"],
                programs: ['DPRK'],
                addresses: [new Address(country: "Democratic People's Republic of Korea")],
            ),
        ], iterator_to_array((new UnitedNationsReader())->read(self::filePath('un.xml')), false));
    }

    public function testReadWhatHelpsToReviewAMatch(): void
    {
        $party = (new UnitedNationsReader())->read($this->fileWith(<<<'XML'
            <CONSOLIDATED_LIST><INDIVIDUALS><INDIVIDUAL>
              <FIRST_NAME>PRUEBA</FIRST_NAME><SECOND_NAME>INVENTADA</SECOND_NAME><REFERENCE_NUMBER>HTi.903</REFERENCE_NUMBER>
              <LISTED_ON>2015-07-01-04:00</LISTED_ON>
              <COMMENTS1>Invented reason.
                 Photo available.</COMMENTS1>
              <INDIVIDUAL_ADDRESS>
                <STREET>1 Invented Street</STREET><CITY>Ciudad Inventada</CITY><STATE_PROVINCE>Ouest</STATE_PROVINCE>
                <ZIP_CODE>HT1</ZIP_CODE><COUNTRY>Haiti</COUNTRY><NOTE>Previous address</NOTE>
              </INDIVIDUAL_ADDRESS>
              <INDIVIDUAL_ADDRESS><NOTE>In prison</NOTE></INDIVIDUAL_ADDRESS>
              <INDIVIDUAL_ADDRESS><COUNTRY/><COUNTRY/></INDIVIDUAL_ADDRESS>
              <INDIVIDUAL_DOCUMENT>
                <TYPE_OF_DOCUMENT>Passport</TYPE_OF_DOCUMENT><TYPE_OF_DOCUMENT2>diplomatic passport </TYPE_OF_DOCUMENT2>
                <NUMBER>D123</NUMBER><ISSUING_COUNTRY>Haiti</ISSUING_COUNTRY><COUNTRY_OF_ISSUE>Spain</COUNTRY_OF_ISSUE>
              </INDIVIDUAL_DOCUMENT>
              <INDIVIDUAL_DOCUMENT>
                <TYPE_OF_DOCUMENT>Passport</TYPE_OF_DOCUMENT><NUMBER>E456</NUMBER><COUNTRY_OF_ISSUE>Haiti</COUNTRY_OF_ISSUE>
              </INDIVIDUAL_DOCUMENT>
              <INDIVIDUAL_DOCUMENT><TYPE_OF_DOCUMENT>Passport</TYPE_OF_DOCUMENT><NOTE>number F789, expired</NOTE></INDIVIDUAL_DOCUMENT>
              <INDIVIDUAL_DOCUMENT/>
            </INDIVIDUAL></INDIVIDUALS></CONSOLIDATED_LIST>
            XML))->current();

        $this->assertSame(['2015-07-01', 'Invented reason. Photo available.'], [$party->listedOn?->format('Y-m-d'), $party->remarks]);
        $this->assertEquals([
            new Address('1 Invented Street', 'Ciudad Inventada', 'Ouest', 'HT1', 'Haiti', 'Previous address'),
            new Address(note: 'In prison'),
        ], $party->addresses);
        $this->assertEquals([
            new IdentityDocument('diplomatic passport', 'D123', 'Haiti'),
            new IdentityDocument('Passport', 'E456', 'Haiti'),
            new IdentityDocument('Passport', '', '', 'number F789, expired'),
        ], $party->documents);
    }

    #[TestWith(['https://www.interpol.int/en/How-we-work/Notices/View-UN-Notices-Individuals#2026-90001', true])]
    #[TestWith(['https://www.interpol.int/en/How-we-work/Notices/View-UN-Notices-Individuals', false])] // everybody, not this person
    #[TestWith(['javascript:alert(1)//https://www.interpol.int/a#2026-90001', false])]
    #[TestWith(['https://www.interpol.int.example/a#2026-90001', false])]
    #[TestWith(['https://www.interpol.int/"&gt;&lt;img/src/onerror=alert(1)&gt;#a', false])]
    #[TestWith(['', false])]
    public function testUrlIsTheNoticeOfThePerson(string $link, bool $isNotice): void
    {
        $path = $this->fileWith("<CONSOLIDATED_LIST><INDIVIDUAL><INTERPOL_LINK>$link</INTERPOL_LINK></INDIVIDUAL></CONSOLIDATED_LIST>");

        $this->assertSame($isNotice ? $link : null, (new UnitedNationsReader())->read($path)->current()->url);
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
        $path = $this->fileWith('<CONSOLIDATED_LIST dateGenerated="2026-12-27T00:00:07.723Z"><INDIVIDUALS>this is not closed');

        $this->assertSame('2026-12-27', (new UnitedNationsReader())->updatedAt($path)?->format('Y-m-d'));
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
        $this->assertNull((new UnitedNationsReader())->updatedAt($this->fileWith($xml)));
    }
}
