<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit\Console;

use CumplimientoAbierto\ListasPublicasPld\Console\Inquiry;
use CumplimientoAbierto\ListasPublicasPld\Subject;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class InquiryTest extends TestCase
{
    /** @param list<bool> $expected whether each subject is a person */
    #[TestWith(['', '', null, [true, false]])]
    #[TestWith(['', '', true, [true]])]
    #[TestWith(['', '', false, [false]])]
    #[TestWith(['PUIJ650731AB1', '', null, [true]])]
    #[TestWith(['ÑAÑA800101AB2', '', null, [true]])]
    #[TestWith(['FIC010203AB1', '', null, [true, false]])]
    #[TestWith(['FIC010203AB1', '', false, [false]])]
    #[TestWith(['', 'PUIJ650731HSLRNN09', null, [true]])]
    #[TestWith(['FIC010203AB1', 'PUIJ650731HSLRNN09', null, [true, false]])] // they do not agree
    #[TestWith(['FIC010203AB1', '', true, [true, false]])]
    #[TestWith(['PUIJ650731AB1', '', false, [true, false]])]
    #[TestWith(['XAXX010101000', '', null, [true, false]])]
    #[TestWith(['FIC019999AB1', '', null, [true, false]])]
    public function testWhenItIsNotSureItIsBoth(string $rfc, string $curp, ?bool $isIndividual, array $expected): void
    {
        $subjects = (new Inquiry(['Inventado'], $rfc, $curp, 'ÑAÑA800101AB2' === $rfc ? 1980 : 1965, $isIndividual))->subjects();

        $this->assertSame($expected, array_map(static fn (Subject $subject): bool => $subject->isIndividual, $subjects));
        $this->assertSame([$rfc, $curp], [$subjects[0]->rfc, $subjects[0]->curp]);
        foreach ($subjects as $subject) {
            $this->assertSame($subject->isIndividual, null !== $subject->birthYear);
        }
    }

    #[TestWith(['Inventada', null, true, false, 'FIC010203AB1'])]
    #[TestWith(['Inventada', null, false, false, 'PUIJ650731AB1'])]
    #[TestWith(['Juan Prueba', null, true, false])]
    #[TestWith(['Juan Prueba', true, true, false])]
    #[TestWith(['Juan', true, false, false])]
    #[TestWith(['Inventada', false, true, false])]
    #[TestWith(['Inventada', null, true, true])]
    #[TestWith(['S.A. de C.V.', false, false, false])]
    #[TestWith(['', null, false, false])]
    public function testHasName(string $name, ?bool $isIndividual, bool $hasName, bool $hasOnlyCompanyName, string $rfc = ''): void
    {
        $inquiry = new Inquiry([$name], $rfc, isIndividual: $isIndividual);

        $this->assertSame([$hasName, $hasOnlyCompanyName], [$inquiry->hasName(), $inquiry->hasOnlyCompanyName()]);
    }
}
