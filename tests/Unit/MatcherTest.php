<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\ListedParty;
use CumplimientoAbierto\ListasPublicasPld\Matcher;
use CumplimientoAbierto\ListasPublicasPld\MatchReason;
use CumplimientoAbierto\ListasPublicasPld\PartyMatch;
use CumplimientoAbierto\ListasPublicasPld\SatReader;
use CumplimientoAbierto\ListasPublicasPld\Subject;
use CumplimientoAbierto\ListasPublicasPld\Taxpayer;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class MatcherTest extends TestCase
{
    #[TestWith(['Juan PRUEBA INVENTADO', 'juan prueba inventado'])]
    #[TestWith(['Juan PRUEBA INVENTADO', 'Prueba Inventado, Juan'])] // surnames first
    #[TestWith(['Juan PRUEBA INVENTADO', 'Juan Antonio Prueba Inventado'])] // one name more
    #[TestWith(['Juan Antonio PRUEBA INVENTADO', 'Juan Prueba Inventado'])] // one name less
    #[TestWith(['Juan PRUEBA INVENTADO', 'Juan Prueba'])] // one surname
    #[TestWith(['Jose NANEZ FICTICIO', 'José Ñáñez Ficticio'])]
    #[TestWith(['Juan DEL PRUEBA INVENTADO', 'Juan de Prueba Inventado'])] // particles do not count
    #[TestWith(['Anna PRUEBA', 'Ana Prueba'])]
    #[TestWith(['Vicente HINVENTEZ QUIJOTAL', 'Bisente Inbentes Kijotal'])] // sound the same
    #[TestWith(['Maria PRUEBA INVENTADO', 'Ma. Prueba Inventado'])]
    #[TestWith(['Francisco PRUEBA INVENTADO', 'Fco. Prueba Inventado'])]
    #[TestWith(['Guadalupe PRUEBA', 'Gpe. Prueba'])]
    #[TestWith(['Juan HERNANDEZ GONZALEZ', 'Juan Hdez. Glez.'])]
    #[TestWith(['Yolanda PRUEBA', 'Iolanda Prueba'])] // the same name written in another way
    #[TestWith(['Eloy MEYER', 'Eloi Meier'])]
    #[TestWith(['Henry PRUEBA', 'Henri Prueba'])]
    #[TestWith(['Guillermo PRUEBA', 'Giyermo Prueba'])]
    #[TestWith(['Ma MARIA', 'Maria Ma'])] // both are still two words
    #[TestWith(['Yolanda IOLANDA', 'Iolanda Yolanda'])]
    #[TestWith(['Prueba PRUEBA', 'Prueba Prueba'])] // a repeated word also counts twice,
    #[TestWith(['Juan PRUEBA PRUEBA', 'Juan Prueba'])] // but one of them can be missing,
    #[TestWith(['Juan PRUEBA PRUEBA', 'Juan Prueba Pruega'])] // or have one letter changed,
    #[TestWith(['Juan Antonio PRUEBA PRUEBA', 'Juan Antonio Pruega Pruega'])] // even the same one in both
    #[TestWith(['Walter PRUEBA', 'Gualter Prueba'])]
    #[TestWith(['Miguel PRUEBA INVENTADO', 'Migual Prueba Inventado'])] // still one letter
    #[TestWith(['Juan PRUEBA INVENTADO', 'Juan Pruega Inventado'])] // one letter changed,
    #[TestWith(['Juan LUNA PRUEBA', 'Juan Lupa Prueba'])] // in a word of four
    #[TestWith(['Juan PRUEBA INVENTADO', 'Juan Prueba Inventad'])] // one less
    #[TestWith(['Juan PRUEBA INVENTADO', 'Juan Prueba Inventadro'])] // and one more
    public function testSamePerson(string $listed, string $name): void
    {
        $this->assertCount(1, $this->matchName($listed, $name, true));
        $this->assertCount(1, $this->matchName($name, $listed, true), 'The order does not matter');
    }

    #[TestWith(['Marta PRUEBA INVENTADO', 'Ma. Prueba Inventado'])]
    #[TestWith(['Muhammad PRUEBA', 'Mohamed Prueba'])] // together they mistake too many people for somebody else
    #[TestWith(['Juan GONZALEZ', 'Juan Gzz.'])] // it could also be Garza
    #[TestWith(['Juan PRUEBA INVENTADO', 'Pedro Prueba Supuesto'])] // only one word
    #[TestWith(['Juan PRUEBA INVENTADO', 'Pedro Prueba Inventado'])] // another first name
    #[TestWith(['Juan PRUEBA INVENTADO', 'Juan Pruega Inventaro'])] // two words changed
    #[TestWith(['Juan PRUEBA INVENTADO', 'Juan Pruegan Inventado'])] // two letters of the same word
    #[TestWith(['Juan PRUEBA', 'Juan Pruega'])] // one letter, but the name is too short
    #[TestWith(['Rosa DE LA PRUEBA', 'Rosi de la Prueba'])] // too short even with its particles
    #[TestWith(['Eva PRUEBA INVENTADO', 'Eda Prueba Inventado'])] // a letter of a short word
    #[TestWith(['Juan RUZ PRUEBA', 'Juan Ruiz Prueba'])] // even if the other one is not short
    #[TestWith(['Juan PRUEBA INVENTADO SUPUESTO', 'Juan Prueba Inventaro Distinto'])] // one letter, and another surname
    #[TestWith(['Juan PRUEBA SUPUESTO', 'Juan Prueba Pruega'])] // one letter, but of a word that is already in both
    #[TestWith(['Juan PRUEBA PRUEBA', 'Juan Antonio Prueba'])] // two surnames that are the same are not only one
    #[TestWith(['Juan PRUEBA PRUEBA', 'Juan Prueba Inventado'])]
    #[TestWith(['Juan Antonio PRUEBA PRUEBA', 'Juan Antonio Pruega Pruebo'])] // one letter in each one
    #[TestWith(['Juan Antonio PRUEBA PRUEBA', 'Juan Antonio Pruega Inventado'])]
    #[TestWith(['PRUEBA', 'Juan Prueba'])]
    public function testAnotherPerson(string $listed, string $name): void
    {
        $this->assertSame([], $this->matchName($listed, $name, true));
        $this->assertSame([], $this->matchName($name, $listed, true));
    }

    #[TestWith(['COMERCIALIZADORA INVENTADA DEL NORTE, S.A. DE C.V.', 'Comercializadora Inventada del Norte'])]
    #[TestWith(['COMERCIALIZADORA INVENTADA DEL NORTE, S.A. DE C.V.', 'Comercializadora Inventada Norte S de RL de CV'])]
    #[TestWith(['COMERCIALIZADORA INVENTADA DEL NORTE, S.A. DE C.V.', 'Inventada del Norte'])]
    #[TestWith(['INVENTADA, S.A.', 'Inventada'])]
    #[TestWith(['SERVICIOS NORTE SUR CENTRO', 'Servicios del Norte Sur y Centro SA'])]
    #[TestWith(['COMPAÑÍA 3 INVENTADOS', 'Compania 3 Inventados'])]
    #[TestWith(['INVENTADA INVENTADAS DEL NORTE', 'Inventada Inventadas'])]
    #[TestWith(['COMERCIALIZADORA INVENTADA DEL NORTE, S.A. DE C.V.', 'Comercializadora Inventadas del Norte'])]
    #[TestWith(['GRUPO INVENTADO GRUPO', 'Grupo Inventado'])] // in a company a repeated word counts once
    public function testSameCompany(string $listed, string $name): void
    {
        $this->assertCount(1, $this->matchName($listed, $name, false));
        $this->assertCount(1, $this->matchName($name, $listed, false));
    }

    #[TestWith(['COMERCIALIZADORA INVENTADA DEL NORTE, S.A. DE C.V.', 'Comercializadora del Norte'])] // only common words
    #[TestWith(['COMERCIALIZADORA INVENTADA DEL NORTE, S.A. DE C.V.', 'Inventada'])]
    #[TestWith(['COMERCIALIZADORA INVENTADA DEL NORTE, S.A. DE C.V.', 'Comercializadora Imaginada del Norte'])]
    #[TestWith(['INVENTADA 3 ESTRELLAS', 'Inventada 5 Estrellas'])]
    #[TestWith(['INVENTADA SERVICES DEL NORTE', 'Inventada Service'])] // a plural, and only a part of the name
    #[TestWith(['INVENTADA GAS', 'Inventada Ga'])] // too short to be a plural
    #[TestWith(['S.A. DE C.V.', 'S.A. de C.V.'])]
    public function testAnotherCompany(string $listed, string $name): void
    {
        $this->assertSame([], $this->matchName($listed, $name, false));
        $this->assertSame([], $this->matchName($name, $listed, false));
    }

    public function testPeopleAreNotComparedWithCompanies(): void
    {
        $matcher = new Matcher([new Subject('Juan Prueba Inventado', false)]);

        $this->assertSame([], $matcher->match(new ListedParty('1', true, 'Juan PRUEBA INVENTADO')));
    }

    public function testMatchByAliasKeepsTheKeyOfEachSubject(): void
    {
        $matcher = new Matcher([
            'cliente 7' => new Subject('Juan Ficticio Supuesto', true),
            'cliente 8' => new Subject('Pedro Imaginario Fingido', true),
            9 => new Subject('Supuesto Ficticio Juan', true),
        ]);

        $party = new ListedParty('1', true, 'Juan PRUEBA INVENTADO', ['Juan FICTICIO SUPUESTO']);
        $match = new PartyMatch(MatchReason::SameWords, $party, 'Juan FICTICIO SUPUESTO', strength: 4);
        $this->assertEquals(['cliente 7' => $match, 9 => $match], $matcher->match($party));
    }

    #[TestWith(['Inventado Juan Prueba', MatchReason::SameWords, 4])]
    #[TestWith(['Juan Inventado', MatchReason::PartOfName, 2])]
    #[TestWith(['Juan Antonio Prueba Inventado', MatchReason::PartOfName, 3])]
    #[TestWith(['Juan Pruega Inventado', MatchReason::OneLetter, 2])]
    public function testWhyAPersonMatchesAndHowStrong(string $name, MatchReason $reason, int $strength): void
    {
        $party = new ListedParty('1', true, 'Juan PRUEBA INVENTADO');

        $this->assertEquals([new PartyMatch($reason, $party, $party->name, strength: $strength)], $this->matchName($party->name, $name, true));
    }

    #[TestWith(['Servicios Inventados del Norte', MatchReason::SameWords, 4])]
    #[TestWith(['Inventados del Norte', MatchReason::PartOfName, 2])]
    #[TestWith(['Servicio Inventado del Norte', MatchReason::SameWords, 4])]
    public function testWhyACompanyMatchesAndHowStrong(string $name, MatchReason $reason, int $strength): void
    {
        $party = new ListedParty('1', false, 'SERVICIOS INVENTADOS DEL NORTE, S.A.');

        $this->assertEquals([new PartyMatch($reason, $party, $party->name, strength: $strength)], $this->matchName($party->name, $name, false));
    }

    /** @param list<string> $births */
    #[TestWith([1965, ['31 Jul 1965'], 5])] // one more if it was born in the same year
    #[TestWith([1965, [], 4])]
    #[TestWith([1965, ['circa 1965'], 4])]
    #[TestWith([null, ['31 Jul 1965'], 4])]
    #[TestWith([1980, ['31 Jul 1965'], 0])]
    public function testTheAgeMakesItStrongerOrWeaker(?int $birthYear, array $births, int $strength): void
    {
        [$match] = (new Matcher([new Subject('Juan Prueba Inventado', true, $birthYear)]))
            ->match(new ListedParty('1', true, 'Juan PRUEBA INVENTADO', births: $births));

        $this->assertSame($strength, $match->strength);
    }

    public function testALongNameIsNotAsStrongAsTheSameId(): void
    {
        $name = 'Uno Dos Tres Cuatro Cinco Seis Siete Ocho Nueve Diez';

        [$match] = $this->matchName($name, $name, false);

        $this->assertSame(9, $match->strength);
    }

    public function testTheStrongestNameIsKept(): void
    {
        $matcher = new Matcher([new Subject('Juan Prueba Inventado', true)]);
        $party = new ListedParty('1', true, 'Juan PRUEBA', ['Juan PRUEBA INVENTADO', 'Inventado Juan PRUEBA', 'Juan INVENTADO']);

        $this->assertEquals([new PartyMatch(MatchReason::SameWords, $party, 'Juan PRUEBA INVENTADO', strength: 4)], $matcher->match($party));
    }

    #[TestWith([1965, false])]
    #[TestWith([1980, true])]
    #[TestWith([null, false])] // unknown: it cannot be ruled out
    public function testAnotherAge(?int $birthYear, bool $isAnotherAge): void
    {
        [$match] = (new Matcher([new Subject('Juan Prueba Inventado', true, $birthYear)]))
            ->match(new ListedParty('1', true, 'Juan PRUEBA INVENTADO', births: ['31 Jul 1965']));

        $this->assertSame($isAnotherAge, $match->isAnotherAge);
    }

    #[TestWith(['PUIJ650731XX0', '31 Jul 1965', false])]
    #[TestWith(['PUIJ650731XX0', '31 Jul 1980', true])]
    #[TestWith(['PUIJ050731XX0', '31 Jul 2005', false])] // it could be from either century
    #[TestWith(['PUIJ050731XX0', '31 Jul 1905', false])]
    #[TestWith(['PUIJ050731XX0', '31 Jul 1965', true])]
    #[TestWith(['XEXX010101000', '31 Jul 1965', false])]
    public function testAnotherAgeByTheRfc(string $rfc, string $birth, bool $isAnotherAge): void
    {
        [$match] = (new Matcher([new Subject('Juan Prueba Inventado', true, rfc: $rfc)]))
            ->match(new ListedParty('1', true, 'Juan PRUEBA INVENTADO', births: [$birth]));

        $this->assertSame($isAnotherAge, $match->isAnotherAge);
    }

    #[TestWith(['PUIJ650731AB1', null, MatchReason::Rfc])]
    #[TestWith([null, 'puij650731hslrnn09', MatchReason::Curp])]
    public function testSameIdIsAlwaysAMatch(?string $rfc, ?string $curp, MatchReason $reason): void
    {
        $matcher = new Matcher([new Subject('Otro Nombre Distinto', true, 1999, $rfc, $curp)]);
        $party = new ListedParty('1', true, 'Juan PRUEBA INVENTADO', births: ['1965'], rfcs: ['PUIJ-650731-AB1'], curps: ['PUIJ650731HSLRNN09']);

        $this->assertEquals([new PartyMatch($reason, $party, 'Juan PRUEBA INVENTADO')], $matcher->match($party));
    }

    #[TestWith(['XAXX010101000'])]
    #[TestWith(['XEXX010101000'])]
    #[TestWith([''])]
    public function testSharedOrEmptyRfcIsNotAMatch(string $rfc): void
    {
        $matcher = new Matcher([new Subject('Otro Nombre Distinto', true, rfc: $rfc)]);

        $this->assertSame([], $matcher->match(new ListedParty('1', true, 'Juan PRUEBA INVENTADO', rfcs: [$rfc])));
    }

    public function testTheSameRfcOfTwoSubjectsIsAMatchOfBoth(): void
    {
        $subject = new Subject('Otra Persona', isIndividual: true, rfc: 'INV800101AB2');

        $this->assertCount(2, (new Matcher([$subject, $subject]))->match(new Taxpayer('INV800101AB2', 'Prueba', 'FIRMES', null, [])));
    }

    public function testAnRfcWithASpaceThatIsNotUtf8IsTheSame(): void
    {
        $matcher = new Matcher([new Subject('Otra Persona', isIndividual: true, rfc: "INV800101AB2\xA0")]);

        $this->assertCount(1, $matcher->match(new Taxpayer('INV800101AB2', 'Prueba', 'FIRMES', null, [])));
    }

    public function testAnRfcWithTheTildeApartIsTheSame(): void
    {
        $matcher = new Matcher([new Subject('Otra Persona', isIndividual: true, rfc: "N\u{303}AN\u{303}A800101AB2")]);

        $this->assertSame(MatchReason::Rfc, $matcher->match(new Taxpayer('ÑAÑA800101AB2', 'Prueba', 'FIRMES', null, []))[0]->reason ?? null);
    }

    public function testSearchInAListOfTheSatReturnsEveryRowOfTheSameRfc(): void
    {
        $matcher = new Matcher([
            'proveedor 1' => new Subject('Otro Nombre Distinto', false, rfc: 'fic-010203-ab1'),
            'proveedor 2' => new Subject('Datos & Inventos', false), // it is listed, but without RFC it is not found
            'proveedor 3' => new Subject('Inventada del Norte', false, rfc: 'INV010203AB1'),
        ]);

        $found = $matcher->search((new SatReader())->read($this->filePath('article-69b.csv')));

        $this->assertSame(['proveedor 1'], array_keys($found));
        $this->assertSame(
            [[MatchReason::Rfc, 'Definitivo'], [MatchReason::Rfc, 'Sentencia Favorable']],
            array_map(
                static fn (PartyMatch $match): array => [$match->reason, $match->party instanceof Taxpayer ? $match->party->situation : null],
                $found['proveedor 1'],
            ),
        );
    }

    public function testSearchReturnsTheStrongestFirst(): void
    {
        $matcher = new Matcher([
            'cliente 7' => new Subject('Juan Prueba Inventado', true, 1965),
            'cliente 8' => new Subject('Pedro Ficticio Supuesto', true, rfc: 'FISP650731AB1'),
        ]);

        $found = $matcher->search([
            new ListedParty('1', true, 'Juan PRUEBA INVENTADO', births: ['1980']),
            new ListedParty('2', true, 'Juan PRUEBA'),
            new ListedParty('3', true, 'Juan PRUEBA INVENTADO', births: ['1965']),
            new ListedParty('4', true, 'Pedro FICTICIO', rfcs: ['FISP650731AB1']),
        ]);

        $ids = static fn (PartyMatch $match): string => $match->party instanceof ListedParty ? $match->party->id : '';
        $this->assertSame(
            ['cliente 8' => ['4'], 'cliente 7' => ['3', '2', '1']],
            array_map(static fn (array $matches): array => array_map($ids, $matches), $found),
        );
    }

    /** @return array<array-key, PartyMatch> */
    private function matchName(string $listed, string $name, bool $isIndividual): array
    {
        return (new Matcher([new Subject($name, $isIndividual)]))->match(new ListedParty('1', $isIndividual, $listed));
    }
}
