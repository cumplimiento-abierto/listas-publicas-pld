<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit\Console;

use CumplimientoAbierto\ListasPublicasPld\Console\ListasPld;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use PHPUnit\Framework\Attributes\RequiresOperatingSystemFamily;
use PHPUnit\Framework\Attributes\TestWith;

final class SearchCommandTest extends ConsoleTestCase
{
    public function testShowsWhatIsNeededToReviewEachMatch(): void
    {
        $this->copyLists(PublishedList::Article69B, PublishedList::OfacSdn);

        $this->assertSame(2, $this->search('Ficticia de Avalúos FIC010203AB1'));
        $this->assertStringContainsString(
            'SAT 69-B, al 30/11/2026 FICTICIA DE AVALÚOS, S.A. DE C.V., FIC010203AB1 Definitivo desde el 23/08/2018 Mismo RFC',
            $this->display,
        );
        $this->assertStringContainsString('2 coincidencias en 2 listas. Una coincidencia no es una acusación', $this->display);

        $this->assertSame(2, $this->search('Juan Prueba Inventado', ['--nacimiento' => '1965']));
        $this->assertStringContainsString('OFAC, SDN, al 18/12/2026 Juan PRUEBA INVENTADO, PUIJ-650731-AB1 Mismas palabras, fuerza 5 de 10', $this->display);
        $this->assertStringContainsString('En la lista nació: 31 Jul 1965, 1970 to 1974 Ficha: https://', $this->display);
    }

    #[TestWith(['PUIJ650731AB1 Juan Prueba Inventado'])]
    #[TestWith(['Juan Prueba Inventado puij-650731-ab1'])]
    #[TestWith(['PUIJ 650731 AB1'])]
    #[TestWith(['PUIJ650731 AB1'])]
    #[TestWith(['Juan PUIJ650731HSLRNN09 Prueba Inventado'])]
    #[TestWith(['Otro Nombre Distinto PUIJ650731HSLRNN09 PUIJ650731AB1'])]
    public function testRecognizesTheIdsAnywhere(string $text): void
    {
        $this->copyLists(PublishedList::OfacSdn);

        $this->assertSame(2, $this->search($text));
        $this->assertMatchesRegularExpression('/Mism[oa] (RFC|CURP)/', $this->display);
    }

    #[TestWith(['Juan Prueba RFC: NACI650731AB1'])]
    #[TestWith(['R.F.C. NACI650731AB1 Juan Prueba'])]
    #[TestWith(['Juan Prueba RFC:'])]
    #[TestWith(['Juan Prueba CURP:NACI650731HSLRNN09 rfc:NACI650731AB1'])]
    public function testTheLabelIsNotPartOfTheName(string $text): void
    {
        $this->copyLists(PublishedList::OfacSdn);

        $this->assertSame(2, $this->search($text));
        $this->assertStringContainsString('Un nombre está dentro del otro', $this->display);
    }

    public function testRecognizesTheRfcWithALetterInTwoParts(): void
    {
        $this->copyLists(PublishedList::Article69B);

        $this->assertSame(2, $this->search("N\u{0303}AN\u{0303}A800101AB2"));
    }

    public function testAPersonWhoseRfcLostItsFirstLetterIsStillFoundByName(): void
    {
        $this->copyLists(PublishedList::OfacSdn);

        $this->assertSame(2, $this->search('Juan Prueba Inventado UIJ650731AB1'));
        $this->assertStringContainsString('Mismas palabras', $this->display);
    }

    #[TestWith(['ÑAÑA800101AB2', 'NÚÑEZ ÑANDÚ INVENTADO'])]
    #[TestWith(['D&I020304CD3 Datos', 'DATOS & INVENTOS'])]
    public function testRecognizesTheRfcWithOtherLetters(string $text, string $name): void
    {
        $this->copyLists(PublishedList::Article69B);

        $this->assertSame(2, $this->search($text));
        $this->assertStringContainsString($name, $this->display);
    }

    public function testShowsTheAliasThatMatched(): void
    {
        $this->copyLists(PublishedList::UnitedNations);

        $this->assertSame(2, $this->search('Compañía Imaginaria'));
        $this->assertStringContainsString('EMPRESA IMAGINARIA También conocido como Compañía Imaginaria', $this->display);
        $this->assertStringContainsString('Registro KPe.902', $this->display);
    }

    public function testWhoWasBornInAnotherYearIsOnlyCounted(): void
    {
        $this->copyLists(PublishedList::OfacSdn);

        $this->assertSame(0, $this->search('Juan Prueba Inventado', ['--nacimiento' => '1990']));
        $this->assertStringContainsString('Sin coincidencias en 1 lista. 1 descartada: mismo nombre, pero otro año de nacimiento. Agrega --todas', $this->display);
        $this->assertStringNotContainsString('PRUEBA INVENTADO', $this->display);

        $this->assertSame(0, $this->search('Juan Prueba Inventado', ['--nacimiento' => '1990', '--todas' => true]));
        $this->assertStringContainsString('PRUEBA INVENTADO, PUIJ-650731-AB1 Nació en otro año: seguramente es otra persona', $this->display);
        $this->assertStringNotContainsString('Agrega --todas', $this->display);
    }

