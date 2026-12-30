<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Console;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\UnreadableListException;
use CumplimientoAbierto\ListasPublicasPld\Matcher;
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
            foreach ($matches as $subject => $matchesOfSubject) {
                foreach ($matchesOfSubject as $match) {
                    $found = new Found((int) $subject, $list, $date, $match);
                    $match->isAnotherAge ? $this->discarded[] = $found : $this->found[] = $found;
                }
            }
        }
    }
}
