<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\DownloadException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\ShrunkenListException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use DateTimeImmutable;
use DateTimeZone;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;

final class ListDownloader
{
    /**
     * @param float $minimumRatio from 0 to 1: a new file with less than this part of the records of the copy it would replace
     * is rejected. In 2026 the list that shrank the most kept 69% of its records in eleven months. Use 0 to accept any.
     */
    public function __construct(
        private readonly ClientInterface $client = new Client([RequestOptions::CONNECT_TIMEOUT => 10, RequestOptions::TIMEOUT => 180]),
        private readonly float $minimumRatio = 0.8,
    ) {
    }

    /**
     * Downloads a list into $destination. The new file is read completely before replacing the previous one,
     * so an error page or a cut file never overwrites the last good copy.
     *
     * A cut XML is always noticed. A cut CSV looks like a shorter list, and is only noticed by comparing it with the
     * previous copy: the first time there is none, so check that DownloadedList::$records makes sense.
     *
     * @param string|null $url use it when SAT moved the file, see SatPublicationPage
     * @throws DownloadException
     * @throws UnreadableListException
     * @throws ShrunkenListException
     */
    public function download(PublishedList $list, string $destination, ?string $url = null): DownloadedList
    {
        $url ??= $list->url();
        $temporary = $destination . '.part';

        try {
            $response = $this->client->request('GET', $url, [
                RequestOptions::SINK => $temporary,
                RequestOptions::HTTP_ERRORS => true,
            ]);
            $reader = $list->reader();
            $records = iterator_count($reader->read($temporary));
            if (0 === $records) {
                throw new UnreadableListException("The file downloaded from $url has no records");
            }
            $previous = $this->countPrevious($reader, $destination);
            if ($records < floor($previous * $this->minimumRatio)) {
                throw new ShrunkenListException(
                    "The file downloaded from $url has $records records and the copy in $destination has $previous: it may be cut",
                );
            }
            $updatedAt = $reader->updatedAt($temporary);

            if (! rename($temporary, $destination)) {
                throw new DownloadException("Unable to write $destination");
            }
        } catch (GuzzleException $exception) {
            throw new DownloadException("Unable to download $url: {$exception->getMessage()}", previous: $exception);
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }

        $modifiedAt = DateTimeImmutable::createFromFormat(
            'D, d M Y H:i:s \G\M\T',
            $response->getHeaderLine('Last-Modified'),
            new DateTimeZone('UTC'),
        );

        return new DownloadedList($list, $destination, $url, $records, $updatedAt, $modifiedAt ?: null);
    }

    /** Without a copy, or with one that is not a list, there is nothing to compare with */
    private function countPrevious(ListReader $reader, string $path): int
    {
        try {
            return 0.0 === $this->minimumRatio ? 0 : iterator_count($reader->read($path));
        } catch (UnreadableListException) {
            return 0;
        }
    }
}
