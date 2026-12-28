<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\DownloadException;
use DOMDocument;
use DOMElement;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;

/**
 * The SAT page that links to the lists. In 2026 SAT moved the files and left the old addresses online with
 * outdated content: comparing against this page is the only way to notice it.
 */
final class SatPublicationPage
{
    public const URL = 'https://www.sat.gob.mx/minisitio/DatosAbiertos/contribuyentes_publicados.html';

    public function __construct(
        private readonly ClientInterface $client = new Client([RequestOptions::CONNECT_TIMEOUT => 10, RequestOptions::TIMEOUT => 60]),
        private readonly string $url = self::URL,
    ) {
    }

    /**
     * @return array<string, string> current address of each list, by PublishedList value. A list that is not
     * linked by the page is not included.
     * @throws DownloadException
     */
    public function links(): array
    {
        try {
            $html = (string) $this->client->request('GET', $this->url, [RequestOptions::HTTP_ERRORS => true])->getBody();
        } catch (GuzzleException $exception) {
            throw new DownloadException("Unable to download {$this->url}: {$exception->getMessage()}", previous: $exception);
        }

        $names = [];
        foreach (PublishedList::cases() as $list) {
            $names[strtolower(basename($list->url()))] = $list->value;
        }

        $links = [];
        foreach ($this->anchors($html) as $href) {
            $name = strtolower(basename((string) parse_url($href, PHP_URL_PATH)));
            if (isset($names[$name]) && str_starts_with($href, 'https://')) {
                $links[$names[$name]] ??= $href;
            }
        }

        return $links;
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
