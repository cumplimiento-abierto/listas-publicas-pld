<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\MexicanId;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class MexicanIdTest extends TestCase
{
    #[TestWith(['PUIJ650731AB1', true])]
    #[TestWith(['puij-650731-ab1', true])]
    #[TestWith(['ÑAÑA800101AB2', true])]
    #[TestWith(['D&I020304CD3', true])]
    #[TestWith(['PUIJ000229AB1', true])] // 1900 did not have it, 2000 did
    #[TestWith(['PUIJ650229AB1', false])]
    #[TestWith(['PUIJ651331AB1', false])]
    #[TestWith(['PUIJ650731', false])]
    #[TestWith(['PUIJ650731AB12', false])]
    #[TestWith(['XAXX010101000', false])]
    #[TestWith(['', false])]
    public function testIsRfc(string $id, bool $expected): void
    {
        $this->assertSame($expected, MexicanId::isRfc($id));
    }

    #[TestWith(['PUIJ650731HSLRNN09', true])]
    #[TestWith(['PUIJ050731HSLRNNA9', true])]
    #[TestWith(['PUIJ651331HSLRNN09', false])]
    #[TestWith(['PUIJ650731ASLRNN09', false])]
    #[TestWith(['PUIJ650731AB1', false])]
    public function testIsCurp(string $id, bool $expected): void
    {
        $this->assertSame($expected, MexicanId::isCurp($id));
    }
}
