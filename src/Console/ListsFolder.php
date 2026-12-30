<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Console;

use CumplimientoAbierto\ListasPublicasPld\DownloadedList;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\DownloadException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\ListException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use CumplimientoAbierto\ListasPublicasPld\PartialFile;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use DateTimeImmutable;
use ReflectionClass;
use Throwable;

/**
 * The folder with the lists, and what is known about each download.
 *
 * @internal
 */
final class ListsFolder
{
    public const DEFAULT = 'listas';

    private const STATE = 'estado.dat';

    /** @var array<string, DownloadedList> by PublishedList value */
    private array $downloads = [];

    /** @var array<string, DateTimeImmutable> when the source was last asked, by PublishedList value */
    private array $checkedAt = [];

    public function __construct(public readonly string $path)
    {
        $file = "$path/" . self::STATE;
        $state = null;
        if (is_file($file)) {
            try {
                $allowed = [DownloadedList::class, PublishedList::class, DateTimeImmutable::class];
                $state = @unserialize((string) file_get_contents($file), ['allowed_classes' => $allowed]);
            } catch (Throwable) {
                $state = null; // damaged: the lists are there, they are only downloaded completely the next time
            }
        }

        foreach (is_array($state) ? $state : [] as $key => $saved) {
            [$download, $checkedAt] = is_array($saved) && 2 === count($saved) ? array_values($saved) : [null, null];
            // another version could have saved other properties
            $isWhole = $download instanceof DownloadedList && count(get_object_vars($download)) === count((new ReflectionClass($download))->getProperties());
            if (is_string($key) && $isWhole && $checkedAt instanceof DateTimeImmutable) {
                $this->downloads[$key] = $download;
                $this->checkedAt[$key] = $checkedAt;
            }
        }
    }

    public function pathOf(PublishedList $list): string
    {
        return "{$this->path}/{$list->fileName()}";
    }

    public function has(PublishedList $list): bool
    {
        return is_file($this->pathOf($list));
    }

    /** Whether a file is, or would be, one of the lists or the state */
    public function owns(string $file): bool
    {
        $names = [self::STATE, ...array_map(static fn (PublishedList $list): string => $list->fileName(), PublishedList::cases())];

        // Windows ignores the dots at the end, and a file can also have a short name
        $name = rtrim(strtolower(basename(realpath($file) ?: $file)), '. ');

        return realpath(dirname($file)) === realpath($this->path) && in_array($name, $names, true);
    }

    /** What to run to have these lists here, or all of them */
    public function downloadCommand(PublishedList ...$lists): string
    {
        // in Windows, a backslash before the quote would be part of the text
        $path = preg_replace('/\\\\$/', '/', $this->path);
        $folder = self::DEFAULT === $this->path ? [] : ["--carpeta=\"$path\""];

        return implode(' ', [ListasPld::COMMAND . ' descargar', ...array_column($lists, 'value'), ...$folder]);
    }

    /** @return array<string, DownloadedList> as ListDownloader::downloadAll() takes them */
    public function previous(): array
    {
        return $this->downloads;
    }

    /**
     * The one declared inside the file, or when the source replaced it. Null when it is not known.
     *
     * @throws UnreadableListException
     */
    public function dateOf(PublishedList $list): ?DateTimeImmutable
    {
        return $list->reader()->updatedAt($this->pathOf($list)) ?? $this->downloads[$list->value]->modifiedAt ?? null;
    }

    /** @param list<PublishedList> $lists */
    public function oldestCheck(array $lists): ?DateTimeImmutable
    {
        $dates = array_intersect_key($this->checkedAt, array_flip(array_column($lists, 'value')));

        return count($dates) === count($lists) && [] !== $dates ? min($dates) : null;
    }

    /**
     * The ones that failed keep what was known about their copy.
     *
     * @param array<string, DownloadedList|ListException> $results
     * @throws DownloadException
     */
    public function save(array $results, DateTimeImmutable $checkedAt): void
    {
        foreach ($results as $key => $result) {
            if ($result instanceof DownloadedList) {
                $this->downloads[$key] = $result;
                $this->checkedAt[$key] = $checkedAt;
            }
        }

        $state = [];
        foreach ($this->downloads as $key => $download) {
            $state[$key] = [$download, $this->checkedAt[$key]];
        }

        $partial = new PartialFile("{$this->path}/" . self::STATE);
        try {
            if (false === @file_put_contents($partial->path, serialize($state))) {
                throw new DownloadException("Unable to write {$partial->path}");
            }
            $partial->replaceDestination();
        } finally {
            $partial->delete();
        }
    }
}
