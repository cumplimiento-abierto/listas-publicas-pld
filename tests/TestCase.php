<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use Psr\Http\Message\ResponseInterface;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    private MockHandler $handler;

    protected static function filePath(string $name): string
    {
        return __DIR__ . '/_files/' . $name;
    }

    protected static function fileContents(string $name): string
    {
        return (string) file_get_contents(self::filePath($name));
    }

    protected function clientWith(ResponseInterface $response): Client
    {
        $this->handler = new MockHandler([$response]);

        return new Client(['handler' => HandlerStack::create($this->handler)]);
    }

    protected function requestedUrl(): string
    {
        return (string) $this->handler->getLastRequest()?->getUri();
    }
}