    #[TestWith(['Juan Prueba Inventado NACI650731AB1', '1990'])]
    #[TestWith(['Juan Prueba Inventado NACI900731AB1', '1965'])]
    #[TestWith(['Juan Prueba Inventado NACI650731AB1 NACI900731HSLRNN09', '1990'])]
    #[TestWith(['Juan Prueba Inventado NACI900731AB1 NACI650731HSLRNN09', '1990'])]
    public function testWhenTheYearsDoNotAgreeNobodyIsDiscarded(string $text, string $year): void
    {
        $this->copyLists(PublishedList::OfacSdn);

        $this->assertSame(2, $this->search($text, ['--nacimiento' => $year]));
        $this->assertStringContainsString('1 coincidencia en 1 lista.', $this->display);
        $this->assertStringContainsString('el año de nacimiento no concuerda con el RFC o la CURP', $this->display);
        $this->assertStringNotContainsString('descartada', $this->display);
    }

    public function testSaysWhereItDidNotLook(): void
    {
        $this->copyLists(...array_slice(PublishedList::cases(), 1));

        $this->assertSame(0, $this->search('Nadie Conocido Inventado'));
        $this->assertStringContainsString('Sin coincidencias en 3 listas.', $this->display);
        $this->assertStringContainsString('sin el RFC NO se buscó en las listas del SAT', $this->display);
        $this->assertStringContainsString('no has descargado SAT 69-B: ahí NO se buscó', $this->display);

        $this->assertSame(1, $this->search('Nadie Conocido Inventado', ['--lista' => ['69-no-localizados']]));
        $this->assertStringContainsString('No se buscó en ninguna lista.', $this->display);

        $this->search('FIC010203AB1');
        $this->assertStringContainsString('falta el nombre completo', $this->display);

        $this->search('Inventada');
        $this->assertStringContainsString('con una sola palabra sólo se buscó como empresa', $this->display);
    }

    public function testNothingToWarnAbout(): void
    {
        $this->execute('descargar', client: $this->clientFor());

        $this->assertSame(0, $this->search('Nadie Conocido Inventado NACI800101AB1'));
        $this->assertStringNotContainsString('Aviso', $this->display);
    }

    public function testEachMatchIsShownInItsList(): void
    {
        $this->copyLists(PublishedList::OfacSdn, PublishedList::OfacConsolidated);

        $this->assertSame(2, $this->search('Juan Prueba Inventado'));
        $this->assertStringContainsString('2 coincidencias en 2 listas.', $this->display);
        $this->assertSame(2, substr_count($this->display, 'Juan PRUEBA INVENTADO'));
        $this->assertSame([1, 1], [substr_count($this->display, 'OFAC, SDN, al'), substr_count($this->display, 'OFAC, consolidada, al')]);
    }

    public function testOldListsAreWarned(): void
    {
        $this->execute('descargar', ['listas' => ['onu']], $this->clientFor());
        $path = "{$this->folder}/estado.dat";
        $state = (string) file_get_contents($path);
        file_put_contents($path, str_replace(date('Y-m-d'), date('Y-m-d', time() - 20 * 86_400), $state));

        $this->search('Nadie Conocido Inventado', ['--lista' => ['onu']]);

        $this->assertMatchesRegularExpression('/hace (19|20) días que no actualizas/', $this->display);

        $this->execute('descargar', ['listas' => ['ofac-sdn']], $this->clientFor());
        $this->search('Nadie Conocido Inventado', ['--lista' => ['ofac-sdn']]);
        $this->assertStringNotContainsString('Aviso', $this->display, 'The old one was not used');

        $this->copyLists(PublishedList::OfacConsolidated);
        $this->search('Nadie Conocido Inventado', ['--lista' => ['ofac-consolidada']]);
        $this->assertStringContainsString('no se sabe cuándo se descargaron', $this->display);
    }

    public function testADamagedListIsNotAListWithoutMatches(): void
    {
        $this->copyLists(PublishedList::OfacConsolidated);
        file_put_contents("{$this->folder}/ofac-sdn.xml", substr(self::fileContents('ofac.xml'), 0, 900));

        $this->assertSame(1, $this->search('Nadie Conocido Inventado'));
        $this->assertStringContainsString('no se pudo leer OFAC, SDN: ahí NO se buscó', $this->display);

        $this->assertSame(2, $this->search('Juan Prueba Inventado'));
        $this->assertStringContainsString('1 coincidencia en 1 lista.', $this->display);
        $this->assertStringContainsString('no se pudo leer OFAC, SDN: ahí NO se buscó', $this->display);
    }

