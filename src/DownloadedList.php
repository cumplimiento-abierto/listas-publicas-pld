<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use DateTimeImmutable;

final readonly class DownloadedList
{
    /**
     * @param int $records people and companies, or rows in the lists of the SAT
     * @param DateTimeImmutable|null $updatedAt the date declared inside the file, not all of them have it
     * @param DateTimeImmutable|null $modifiedAt when the source replaced the file, from the Last-Modified header
     * @param string $hash SHA-256 of the file, without the date when the UN generated it: it only changes if the content does
     * @param bool $changed whether the content is different from the copy it replaced, true if there was none
     * @param string|null $etag how the source identifies this version of the file
     */
    public function __construct(
        public PublishedList $list,
        public string $path,
        public string $url,
        public int $records,
        public ?DateTimeImmutable $updatedAt,
        public ?DateTimeImmutable $modifiedAt,
        public string $hash,
        public bool $changed,
        public ?string $etag,
    ) {
    }
}
