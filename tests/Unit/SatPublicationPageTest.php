<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\DownloadException;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use CumplimientoAbierto\ListasPublicasPld\SatPublicationPage;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use GuzzleHttp\Psr7\Response;

final class SatPublicationPageTest extends TestCase
{
    public function testLinksReturnsTheAddressInForceOfEachList(): void
    {
        $page = new SatPublicationPage($this->clientWith(new Response(200, [], self::fileContents('sat-page.html'))));

        $this->assertSame([
            PublishedList::Article69B->value => 'https://nuevo.example/datos/Documents_AGAFF/Listado_completo_69-B.csv',
            PublishedList::FirmDebts->value => 'https://nuevo.example/datos/Documents_AGR/FIRMES.csv?v=2',
        ], $page->links(), 'Ignores the ones without https, other files and other lists');
        $this->assertSame(SatPublicationPage::URL, $this->requestedUrl());
    }

    public function testLinksOnAnEmptyPage(): void
    {
        $this->assertSame([], (new SatPublicationPage($this->clientWith(new Response(200))))->links());
    }

    public function testLinksWithHttpError(): void
    {
        $this->expectException(DownloadException::class);
        (new SatPublicationPage($this->clientWith(new Response(503))))->links();
    }

    public function testEveryListHasItsOwnAddress(): void
    {
        $urls = array_map(static fn (PublishedList $list): string => $list->url(), PublishedList::cases());

        $this->assertCount(count($urls), array_unique($urls));
        foreach ($urls as $url) {
            $this->assertMatchesRegularExpression('~^https://\S+\.(csv|xml)$~i', $url);
        }
    }
}
