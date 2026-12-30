<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\DownloadException;

/**
 * Where a list is written until it is complete. It is in the folder of the destination, so replacing it is immediate,
 * and its name is unique, so two processes with the same destination do not write to the same file.
 *
 * @internal
 */
final class PartialFile
{
    /** In seconds. No download takes this long: the file was left by a process that was killed */
    private const ABANDONED_AFTER = 86_400;

    /** Every 0.1 seconds: reading the longest list takes around 3 */
    private const ATTEMPTS_ON_WINDOWS = 100;

    public readonly string $path;

    /** @throws DownloadException */
    public function __construct(private readonly string $destination)
    {
        if (! is_dir(dirname($destination))) {
            throw new DownloadException('The folder ' . dirname($destination) . ' does not exist');
        }

        $this->deleteAbandoned();
        $this->path = sprintf('%s.%s.part', $destination, bin2hex(random_bytes(8)));
    }

    /**
     * Windows does not replace a file while another process reads it: wait for it.
     *
     * @throws DownloadException
     */
    public function replaceDestination(): void
    {
        $attempts = 'Windows' === PHP_OS_FAMILY && is_file($this->destination) ? self::ATTEMPTS_ON_WINDOWS : 1;
        while (! @rename($this->path, $this->destination)) {
            if (0 === --$attempts) {
                throw new DownloadException("Unable to write {$this->destination}");
            }
            usleep(100_000);
        }
    }

    public function delete(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    private function deleteAbandoned(): void
    {
        $folder = dirname($this->destination);
        $pattern = '/^' . preg_quote(basename($this->destination), '/') . '\.[0-9a-f]{16}\.part$/D';
        foreach (scandir($folder) ?: [] as $name) {
            // silenced: another process can delete it at the same time
            if (1 === preg_match($pattern, $name) && @filemtime("$folder/$name") < time() - self::ABANDONED_AFTER) {
                @unlink("$folder/$name");
            }
        }
    }
}
