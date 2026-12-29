<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

/**
 * A passport, a national identity card, a company registration... as the source writes it.
 */
final readonly class IdentityDocument
{
    /**
     * @param string $type "Passport", "National ID No.", "Tax ID No."
     * @param string $country that issued it, empty if the source does not say it
     */
    public function __construct(
        public string $type,
        public string $number,
        public string $country = '',
    ) {
    }
}
