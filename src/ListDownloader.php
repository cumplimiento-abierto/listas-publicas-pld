<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\DownloadException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\ListException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\ShrunkenListException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Pool;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\RequestOptions;
use Psr\Http\Message\ResponseInterface;
use Throwable;

final class ListDownloader
{
    private const CONCURRENCY = 5;

    private readonly ClientInterface $client;

    /**
     * @param ClientInterface|null $client yours, for example with a proxy. Give it a RetryHandler to keep the retries
     * @param float $minimumRatio from 0 to 1: a new file with less than this part of the records of the copy it would replace
     * is rejected. Lists do shrink: 69-firmes kept 61% of its records in a year, and 69-exigibles 49% in five months of 2026.
     * Use 0 to accept any.
     */
    public function __construct(?ClientInterface $client = null, private readonly float $minimumRatio = 0.5)
    {
        $this->client = $client ?? new Client([
            'handler' => RetryHandler::create(),
            RequestOptions::CONNECT_TIMEOUT => 10,
            RequestOptions::TIMEOUT => 900, // the longest list has 60 MB: a slow connection needs its time
            ...self::giveUpIfItStops(),
        ]);
    }

    /**
     * Downloads a list into $destination. The new file is read completely before replacing the previous one,
     * so an error page or a cut file never overwrites the last good copy.
     *
     * A cut CSV is not noticed when the cut is in the last column or between two rows: it looks like a shorter list. Then it is
     * only noticed by comparing it with the previous copy: the first time there is none, so check that
     * DownloadedList::$records makes sense.
     *
     * @param string|null $url use it when SAT moved the file, see SatPublicationPage
     * @param DownloadedList|null $previous what the last download returned: if the source still has the same file, and the
     * copy in $destination is intact, it is not downloaded again
     * @throws DownloadException
     * @throws UnreadableListException
     * @throws ShrunkenListException
     */
    public function download(PublishedList $list, string $destination, ?string $url = null, ?DownloadedList $previous = null): DownloadedList
    {
        $download = new PendingDownload($list, $destination, $url, $previous, $this->minimumRatio);
        $result = $this->run([$list->value => $download])[$list->value];

        return $result instanceof ListException ? throw $result : $result;
    }

    /**
     * Downloads several lists at the same time into $folder, each one with its PublishedList::fileName(). When one fails,
     * its exception is its result and the others continue.
     *
     * @param iterable<PublishedList> $lists such as PublishedList::cases()
     * @param array<string, string> $urls by PublishedList value, as SatPublicationPage::links() returns them
     * @param array<string, DownloadedList|ListException> $previous what the last downloadAll() returned
     * @return array<string, DownloadedList|ListException> by PublishedList value
     */
    public function downloadAll(iterable $lists, string $folder, array $urls = [], array $previous = []): array
    {
        $failed = $downloads = [];
        foreach ($lists as $list) {
            $key = $list->value;
            $last = $previous[$key] ?? null;
            try {
                $downloads[$key] = new PendingDownload(
                    $list,
                    $folder . '/' . $list->fileName(),
                    $urls[$key] ?? null,
                    $last instanceof DownloadedList ? $last : null,
                    $this->minimumRatio,
                );
            } catch (DownloadException $exception) {
                $failed[$key] = $exception;
            }
        }

        return $failed + $this->run($downloads);
    }

    /**
     * Reads the files after all of them arrived: doing it before would stop the other transfers.
     *
     * @param array<string, PendingDownload> $downloads
     * @return array<string, DownloadedList|ListException>
     */
    private function run(array $downloads): array
    {
        $requests = array_map(
            fn (PendingDownload $download): callable => fn (): PromiseInterface => $this->client->requestAsync('GET', $download->url, $download->options()),
            $downloads,
        );

        try {
            $responses = Pool::batch($this->client, $requests, ['concurrency' => self::CONCURRENCY]);

            $results = [];
            foreach ($downloads as $key => $download) {
                try {
                    $results[$key] = $download->finish($this->responseOrFail($download, $responses[$key] ?? null));
                } catch (ListException $exception) {
                    $results[$key] = $exception;
                }
            }

            return $results;
        } finally {
            foreach ($downloads as $download) {
                $download->deletePartial();
            }
        }
    }

    /** @return array{curl?: array<int, int>} for Guzzle: less than 1 KB per second for 30 seconds is a failure, and it is retried */
    private static function giveUpIfItStops(): array
    {
        return extension_loaded('curl') ? ['curl' => [CURLOPT_LOW_SPEED_LIMIT => 1024, CURLOPT_LOW_SPEED_TIME => 30]] : [];
    }

    /** @throws DownloadException */
    private function responseOrFail(PendingDownload $download, mixed $result): ResponseInterface
    {
        if ($result instanceof ResponseInterface) {
            return $result;
        }

        $reason = $result instanceof Throwable ? $result : null;

        throw new DownloadException("Unable to download {$download->url}: {$reason?->getMessage()}", previous: $reason);
    }
}
