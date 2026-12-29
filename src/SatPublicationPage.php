<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\DownloadException;
use DOMDocument;
use DOMElement;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use GuzzleHttp\RequestOptions;
use GuzzleHttp\TransferStats;
use Psr\Http\Message\UriInterface;

/**
 * The SAT page that links to the lists. In 2026 SAT moved the files and left the old addresses online with
 * outdated content: comparing against this page is the only way to notice it.
 */
final class SatPublicationPage
{
    public const URL = 'https://www.sat.gob.mx/minisitio/DatosAbiertos/contribuyentes_publicados.html';

    /** Where SAT has its files */
    public const HOSTS = ['sat.gob.mx', 'wu1agsprosta001.blob.core.windows.net'];

    private readonly ClientInterface $client;

    /**
     * @param ClientInterface|null $client yours, for example with a proxy. Give it a RetryHandler to keep the retries
     * @param list<string> $hosts where the lists can be, including the subdomains. When SAT moves to another one, check
     * it and add it: [...SatPublicationPage::HOSTS, 'new.example']
     */
    public function __construct(
        ?ClientInterface $client = null,
        private readonly string $url = self::URL,
        private readonly array $hosts = self::HOSTS,
    ) {
        $this->client = $client ?? new Client([
            'handler' => RetryHandler::create(),
            RequestOptions::CONNECT_TIMEOUT => 10,
            RequestOptions::TIMEOUT => 60,
        ]);
    }

    /**
     * @return array<string, string> current address of each list, by PublishedList value. A list that is not
     * linked by the page is not included.
     * @throws DownloadException also when there is no list, or one is only linked without https or outside $hosts: leaving it
     * out would look like SAT did not move it
     */
    public function links(): array
    {
        try {
            $page = new Uri($this->url);
            $html = (string) $this->client->request('GET', $this->url, [
                RequestOptions::HTTP_ERRORS => true,
                RequestOptions::ALLOW_REDIRECTS => ['protocols' => ['https']],
                // the relative links depend on where the redirections end
                RequestOptions::ON_STATS => static function (TransferStats $stats) use (&$page): void {
                    $page = $stats->getEffectiveUri();
                },
            ])->getBody();
        } catch (GuzzleException | MalformedUriException $exception) {
            throw new DownloadException("Unable to download {$this->url}: {$exception->getMessage()}", previous: $exception);
        }

        $names = [];
        foreach (PublishedList::cases() as $list) {
            if ($list->reader() instanceof SatReader) {
                $names[strtolower(basename($list->url()))] = $list->value;
            }
        }

        $links = $rejected = [];
        foreach ($this->anchors($html) as $href) {
            try {
                $uri = UriResolver::resolve($page, new Uri($href));
            } catch (MalformedUriException) {
                continue;
            }

            $list = $names[strtolower(basename($uri->getPath()))] ?? null;
            if (null !== $list && $this->isTrusted($uri)) {
                $links[$list] ??= (string) $uri;
            } elseif (null !== $list) {
                $rejected[$list] ??= (string) $uri;
            }
        }

        $rejected = array_diff_key($rejected, $links);
        if ([] !== $rejected) {
            throw new DownloadException("{$this->url} links to addresses without https or outside the known hosts: " . implode(', ', $rejected));
        }
        if ([] === $links) {
            throw new DownloadException("{$this->url} does not link to any list: it may be under maintenance, or SAT moved them to another page");
        }

        return $links;
    }

    private function isTrusted(UriInterface $uri): bool
    {
        foreach ($this->hosts as $host) {
            if ('https' === $uri->getScheme() && str_ends_with('.' . $uri->getHost(), '.' . strtolower($host))) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function anchors(string $html): array
    {
        if ('' === $html) {
            return [];
        }

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return array_map(
            static fn (DOMElement $anchor): string => trim($anchor->getAttribute('href')),
            iterator_to_array($document->getElementsByTagName('a'), false),
        );
    }
}
