<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\DownloadException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\ShrunkenListException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use CumplimientoAbierto\ListasPublicasPld\ListDownloader;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\TestWith;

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
        $this->assertFileDoesNotExist($this->destination . '.part');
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

    private static function listWith(int $records): string
    {
        return "RFC,RAZON SOCIAL,SUPUESTO\r\n" . str_repeat("INV010203GH5,INVENTADA SA DE CV,NO LOCALIZADOS\r\n", $records);
    }
}
