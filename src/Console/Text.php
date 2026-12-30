<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Console;

use CumplimientoAbierto\ListasPublicasPld\MatchReason;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use DateTimeImmutable;

/**
 * What whoever runs the commands reads.
 *
 * @internal
 */
final class Text
{
    public const EMPTY = '-';

    /** How many rows are shown at most */
    public const ROWS = 10;

    public static function list(PublishedList $list): string
    {
        return match ($list) {
            PublishedList::Article69B => 'SAT 69-B',
            PublishedList::Article69BBis => 'SAT 69-B Bis',
            PublishedList::FirmDebts => 'SAT 69, créditos firmes',
            PublishedList::EnforceableDebts => 'SAT 69, créditos exigibles',
            PublishedList::NotLocated => 'SAT 69, no localizados',
            PublishedList::CancelledDebts => 'SAT 69, créditos cancelados',
            PublishedList::Convictions => 'SAT 69, sentencias',
            PublishedList::RevokedSeals => 'SAT 69, sello digital sin efectos',
            PublishedList::ReducedFines => 'SAT 69, reducción de multas',
            PublishedList::ReducedSurcharges => 'SAT 69, reducción de recargos',
            PublishedList::BankruptcyWaivers => 'SAT 69, condonados en concurso mercantil',
            PublishedList::DecreeWaivers => 'SAT 69, condonados por decreto',
            PublishedList::ReturnedInvestments => 'SAT 69, retorno de inversiones',
            PublishedList::NonFilingPublicEntities => 'SAT 69, entes públicos omisos',
            PublishedList::OfacSdn => 'OFAC, SDN',
            PublishedList::OfacConsolidated => 'OFAC, consolidada',
            PublishedList::UnitedNations => 'ONU, consolidada',
        };
    }

    /** @param list<PublishedList> $lists */
    public static function lists(array $lists): string
    {
        return implode('; ', array_map(self::list(...), $lists));
    }

    public static function reason(MatchReason $reason): string
    {
        return match ($reason) {
            MatchReason::Rfc => 'Mismo RFC',
            MatchReason::Curp => 'Misma CURP',
            MatchReason::SameWords => 'Mismas palabras',
            MatchReason::PartOfName => 'Un nombre está dentro del otro',
            MatchReason::OneLetter => 'Una letra distinta',
        };
    }

    public static function date(?DateTimeImmutable $date): string
    {
        return $date?->format('d/m/Y') ?? self::EMPTY;
    }

    public static function count(int $count, string $one, string $many): string
    {
        return number_format($count) . ' ' . (1 === $count ? $one : $many);
    }

    /** @param list<int> $numbers of the rows. There can be thousands: only the first ones, unless all of them are asked for */
    public static function rows(array $numbers, bool $all = false): string
    {
        $shown = $all ? $numbers : array_slice($numbers, 0, self::ROWS);
        $others = count($numbers) - count($shown);
        $last = 0 === $others && count($shown) > 1 ? ' y ' . array_pop($shown) : '';

        return (1 === count($numbers) ? 'renglón ' : 'renglones ') . implode(', ', $shown) . $last . ($others > 0 ? " y $others más" : '');
    }

    /** The lists come from outside: without control characters, that could change what the terminal shows */
    public static function clean(string $text): string
    {
        return trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $text));
    }
}
