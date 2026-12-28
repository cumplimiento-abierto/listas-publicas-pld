<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\ListedParty;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class ListedPartyTest extends TestCase
{
    /**
     * @param list<string> $births
     * @param list<int> $could
     * @param list<int> $couldNot
     */
    #[TestWith([['31 Jul 1965'], [1964, 1965, 1966], [1963, 1967]])]
    #[TestWith([['1965-07-31'], [1964, 1965, 1966], [1963, 1967]])]
    #[TestWith([['Nov. 1965'], [1965], [1967]])]
    #[TestWith([['1960 to 1965'], [1959, 1962, 1966], [1958, 1967]])] // not only the ends
    #[TestWith([['01 Jan 1960 to 31 Dec 1965'], [1962], [1967]])]
    #[TestWith([['BETWEEN 1960 1965'], [1962], [1967]])]
    #[TestWith([['1950', '1970'], [1950, 1970], [1960]])]
    #[TestWith([['circa 1965'], [1965, 1950], []])] // approximate: nobody is ruled out
    #[TestWith([['APPROXIMATELY 1965'], [1950], []])]
    #[TestWith([['1965', 'circa 1970'], [1950], []])]
    #[TestWith([['1965', '09/10/1379 (Hijri Calendar)'], [1950], []])] // unknown: nobody is ruled out
    #[TestWith([[], [1950], []])]
    public function testCouldBeBornIn(array $births, array $could, array $couldNot): void
    {
        $party = new ListedParty('1', true, 'Juan Prueba', births: $births);

        foreach ($could as $year) {
            $this->assertTrue($party->couldBeBornIn($year), "$year was ruled out");
        }
        foreach ($couldNot as $year) {
            $this->assertFalse($party->couldBeBornIn($year), "$year was not ruled out");
        }
    }
}
