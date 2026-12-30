<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\Subject;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class SubjectTest extends TestCase
{
    /** @param list<int> $expected */
    #[TestWith(['PUIJ650731AB1', null, [1965]])]
    #[TestWith(['puij-650731-ab1', null, [1965]])]
    #[TestWith(['PUIJ650731', null, [1965]])] // without the last three
    #[TestWith(['PUIJ050731AB1', null, [1905, 2005]])] // the RFC does not tell the century
    #[TestWith(['PUIJ000229AB1', null, [2000]])] // 1900 was not a leap year
    #[TestWith([null, 'PUIJ650731HSLRNN09', [1965]])]
    #[TestWith([null, 'PUIJ050731HSLRNN09', [1905]])]
    #[TestWith([null, 'PUIJ050731HSLRNNA9', [2005]])]
    #[TestWith([null, 'PUIJ050731HSLRNNO9', [1905, 2005]])] // the letter O could be a zero,
    #[TestWith([null, 'PUIJ050731HSLRNNI9', [1905, 2005]])] // and the I a one
    #[TestWith([null, 'PUIJ650731HSLRNNO9', [1965]])] // here it has to be a zero
    #[TestWith(['PUIJ050731AB1', 'PUIJ050731HSLRNNA9', [2005]])] // the CURP tells the century of the RFC
    #[TestWith(['PUIJ650731AB1', 'PUIJ700731HSLRNN09', [1970, 1965]])] // one of them is wrong
    #[TestWith(['PUIJ651331AB1', null, []])] // there is no month 13
    #[TestWith(['XAXX010101000', null, []])] // shared by everybody
    #[TestWith(['XEXX010101000', null, []])]
    #[TestWith(['INV650731AB1', null, []])] // of a company
    #[TestWith(['', '', []])]
    #[TestWith([null, null, []])]
    public function testBirthYearsFromTheIds(?string $rfc, ?string $curp, array $expected): void
    {
        $this->assertSame($expected, (new Subject('Juan Prueba Inventado', true, rfc: $rfc, curp: $curp))->birthYears());
    }

    public function testTheGivenBirthYearComesFirst(): void
    {
        $this->assertSame([1980], (new Subject('Juan Prueba Inventado', true, 1980, 'PUIJ650731AB1'))->birthYears());
    }

    public function testCompaniesAreNotBorn(): void
    {
        $this->assertSame([], (new Subject('Inventada del Norte', false, rfc: 'PUIJ650731AB1'))->birthYears());
    }
}
