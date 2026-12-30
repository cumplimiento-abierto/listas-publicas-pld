<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Console;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\DownloadException;
use CumplimientoAbierto\ListasPublicasPld\PartialFile;

/**
 * The CSV with the matches: the columns of the client, and what is needed to review each one.
 *
 * @internal
 */
final class MatchesFile
{
    private const HEADER = [
        'Renglón', 'Lista', 'Fecha de la lista', 'Coincide por', 'Fuerza', 'Nombre en la lista', 'También conocido como',
        'RFC en la lista', 'Nacimiento en la lista', 'Situación', 'Desde', 'Registro', 'Ficha oficial',
    ];

    /**
     * @param list<Found> $matches
     * @throws UsageException
     */
    public static function write(string $path, ClientsFile $clients, array $matches): void
    {
        try {
            $partial = new PartialFile($path);
        } catch (DownloadException) {
            throw new UsageException('No existe la carpeta "' . dirname($path) . '"');
        }

        try {
            $file = @fopen($partial->path, 'wb');
            if (false === $file) {
                throw new UsageException("No se pudo escribir \"$path\"");
            }

            fwrite($file, "\u{FEFF}"); // without it, Excel does not read the accents
            $isWritten = self::put($file, [...$clients->header, ...self::HEADER], $clients->separator);
            foreach ($matches as $found) {
                $row = array_pad(array_slice($clients->rows[$found->key], 0, count($clients->header)), count($clients->header), '');
                $isWritten = self::put($file, [...$row, ...self::details($found)], $clients->separator) && $isWritten;
            }
            if (! fclose($file) || ! $isWritten) {
                throw new UsageException("No se pudo escribir \"$path\": revisa que haya espacio en el disco");
            }

            $partial->replaceDestination();
        } catch (DownloadException) {
            throw new UsageException("No se pudo escribir \"$path\": ¿lo tienes abierto en Excel?");
        } finally {
            $partial->delete();
        }
    }

    /** @return list<string> */
    private static function details(Found $found): array
    {
        $details = new MatchDetails($found);

        return array_map(static fn (string $value): string => '' === $value ? Text::EMPTY : $value, [
            (string) $found->key,
            Text::list($found->list),
            Text::date($found->listDate),
            $details->reason . ($found->match->isAnotherAge ? ', pero nació en otro año' : ''),
            (string) $details->strength,
            $details->name,
            $details->matchedName === $details->name ? '' : $details->matchedName,
            $details->rfc,
            $details->births,
            $details->situation,
            $details->since,
            $details->id,
            $details->url,
        ]);
    }

    /**
     * So nothing runs as a formula when the file is opened in Excel. Numbers and phones, such as "+52 55", stay as they are.
     * Excel can use another separator, and what follows it would be the start of a cell. There, a sign is only a formula if it calls something.
     */
    private static function cell(string $value): string
    {
        return preg_replace(
            [
                '/^(?=[\p{C}\p{Z}"]*+[+\-＋－][\d\s.,()+\-]*+.)/su',
                '/(^|[,;\t\r\n])(?=(?:(?![\t\r\n])[\p{C}\p{Z}"])*+(?:[=＝@＠]|[+\-＋－][^,;\t\r\n]*(?:[|!]|\pL\()))/u',
            ],
            ["'", "$1'"],
            $value,
        ) ?? "'$value";
    }

    /**
     * @param resource $file
     * @param list<string> $row
     */
    private static function put($file, array $row, string $separator): bool
    {
        return false !== fputcsv($file, array_map(self::cell(...), $row), $separator, '"', '', "\r\n");
    }
}
