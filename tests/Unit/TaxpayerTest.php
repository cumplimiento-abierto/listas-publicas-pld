<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\Article69BSituation;
use CumplimientoAbierto\ListasPublicasPld\Taxpayer;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class TaxpayerTest extends TestCase
{
    #[TestWith(['Presunto', Article69BSituation::Presumed])]
    #[TestWith(['Desvirtuado', Article69BSituation::Rebutted])]
    #[TestWith(['Definitivo', Article69BSituation::Definitive])]
    #[TestWith(['Sentencia Favorable', Article69BSituation::FavorableRuling])]
    #[TestWith([' SENTENCIA favorable ', Article69BSituation::FavorableRuling])]
    #[TestWith(['Situación inventada', null])] // a new one does not fail
    #[TestWith(['FIRMES', null])]
    #[TestWith(['', null])]
    public function testArticle69BSituation(string $text, ?Article69BSituation $expected): void
    {
        $taxpayer = new Taxpayer('INV010203GH5', 'INVENTADA', $text, null, []);

        $this->assertSame([$expected, $text], [$taxpayer->article69BSituation(), $taxpayer->situation]);
    }
}
