<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

/**
 * The person or company to look for in the lists.
 */
final readonly class Subject
{
    /** @param int|null $birthYear give it whenever you can: it rules out most of the people with the same name */
    public function __construct(
        public string $name,
        public bool $isIndividual,
        public ?int $birthYear = null,
        public ?string $rfc = null,
        public ?string $curp = null,
    ) {
    }
}
