<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use CumplimientoAbierto\ListasPublicasPld\SatReader;
use CumplimientoAbierto\ListasPublicasPld\Taxpayer;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class SatReaderTest extends TestCase
{
    /** @return list<Taxpayer> */
    private function read(string $file): array
    {
        return iterator_to_array((new SatReader())->read(self::filePath($file)), false);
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

    public function testReadArticle69(): void
    {
        $taxpayers = $this->read('not-located.csv');
        $this->assertCount(2, $taxpayers, 'The RFC shared by all foreigners is skipped');
        [$company, $person] = $taxpayers;

        $this->assertSame(['INV010203GH5', 'NO LOCALIZADOS', '2014-01-01'], [$company->rfc, $company->situation, $company->since?->format('Y-m-d')]);
        $this->assertSame(['JUAN FICTICIO ÑÁÑEZ', 'MÉXICO'], [$person->name, $person->row['ENTIDAD FEDERATIVA']]);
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

    #[TestWith(['error-page.html'])]
    #[TestWith(['not-found.csv'])]
    public function testFailsWithWhatIsNotAList(string $file): void
    {
        $this->expectException(UnreadableListException::class);
        $this->read($file);
    }
}
