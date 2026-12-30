<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Console;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use CumplimientoAbierto\ListasPublicasPld\Matcher;
use CumplimientoAbierto\ListasPublicasPld\PartyMatch;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use CumplimientoAbierto\ListasPublicasPld\SatReader;

/**
 * Looks for many people and companies in many lists, and remembers where it could not.
 *
 * @internal
 */
final class ListSearch
{
    /** @var list<Found> in the order of the lists, the strongest of each one first */
    public array $found = [];

    /** @var list<Found> the same name, but born in another year */
    public array $discarded = [];

    /** @var list<PublishedList> */
    public array $searched = [];

    /** @var list<PublishedList> */
    public array $unreadable = [];

    /** @var list<PublishedList> of the SAT: they are only compared by RFC, and nobody has one */
    public array $withoutRfc = [];

    /**
     * @param array<int, Inquiry> $inquiries
     * @param list<PublishedList> $lists
     */
    public function __construct(ListsFolder $folder, array $inquiries, array $lists)
    {
        $subjects = [];
        $hasRfc = false;
        foreach ($inquiries as $key => $inquiry) {
            $hasRfc = $hasRfc || $inquiry->hasRfc();
            foreach ($inquiry->subjects() as $number => $subject) {
                $subjects["$key-$number"] = $subject;
            }
        }
        $matcher = new Matcher($subjects);

        foreach ($lists as $list) {
            $reader = $list->reader();
            if (! $hasRfc && $reader instanceof SatReader) {
                $this->withoutRfc[] = $list;
                continue;
            }

            try {
                $date = $folder->dateOf($list);
                $matches = $matcher->search($reader->read($folder->pathOf($list)));
            } catch (UnreadableListException) {
                $this->unreadable[] = $list;
                continue;
            }

            $this->searched[] = $list;
            foreach (self::strongest($matches) as [$key, $match]) {
                $found = new Found($key, $list, $date, $match);
                $match->isAnotherAge ? $this->discarded[] = $found : $this->found[] = $found;
            }
        }
    }

    /**
     * An inquiry can be many subjects, and all of them can match the same record: it counts once.
     *
     * @param array<array-key, non-empty-list<PartyMatch>> $matches by "inquiry-subject"
     * @return list<array{int, PartyMatch}> the inquiry and its match, the strongest first
     */
    private static function strongest(array $matches): array
    {
        $byRecord = [];
        foreach ($matches as $subject => $matchesOfSubject) {
            foreach ($matchesOfSubject as $match) {
                $record = (int) $subject . '-' . spl_object_id($match->party);
                if ($match->strength > ($byRecord[$record][1]->strength ?? -1)) {
                    $byRecord[$record] = [(int) $subject, $match];
                }
            }
        }
        usort($byRecord, static fn (array $a, array $b): int => $b[1]->strength <=> $a[1]->strength);

        return $byRecord;
    }
}
