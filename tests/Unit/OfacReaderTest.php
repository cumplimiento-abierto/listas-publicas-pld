<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\Address;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use CumplimientoAbierto\ListasPublicasPld\IdentityDocument;
use CumplimientoAbierto\ListasPublicasPld\ListedParty;
use CumplimientoAbierto\ListasPublicasPld\OfacReader;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class OfacReaderTest extends TestCase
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
        $this->temporary = (string) tempnam(sys_get_temp_dir(), 'ofac');
        file_put_contents($this->temporary, $contents);

        return $this->temporary;
    }

    public function testReadPeopleAndCompaniesWithoutShips(): void
    {
        $this->assertEquals([
            new ListedParty(
                id: '90001',
                isIndividual: true,
                name: 'Juan PRUEBA INVENTADO',
                aliases: ['Juan FICTICIO SUPUESTO'],
                births: ['31 Jul 1965', '1970 to 1974'],
                rfcs: ['PUIJ-650731-AB1'],
                curps: ['PUIJ650731HSLRNN09'],
                countries: ['Mexico', 'Spain'],
                programs: ['SDNTK', 'ILLICIT-DRUGS-EO14059'],
                documents: [new IdentityDocument('Passport', 'A1234567', 'Mexico')],
                addresses: [new Address(city: 'Ciudad Inventada', country: 'Mexico')],
                weakAliases: ['EL INVENTADO'],
                url: 'https://sanctionssearch.ofac.treas.gov/Details.aspx?id=90001',
            ),
            new ListedParty(
                id: '90003',
                isIndividual: false,
                name: 'COMERCIALIZADORA INVENTADA DEL NORTE, S.A. DE C.V.',
                rfcs: ['CIN010203AB1'], // OFAC also writes it without dots
                programs: ['SDNTK'],
                url: 'https://sanctionssearch.ofac.treas.gov/Details.aspx?id=90003',
            ),
        ], iterator_to_array((new OfacReader())->read(self::filePath('ofac.xml')), false));
    }

    public function testReadDocumentsAndAddresses(): void
    {
        $party = (new OfacReader())->read($this->fileWith(<<<'XML'
            <sdnList><sdnEntry>
              <uid>90008</uid><lastName>INVENTADA</lastName><sdnType>Entity</sdnType><remarks>(Linked To: FICTICIA)</remarks>
              <idList>
                <id><idType>Tax ID No.</idType><idNumber>123-INV</idNumber><idCountry>Panama</idCountry></id>
                <id><idType>Identification Number</idType><idNumber>INV 9</idNumber></id>
                <id><idType>Invented New Document</idType><idNumber>7</idNumber></id>
                <id><idType>RFC</idType><idNumber>INV010203GH5</idNumber></id>
                <id><idType>Gender</idType><idNumber>Male</idNumber></id>
                <id><idType>Website</idType><idNumber>inventada.example</idNumber></id>
                <id><idType>Email Address</idType><idNumber>a@inventada.example</idNumber></id>
                <id><idType>Phone Number</idType><idNumber>555</idNumber></id>
                <id><idType>SWIFT/BIC</idType><idNumber>INVENTAD</idNumber></id>
                <id><idType>Digital Currency Address - XBT</idType><idNumber>inventada</idNumber></id>
                <id><idType>Organization Established Date</idType><idNumber>01 Jan 2020</idNumber></id>
                <id><idType>Listing Date (CMIC)</idType><idNumber>01 Jan 2020</idNumber></id>
                <id><idType>Secondary sanctions risk:</idType><idNumber>invented</idNumber></id>
                <id><idType>Additional Sanctions Information -</idType><idNumber>invented</idNumber></id>
                <id><idType>Executive Order 14024 Directive Information</idType><idNumber>invented</idNumber></id>
              </idList>
              <addressList>
                <address>
                  <uid>1</uid><address1>Calle Inventada 1</address1><address2>Col. Ficticia</address2><city>Culiacan</city>
                  <stateOrProvince>Sinaloa</stateOrProvince><postalCode>80000</postalCode><country>Mexico</country>
                </address>
                <address><uid>2</uid><country>Panama</country></address>
              </addressList>
            </sdnEntry></sdnList>
            XML))->current();

        $this->assertEquals([
            new IdentityDocument('Tax ID No.', '123-INV', 'Panama'),
            new IdentityDocument('Identification Number', 'INV 9'),
            new IdentityDocument('Invented New Document', '7'),
        ], $party->documents);
        $this->assertSame([['INV010203GH5'], '(Linked To: FICTICIA)'], [$party->rfcs, $party->remarks]);
        $this->assertEquals([
            new Address('Calle Inventada 1, Col. Ficticia', 'Culiacan', 'Sinaloa', '80000', 'Mexico'),
            new Address(country: 'Panama'),
        ], $party->addresses);
    }

    public function testWithoutAnIdThereIsNoUrl(): void
    {
        $path = $this->fileWith('<sdnList><sdnEntry><lastName>INVENTADA</lastName><sdnType>Entity</sdnType></sdnEntry></sdnList>');

        $this->assertNull((new OfacReader())->read($path)->current()->url);
    }

    public function testSaysHowManyWereSkipped(): void
    {
        $parties = (new OfacReader())->read($this->fileWith(<<<'XML'
            <sdnList>
              <sdnEntry><uid>90004</uid><lastName>BARCO INVENTADO</lastName><sdnType>Vessel</sdnType></sdnEntry>
              <sdnEntry><uid>90005</uid><lastName>XA-INVENTADA</lastName><sdnType>Aircraft</sdnType></sdnEntry>
              <sdnEntry><uid>90006</uid><lastName>SIN TIPO</lastName></sdnEntry>
              <sdnEntry><uid>90007</uid><lastName>INVENTADA</lastName><sdnType>Entity</sdnType></sdnEntry>
            </sdnList>
            XML));

        $this->assertSame([1, ['barco-o-aeronave' => 2, 'tipo-desconocido' => 1]], [iterator_count($parties), $parties->getReturn()]);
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
        $this->assertNull((new OfacReader())->updatedAt($this->fileWith("<sdnList>$information</sdnList>")));
    }

    public function testFailsWithACutFileInsteadOfLosingPeople(): void
    {
        $path = $this->fileWith(substr(self::fileContents('ofac.xml'), 0, -60));
        $read = 0;

        try {
            foreach ((new OfacReader())->read($path) as $party) {
                $read++;
            }
            $this->fail("A cut file was read as a list with $read parties");
        } catch (UnreadableListException) {
            $this->assertSame(1, $read);
        }
    }

    public function testFailsWithoutAFile(): void
    {
        $this->expectException(UnreadableListException::class);
        (new OfacReader())->read(self::filePath('not-found.xml'))->current();
    }
}
