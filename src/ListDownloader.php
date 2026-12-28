<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\DownloadException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use DateTimeImmutable;
use DateTimeZone;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;

final class ListDownloader
{
    public function __construct(
        private readonly ClientInterface $client = new Client([RequestOptions::CONNECT_TIMEOUT => 10, RequestOptions::TIMEOUT => 180]),
    ) {
    }

    /**
     * Downloads a list into $destination. The new file is read completely before replacing the previous one,
     * so an error page or a cut file never overwrites the last good copy.
     *
     * @param string|null $url use it when SAT moved the file, see SatPublicationPage
     * @throws DownloadException
     * @throws UnreadableListException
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
}
