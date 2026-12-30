<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\RetryHandler;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

final class RetryHandlerTest extends TestCase
{
    /** @var list<mixed> in milliseconds */
    private array $delays = [];

    /** @return array<string, array{ResponseInterface|Throwable, int}> */
    public static function transientFailures(): array
    {
        return [
            'without connection' => [new ConnectException('cURL error 7: Failed to connect', new Request('GET', '/')), 1000],
            'slow to connect' => [new ConnectException('cURL error 28: Connection timed out after 10000 milliseconds', new Request('GET', '/')), 1000],
            'stopped halfway' => [new ConnectException('cURL error 28: Operation too slow. Less than 1024 bytes/sec transferred the last 60 seconds', new Request('GET', '/')), 1000],
            'cut after the headers' => [new BadResponseException('cURL error 18: transfer closed', new Request('GET', '/'), new Response()), 1000],
            'overloaded' => [new Response(503), 1000],
            'too many requests' => [new Response(429, ['Retry-After' => '30']), 30_000],
            'wait until a date' => [new Response(503, ['Retry-After' => 'Tue, 29 Dec 2026 10:00:00 GMT']), 1000],
        ];
    }

    #[DataProvider('transientFailures')]
    public function testRetriesATransientFailure(ResponseInterface|Throwable $failure, int $delay): void
    {
        $this->assertSame('list', (string) $this->client($failure, new Response(200, [], 'list'))->request('GET', '/')->getBody());
        $this->assertSame([0, $delay], $this->delays);
    }

    public function testWaitsLongerEachTimeUntilItGivesUp(): void
    {
        try {
            $this->client(...array_fill(0, 5, new Response(503)))->request('GET', '/');
            $this->fail('It did not give up');
        } catch (GuzzleException) {
            $this->assertSame([0, 1000, 2000, 4000], $this->delays);
        }
    }

    /** @return array<string, array{ResponseInterface|Throwable}> */
    public static function permanentFailures(): array
    {
        $request = new Request('GET', '/');

        return [
            'not found' => [new Response(404)],
            'asks to wait an hour' => [new Response(503, ['Retry-After' => '3600'])],
            'old store of certificates' => [new ConnectException('cURL error 60: SSL certificate problem', $request)],
            'did not finish on time' => [new ConnectException('cURL error 28: Operation timed out after 180000 milliseconds', $request)],
            'did not finish on time without cURL' => [new BadResponseException('Timed out while transferring the response body', $request, new Response())],
            'request not valid' => [new RequestException('The scheme is not supported', $request)],
        ];
    }

    #[DataProvider('permanentFailures')]
    public function testDoesNotRetryAPermanentFailure(ResponseInterface|Throwable $failure): void
    {
        try {
            $this->client($failure, new Response())->request('GET', '/');
            $this->fail('It was retried');
        } catch (GuzzleException) {
            $this->assertSame([0], $this->delays);
        }
    }

    public function testGivesUpWhenASourceStops(): void
    {
        $mock = new MockHandler([new Response()]);
        $stack = RetryHandler::create();
        $stack->setHandler($mock);

        (new Client(['handler' => $stack, 'curl' => [CURLOPT_LOW_SPEED_TIME => 5]]))->request('GET', '/');

        $this->assertSame([CURLOPT_LOW_SPEED_TIME => 5, CURLOPT_LOW_SPEED_LIMIT => 1024], $mock->getLastOptions()['curl'] ?? null);
    }

    /** Guzzle 8 rejects the options of cURL in the other handlers */
    public function testDoesNotAddOptionsOfCurlToYourHandler(): void
    {
        $mock = new MockHandler([new Response()]);

        (new Client(['handler' => RetryHandler::create($mock)]))->request('GET', '/');

        $this->assertArrayNotHasKey('curl', $mock->getLastOptions());
    }

    private function client(ResponseInterface|Throwable ...$queue): Client
    {
        $mock = new MockHandler(array_values($queue));

        return new Client(['handler' => RetryHandler::create(function (RequestInterface $request, array $options) use ($mock): PromiseInterface {
            $this->delays[] = $options['delay'] ?? 0;
            unset($options['delay']); // the mock would wait

            return $mock($request, $options);
        })]);
    }
}
