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
     */
    public function __construct(
        public PublishedList $list,
        public string $path,
        public string $url,
        public int $records,
        public ?DateTimeImmutable $updatedAt,
        public ?DateTimeImmutable $modifiedAt,
    ) {
    }
}
