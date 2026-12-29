<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Tests\Sources;

use CumplimientoAbierto\ListasPublicasPld\DownloadedList;
use CumplimientoAbierto\ListasPublicasPld\ListDownloader;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use CumplimientoAbierto\ListasPublicasPld\RetryHandler;
use CumplimientoAbierto\ListasPublicasPld\SatPublicationPage;
use CumplimientoAbierto\ListasPublicasPld\SatReader;
use CumplimientoAbierto\ListasPublicasPld\Tests\TestCase;
use GuzzleHttp\Client;
use GuzzleHttp\RequestOptions;
use GuzzleHttp\TransferStats;
use PHPUnit\Framework\Attributes\TestWith;
use ReflectionAttribute;
use ReflectionMethod;

/**
 * Uses the network: checks that the sources are still where the library looks for them, and with the same format.
 */
final class PublishedListSourcesTest extends TestCase
{
    public function testSatPageLinksToTheKnownAddresses(): void
    {
        $known = [];
        foreach (PublishedList::cases() as $list) {
            if ($list->reader() instanceof SatReader) {
                $known[$list->value] = $list->url();
            }
        }

        $this->assertEquals($known, (new SatPublicationPage())->links(), 'SAT moved a file: the old address may stay online with outdated data');
    }

    /** @param int $minimum around half of the records on 2026-12-28: fewer of them is a cut file, or another list */
    #[TestWith([PublishedList::Article69B, 7_500])]
    #[TestWith([PublishedList::Article69BBis, 1])]
    #[TestWith([PublishedList::FirmDebts, 130_000])]
    #[TestWith([PublishedList::EnforceableDebts, 1_900])]
    #[TestWith([PublishedList::NotLocated, 26_000])]
    #[TestWith([PublishedList::CancelledDebts, 90_000])]
    #[TestWith([PublishedList::Convictions, 300])]
    #[TestWith([PublishedList::RevokedSeals, 30_000])]
    #[TestWith([PublishedList::ReducedFines, 53_000])]
    #[TestWith([PublishedList::ReducedSurcharges, 2])]
    #[TestWith([PublishedList::BankruptcyWaivers, 8])]
    #[TestWith([PublishedList::DecreeWaivers, 3])]
    #[TestWith([PublishedList::ReturnedInvestments, 36])]
    #[TestWith([PublishedList::NonFilingPublicEntities, 2_000])]
    #[TestWith([PublishedList::OfacSdn, 8_500])]
    #[TestWith([PublishedList::OfacConsolidated, 240])]
    #[TestWith([PublishedList::UnitedNations, 500])]
    public function testListIsPublished(PublishedList $list, int $minimum): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'pld');

        try {
            $this->assertGreaterThanOrEqual($minimum, (new ListDownloader())->download($list, $path)->records);
        } finally {
            unlink($path);
        }
    }

    public function testAListThatDidNotChangeIsNotDownloadedAgain(): void
    {
        $statuses = [];
        $downloader = new ListDownloader(new Client([
            'handler' => RetryHandler::create(),
            RequestOptions::TIMEOUT => 180,
            RequestOptions::ON_STATS => static function (TransferStats $stats) use (&$statuses): void {
                $statuses[] = $stats->getResponse()?->getStatusCode();
            },
        ]));
        $oneOfEachSource = [PublishedList::ReducedSurcharges, PublishedList::OfacConsolidated, PublishedList::UnitedNations];
        $folder = tempnam(sys_get_temp_dir(), 'pld') . '-folder';
        mkdir($folder);

        try {
            $first = array_filter($downloader->downloadAll($oneOfEachSource, $folder), static fn (object $result): bool => $result instanceof DownloadedList);
            $this->assertCount(3, $first);

            $statuses = [];
            $second = $downloader->downloadAll($oneOfEachSource, $folder, previous: $first);
        } finally {
            array_map(unlink(...), [substr($folder, 0, -7), ...glob("$folder/*") ?: []]);
            rmdir($folder);
        }

        $this->assertCount(3, array_keys($statuses, 304, true), 'A source stopped answering that its file did not change');
        foreach ($second as $result) {
            $this->assertInstanceOf(DownloadedList::class, $result);
            $this->assertFalse($result->changed);
        }
    }

    public function testEveryListIsChecked(): void
    {
        $method = new ReflectionMethod($this, 'testListIsPublished');
        $checked = array_map(static fn (ReflectionAttribute $test): mixed => $test->newInstance()->data()[0], $method->getAttributes(TestWith::class));

        $this->assertSame(PublishedList::cases(), $checked);
    }
}
