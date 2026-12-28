<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\DownloadException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\ShrunkenListException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use CumplimientoAbierto\ListasPublicasPld\ListDownloader;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

final class ListDownloaderTest extends TestCase
{
    private string $destination;

    private string $timezone;

    protected function setUp(): void
    {
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('America/Mexico_City');
        $this->destination = (string) tempnam(sys_get_temp_dir(), 'sat');
        file_put_contents($this->destination, 'last good copy');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->timezone);
        $this->assertSame([], glob($this->destination . '*.part'));
        unlink($this->destination);
    }

    public function testDownload(): void
    {
        $body = self::fileContents('article-69b.csv');
        $client = $this->clientWith(new Response(200, ['Last-Modified' => 'Wed, 16 Dec 2026 15:24:28 GMT'], $body));

        $downloaded = (new ListDownloader($client))->download(PublishedList::Article69B, $this->destination);

        $this->assertSame($body, file_get_contents($this->destination));
        $this->assertSame(PublishedList::Article69B->url(), $this->requestedUrl());
        $this->assertSame('2026-12-16T15:24:28+00:00', $downloaded->modifiedAt?->format('c'));
        $this->assertSame([PublishedList::Article69B, $this->destination], [$downloaded->list, $downloaded->path]);
        $this->assertSame([5, '2026-11-30'], [$downloaded->records, $downloaded->updatedAt?->format('Y-m-d')]);
    }

    public function testDownloadFromAnotherUrl(): void
    {
        $client = $this->clientWith(new Response(200, [], self::fileContents('not-located.csv')));

        $downloaded = (new ListDownloader($client))->download(PublishedList::NotLocated, $this->destination, 'https://nuevo.example/lista.csv');

        $this->assertSame(['https://nuevo.example/lista.csv', 'https://nuevo.example/lista.csv'], [$this->requestedUrl(), $downloaded->url]);
        $this->assertNull($downloaded->modifiedAt);
    }

    #[TestWith([PublishedList::OfacSdn, 'ofac.xml', 2, '2026-12-18'])]
    #[TestWith([PublishedList::OfacConsolidated, 'ofac.xml', 2, '2026-12-18'])]
    #[TestWith([PublishedList::UnitedNations, 'un.xml', 2, '2026-12-27'])]
    public function testDownloadFromEachSource(PublishedList $list, string $file, int $records, string $updatedAt): void
    {
        $downloaded = (new ListDownloader($this->clientWith(new Response(200, [], self::fileContents($file)))))->download($list, $this->destination);

        $this->assertSame([$records, $updatedAt], [$downloaded->records, $downloaded->updatedAt?->format('Y-m-d')]);
    }

    #[TestWith([PublishedList::Article69B, 'error-page.html'])]
    #[TestWith([PublishedList::NotLocated, 'header-only.csv'])]
    #[TestWith([PublishedList::OfacSdn, 'error-page.html'])]
    #[TestWith([PublishedList::OfacSdn, 'un.xml'])]
    #[TestWith([PublishedList::UnitedNations, 'article-69b.csv'])]
    public function testWhatIsNotTheListDoesNotReplaceTheLastGoodCopy(PublishedList $list, string $file): void
    {
        $client = $this->clientWith(new Response(200, [], self::fileContents($file)));

        try {
            (new ListDownloader($client))->download($list, $this->destination);
            $this->fail("$file was accepted as a list");
        } catch (UnreadableListException) {
            $this->assertStringEqualsFile($this->destination, 'last good copy');
        }
    }

    public function testACutListDoesNotReplaceTheLastGoodCopy(): void
    {
        $complete = self::listWith(100);
        file_put_contents($this->destination, $complete);
        $client = $this->clientWith(new Response(200, [], substr($complete, 0, intdiv(strlen($complete), 2))));

        try {
            (new ListDownloader($client))->download(PublishedList::NotLocated, $this->destination);
            $this->fail('A cut list was accepted');
        } catch (ShrunkenListException $exception) {
            $this->assertMatchesRegularExpression('/ 50 records .* has 100/', $exception->getMessage());
            $this->assertStringEqualsFile($this->destination, $complete);
        }
    }

    #[TestWith([100, 80, 0.8])]
    #[TestWith([100, 50, 0.5])]
    #[TestWith([4, 3, 0.8])]
    #[TestWith([100, 1, 0.0])]
    public function testAListCanShrinkUpToTheLimit(int $previous, int $records, float $minimumRatio): void
    {
        file_put_contents($this->destination, self::listWith($previous));
        $client = $this->clientWith(new Response(200, [], self::listWith($records)));

        $downloaded = (new ListDownloader($client, $minimumRatio))->download(PublishedList::NotLocated, $this->destination);

        $this->assertSame($records, $downloaded->records);
    }

    public function testHttpErrorDoesNotReplaceTheLastGoodCopy(): void
    {
        try {
            (new ListDownloader($this->clientWith(new Response(404))))->download(PublishedList::Article69B, $this->destination);
            $this->fail('A 404 was accepted as a list');
        } catch (DownloadException $exception) {
            $this->assertStringContainsString(PublishedList::Article69B->url(), $exception->getMessage());
            $this->assertStringEqualsFile($this->destination, 'last good copy');
        }
    }

    public function testTwoDownloadsToTheSameDestinationDoNotInterfere(): void
    {
        $list = self::listWith(10);
        $other = new ListDownloader($this->clientWith(new Response(200, [], $list)));
        $handler = function (RequestInterface $request, array $options) use ($list, $other): PromiseInterface {
            $this->assertIsString($options['sink']);
            file_put_contents($options['sink'], substr($list, 0, 100));
            $other->download(PublishedList::NotLocated, $this->destination);
            file_put_contents($options['sink'], substr($list, 100), FILE_APPEND);

            /** @var PromiseInterface<ResponseInterface, mixed> $promise */
            $promise = Create::promiseFor(new Response());

            return $promise;
        };

        $downloaded = (new ListDownloader(new Client(['handler' => $handler])))->download(PublishedList::NotLocated, $this->destination);

        $this->assertSame(10, $downloaded->records);
        $this->assertStringEqualsFile($this->destination, $list);
    }

    public function testDestinationThatCannotBeWritten(): void
    {
        $folder = $this->destination . '-folder';
        mkdir($folder);

        try {
            (new ListDownloader($this->clientWith(new Response(200, [], self::listWith(1)))))->download(PublishedList::NotLocated, $folder);
            $this->fail('A folder was replaced by a list');
        } catch (DownloadException $exception) {
            $this->assertSame("Unable to write $folder", $exception->getMessage());
        } finally {
            rmdir($folder);
        }
    }

    public function testFolderThatDoesNotExist(): void
    {
        $this->expectException(DownloadException::class);
        $this->expectExceptionMessage('does not exist');
        (new ListDownloader($this->clientWith(new Response(200))))->download(PublishedList::NotLocated, $this->destination . '-folder/list.csv');
    }

    private static function listWith(int $records): string
    {
        return "RFC,RAZON SOCIAL,SUPUESTO\r\n" . str_repeat("INV010203GH5,INVENTADA SA DE CV,NO LOCALIZADOS\r\n", $records);
    }
}
