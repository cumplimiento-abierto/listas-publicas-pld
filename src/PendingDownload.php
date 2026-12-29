<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\DownloadException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\ShrunkenListException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use DateTimeImmutable;
use DateTimeZone;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\RequestOptions;
use Psr\Http\Message\ResponseInterface;

/**
 * One list on its way to its destination: what to ask for, and what to do with the answer.
 *
 * @internal
 */
final class PendingDownload
{
    private const HTTP_DATE = 'D, d M Y H:i:s \G\M\T';

    public readonly Uri $url;

    private readonly PartialFile $partial;

    /** Of the copy in the destination, null when there is none */
    private readonly ?string $currentHash;

    /** Only if it describes the copy in the destination */
    private readonly ?DownloadedList $previous;

    /** @throws DownloadException */
    public function __construct(
        private readonly PublishedList $list,
        private readonly string $destination,
        ?string $url,
        ?DownloadedList $previous,
        private readonly float $minimumRatio,
    ) {
        try {
            $this->url = new Uri($url ?? $list->url());
        } catch (MalformedUriException $exception) {
            throw new DownloadException("The address $url is not valid", previous: $exception);
        }

        $this->partial = new PartialFile($destination);
        $this->currentHash = is_file($destination) ? self::hash($destination) : null;
        $isTheCopy = $previous?->list === $list && $previous->url === (string) $this->url && $previous->hash === $this->currentHash;
        $this->previous = $isTheCopy ? $previous : null;
    }

    /** @return array{sink: string, http_errors: bool, allow_redirects: array{protocols: non-empty-list<string>}, headers: array<string, string>} for Guzzle */
    public function options(): array
    {
        return [
            RequestOptions::SINK => $this->partial->path,
            RequestOptions::HTTP_ERRORS => true,
            RequestOptions::ALLOW_REDIRECTS => ['protocols' => ['https']],
            RequestOptions::HEADERS => array_filter([
                'If-None-Match' => $this->previous?->etag,
                'If-Modified-Since' => $this->previous?->modifiedAt?->setTimezone(new DateTimeZone('UTC'))->format(self::HTTP_DATE),
            ]),
        ];
    }

    /**
     * Replaces the copy in the destination, if the new file is a complete list.
     *
     * @throws DownloadException
     * @throws ShrunkenListException
     * @throws UnreadableListException
     */
    public function finish(ResponseInterface $response): DownloadedList
    {
        if (304 === $response->getStatusCode() && null !== $this->previous) {
            return $this->result($this->previous->records, $this->previous->updatedAt, $this->previous->modifiedAt, $this->previous->hash, $this->previous->etag);
        }

        $reader = $this->list->reader();
        try {
            $records = iterator_count($reader->read($this->partial->path));
        } catch (UnreadableListException $exception) {
            // the partial file will not be there: say where it came from
            throw new UnreadableListException(str_replace($this->partial->path, "downloaded from {$this->url}", $exception->getMessage()), previous: $exception);
        }
        if (0 === $records) {
            throw new UnreadableListException("The file downloaded from {$this->url} has no records");
        }

        $hash = self::hash($this->partial->path);
        $previous = $hash === $this->currentHash ? 0 : $this->countPrevious($reader);
        if ($previous > 0 && $records / $previous < $this->minimumRatio) {
            throw new ShrunkenListException(
                "The file downloaded from {$this->url} has $records records and the copy in {$this->destination} has $previous: it may be cut. "
                . 'If the list did shrink, accept it with new ListDownloader(minimumRatio: 0)',
            );
        }

        $updatedAt = $reader->updatedAt($this->partial->path);
        $modifiedAt = DateTimeImmutable::createFromFormat(self::HTTP_DATE, $response->getHeaderLine('Last-Modified'), new DateTimeZone('UTC')) ?: null;
        $this->partial->replaceDestination();

        return $this->result($records, $updatedAt, $modifiedAt, $hash, $response->getHeaderLine('ETag') ?: null);
    }

    public function deletePartial(): void
    {
        $this->partial->delete();
    }

    private function result(int $records, ?DateTimeImmutable $updatedAt, ?DateTimeImmutable $modifiedAt, string $hash, ?string $etag): DownloadedList
    {
        return new DownloadedList(
            $this->list,
            $this->destination,
            (string) $this->url,
            $records,
            $updatedAt,
            $modifiedAt,
            $hash,
            $hash !== $this->currentHash,
            $etag,
        );
    }

    /** Without a copy, or with one that is not a list, there is nothing to compare with */
    private function countPrevious(ListReader $reader): int
    {
        try {
            return 0.0 === $this->minimumRatio ? 0 : iterator_count($reader->read($this->destination));
        } catch (UnreadableListException) {
            return 0;
        }
    }

    /**
     * The UN generates its file every night, even if nothing changed: the date is an attribute of the first element.
     *
     * @throws DownloadException
     */
    private static function hash(string $path): string
    {
        $file = @fopen($path, 'rb');
        if (false === $file) {
            throw new DownloadException("Unable to read $path");
        }

        $context = hash_init('sha256');
        hash_update($context, (string) preg_replace('/\sdateGenerated=("[^"]*"|\'[^\']*\')/', '', (string) fread($file, 8192), 1));
        hash_update_stream($context, $file);
        fclose($file);

        return hash_final($context);
    }
}
