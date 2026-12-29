<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Performance;

use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Reads invented lists a little longer than the longest real one. The memory has a limit; the time is only printed,
 * because it depends on the computer.
 */
final class LongListTest extends TestCase
{
    private const RECORDS = 300_000;

    private const MEMORY_LIMIT_IN_KB = 4096;

    /** @return array<string, array{PublishedList, string, string, string}> the head, a record with its number, and the tail */
    public static function lists(): array
    {
        return [
            'SAT' => [
                PublishedList::FirmDebts,
                "RFC,RAZÓN SOCIAL,TIPO DE PERSONA,SUPUESTO,FECHAS DE PRIMERA PUBLICACION,ENTIDAD FEDERATIVA\n",
                "INV%06d1A2,\"INVENTADA %1\$d, S.A. DE C.V.\",M,FIRMES,01/01/2014,SINALOA\n",
                '',
            ],
            'OFAC' => [
                PublishedList::OfacSdn,
                '<?xml version="1.0"?><sdnList><publshInformation><Publish_Date>12/18/2026</Publish_Date></publshInformation>',
                <<<'XML'
                    <sdnEntry>
                      <uid>%d</uid><firstName>Juan</firstName><lastName>INVENTADO %1$d</lastName><sdnType>Individual</sdnType>
                      <programList><program>SDNTK</program></programList>
                      <idList><id><idType>R.F.C.</idType><idNumber>INV%1$06d1A2</idNumber></id></idList>
                      <akaList><aka><category>strong</category><lastName>FICTICIO %1$d</lastName></aka></akaList>
                    </sdnEntry>
                    XML,
                '</sdnList>',
            ],
            'UN' => [
                PublishedList::UnitedNations,
                '<?xml version="1.0"?><CONSOLIDATED_LIST dateGenerated="2026-12-27T00:00:07.723Z"><INDIVIDUALS>',
                <<<'XML'
                    <INDIVIDUAL>
                      <FIRST_NAME>JUAN</FIRST_NAME><SECOND_NAME>INVENTADO %d</SECOND_NAME>
                      <UN_LIST_TYPE>Haiti</UN_LIST_TYPE><REFERENCE_NUMBER>HTi.%1$d</REFERENCE_NUMBER>
                      <INDIVIDUAL_ALIAS><QUALITY>Good</QUALITY><ALIAS_NAME>Ficticio %1$d</ALIAS_NAME></INDIVIDUAL_ALIAS>
                      <INDIVIDUAL_DATE_OF_BIRTH><TYPE_OF_DATE>EXACT</TYPE_OF_DATE><YEAR>1965</YEAR></INDIVIDUAL_DATE_OF_BIRTH>
                    </INDIVIDUAL>
                    XML,
                '</INDIVIDUALS></CONSOLIDATED_LIST>',
            ],
        ];
    }

    #[DataProvider('lists')]
    #[RunInSeparateProcess]
    public function testMemoryDoesNotGrowWithTheList(PublishedList $list, string $head, string $record, string $tail): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'pld');

        try {
            $this->write($path, 1, $head, $record, $tail);
            $this->assertSame(1, $this->countRecords($list, $path)); // loads the classes before measuring

            $this->write($path, self::RECORDS, $head, $record, $tail);
            $memory = $this->peakMemoryInKb();
            $start = microtime(true);
            $this->assertSame(self::RECORDS, $this->countRecords($list, $path));
            $seconds = microtime(true) - $start;
            $memory = $this->peakMemoryInKb() - $memory;
        } finally {
            unlink($path);
        }

        printf("%s: %s records in %.1f s, %s KB\n", $this->dataName(), number_format(self::RECORDS), $seconds, number_format($memory));
        $this->assertLessThan(self::MEMORY_LIMIT_IN_KB, $memory);
    }

    private function write(string $path, int $records, string $head, string $record, string $tail): void
    {
        $file = fopen($path, 'wb');
        $this->assertIsResource($file);
        fwrite($file, $head);
        for ($i = 1; $i <= $records; $i++) {
            fprintf($file, $record, $i);
        }
        fwrite($file, $tail);
        fclose($file);
    }

    private function countRecords(PublishedList $list, string $path): int
    {
        $reader = $list->reader();
        $reader->updatedAt($path); // it must not load the list either

        return iterator_count($reader->read($path));
    }

    /** Of the whole process: memory_get_peak_usage() does not see the memory of libxml */
    private function peakMemoryInKb(): int
    {
        $usage = getrusage();
        $this->assertIsArray($usage);
        $peak = $usage['ru_maxrss'];
        $this->assertIsInt($peak);

        return 'Darwin' === PHP_OS_FAMILY ? intdiv($peak, 1024) : $peak; // macOS gives it in bytes
    }
}
