<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\Article69BPublication;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use CumplimientoAbierto\ListasPublicasPld\SatReader;
use CumplimientoAbierto\ListasPublicasPld\Taxpayer;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class SatReaderTest extends TestCase
{
    private ?string $temporary = null;

    protected function tearDown(): void
    {
        if (null !== $this->temporary) {
            unlink($this->temporary);
        }
    }

    /** @return list<Taxpayer> */
    private function read(string $file): array
    {
        return iterator_to_array((new SatReader())->read(self::filePath($file)), false);
    }

    private function fileWith(string $contents): string
    {
        $this->temporary = (string) tempnam(sys_get_temp_dir(), 'sat');
        file_put_contents($this->temporary, $contents);

        return $this->temporary;
    }

    public function testReadArticle69B(): void
    {
        $taxpayers = $this->read('article-69b.csv');

        $this->assertSame(
            ['FIC010203AB1', 'ÑAÑA800101AB2', 'D&I020304CD3', 'FIC010203AB1', 'REC050607EF4'],
            array_column($taxpayers, 'rfc'),
            'Keeps repeated RFC, Ñ and &, and skips the ones hidden by court order',
        );
        $this->assertSame('FICTICIA DE AVALÚOS, S.A. DE C.V.', $taxpayers[0]->name);
        $this->assertSame('NÚÑEZ ÑANDÚ INVENTADO', $taxpayers[1]->name);
        $this->assertSame('DATOS & INVENTOS, S.A. DE C.V.', $taxpayers[2]->name, 'A line break inside a cell is a space');
        $this->assertSame([false, true], [$taxpayers[0]->isIndividual(), $taxpayers[1]->isIndividual()]);
        $this->assertSame('01/02/2018', $taxpayers[0]->row['Publicación página SAT presuntos']);
    }

    public function testDateIsTheOneOfTheSituation(): void
    {
        $dates = array_map(
            static fn (Taxpayer $taxpayer): string => $taxpayer->situation . ' ' . ($taxpayer->since?->format('Y-m-d') ?? 'none'),
            $this->read('article-69b.csv'),
        );

        $this->assertSame([
            'Definitivo 2018-08-23',
            'Presunto 2025-12-14',
            'Sentencia Favorable 2024-02-23', // most recent of two
            'Sentencia Favorable 2020-01-05', // not published in DOF yet: SAT page
            'Desvirtuado none', // 31/02/2020 does not exist
        ], $dates);
    }

    public function testPublicationsHaveEveryDateOfTheProcedure(): void
    {
        $taxpayers = $this->read('article-69b.csv');
        $publications = array_map(static fn (Taxpayer $taxpayer): array => array_map(
            static fn (Article69BPublication $publication): string => implode(' ', [
                $publication->date->format('Y-m-d'),
                $publication->medium->name,
                $publication->situation->name,
            ]),
            $taxpayer->publications,
        ), $taxpayers);

        $this->assertSame([
            ['2018-02-01 SatPage Presumed', '2018-02-15 Dof Presumed', '2018-08-01 SatPage Definitive', '2018-08-23 Dof Definitive'],
            ['2025-12-01 SatPage Presumed', '2025-12-14 Dof Presumed'],
            [
                '2018-02-01 SatPage Presumed',
                '2018-08-23 Dof Definitive',
                '2021-04-21 SatPage FavorableRuling',
                '2021-05-07 Dof FavorableRuling',
                '2023-11-08 SatPage FavorableRuling',
                '2024-02-23 Dof FavorableRuling',
            ],
            ['2020-01-05 SatPage FavorableRuling'],
            [], // 31/02/2020 does not exist
        ], $publications);
    }

    /** Every way in which SAT writes the dates of 69-B */
    #[TestWith(['23/08/2018', '2018-08-23'])]
    #[TestWith(['01-12-2023 - 13/03/2023', '2023-12-01'])]
    #[TestWith(['01-12-2023- 23/05/2023', '2023-12-01'])]
    #[TestWith(['24/04/2023 -15/10/2020', '2023-04-24'])]
    #[TestWith(['17/10/2019 27/08/2018', '2019-10-17'])]
    #[TestWith(['14/05/19 - 21/11/2017', '2019-05-14'])]
    #[TestWith(['44014', '2020-07-02'])] // the number of a date in Excel
    #[TestWith(['13-03-206', null])] // the year is not complete: better none than a wrong one
    #[TestWith(['0', null])]
    #[TestWith(['', null])]
    public function testDateFormats(string $cell, ?string $expected): void
    {
        $path = $this->fileWith("RFC,NOMBRE,SITUACION,Publicación DOF definitivos\nINV010203GH5,INVENTADA,Definitivo,$cell\n");

        $this->assertSame($expected, (new SatReader())->read($path)->current()->since?->format('Y-m-d'));
    }

    public function testReadArticle69(): void
    {
        $taxpayers = $this->read('not-located.csv');
        $this->assertCount(2, $taxpayers, 'The RFC shared by all foreigners is skipped');
        [$company, $person] = $taxpayers;

        $this->assertSame(['INV010203GH5', 'NO LOCALIZADOS', '2014-01-01'], [$company->rfc, $company->situation, $company->since?->format('Y-m-d')]);
        $this->assertSame(['JUAN FICTICIO ÑÁÑEZ', 'MÉXICO'], [$person->name, $person->row['ENTIDAD FEDERATIVA']]);
        $this->assertSame([], $company->publications);
    }

    /** @param array<string, int> $expected */
    #[TestWith(['article-69b.csv', 5, ['rfc-oculto' => 1]])]
    #[TestWith(['not-located.csv', 2, ['rfc-generico' => 1]])]
    #[TestWith(['revoked-seals.csv', 1, []])]
    public function testSaysHowManyRowsWereSkipped(string $file, int $read, array $expected): void
    {
        $taxpayers = (new SatReader())->read(self::filePath($file));

        $this->assertSame([$read, $expected], [iterator_count($taxpayers), $taxpayers->getReturn()]);
    }

    public function testSaysWhyEachRowWasSkipped(): void
    {
        $taxpayers = (new SatReader())->read($this->fileWith(<<<'CSV'
            RFC,NOMBRE,SUPUESTO
            XXXXXXXXXXXXX,XXXXXXXXXXXXX,FIRMES
            XAXX010101000,PÚBLICO EN GENERAL,FIRMES
            XEXX010101000,EXTRANJERO INVENTADO,FIRMES
            XAXX01101000,MAL ESCRITO,FIRMES
            FINJ800101,SIN HOMOCLAVE,FIRMES
            ,SIN RFC,FIRMES
            INV010203GH5,INVENTADA,FIRMES
            ,,

            CSV));

        $this->assertSame(['INV010203GH5'], array_column(iterator_to_array($taxpayers, false), 'rfc'));
        $this->assertSame(['rfc-oculto' => 1, 'rfc-generico' => 2, 'rfc-invalido' => 3], $taxpayers->getReturn());
    }

    public function testReadRevokedSealsUsesRevocationDate(): void
    {
        [$taxpayer] = $this->read('revoked-seals.csv');

        $this->assertSame(['FRACCION X', '2024-01-05'], [$taxpayer->situation, $taxpayer->since?->format('Y-m-d')]);
    }

    #[TestWith(['article-69b.csv', '2026-11-30'])]
    #[TestWith(['not-located.csv', null])]
    public function testUpdatedAt(string $file, ?string $expected): void
    {
        $this->assertSame($expected, (new SatReader())->updatedAt(self::filePath($file))?->format('Y-m-d'));
    }

    #[TestWith(['31 de febrero de 2026'])]
    #[TestWith(['30 de brumario de 2026'])]
    public function testUpdatedAtIgnoresAnImpossibleDate(string $date): void
    {
        $this->assertNull((new SatReader())->updatedAt($this->fileWith("Información actualizada al $date\nRFC,NOMBRE,SITUACION\n")));
    }

    /** The lists of 2007 to 2015 do not say "nombre" nor "supuesto" */
    public function testReadTheHeaderOfTheOldestLists(): void
    {
        $path = $this->fileWith("Año,RFC,Contribuyente,Importe,Motivo\n2010,INV010203GH5,INVENTADA SA DE CV,1,Artículo inventado\n");

        $taxpayer = (new SatReader())->read($path)->current();

        $this->assertSame(['INVENTADA SA DE CV', 'Artículo inventado'], [$taxpayer->name, $taxpayer->situation]);
    }

    #[TestWith(['RFC,SUPUESTO', 'nombre'])]
    #[TestWith(['RFC,RAZON SOCIAL', 'situacion'])]
    public function testFailsWithoutAColumnInsteadOfLeavingItEmpty(string $header, string $missing): void
    {
        $path = $this->fileWith("$header\nINV010203GH5,INVENTADA\n");

        $this->expectException(UnreadableListException::class);
        $this->expectExceptionMessage($missing);
        (new SatReader())->read($path)->current();
    }

    /** Every row of the real lists has the columns of the header */
    #[TestWith(['INV010203GH5,INVENTADA,FIR'])] // cut
    #[TestWith(["INV010203GH5,INVENTADA, S.A.,FIRMES,01/01/2014\n"])] // a comma without quotes
    public function testFailsWithADamagedRowInsteadOfLosingTaxpayers(string $rows): void
    {
        $taxpayers = (new SatReader())->read($this->fileWith("RFC,NOMBRE,SUPUESTO,FECHA\nDAT010203CD3,DATOS,FIRMES,01/01/2014\n\n$rows"));
        $this->assertSame('DAT010203CD3', $taxpayers->current()->rfc);

        $this->expectException(UnreadableListException::class);
        $this->expectExceptionMessage('row 2 ');
        $taxpayers->next();
    }

    /** Almost always the columns are the same as in the header: it would look like a shorter list */
    #[TestWith(["INV010203GH5,\"INVENTADA,FIRMES\nFIC010203AB1,\"FICTICIA, S.C.\",FIRMES\n"])] // until the next quote
    #[TestWith(["INV010203GH5,INVENTADA,\"FIRMES\nFIC010203AB1,FICTICIA,FIRMES\nIMA010203EF4,IMAGINARIA,FIRMES\n"])] // until the end
    #[TestWith(["INV010203GH5,\"INVENTADA SA,FIRMES\nÑIC010203AB1,FICTICIA,FIRMES\nIMA010203EF4,\"\"\"IMAGINARIA\"\" SA\",FIRMES\n"])] // until another name
    #[TestWith(["INV010203GH5 ,INVENTADA,\"FIRMES\nFIC010203AB1 ,FICTICIA,FIRMES\n"])] // with spaces
    #[TestWith(["\"INV010203GH5,INVENTADA,FIRMES\n\"FIC010203AB1\",\"FICTICIA\",FIRMES\n"])] // before the RFC
    public function testFailsWithALooseQuoteThatHidesOtherRows(string $rows): void
    {
        $taxpayers = (new SatReader())->read($this->fileWith("RFC,NOMBRE,SUPUESTO\n$rows"));

        $this->expectException(UnreadableListException::class);
        $this->expectExceptionMessage('hides other rows');
        $taxpayers->current();
    }

    public function testACellCanHaveMoreThanOneLine(): void
    {
        $taxpayers = (new SatReader())->read($this->fileWith("RFC,NOMBRE,SUPUESTO\nINV010203GH5,\"INVENTADA,\nS.A. DE C.V.\",FIRMES\n"));

        $this->assertSame('INVENTADA, S.A. DE C.V.', $taxpayers->current()->name);
    }

    #[TestWith(['error-page.html'])]
    #[TestWith(['not-found.csv'])]
    public function testFailsWithWhatIsNotAList(string $file): void
    {
        $this->expectException(UnreadableListException::class);
        $this->read($file);
    }
}
