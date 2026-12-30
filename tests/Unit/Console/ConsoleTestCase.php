<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit\Console;

use CumplimientoAbierto\ListasPublicasPld\Console\ListasPld;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use CumplimientoAbierto\ListasPublicasPld\SatPublicationPage;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\Console\Tester\ApplicationTester;
use Throwable;

abstract class ConsoleTestCase extends TestCase
{
    protected string $folder;

    protected string $display = '';

    /** @var array<string, RequestInterface> the last one to each address */
    protected array $requests = [];

    protected function setUp(): void
    {
        $this->folder = str_replace('\\', '/', sys_get_temp_dir()) . '/listas-pld-' . bin2hex(random_bytes(8));
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        $this->assertSame([], glob("{$this->folder}/*.part"));
        array_map(unlink(...), array_filter(glob("{$this->folder}/*") ?: [], is_file(...)));
        rmdir($this->folder);
    }

    /** The invented files, as if they were downloaded */
    protected function copyLists(PublishedList ...$lists): void
    {
        foreach ($lists as $list) {
            copy(self::filePath(self::fileOf($list)), "{$this->folder}/{$list->fileName()}");
        }
    }

    /**
     * @param array<array-key, mixed> $input
     * @param list<string> $answers to what the command asks
     */
    protected function execute(string $command, array $input = [], ?Client $client = null, array $answers = []): int
    {
        $application = new ListasPld($client ?? new Client(['handler' => new MockHandler()]));
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);
        $tester->setInputs($answers);
        $code = $tester->run(['command' => $command, '--carpeta' => $this->folder, ...$input], ['interactive' => [] !== $answers, 'decorated' => false]);
        $this->display = (string) preg_replace('/\s+/', ' ', $tester->getDisplay());

        return $code;
    }

    /** @param array<string, Response|Throwable> $answers by address. The others are the page of SAT and the invented files */
    protected function clientFor(array $answers = []): Client
    {
        $page = '';
        foreach (PublishedList::cases() as $list) {
            $page .= "<a href=\"{$list->url()}\">Lista</a>";
            $answers[$list->url()] ??= new Response(200, ['ETag' => "\"{$list->value}\""], self::fileContents(self::fileOf($list)));
        }
        $answers[SatPublicationPage::URL] ??= new Response(200, [], $page);

        return new Client(['handler' => HandlerStack::create(function (RequestInterface $request, array $options) use ($answers): PromiseInterface {
            $url = (string) $request->getUri();
            $this->requests[$url] = $request;

            return (new MockHandler([$answers[$url] ?? new Response(404)]))($request, $options);
        })]);
    }

    private static function fileOf(PublishedList $list): string
    {
        return match ($list) {
            PublishedList::Article69B, PublishedList::Article69BBis => 'article-69b.csv',
            PublishedList::RevokedSeals => 'revoked-seals.csv',
            PublishedList::OfacSdn, PublishedList::OfacConsolidated => 'ofac.xml',
            PublishedList::UnitedNations => 'un.xml',
            default => 'not-located.csv',
        };
    }
}
