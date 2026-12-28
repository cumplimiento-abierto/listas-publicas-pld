<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Robustness;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\ListException;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use ErrorException;
use PHPUnit\Framework\Attributes\TestWith;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Throwable;

/**
 * Damages the test files at random, always in the same way: a reader can only end well or throw a ListException.
 */
final class DamagedListTest extends TestCase
{
    private const CASES = 1_000;

    /** What has a meaning in a CSV or in an XML, and bytes that are not valid UTF-8 */
    private const PIECES = [
        '"', ',', "\n", "\r", "\0", '\\', '<', '>', '&', '/', '=', ']]>', '<![CDATA[', '<!--', '<?', '&#0;', '&nada;', '<a>', '</a>',
        "\xEF\xBB\xBF", "\xFF\xFE", "\xC3", "\xE2\x82", "\xF0\x9F\x98\x80", "\x81", '99/99/9999', '-1', '',
    ];

    private const VALUES = [
        '', ' ', '0', '-1', '99999999999999999999', '99/99/9999', '02/31/2026', '0000-00-00', '2026-13-45T', '12/18/2026 ?', 'Individual', 'Entity',
        'Vessel', 'RFC', 'C.U.R.P.', 'weak', 'EXACT', 'ñandú', '&#x1F600;', '&amp;', '&lt;a&gt;', '<a>1</a>', '<![CDATA[<b>]]>', '<!-- 1 -->',
    ];

    #[TestWith([PublishedList::Article69B, 'article-69b.csv'])]
    #[TestWith([PublishedList::NotLocated, 'not-located.csv'])]
    #[TestWith([PublishedList::RevokedSeals, 'revoked-seals.csv'])]
    #[TestWith([PublishedList::OfacSdn, 'ofac.xml'])]
    #[TestWith([PublishedList::UnitedNations, 'un.xml'])]
    public function testOnlyThrowsListExceptions(PublishedList $list, string $file): void
    {
        $contents = self::fileContents($file);
        $path = (string) tempnam(sys_get_temp_dir(), 'pld');
        $failures = [];
        set_error_handler(static fn (int $level, string $message): bool => 0 !== (error_reporting() & $level)
            && throw new ErrorException($message, severity: $level));

        try {
            for ($seed = 1; $seed <= self::CASES; $seed++) {
                $random = new Randomizer(new Mt19937($seed));
                $damaged = str_starts_with($contents, '<') && 0 === $seed % 2 ? $this->damageValues($contents, $random) : $this->damage($contents, $random);
                file_put_contents($path, $damaged);
                $reader = $list->reader();
                foreach (['updatedAt()' => fn () => $reader->updatedAt($path), 'read()' => fn () => iterator_count($reader->read($path))] as $name => $read) {
                    $error = $this->errorOf($read);
                    if (null !== $error) {
                        $failures[$error] ??= "$name with the seed $seed";
                    }
                }
            }
        } finally {
            restore_error_handler();
            unlink($path);
        }

        $this->assertSame([], $failures, 'The first seed that causes each error');
    }

    private function errorOf(callable $read): ?string
    {
        try {
            $read();
        } catch (ListException) {
            return null;
        } catch (Throwable $exception) {
            return $exception::class . ': ' . $exception->getMessage();
        }

        return null;
    }

    private function damage(string $contents, Randomizer $random): string
    {
        for ($times = $random->getInt(1, 5); $times > 0; $times--) {
            $length = strlen($contents);
            $start = $random->getInt(0, $length);
            $size = min($random->getInt(0, 200), $length - $start);
            $contents = match ($random->getInt(0, 4)) {
                0 => substr($contents, 0, $start), // cut
                1 => substr_replace($contents, '', $start, $size), // without a piece
                2 => substr_replace($contents, substr($contents, $start, $size), $random->getInt(0, $length), 0), // with a piece twice
                3 => substr_replace($contents, $random->getBytes($random->getInt(1, 20)), $start, $size),
                default => substr_replace($contents, self::PIECES[$random->getInt(0, count(self::PIECES) - 1)], $start, $random->getInt(0, 1)),
            };
        }

        return $contents;
    }

    /** Almost any other damage leaves an XML that cannot be read: this one stays well-formed */
    private function damageValues(string $xml, Randomizer $random): string
    {
        return (string) preg_replace_callback('~<(\w+)>([^<]*)</\1>~', fn (array $element): string => match ($random->getInt(0, 9)) {
            0 => '',
            1 => $element[0] . $element[0],
            2, 3 => "<$element[1]>" . self::VALUES[$random->getInt(0, count(self::VALUES) - 1)] . "</$element[1]>",
            default => $element[0],
        }, $xml);
    }
}
