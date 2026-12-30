<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests;

use CumplimientoAbierto\ListasPublicasPld\ListDownloader;
use CumplimientoAbierto\ListasPublicasPld\SatPublicationPage;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use Psr\Http\Message\ResponseInterface;
use ReflectionProperty;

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

    /** For the client that $service made: without it, the test would go out to the Internet */
    protected function answer(ListDownloader|SatPublicationPage $service, ResponseInterface ...$responses): void
    {
        $client = (new ReflectionProperty($service, 'client'))->getValue($service);
        $this->assertInstanceOf(Client::class, $client);
        $stack = $client->getConfig('handler');
        $this->assertInstanceOf(HandlerStack::class, $stack);
        $stack->setHandler(new MockHandler(array_values($responses)));
    }

    protected function requestedUrl(): string
    {
        return (string) $this->handler->getLastRequest()?->getUri();
    }
}
