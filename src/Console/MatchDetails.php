<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Console;

use CumplimientoAbierto\ListasPublicasPld\MatchReason;
use CumplimientoAbierto\ListasPublicasPld\Taxpayer;

/**
 * What is needed to review a match, as text. What the list does not say is empty.
 *
 * @internal
 */
final readonly class MatchDetails
{
    public string $name;

    /** The name or alias that matched */
    public string $matchedName;

    public string $rfc;

    public string $situation;

    public string $since;

    public string $births;

    public string $reason;

    public int $strength;

    public string $id;

    public string $url;

    public function __construct(private Found $found)
    {
        $match = $found->match;
        $party = $match->party;
        $this->name = Text::clean($party->name);
        $this->matchedName = Text::clean($match->listedName);
        $this->reason = Text::reason($match->reason);
        $this->strength = $match->strength;

        if ($party instanceof Taxpayer) {
            $this->rfc = Text::clean($party->rfc);
            $this->situation = Text::clean($party->situation);
            $this->since = null === $party->since ? '' : Text::date($party->since);
            $this->births = $this->id = $this->url = '';

            return;
        }

        $this->rfc = Text::clean(implode(', ', $party->rfcs));
        $this->situation = $this->since = '';
        $this->births = Text::clean(implode(', ', $party->births));
        $this->id = Text::clean($party->id);
        $this->url = Text::clean((string) $party->url);
    }

    public function isSameId(): bool
    {
        return in_array($this->found->match->reason, [MatchReason::Rfc, MatchReason::Curp], true);
    }
}
