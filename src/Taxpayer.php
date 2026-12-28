<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use DateTimeImmutable;

/**
 * One row of a list. The same RFC can have more than one row: each one is a different procedure.
 */
final readonly class Taxpayer
{
    /** The RFC that SAT gives to the general public and to foreigners: they do not identify anybody */
    public const SHARED_RFC = ['XAXX010101000', 'XEXX010101000'];

    /**
     * @param string $situation as SAT writes it: "Definitivo", "NO LOCALIZADOS", "FRACCION X"
     * @param DateTimeImmutable|null $since most recent publication of that situation (DOF first), or CSD revocation date
     * @param array<string, string> $row every column of the row, by its header
     */
    public function __construct(
        public string $rfc,
        public string $name,
        public string $situation,
        public ?DateTimeImmutable $since,
        public array $row,
    ) {
    }

    public function isIndividual(): bool
    {
        return 13 === mb_strlen($this->rfc);
    }
}
