<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit\Console;

use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use PHPUnit\Framework\Attributes\TestWith;

final class CompareCommandTest extends ConsoleTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->copyLists(PublishedList::Article69B, PublishedList::OfacSdn, PublishedList::UnitedNations);
    }

    public function testWritesTheMatchesWithTheColumnsOfTheClient(): void
    {
        $code = $this->compare("Clave,Nombre,RFC\n1,Nadie Conocido Inventado,\n2,Juan Prueba Inventado,PUIJ650731AB1\n3,Ficticia,FIC010203AB1\n");

        $this->assertSame(2, $code);
        $this->assertStringContainsString('Columnas usadas: Nombre, RFC. Buscando en 3 listas... 3 renglones comparados. 3 coincidencias en 3 listas. Son de 2 renglones', $this->display);
        $this->assertStringContainsString("Guardadas en {$this->folder}/clientes-coincidencias.csv Una coincidencia no es una acusación", $this->display);
        $this->assertStringContainsString('no has descargado 14 de las 17 listas: ahí NO se buscó', $this->display);
        $rows = $this->savedRows();
        $this->assertCount(4, $rows);
        $this->assertSame(['Clave', 'Nombre', 'RFC', 'Renglón', 'Lista', 'Fecha de la lista'], array_slice($rows[0], 0, 6));
        $this->assertSame(
            ['2', 'Juan Prueba Inventado', 'PUIJ650731AB1', '3', 'OFAC, SDN', '18/12/2026', 'Mismo RFC', '10', 'Juan PRUEBA INVENTADO', '-', 'PUIJ-650731-AB1'],
            array_slice($rows[1], 0, 11),
        );
        $this->assertSame(['Definitivo', '23/08/2018', '-', '-'], array_slice($rows[2], 12));
        $this->assertSame(['Sentencia Favorable', '05/01/2020', '-', '-'], array_slice($rows[3], 12));
    }

    public function testTheStrongestIsFirst(): void
    {
        $this->compare("nombre,rfc\nPrueba Supuesto,\nJuan Prueba Inventado,PUIJ650731AB1\n");

        $this->assertSame(['3', '2'], array_column(array_slice($this->savedRows(), 1), 2));
    }

    #[TestWith(["\xEF\xBB\xBFnombre;rfc\nN\u{FA}\u{F1}ez;ÑAÑA800101AB2\n", ';'])]
    #[TestWith(["nombre\trfc\r\nNúñez\tÑAÑA800101AB2\r\n", "\t"])]
    #[TestWith(["RFC\nÑAÑA800101AB2", ','])]
    #[TestWith(["\u{FEFF}RFC\nÑAÑA800101AB2", ','])]
    #[TestWith(["nombre;rfc;notas, una, dos, tres, cuatro\nNúñez;ÑAÑA800101AB2;\n", ';'])]
    #[TestWith(["nombre;rfc;notas\nNúñez;ÑAÑA800101AB2\n", ';'])]
    public function testReadsWhatExcelSaves(string $csv, string $separator): void
    {
        $this->assertSame(2, $this->compare($csv));
        $this->assertStringContainsString('NÚÑEZ ÑANDÚ INVENTADO', (string) file_get_contents("{$this->folder}/clientes-coincidencias.csv"));
        $this->assertStringContainsString("Renglón{$separator}Lista", (string) file_get_contents("{$this->folder}/clientes-coincidencias.csv"));
    }

    #[TestWith(['Windows-1252'])]
    #[TestWith(['UTF-16'])]
    public function testReadsOtherEncodings(string $encoding): void
    {
        $csv = mb_convert_encoding("Razón social;RFC;Año de nacimiento\nNúñez;ÑAÑA800101AB2;\n", $encoding, 'UTF-8');

        $this->assertSame(2, $this->compare(('UTF-16' === $encoding ? "\xFE\xFF" : '') . $csv));
        $this->assertSame('Núñez', $this->savedRows(';')[1][0]);
        $this->assertStringContainsString('Columnas usadas: Razón social, RFC, Año de nacimiento.', $this->display);
    }

    #[TestWith(["Otro Conocido\xC3"])]
    #[TestWith(["Otro Conocido\xF1 Pe\xC3\xB1a"])]
    public function testAWrongLetterDoesNotHideTheOthers(string $damaged): void
    {
        $this->assertSame(2, $this->compare("nombre,rfc\n$damaged,NACI800101AB1\nCompañía Imaginaria,\nNúñez,ÑAÑA800101AB2\n"));

        $this->assertSame(['4', '3'], array_column(array_slice($this->savedRows(), 1), 2));
        $this->assertStringContainsString('con letras dañadas, así puede que no se encuentre: renglón 2.', $this->display);
    }

    #[TestWith(["nombre\nCompa\xA4\xA1a Imaginaria\n"])]
    #[TestWith(["nombre\nCompaÃ±Ã­a Imaginaria\n"])]
    #[TestWith(["nombre\nMart\xA1n Supuesto\n"])]
    #[TestWith(["nombre\nMart\u{A1}n Supuesto\n"])]
    #[TestWith(["nombre\nHern\xA0ndez Supuesto\n"])]
    #[TestWith(["nombre\nJOS\x90 SUPUESTO\n"])]
    #[TestWith(["nombre\nBELTR\xB5N SUPUESTO\n"])]
    #[TestWith(["nombre\nRAM\xE0N SUPUESTO\n"])]
    #[TestWith(["nombre\nRA\xE9L SUPUESTO\n"])]
    #[TestWith(["nombre\nGARC\xD6A SUPUESTO\n"])]
    #[TestWith(["nombre\nCompa\u{FFFD}\u{FFFD}a Imaginaria\n"])]
    public function testWarnsAboutWhatAnotherSystemDamaged(string $csv): void
    {
        $this->compare($csv);

        $this->assertStringContainsString('con letras dañadas, así puede que no se encuentre: renglón 2.', $this->display);
    }

    #[TestWith(["nombre\nJuan\u{A0}de\u{A0}la Prueba\u{A0}Inventado\n"])]
    #[TestWith(["nombre\nInés André KÖHLER, ¡ÉXITO! ÀGUEDA\n"])]
    public function testWhatIsWellWrittenIsNotDamaged(string $csv): void
    {
        $this->compare($csv);

        $this->assertStringNotContainsString('dañadas', $this->display);
    }

    public function testALongCellKeepsEverythingAroundTheWrongLetter(): void
    {
        $note = str_repeat('ñu', 500);

        $this->compare("rfc,nota\nPUIJ650731AB1,$note\xF1$note\n");

        $this->assertSame("{$note}ñ$note", $this->savedRows()[1][1]);
    }

    public function testCapitalLettersBeforeAQuotationMarkOfWindows(): void
    {
        $this->assertSame(2, $this->compare("nombre;rfc\n\x93N\xDA\xD1EZ \xD1AND\xDA\x94;\xD1A\xD1A800101AB2\n"));
        $this->assertSame('“NÚÑEZ ÑANDÚ”', $this->savedRows(';')[1][0]);
        $this->assertStringNotContainsString('dañadas', $this->display);
    }

    #[TestWith(["rfc,nombre\nNACI800101AB1,\"Otro Conocido\nFIC010203AB1,Ficticia\n"])]
    #[TestWith(["rfc,nombre\nNACI800101AB1,\"Otro Conocido\n,Juan Prueba Inventado\n"])]
    #[TestWith(["rfc,nombre,nota\nNACI800101AB1,\"Otro Conocido\nFIC010203AB1,Ficticia\nNACI800101AB1,Otro,5\"\n"])]
    #[TestWith(["rfc,nombre,nota\nNACI800101AB1,\"Otro Conocido,\n,\"Imaginaria, S.A.\",\n"])]
    public function testAQuoteThatIsNotClosedDoesNotHideTheNextRows(string $csv): void
    {
        $this->assertSame(1, $this->compare($csv));

        $this->assertStringContainsString('si falta cerrar una comilla, lo que sigue NO se comparó: renglón 2.', $this->display);
    }

    #[TestWith(["rfc,nombre\nFIC010203AB1,\"Ficticia\nNACI800101AB1,Otro\n"])]
    #[TestWith(["rfc,nombre,domicilio\nFIC010203AB1,Ficticia,\"Calle Inventada 1\nCol. Centro, CDMX, México\"\n"])]
    #[TestWith(["nombre\n\"Compañía\nImaginaria\"\n"])]
    public function testTheRowWithManyLinesIsStillCompared(string $csv): void
    {
        $this->assertSame(2, $this->compare($csv));
        $this->assertStringContainsString('lo que sigue NO se comparó: renglón 2.', $this->display);
    }

    #[TestWith(["nombre,nota,\"tel\nJuan Prueba Inventado,,551\nNadie Conocido Inventado,,\"552\"\nOtro Desconocido Ficticio,,553\n"])]
    #[TestWith(["nombre,\"rfc\nJuan Prueba Inventado,PUIJ650731AB1\nOtro Conocido,\n"])]
    #[TestWith(["\"nombre\nJuan Prueba Inventado\nOtro Conocido\n"])]
    public function testAQuoteThatIsNotClosedInTheHeader(string $csv): void
    {
        $this->assertSame(1, $this->compare($csv));
        $this->assertStringContainsString('ocupa varias líneas: cierra la comilla que falta', $this->display);
        $this->assertStringNotContainsString('Inventado', $this->display);
    }

    public function testTheHeaderCanHaveCellsOfManyLines(): void
    {
        $this->assertSame(2, $this->compare("\"Nombre\ncompleto\",\"Fecha de\nnacimiento\",Teléfono\nJuan Prueba Inventado,31/07/1965,\n"));
    }

    public function testAQuoteInOneLineIsOnlyAQuote(): void
    {
        $this->assertSame(0, $this->compare("nombre,nota\nNadie Conocido Inventado,Pantalla de 5\"\n"));
        $this->assertStringNotContainsString('comilla', $this->display);
    }

    public function testTheMarkOfExcelIsNotPartOfTheHeader(): void
    {
        $this->compare("\u{FEFF}rfc,nombre\nPUIJ650731AB1,\n");

        $this->assertSame('rfc', $this->savedRows()[0][0]);
    }

    public function testACellCanHaveManyLines(): void
    {
        $this->assertSame(2, $this->compare("rfc,nombre,tel,domicilio\nFIC010203AB1,Ficticia,,\"Calle Inventada 1\nCol. Centro, CDMX\"\n"));
        $this->assertStringNotContainsString('comilla', $this->display);
    }

    public function testARowCanHaveFewerColumns(): void
    {
        $this->compare("rfc,nota,otra\nPUIJ650731AB1\n");

        $this->assertSame(['PUIJ650731AB1', '', '', '2', 'OFAC, SDN'], array_slice($this->savedRows()[1], 0, 5));
    }

    public function testAFillerDateDoesNotDiscard(): void
    {
        $this->assertSame(2, $this->compare("nombre,rfc,nacimiento\nJuan Prueba Inventado,,01/01/1900\nJuan Prueba Inventado,NACI650731AB1,1990\n"));

        $this->assertCount(3, $this->savedRows());
        $this->assertStringContainsString('fecha de nacimiento que no se usó, escríbela con un año posible y de cuatro números: renglón 2.', $this->display);
        $this->assertStringContainsString('la fecha de nacimiento no concuerda con el RFC o la CURP, se buscó con las dos: renglón 3.', $this->display);
    }

    public function testTheSameRecordIsShownOnce(): void
    {
        $this->compare("nombre,rfc,tipo\nComercializadora Inventada del Norte,CIN010203AB1,Física\nFicticia,FIC010203AB1,\n");

        $this->assertSame(['Mismo RFC', 'Mismo RFC', 'Mismo RFC'], array_column(array_slice($this->savedRows(), 1), 6));
        $this->assertSame(['2', '3', '3'], array_column(array_slice($this->savedRows(), 1), 3), 'In the lists of SAT each row is a different procedure');
    }

    public function testSaysWhyTheNameMatched(): void
    {
        $this->compare("nombre\nJuan Prueba\nJuan Pruevo Inventado\nJuan Prueba Inventado\n");

        $this->assertSame(['Mismas palabras', 'Un nombre está dentro del otro', 'Una letra distinta'], array_column(array_slice($this->savedRows(), 1), 4));
    }

    #[TestWith(["Nombre,Apellido paterno,Apellido materno\nJuan,Prueba,Inventado\n"])]
    #[TestWith(["Nombre,Ape. paterno,Ape. materno\nJuan,Prueba,Inventado\n"])]
    #[TestWith(["Nombre(s),Primer apellido,Segundo apellido\nJuan,Prueba,Inventado\n"])]
    #[TestWith(["Apellido,Nombres,Razón social\nPrueba Inventado,Juan,\n"])]
    #[TestWith(["Nombre,Razón social,RFC\n,Juan Prueba Inventado,\n"])]
    #[TestWith(["Nombre o razón social,Apellido paterno,Apellido materno\nJuan,Prueba,Inventado\n"])]
    #[TestWith(["Nombre,Razón social,Apellidos\n,Juan,Prueba Inventado\n"])]
    #[TestWith(["Nombre completo,Apellido paterno,Apellido materno\nJuan Prueba Inventado,PRUEBA,Inventado\n"])]
    #[TestWith(["Razón social,Apellidos,Tipo\nJuan,Prueba Inventado,Física\n"])]
    public function testTheNameCanBeInManyColumns(string $csv): void
    {
        $this->assertSame(2, $this->compare($csv));
        $this->assertSame(['Mismas palabras', '4'], array_slice($this->savedRows()[1], 6, 2));
        $this->assertStringNotContainsString('no se usó', $this->display);
    }

    public function testBothNamesAreLookedFor(): void
    {
        $this->assertSame(2, $this->compare("Nombre,Razón social\nSucursal Centro,Compañía Imaginaria\nCompañía Imaginaria,Matriz Inventada\n"));
        $this->assertSame(['2', '3'], array_column(array_slice($this->savedRows(), 1), 2));
    }

    public function testSaysWhichColumnsWereNotUsed(): void
    {
        $this->compare("Nombre,Nombre comercial,Teléfono,RFC,RFC,Ap. materno del titular\nNadie Conocido Inventado,,,,,\n");

        $this->assertStringContainsString('Aviso: no se usó: Nombre comercial, RFC, Ap. materno del titular. De cada dato se lee una sola', $this->display);
    }

    public function testSaysWhichRowsWereNotCompared(): void
    {
        $this->compare(<<<CSV
            nombre,rfc,curp,nacimiento
            ,,,
            Juan,,,

            Inventado Con Mal Rfc,PUIJ651331AB1,,31/07/65
            ,NACI800101AB1,NACI80,
            Uno,De,Más,Columnas,Aquí
            ,XAXX010101000,,
            Otro Inventado Conocido,NACI800101AB1,,1980
            CSV);

        $this->assertStringContainsString('4 renglones comparados.', $this->display);
        $this->assertStringContainsString('NO se comparó lo que no trae nombre completo, RFC ni CURP: renglón 8.', $this->display);
        $this->assertStringContainsString('NO se comparó lo que trae más columnas que el encabezado: renglón 7.', $this->display);
        $this->assertStringContainsString('sin RFC NO se busca en las listas del SAT: renglón 3.', $this->display);
        $this->assertStringContainsString('con una sola palabra en el nombre sólo se busca como empresa: renglón 3.', $this->display);
        $this->assertStringContainsString('RFC mal escrito, no sirve para buscar: renglón 5.', $this->display);
        $this->assertStringContainsString('fecha de nacimiento que no se usó, escríbela con un año posible y de cuatro números: renglón 5.', $this->display);
        $this->assertStringContainsString('CURP mal escrita, no sirve para buscar: renglón 6.', $this->display);
        $this->assertStringContainsString('sin nombre completo, en OFAC y en la ONU sólo se busca por RFC o CURP: renglón 6.', $this->display);
    }

    public function testWithoutMatchesThereIsNoFile(): void
    {
        $this->assertSame(0, $this->compare("nombre\nNadie Conocido Inventado\n"));
        $this->assertFileDoesNotExist("{$this->folder}/clientes-coincidencias.csv");
    }

    #[TestWith(["nombre,rfc\nNadie Conocido Inventado,\nFICTICIA, S.A. DE C.V.,FIC010203AB1\n"])]
    #[TestWith(["nombre,rfc\nNadie Conocido Inventado,\nInventado Conocido,PUIJ651331AB1\n"])]
    #[TestWith(["nombre,rfc\nNadie Conocido Inventado,\nInventado Conocid\u{FFFD},\n"])]
    public function testWithoutMatchesButIncompleteIsNotSuccess(string $csv): void
    {
        $this->assertSame(1, $this->compare($csv));
        $this->assertStringContainsString('Sin coincidencias', $this->display);
    }

    #[TestWith([''])]
    #[TestWith(['N/A'])]
    #[TestWith(['SIN RFC'])]
    #[TestWith(['0'])]
    public function testAFillerIsNotAnRfc(string $rfc): void
    {
        $this->assertSame(0, $this->compare("nombre,rfc\nNadie Conocido Inventado,$rfc\n"));
        $this->assertStringContainsString('sin RFC NO se busca en las listas del SAT: renglón 2.', $this->display);
        $this->assertStringNotContainsString('mal escrito', $this->display);
    }

    public function testNothingToCompareIsNotSuccess(): void
    {
        $this->assertSame(1, $this->compare("nombre,rfc\n"));
        $this->assertSame(1, $this->compare("nombre\nNadie Conocido Inventado\n", ['--lista' => ['69-b']]));

        file_put_contents("{$this->folder}/onu.xml", 'damaged');
        $this->assertSame(1, $this->compare("nombre\nNadie Conocido Inventado\n"));
        $this->assertStringContainsString('no se pudo leer ONU, consolidada', $this->display);
    }

    public function testTheKindDecidesWithWhomItIsCompared(): void
    {
        $this->assertSame(0, $this->compare("nombre,tipo\nJuan Prueba Inventado,Moral\nCompañía Imaginaria,Física\n"));
        $this->assertSame(2, $this->compare("nombre,tipo\nJuan Prueba Inventado,Persona física\nCompañía Imaginaria,M\n"));
        $this->assertCount(3, $this->savedRows());
    }

    public function testWhoWasBornInAnotherYearIsOnlyIncludedWhenAskedTo(): void
    {
        $csv = "nombre,nacimiento\nJuan Prueba Inventado,1990-01-01\n";

        $this->assertSame(0, $this->compare($csv));
        $this->assertStringContainsString('1 descartada: mismo nombre, pero otro año de nacimiento. Agrega --todas', $this->display);

        $this->assertSame(0, $this->compare($csv, ['--todas' => true]));
        $this->assertSame('Mismas palabras, pero nació en otro año', $this->savedRows()[1][5]);
    }

    public function testDoesNotReplaceTheNotesOfWhoReviewed(): void
    {
        $destination = "{$this->folder}/clientes-coincidencias.csv";
        file_put_contents($destination, 'notes');
        $csv = "rfc\nPUIJ650731AB1\n";

        $this->assertSame(1, $this->compare($csv));
        $this->assertStringEqualsFile($destination, 'notes');
        $this->assertStringContainsString('Usa --reemplazar, o --salida', $this->display);

        $this->assertSame(1, $this->compare($csv, answers: ['no']));
        $this->assertStringEqualsFile($destination, 'notes');

        $this->assertSame(2, $this->compare($csv, ['--reemplazar' => true]));
        $this->assertCount(2, $this->savedRows());
    }

    public function testSaysThatTheFileIsFromAnotherTime(): void
    {
        $this->compare("rfc\nPUIJ650731AB1\n");
        $this->assertStringNotContainsString('anterior', $this->display);

        $this->assertSame(0, $this->compare("nombre\nNadie Conocido Inventado\n", ['--reemplazar' => true]));
        $this->assertStringContainsString('clientes-coincidencias.csv" es de una comparación anterior: no se cambió.', $this->display);
    }

    public function testAllTheRowsCanBeShown(): void
    {
        $csv = "nombre\n" . str_repeat("Nadie Conocido Inventado\n", 11);

        $this->compare($csv);
        $this->assertStringContainsString('9, 10, 11 y 1 más. Agrega -v para ver todos los renglones.', $this->display);

        $this->compare($csv, ['-v' => true]);
        $this->assertStringContainsString('10, 11 y 12.', $this->display);
        $this->assertStringNotContainsString('Agrega -v', $this->display);

        $this->compare("nombre\n" . str_repeat("Nadie Conocido Inventado\n", 10));
        $this->assertStringNotContainsString('Agrega -v', $this->display);
    }

    public function testDoesNotReplaceTheClients(): void
    {
        $path = "{$this->folder}/clientes.csv";

        $this->assertSame(1, $this->compare("rfc\nPUIJ650731AB1\n", ['--salida' => "{$this->folder}/./clientes.csv", '--reemplazar' => true]));
        $this->assertStringEqualsFile($path, "rfc\nPUIJ650731AB1\n");
    }

    #[TestWith(['ofac-sdn.xml'])]
    #[TestWith(['69-Firmes.csv'])]
    #[TestWith(['estado.dat'])]
    #[TestWith(['ofac-sdn.xml...'])]
    #[TestWith(['69-firmes.csv..'])]
    public function testDoesNotReplaceAList(string $name): void
    {
        $this->assertSame(1, $this->compare("rfc\nPUIJ650731AB1\n", ['--salida' => "{$this->folder}/$name", '--reemplazar' => true]));
        $this->assertStringContainsString('es de las listas: guarda las coincidencias con otro nombre', $this->display);
        $this->assertFileEquals(self::filePath('ofac.xml'), "{$this->folder}/ofac-sdn.xml");
    }

    public function testAnotherDestination(): void
    {
        $this->assertSame(2, $this->compare("rfc\nPUIJ650731AB1\n", ['--salida' => "{$this->folder}/revisar.csv"]));
        $this->assertFileExists("{$this->folder}/revisar.csv");

        $this->assertSame(1, $this->compare("rfc\nPUIJ650731AB1\n", ['--salida' => "{$this->folder}/otra/revisar.csv"]));
        $this->assertStringContainsString('No existe la carpeta', $this->display);
    }

    public function testADestinationThatCannotBeWritten(): void
    {
        mkdir("{$this->folder}/revisar.csv");

        $code = $this->compare("rfc\nPUIJ650731AB1\n", ['--salida' => "{$this->folder}/revisar.csv", '--reemplazar' => true]);

        rmdir("{$this->folder}/revisar.csv");
        $this->assertSame(1, $code);
        $this->assertStringContainsString('Error: Hay 1 coincidencia sin guardar. No se pudo escribir', $this->display);
        $this->assertStringContainsString('¿lo tienes abierto en Excel?', $this->display);
    }

    public function testNothingRunsAsAFormula(): void
    {
        $csv = "rfc,=cmd,telefono,saldo,nota\nFIC010203AB1,\"=HYPERLINK(\"\"https://x.example\"\")\",+52 (55) 1234-5678,-10.50,-cmd|x\nD&I020304CD3,@SUM(A1),-,,texto\n";

        $this->compare($csv);

        $rows = $this->savedRows();
        $this->assertSame("'=cmd", $rows[0][1]);
        $this->assertSame(["'=HYPERLINK(\"https://x.example\")", '+52 (55) 1234-5678', '-10.50', "'-cmd|x"], array_slice($rows[1], 1, 4));
        $this->assertSame(["'@SUM(A1)", '-', '', 'texto'], array_slice($rows[3], 1, 4));
    }

    #[TestWith(['hola;=cmd|x', "hola;'=cmd|x"])]
    #[TestWith(['hola, "@SUM(A1)"', "hola,' \"@SUM(A1)\""])]
    #[TestWith(["\u{200B}=cmd|x", "'\u{200B}=cmd|x"])]
    #[TestWith(["\u{A0}-cmd|x", "'\u{A0}-cmd|x"])]
    #[TestWith(["hola\n-2+3+cmd|' /C calc'!A0\nfin", "hola\n'-2+3+cmd|' /C calc'!A0\nfin"])]
    #[TestWith(['hola;+SUM(A1)', "hola;'+SUM(A1)"])]
    #[TestWith(["\u{FF0D}2+cmd|x", "'\u{FF0D}2+cmd|x"])]
    #[TestWith(['+52 (55) 1234-5678', '+52 (55) 1234-5678'])]
    #[TestWith(['a=b; c@d.example', 'a=b; c@d.example'])]
    #[TestWith(['Calle 1, -2 y +3', 'Calle 1, -2 y +3'])]
    public function testNorAfterAnotherSeparator(string $note, string $expected): void
    {
        $this->compare("rfc,nota\nPUIJ650731AB1,\"" . str_replace('"', '""', $note) . "\"\n");

        $this->assertSame($expected, $this->savedRows()[1][1]);
    }

    public function testACellWithThousandsOfLinesIsFast(): void
    {
        $note = 'x' . str_repeat("\n", 100_000) . 'x';
        $start = microtime(true);

        $this->compare("rfc,nota\nPUIJ650731AB1,\"$note\"\n");

        $this->assertSame($note, $this->savedRows()[1][1]);
        $this->assertLessThan(3, microtime(true) - $start);
    }

    #[TestWith(["cliente,telefono\nJuan,55\n", 'debe tener los nombres de las columnas, y una debe llamarse nombre, razón social, rfc o curp'])]
    #[TestWith(['', 'debe tener los nombres de las columnas'])]
    #[TestWith(["Juan Prueba Inventado,PUIJ650731AB1\n", 'debe tener los nombres de las columnas'])]
    #[TestWith(["Juan Prueba Inventado,fisica\n", 'debe tener los nombres de las columnas'])]
    #[TestWith(["PK\x03\x04\x14\x00", 'es un libro de Excel, no un CSV'])]
    public function testAFileWithoutTheColumns(string $csv, string $message): void
    {
        $this->assertSame(1, $this->compare($csv));
        $this->assertStringContainsString($message, $this->display);
        $this->assertStringNotContainsString('Inventado', $this->display);
        $this->assertStringNotContainsString('PUIJ650731AB1', $this->display);
    }

    public function testAFileThatDoesNotExist(): void
    {
        $this->assertSame(1, $this->execute('comparar', ['archivo' => "{$this->folder}/otro.csv"]));
        $this->assertStringContainsString('No se pudo abrir', $this->display);
    }

    /**
     * @param array<string, mixed> $options
     * @param list<string> $answers
     */
    private function compare(string $csv, array $options = [], array $answers = []): int
    {
        file_put_contents("{$this->folder}/clientes.csv", $csv);

        return $this->execute('comparar', ['archivo' => "{$this->folder}/clientes.csv", ...$options], answers: $answers);
    }

    /** @return list<list<string|null>> */
    private function savedRows(string $separator = ','): array
    {
        $file = fopen("{$this->folder}/clientes-coincidencias.csv", 'rb');
        $this->assertIsResource($file);
        $this->assertSame("\u{FEFF}", fread($file, 3), 'Excel would not read the accents');
        $rows = [];
        while (is_array($row = fgetcsv($file, null, $separator, '"', ''))) {
            $rows[] = $row;
        }
        fclose($file);

        return $rows;
    }
}
