<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\DownloadException;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use CumplimientoAbierto\ListasPublicasPld\SatPublicationPage;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\TestWith;

final class SatPublicationPageTest extends TestCase
{
    private const FILES = 'https://wu1agsprosta001.blob.core.windows.net/datos/';

    public function testLinksReturnsTheAddressInForceOfEachList(): void
    {
        $page = $this->pageWithLinks(
            self::FILES . 'Listado_completo_69-B.csv',
            self::FILES . 'FIRMES.csv?v=2',
            self::FILES . 'Informe_2018.pdf',
            'https://scsanctions.un.org/resources/xml/en/consolidated.xml',
            'mailto:contacto@nuevo.example',
            'https://',
            '',
        );

        $this->assertSame([
            PublishedList::Article69B->value => self::FILES . 'Listado_completo_69-B.csv',
            PublishedList::FirmDebts->value => self::FILES . 'FIRMES.csv?v=2',
        ], $page->links(), 'Ignores other files and other lists');
        $this->assertSame(SatPublicationPage::URL, $this->requestedUrl());
    }

    #[TestWith(['Firmes.csv', 'https://www.sat.gob.mx/minisitio/DatosAbiertos/Firmes.csv'])]
    #[TestWith(['../datos/Firmes.csv', 'https://www.sat.gob.mx/minisitio/datos/Firmes.csv'])]
    #[TestWith(['/datos/Firmes.csv', 'https://www.sat.gob.mx/datos/Firmes.csv'])]
    #[TestWith(['//omawww.sat.gob.mx/Firmes.csv', 'https://omawww.sat.gob.mx/Firmes.csv'])]
    public function testRelativeLink(string $href, string $expected): void
    {
        $this->assertSame([PublishedList::FirmDebts->value => $expected], $this->pageWithLinks($href)->links());
    }

    public function testRelativeLinkInAPageThatMoved(): void
    {
        $client = new Client(['handler' => HandlerStack::create(new MockHandler([
            new Response(302, ['Location' => 'https://nueva.sat.gob.mx/listas/pagina.html']),
            new Response(200, [], '<a href="Firmes.csv">Firmes</a>'),
        ]))]);

        $this->assertSame([PublishedList::FirmDebts->value => 'https://nueva.sat.gob.mx/listas/Firmes.csv'], (new SatPublicationPage($client))->links());
    }

    #[TestWith(['https://nuevo.example/Firmes.csv'])]
    #[TestWith(['https://nosat.gob.mx/Firmes.csv'])]
    #[TestWith(['https://www.sat.gob.mx@nuevo.example/Firmes.csv'])]
    #[TestWith(['https://otro.blob.core.windows.net/Firmes.csv'])]
    #[TestWith(['http://www.sat.gob.mx/Firmes.csv'])]
    public function testAListOutsideTheKnownHostsIsNotSilentlyLeftOut(string $href): void
    {
        $this->expectException(DownloadException::class);
        $this->expectExceptionMessage($href);
        $this->pageWithLinks(self::FILES . 'Exigibles.csv', $href)->links();
    }

    public function testAnUnknownHostIsIgnoredIfTheListIsAlsoInAKnownOne(): void
    {
        $page = $this->pageWithLinks('https://nuevo.example/Firmes.csv', self::FILES . 'Firmes.csv');

        $this->assertSame([PublishedList::FirmDebts->value => self::FILES . 'Firmes.csv'], $page->links());
    }

    public function testLinksWithAnotherHost(): void
    {
        $html = str_replace('http://viejo.example', 'https://datos.nuevo.example', self::fileContents('sat-page.html'));
        $page = new SatPublicationPage($this->clientWith(new Response(200, [], $html)), hosts: [...SatPublicationPage::HOSTS, 'Nuevo.example']);

        $this->assertSame([
            PublishedList::Article69B->value => 'https://nuevo.example/datos/Documents_AGAFF/Listado_completo_69-B.csv',
            PublishedList::FirmDebts->value => 'https://nuevo.example/datos/Documents_AGR/FIRMES.csv?v=2',
            PublishedList::NotLocated->value => 'https://datos.nuevo.example/No_localizados.csv',
        ], $page->links());
    }

    #[TestWith([''])]
    #[TestWith(['<h1>En mantenimiento</h1><a href="/contacto.html">Contacto</a>'])]
    public function testAPageWithoutListsDoesNotLookLikeNothingMoved(string $html): void
    {
        $this->expectException(DownloadException::class);
        $this->expectExceptionMessage('does not link to any list');
        (new SatPublicationPage($this->clientWith(new Response(200, [], $html))))->links();
    }

    public function testDoesNotFollowARedirectionWithoutHttps(): void
    {
        $client = new Client(['handler' => HandlerStack::create(new MockHandler([
            new Response(302, ['Location' => 'http://www.sat.gob.mx/pagina.html']),
            new Response(200, [], '<a href="' . self::FILES . 'Firmes.csv">Firmes</a>'),
        ]))]);

        $this->expectException(DownloadException::class);
        (new SatPublicationPage($client))->links();
    }

    public function testLinksOfAnAddressThatIsNotValid(): void
    {
        $this->expectException(DownloadException::class);
        (new SatPublicationPage($this->clientWith(new Response()), 'https://:80:x'))->links();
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

    private function pageWithLinks(string ...$hrefs): SatPublicationPage
    {
        $anchors = array_map(static fn (string $href): string => sprintf('<li><a href="%s">Lista</a></li>', $href), $hrefs);

        return new SatPublicationPage($this->clientWith(new Response(200, [], '<!DOCTYPE html><ul>' . implode('', $anchors) . '</ul>')));
    }
}
