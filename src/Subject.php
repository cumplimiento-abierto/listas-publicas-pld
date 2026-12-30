<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

/**
 * The person or company to look for in the lists.
 */
final readonly class Subject
{
    /** @param int|null $birthYear rules out most of the people with the same name. By default, the one in the CURP or the RFC */
    public function __construct(
        public string $name,
        public bool $isIndividual,
        public ?int $birthYear = null,
        public ?string $rfc = null,
        public ?string $curp = null,
    ) {
    }

    /**
     * The RFC does not tell the century, so there can be two. None of them when it is not known.
     *
     * @return list<int>
     */
    public function birthYears(): array
    {
        if (! $this->isIndividual) {
            return [];
        }
        if (null !== $this->birthYear) {
            return [$this->birthYear];
        }

        $curp = MexicanId::birthYears((string) $this->curp);
        $rfc = MexicanId::birthYears((string) $this->rfc);

        // if they do not agree one of them is wrong, and there is no way to know which one
        return array_values(array_intersect($curp, $rfc) ?: [...$curp, ...$rfc]);
    }
}
