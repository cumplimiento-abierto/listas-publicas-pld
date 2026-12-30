<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit\Console;

use CumplimientoAbierto\ListasPublicasPld\Console\ListasPld;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use CumplimientoAbierto\ListasPublicasPld\SatPublicationPage;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\TestWith;

final class DownloadCommandTest extends ConsoleTestCase
{
    public function testDownloadsEveryList(): void
    {
        $this->assertSame(0, $this->execute('descargar', client: $this->clientFor()));

        foreach (PublishedList::cases() as $list) {
            $this->assertFileExists("{$this->folder}/{$list->fileName()}");
        }
        $this->assertStringContainsString('SAT 69-B 5 30/11/2026 Nueva', $this->display);
        $this->assertStringContainsString("17 de 17 listas descargadas o sin cambios, en la carpeta \"{$this->folder}\".", $this->display);
        $this->assertStringNotContainsString('Aviso', $this->display);
    }

    public function testDoesNotDownloadAgainWhatDidNotChange(): void
    {
        $url = PublishedList::OfacSdn->url();
        $this->execute('descargar', ['listas' => ['ofac-sdn']], $this->clientFor());

        $code = $this->execute('descargar', ['listas' => ['OFAC-SDN']], $this->clientFor([$url => new Response(304)]));

        $this->assertSame(0, $code);
        $this->assertSame('"ofac-sdn"', $this->requests[$url]->getHeaderLine('If-None-Match'));
        $this->assertStringContainsString('OFAC, SDN 2 18/12/2026 Sin cambios', $this->display);
        $this->assertArrayNotHasKey(SatPublicationPage::URL, $this->requests, 'It is not a list of SAT');
    }

    public function testAnotherVersionOfTheListIsAnUpdate(): void
    {
        $list = PublishedList::NotLocated;
        $this->copyLists($list);
        $body = self::fileContents('not-located.csv') . "OTR010203GH5,OTRA INVENTADA SA DE CV,M,NO LOCALIZADOS,01/01/2014,OAXACA\r\n";

        $this->execute('descargar', ['listas' => [$list->value]], $this->clientFor([$list->url() => new Response(200, [], $body)]));

        $this->assertMatchesRegularExpression('/no localizados \d - Actualizada/', $this->display);
    }

    public function testUsesTheAddressesOfThePageOfSat(): void
    {
        $url = 'https://www.sat.gob.mx/nueva/' . basename(PublishedList::NotLocated->url());
        $client = $this->clientFor([
            SatPublicationPage::URL => new Response(200, [], "<a href=\"$url\">No localizados</a>"),
            $url => new Response(200, [], self::fileContents('not-located.csv')),
        ]);

        $code = $this->execute('descargar', ['listas' => ['69-no-localizados', '69-b']], $client);

        $this->assertSame(0, $code);
        $this->assertArrayHasKey($url, $this->requests);
        $this->assertArrayNotHasKey(PublishedList::NotLocated->url(), $this->requests);
        $this->assertStringContainsString('la página del SAT ya no enlaza SAT 69-B. Se usa la dirección conocida', $this->display);
    }

    public function testWithoutThePageOfSatItWarnsAndUsesTheKnownAddresses(): void
    {
        $code = $this->execute('descargar', ['listas' => ['69-b']], $this->clientFor([SatPublicationPage::URL => new Response(503)]));

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Aviso: no se pudo revisar en la página del SAT', $this->display);
    }

    public function testAFailureKeepsTheCopyAndDoesNotStopTheOthers(): void
    {
        $this->copyLists(PublishedList::UnitedNations);
        $client = $this->clientFor([
            PublishedList::UnitedNations->url() => new Response(404),
            PublishedList::OfacConsolidated->url() => new Response(200, [], self::fileContents('error-page.html')),
        ]);

        $code = $this->execute('descargar', ['listas' => ['onu', 'ofac-consolidada', 'ofac-sdn']], $client);

        $this->assertSame(1, $code);
        $this->assertFileEquals(self::filePath('un.xml'), "{$this->folder}/onu.xml");
        $this->assertStringContainsString('ONU, consolidada - - Falló', $this->display);
        $this->assertStringContainsString('ONU, consolidada: no se pudo descargar. Inténtalo más tarde; si sigue, revisa la fuente. Tu copia anterior sigue intacta.', $this->display);
        $this->assertStringContainsString('OFAC, consolidada: lo que llegó no es la lista, o llegó dañado. Inténtalo más tarde; si sigue, revisa la fuente. No tienes una copia anterior', $this->display);
        $this->assertStringContainsString('1 de 3 listas descargadas o sin cambios', $this->display);
        $this->assertStringContainsString('Agrega -v para ver el detalle.', $this->display);
    }

