<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

/**
 * An address as the source writes it: what it does not say is empty, and many only have the country.
 */
final readonly class Address
{
    public function __construct(
        public string $street = '',
        public string $city = '',
        public string $state = '',
        public string $postalCode = '',
        public string $country = '',
    ) {
    }
}