    public function testOnlyInSomeLists(): void
    {
        $this->copyLists(PublishedList::OfacSdn, PublishedList::UnitedNations);

        $this->assertSame(0, $this->search('Juan Prueba Inventado', ['--lista' => ['onu']]));
        $this->assertStringNotContainsString('no has descargado', $this->display);

        $this->assertSame(1, $this->search('Juan Prueba Inventado', ['--lista' => ['69-b', 'onu']]));
        $this->assertStringContainsString('Falta descargar SAT 69-B. Corre: ' . ListasPld::COMMAND . ' descargar 69-b', $this->display);
    }

    public function testAsksForWhatWasNotWritten(): void
    {
        $this->copyLists(PublishedList::OfacSdn);

        $code = $this->execute('buscar', answers: ['Juan Prueba Inventado', '', '1965']);

        $this->assertSame(2, $code);
        $this->assertStringContainsString('fuerza 5 de 10', $this->display);
    }

    public function testDoesNotAskACompanyWhenItWasBorn(): void
    {
        $this->copyLists(PublishedList::UnitedNations);

        // without accents: in Windows, Symfony 7.4.0 changes them when the answers do not come from the keyboard
        $this->assertSame(2, $this->execute('buscar', ['--empresa' => true], answers: ['Imaginaria', '']));
        $this->assertStringNotContainsString('Año en que nació', $this->display);
    }

    /** @param array<string, mixed> $options */
    #[TestWith(['', [], 'Escribe el nombre'])]
    #[TestWith(['PUIJ65073 Juan Prueba', [], '"PUIJ65073" no es un RFC ni una CURP'])]
    #[TestWith(['PUIJ650731 Ana Conocida Inventada', [], '"PUIJ650731" no es un RFC ni una CURP'])]
    #[TestWith(['Juan Prueba Inventado NACI 650731 ABA', [], '"NACI 650731" no es un RFC ni una CURP'])]
    #[TestWith(['FIC 010203 ABA', [], '"FIC 010203" no es un RFC ni una CURP'])]
    #[TestWith(['PUIJ650731AB1 FIC010203AB1', [], 'Busca a uno por uno'])]
    #[TestWith(['Juan Prueba', ['--nacimiento' => '65'], '"65" no puede ser'])]
    #[TestWith(['Juan Prueba', ['--nacimiento' => '1900'], '"1900" no puede ser'])]
    #[TestWith(['Juan Prueba', ['--nacimiento' => '2099'], '"2099" no puede ser'])]
    #[TestWith(['PUIJ650731AB1', ['--empresa' => true], 'quita --empresa'])]
    #[TestWith(['Inventada', ['--empresa' => true, '--nacimiento' => '1965'], 'quita --empresa'])]
    public function testExplainsWhatIsWrong(string $text, array $options, string $message): void
    {
        $this->copyLists(PublishedList::OfacSdn);

        $this->assertSame(1, $this->search($text, $options));
        $this->assertStringContainsString($message, $this->display);
    }

    public function testTheRfcOfACompanyAgreesWithTheOption(): void
    {
        $this->copyLists(PublishedList::Article69B);

        $this->assertSame(2, $this->search('Ficticia de Avalúos FIC010203AB1', ['--empresa' => true]));
    }

    #[TestWith(['PUIJ651331AB1', 1, 'el RFC o la CURP está mal escrito'])]
    #[TestWith(['Nadie Conocido PUIJ651331HSLRNN09', 1, 'el RFC o la CURP está mal escrito'])]
    #[TestWith(['Nadie Conocido Inventado XAXX010101000', 0, 'el RFC XAXX010101000 es genérico'])]
    public function testWarnsAboutTheRfc(string $text, int $code, string $message): void
    {
        $this->copyLists(PublishedList::OfacSdn);

        $this->assertSame($code, $this->search($text));

        $this->assertStringContainsString($message, $this->display);
    }

    #[RequiresOperatingSystemFamily('Windows')]
    public function testTheCommandCanBeCopiedInWindows(): void
    {
        $this->execute('buscar', ['datos' => ['Juan', 'Prueba'], '--carpeta' => "{$this->folder}\\"]);

        $this->assertStringContainsString("--carpeta=\"{$this->folder}/\"", $this->display);
    }

    public function testWithoutLists(): void
    {
        $this->assertSame(1, $this->search('Juan Prueba Inventado'));
        $this->assertStringContainsString('Corre primero: ' . ListasPld::COMMAND . ' descargar', $this->display);
    }

    public function testWhatComesFromAListDoesNotReachTheTerminalAsIs(): void
    {
        $list = PublishedList::NotLocated;
        file_put_contents("{$this->folder}/{$list->fileName()}", "RFC,RAZON SOCIAL,SUPUESTO\r\nINV010203GH5,\"INVENTADA \x1B[2J<error>SA</error>\",NO LOCALIZADOS\r\n");

        $this->assertSame(2, $this->search('INV010203GH5'));
        $this->assertStringNotContainsString("\x1B", $this->display);
        $this->assertStringContainsString('INVENTADA [2J<error>SA</error>', $this->display);
    }

    /** @param array<string, mixed> $options */
    private function search(string $text, array $options = []): int
    {
        return $this->execute('buscar', ['datos' => array_values(array_filter(explode(' ', $text))), ...$options]);
    }
}