    public function testAcceptsAShorterListOnlyWhenAskedTo(): void
    {
        $list = PublishedList::NotLocated;
        $header = "RFC,RAZON SOCIAL,SUPUESTO\r\n";
        $row = "INV010203GH5,INVENTADA SA DE CV,NO LOCALIZADOS\r\n";
        file_put_contents("{$this->folder}/{$list->fileName()}", $header . str_repeat($row, 10));
        $answers = [$list->url() => new Response(200, [], $header . $row)];

        $this->assertSame(1, $this->execute('descargar', ['listas' => [$list->value]], $this->clientFor($answers)));
        $this->assertStringContainsString('corre: ' . ListasPld::COMMAND . " descargar 69-no-localizados --carpeta=\"{$this->folder}\" --aceptar-reducida", $this->display);

        $answers = [$list->url() => new Response(200, [], $header . $row)];
        $this->assertSame(0, $this->execute('descargar', ['listas' => [$list->value], '--aceptar-reducida' => true], $this->clientFor($answers)));
        $this->assertStringEqualsFile("{$this->folder}/{$list->fileName()}", $header . $row);
    }

    public function testExplainsTheCertificatesOfWindows(): void
    {
        $url = PublishedList::UnitedNations->url();
        $exception = new ConnectException('cURL error 60: SSL certificate problem', new Request('GET', $url));

        $this->execute('descargar', ['listas' => ['onu'], '-v' => true], $this->clientFor([$url => $exception]));

        $this->assertStringContainsString('Actualiza su cacert.pem; no apagues la verificación.', $this->display);
        $this->assertStringContainsString('SSL certificate problem', $this->display);
    }

    public function testCreatesTheFolder(): void
    {
        $folder = "{$this->folder}/nueva";

        $code = $this->execute('descargar', ['listas' => ['onu'], '--carpeta' => $folder], $this->clientFor());

        $this->assertSame(0, $code);
        $this->assertFileExists("$folder/onu.xml");
        array_map(unlink(...), glob("$folder/*") ?: []);
        rmdir($folder);
    }

    public function testAFolderThatCannotBeCreated(): void
    {
        touch("{$this->folder}/archivo");

        $this->assertSame(1, $this->execute('descargar', ['--carpeta' => "{$this->folder}/archivo"], $this->clientFor()));
        $this->assertStringContainsString('No se pudo crear la carpeta', $this->display);
        $this->assertSame([], $this->requests);
    }

    #[TestWith([''])]
    #[TestWith(['not serialized'])]
    #[TestWith(['a:1:{s:3:"onu";i:1;}'])]
    #[TestWith(['a:1:{s:3:"onu";a:2:{i:0;O:8:"stdClass":0:{}i:1;N;}}'])]
    #[TestWith(['a:1:{s:3:"onu";a:2:{i:0;O:52:"CumplimientoAbierto\ListasPublicasPld\DownloadedList":0:{}i:1;'
        . 'O:17:"DateTimeImmutable":3:{s:4:"date";s:26:"2026-12-30 00:00:00.000000";s:13:"timezone_type";i:3;s:8:"timezone";s:3:"UTC";}}}'])]
    #[TestWith(['O:52:"CumplimientoAbierto\ListasPublicasPld\DownloadedList":0:{}'])]
    public function testADamagedStateOnlyDownloadsAgain(string $state): void
    {
        file_put_contents("{$this->folder}/estado.dat", $state);

        $this->assertSame(0, $this->execute('descargar', ['listas' => ['onu']], $this->clientFor()));
        $this->assertSame('', $this->requests[PublishedList::UnitedNations->url()]->getHeaderLine('If-None-Match'));
    }

    public function testTheStateDoesNotLoadOtherClasses(): void
    {
        file_put_contents("{$this->folder}/estado.dat", 'a:1:{s:3:"onu";O:9:"Forbidden":0:{}}');
        $loaded = [];
        $loader = static function (string $class) use (&$loaded): void {
            $loaded[] = $class;
        };
        spl_autoload_register($loader);

        $this->execute('descargar', ['listas' => ['onu']], $this->clientFor());

        spl_autoload_unregister($loader);
        $this->assertNotContains('Forbidden', $loaded);
    }

    public function testAStateThatCannotBeSaved(): void
    {
        mkdir("{$this->folder}/estado.dat");

        $code = $this->execute('descargar', ['listas' => ['onu']], $this->clientFor());

        rmdir("{$this->folder}/estado.dat");
        $this->assertSame(1, $code);
        $this->assertStringContainsString('1 de 1 listas descargadas o sin cambios', $this->display);
        $this->assertStringContainsString('las listas se guardaron, pero no la fecha de esta descarga', $this->display);
        $this->assertFileExists("{$this->folder}/onu.xml");
    }

    public function testTheDateOfTheFileWhenTheListDoesNotSayIt(): void
    {
        $list = PublishedList::NotLocated;
        $answer = new Response(200, ['Last-Modified' => 'Wed, 16 Dec 2026 15:24:28 GMT'], self::fileContents('not-located.csv'));

        $this->execute('descargar', ['listas' => [$list->value]], $this->clientFor([$list->url() => $answer]));
        $this->assertMatchesRegularExpression('~no localizados \d 16/12/2026 Nueva~', $this->display);

        $this->execute('buscar', ['datos' => ['INV010203GH5']]);
        $this->assertStringContainsString('SAT 69, no localizados, al 16/12/2026', $this->display);
    }

    public function testAListThatDoesNotExist(): void
    {
        $this->assertSame(1, $this->execute('descargar', ['listas' => ['onu', 'interpol']], $this->clientFor()));
        $this->assertStringContainsString('No existe la lista "interpol". Son: 69-b, 69-b-bis', $this->display);
        $this->assertSame([], $this->requests);
    }
}
