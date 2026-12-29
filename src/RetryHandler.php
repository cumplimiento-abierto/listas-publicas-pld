<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use Closure;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * The handler of Guzzle, with up to three retries when a source fails for a moment, or stops halfway for a minute. The default
 * client already has it; use it in yours: new Client(['handler' => RetryHandler::create(), 'proxy' => '...'])
 */
final class RetryHandler
{
    private const MAX_RETRIES = 3;

    /** In seconds: a source that asks to wait longer is not failing for a moment */
    private const MAX_WAIT = 60;

    private const TRANSIENT_STATUS = [408, 429, 500, 502, 503, 504];

    /**
     * @param (callable(RequestInterface, array<array-key, mixed>): PromiseInterface<ResponseInterface, mixed>)|null $handler sends
     * the requests, instead of the one chosen by Guzzle. With yours, it is up to you to give up when a source stops
     * @return HandlerStack<callable(RequestInterface, array<array-key, mixed>): PromiseInterface<ResponseInterface, mixed>>
     */
    public static function create(?callable $handler = null): HandlerStack
    {
        $stack = HandlerStack::create($handler);
        $stack->push(Middleware::retry(self::shouldRetry(...), self::milliseconds(...)), 'retry');
        if (null === $handler && function_exists('curl_exec') && function_exists('curl_multi_exec')) { // Guzzle will use cURL
            $stack->push(self::giveUpIfItStops(...), 'stopped');
        }

        return $stack;
    }

    /**
     * Less than 1 KB per second for a minute is a failure. Some sources take a while to start answering.
     *
     * @param callable(RequestInterface, array<array-key, mixed>): PromiseInterface<ResponseInterface, mixed> $send
     * @return Closure(RequestInterface, array<array-key, mixed>): PromiseInterface<ResponseInterface, mixed>
     */
    private static function giveUpIfItStops(callable $send): Closure
    {
        return static fn (RequestInterface $request, array $options): PromiseInterface => $send(
            $request,
            ['curl' => (array) ($options['curl'] ?? []) + [CURLOPT_LOW_SPEED_LIMIT => 1024, CURLOPT_LOW_SPEED_TIME => 60]] + $options,
        );
    }

    private static function shouldRetry(int $retries, RequestInterface $request, ?ResponseInterface $response, mixed $reason): bool
    {
        if ($retries >= self::MAX_RETRIES) {
            return false;
        }
        if (null === $response) {
            return $reason instanceof Throwable && self::isTransient($reason);
        }

        return in_array($response->getStatusCode(), self::TRANSIENT_STATUS, true) && self::retryAfter($response) <= self::MAX_WAIT;
    }

    /**
     * Without connection, or cut after the headers. An old store of certificates will fail again, and a source that did not
     * finish on time would make everybody wait four times.
     */
    private static function isTransient(Throwable $reason): bool
    {
        return ($reason instanceof NetworkExceptionInterface || (method_exists($reason, 'getResponse') && null !== $reason->getResponse()))
            && 1 !== preg_match('/cURL error (60:|28: Operation timed out)|Timed out while (receiving|transferring)/', $reason->getMessage());
    }

    /** 1, 2 and 4 seconds, or what the source asks for */
    private static function milliseconds(int $retries, ?ResponseInterface $response): int
    {
        return 1000 * max(2 ** ($retries - 1), null === $response ? 0 : self::retryAfter($response));
    }

    private static function retryAfter(ResponseInterface $response): int
    {
        return (int) $response->getHeaderLine('Retry-After');
    }
}
