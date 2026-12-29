<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Unit;

use CumplimientoAbierto\ListasPublicasPld\PartialFile;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;

final class PartialFileTest extends TestCase
{
    public function testReplacesAFileThatAnotherProcessIsReading(): void
    {
        $destination = (string) tempnam(sys_get_temp_dir(), 'pld');
        $partial = new PartialFile($destination);
        file_put_contents($partial->path, 'new');
        $code = '$file = fopen($argv[1], "r"); echo "reading"; usleep(300000);';
        $reader = proc_open([PHP_BINARY, '-r', $code, $destination], [1 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($reader);

        try {
            $this->assertSame('reading', fread($pipes[1], 7));
            $partial->replaceDestination();
            $this->assertStringEqualsFile($destination, 'new');
        } finally {
            proc_close($reader);
            $partial->delete();
            unlink($destination);
        }
    }

    public function testDeletesOnlyWhatAKilledProcessLeft(): void
    {
        $destination = (string) tempnam(sys_get_temp_dir(), 'pld');
        $files = [
            'abandoned' => $destination . '.0123456789abcdef.part',
            'in use' => $destination . '.fedcba9876543210.part',
            'of somebody else' => $destination . '.notes.part',
        ];
        array_map(touch(...), $files, [time() - 90_000, time() - 3_600, time() - 90_000]);

        try {
            $partial = new PartialFile($destination);

            $this->assertSame(['in use', 'of somebody else'], array_keys(array_filter($files, is_file(...))));
            $this->assertSame(dirname($destination), dirname($partial->path));
        } finally {
            array_map(unlink(...), array_filter([$destination, ...array_values($files)], is_file(...)));
        }
    }
}
