<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\DownloadedList;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\DownloadException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\ListException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\ShrunkenListException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use CumplimientoAbierto\ListasPublicasPld\ListDownloader;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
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

    /** @var list<RequestInterface> */
    private array $requests = [];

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
        $client = $this->clientWith(new Response(200, ['Last-Modified' => 'Wed, 16 Dec 2026 15:24:28 GMT', 'ETag' => '0x8DF5'], $body));

        $downloaded = (new ListDownloader($client))->download(PublishedList::Article69B, $this->destination);

        $this->assertSame($body, file_get_contents($this->destination));
        $this->assertSame(PublishedList::Article69B->url(), $this->requestedUrl());
        $this->assertSame('2026-12-16T15:24:28+00:00', $downloaded->modifiedAt?->format('c'));
        $this->assertSame([PublishedList::Article69B, $this->destination], [$downloaded->list, $downloaded->path]);
        $this->assertSame([5, '2026-11-30'], [$downloaded->records, $downloaded->updatedAt?->format('Y-m-d')]);
        $this->assertSame([hash('sha256', $body), true, '0x8DF5'], [$downloaded->hash, $downloaded->changed, $downloaded->etag]);
    }

    public function testDoesNotDownloadAgainWhatDidNotChange(): void
    {
        $previous = $this->previousDownload();

        $downloaded = (new ListDownloader($this->recordingClient(new Response(304))))
            ->download(PublishedList::NotLocated, $this->destination, previous: $previous);

        $this->assertSame('"v1"', $this->requests[0]->getHeaderLine('If-None-Match'));
        $this->assertSame('Wed, 16 Dec 2026 15:24:28 GMT', $this->requests[0]->getHeaderLine('If-Modified-Since'));
        $this->assertEquals($this->with($previous, ['changed' => false]), $downloaded);
        $this->assertStringEqualsFile($this->destination, self::listWith(10));
    }

    public function testDownloadsAgainWhatChanged(): void
    {
        $previous = $this->previousDownload();

        $downloaded = (new ListDownloader($this->recordingClient(new Response(200, ['ETag' => '"v2"'], self::listWith(11)))))
            ->download(PublishedList::NotLocated, $this->destination, previous: $previous);

        $this->assertSame([11, true, '"v2"', null], [$downloaded->records, $downloaded->changed, $downloaded->etag, $downloaded->modifiedAt]);
        $this->assertStringEqualsFile($this->destination, self::listWith(11));
    }

    /** @param array<string, mixed> $changes */
    #[TestWith([['list' => PublishedList::FirmDebts]])]
    #[TestWith([['url' => 'https://nuevo.example/lista.csv']])]
    #[TestWith([['hash' => 'of a copy that is not there anymore']])]
    public function testDownloadsEverythingIfThePreviousOneIsNotTheCopy(array $changes): void
    {
        $previous = $this->with($this->previousDownload(), $changes);

        $downloaded = (new ListDownloader($this->recordingClient(new Response(200, [], self::listWith(10)))))
            ->download(PublishedList::NotLocated, $this->destination, previous: $previous);

        $this->assertSame(['', ''], [$this->requests[0]->getHeaderLine('If-None-Match'), $this->requests[0]->getHeaderLine('If-Modified-Since')]);
        $this->assertSame([10, false], [$downloaded->records, $downloaded->changed]);
    }

    public function testDownloadsEverythingIfTheCopyWasDeleted(): void
    {
        $previous = $this->previousDownload();
        unlink($this->destination);

        $downloaded = (new ListDownloader($this->recordingClient(new Response(200, [], self::listWith(10)))))
            ->download(PublishedList::NotLocated, $this->destination, previous: $previous);

        $this->assertSame('', $this->requests[0]->getHeaderLine('If-None-Match'));
        $this->assertTrue($downloaded->changed);
    }

    #[TestWith(['dateGenerated="2026-12-28T00:00:09.111Z"', false])]
    #[TestWith(["dateGenerated='2026-12-28T00:00:09.111Z'", false])]
    #[TestWith(['dateGenerated="2026-12-28T00:00:09.111Z" another="attribute"', true])]
    public function testTheDateWhenTheUnitedNationsGeneratedTheFileIsNotAChange(string $attribute, bool $changed): void
    {
        $old = self::fileContents('un.xml');
        $new = (string) preg_replace('/dateGenerated="[^"]+"/', $attribute, $old);
        file_put_contents($this->destination, $old);

        $downloaded = (new ListDownloader($this->clientWith(new Response(200, [], $new))))->download(PublishedList::UnitedNations, $this->destination);

        $this->assertSame([$changed, '2026-12-28'], [$downloaded->changed, $downloaded->updatedAt?->format('Y-m-d')]);
        $this->assertStringEqualsFile($this->destination, $new);
    }

    public function testDownloadAll(): void
    {
        $folder = $this->destination . '-folder';
        mkdir($folder);
        file_put_contents("$folder/69-firmes.csv", self::listWith(100));
        $previous = (new ListDownloader($this->recordingClient(new Response(200, ['ETag' => '"v1"'], self::listWith(5)))))
            ->download(PublishedList::RevokedSeals, "$folder/69-csd-sin-efectos.csv");
        $client = $this->clientByFile([
            'Sentencias.csv' => new Response(404),
            'Firmes.csv' => new Response(200, [], self::listWith(1)),
            'nueva.csv' => new Response(200, [], self::listWith(3)),
            'SDN.XML' => new Response(200, [], self::fileContents('error-page.html')),
            'CSDsinefectos.csv' => new Response(304),
            'consolidated.xml' => new Response(200, [], self::fileContents('un.xml')),
        ]);

        try {
            $results = (new ListDownloader($client))->downloadAll(
                [
                    PublishedList::Convictions,
                    PublishedList::FirmDebts,
                    PublishedList::NotLocated,
                    PublishedList::OfacSdn,
                    PublishedList::RevokedSeals,
                    PublishedList::UnitedNations,
                ],
                $folder,
                ['69-no-localizados' => 'https://nuevo.example/nueva.csv'],
                ['69-csd-sin-efectos' => $previous],
            );
            $files = array_map(basename(...), glob("$folder/*") ?: []);
        } finally {
            array_map(unlink(...), glob("$folder/*") ?: []);
            rmdir($folder);
        }

        $this->assertSame([
            '69-sentencias' => DownloadException::class,
            '69-firmes' => ShrunkenListException::class,
            '69-no-localizados' => 3,
            'ofac-sdn' => UnreadableListException::class,
            '69-csd-sin-efectos' => 5,
            'onu' => 2,
        ], array_map(static fn (DownloadedList|ListException $result): int|string => $result instanceof DownloadedList ? $result->records : $result::class, $results));
        $this->assertSame(['69-csd-sin-efectos.csv', '69-firmes.csv', '69-no-localizados.csv', 'onu.xml'], $files);
    }

    public function testDownloadAllTakesItsOwnResultAsThePreviousOne(): void
    {
        $previous = [PublishedList::NotLocated->value => $this->previousDownload(), PublishedList::FirmDebts->value => new DownloadException('404')];
        $folder = $this->destination . '-folder';
        mkdir($folder);

        $results = (new ListDownloader($this->clientByFile(['Firmes.csv' => new Response(200, [], self::listWith(1))])))
            ->downloadAll([PublishedList::FirmDebts], $folder, previous: $previous);

        unlink($folder . '/69-firmes.csv');
        rmdir($folder);
        $this->assertInstanceOf(DownloadedList::class, $results['69-firmes']);
    }

    public function testDownloadAllWithProblemsBeforeTheRequest(): void
    {
        $results = (new ListDownloader($this->clientByFile(['Firmes.csv' => new Response(200, [], self::listWith(1))])))
            ->downloadAll([PublishedList::Convictions, PublishedList::FirmDebts], $this->destination . '-folder', ['69-sentencias' => 'https://']);

        $this->assertContainsOnlyInstancesOf(DownloadException::class, $results);
        $this->assertStringContainsString('is not valid', $results['69-sentencias']->getMessage());
        $this->assertStringContainsString('does not exist', $results['69-firmes']->getMessage());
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
        } catch (UnreadableListException $exception) {
            $this->assertStringEqualsFile($this->destination, 'last good copy');
            $this->assertStringContainsString("downloaded from {$list->url()}", $exception->getMessage());
            $this->assertStringNotContainsString('.part', $exception->getMessage());
        }
    }

    #[TestWith([100, 49])]
    #[TestWith([7, 3])]
    public function testAListWithLessThanHalfOfTheRecordsDoesNotReplaceTheLastGoodCopy(int $previous, int $records): void
    {
        $complete = self::listWith($previous);
        file_put_contents($this->destination, $complete);
        $client = $this->clientWith(new Response(200, [], self::listWith($records)));

        try {
            (new ListDownloader($client))->download(PublishedList::NotLocated, $this->destination);
            $this->fail("A list with $records of $previous records was accepted");
        } catch (ShrunkenListException $exception) {
            $this->assertMatchesRegularExpression("/ $records records .* has $previous/", $exception->getMessage());
            $this->assertStringContainsString('new ListDownloader(minimumRatio: 0)', $exception->getMessage());
            $this->assertStringEqualsFile($this->destination, $complete);
        }
    }

    public function testAListWithHalfOfTheRecordsReplacesTheLastCopy(): void
    {
        file_put_contents($this->destination, self::listWith(100));
        $client = $this->clientWith(new Response(200, [], self::listWith(50)));

        $this->assertSame(50, (new ListDownloader($client))->download(PublishedList::NotLocated, $this->destination)->records);
    }

    #[TestWith([100, 80, 0.8])]
    #[TestWith([10, 7, 0.7])]
    #[TestWith([100, 1, 0.0])]
    public function testAListCanShrinkUpToTheLimit(int $previous, int $records, float $minimumRatio): void
    {
        file_put_contents($this->destination, self::listWith($previous));
        $client = $this->clientWith(new Response(200, [], self::listWith($records)));

        $downloaded = (new ListDownloader($client, $minimumRatio))->download(PublishedList::NotLocated, $this->destination);

        $this->assertSame($records, $downloaded->records);
    }

    public function testDoesNotFollowARedirectionWithoutHttps(): void
    {
        $downloader = new ListDownloader();
        $this->answer($downloader, new Response(302, ['Location' => 'http://www.sat.gob.mx/No_localizados.csv']), new Response(200, [], self::listWith(10)));

        try {
            $downloader->download(PublishedList::NotLocated, $this->destination);
            $this->fail('It was followed');
        } catch (DownloadException) {
            $this->assertStringEqualsFile($this->destination, 'last good copy');
        }
    }

    public function testYourClientDecidesWhichRedirectionsToFollow(): void
    {
        $client = new Client(['allow_redirects' => false, 'handler' => HandlerStack::create(new MockHandler([
            new Response(302, ['Location' => 'https://nuevo.example/No_localizados.csv']),
            new Response(200, [], self::listWith(10)),
        ]))]);

        $this->expectException(UnreadableListException::class);
        (new ListDownloader($client))->download(PublishedList::NotLocated, $this->destination);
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

    private function previousDownload(): DownloadedList
    {
        $response = new Response(200, ['ETag' => '"v1"', 'Last-Modified' => 'Wed, 16 Dec 2026 15:24:28 GMT'], self::listWith(10));

        return (new ListDownloader($this->clientWith($response)))->download(PublishedList::NotLocated, $this->destination);
    }

    /** @param array<string, mixed> $changes */
    private function with(DownloadedList $downloaded, array $changes): DownloadedList
    {
        /** @phpstan-ignore argument.type */
        return new DownloadedList(...array_merge(get_object_vars($downloaded), $changes));
    }

    private function recordingClient(Response $response): Client
    {
        $stack = HandlerStack::create(new MockHandler([$response]));
        $stack->push(Middleware::mapRequest(fn (RequestInterface $request): RequestInterface => $this->requests[] = $request));

        return new Client(['handler' => $stack]);
    }

    /** @param array<string, Response> $responses by the name of the file in the address */
    private function clientByFile(array $responses): Client
    {
        return new Client(['handler' => HandlerStack::create(
            static fn (RequestInterface $request, array $options): PromiseInterface => (new MockHandler([$responses[basename($request->getUri()->getPath())]]))($request, $options),
        )]);
    }

    private static function listWith(int $records): string
    {
        return "RFC,RAZON SOCIAL,SUPUESTO\r\n" . str_repeat("INV010203GH5,INVENTADA SA DE CV,NO LOCALIZADOS\r\n", $records);
    }
}
