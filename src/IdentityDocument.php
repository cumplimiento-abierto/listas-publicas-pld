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
     * @param string $number empty if the UN only gives it inside $note
     * @param string $country that issued it, empty if the source does not say it
     * @param string $note only in the UN: "expired on 9 May 2010"
     */
    public function __construct(
        public string $type,
        public string $number,
        public string $country = '',
        public string $note = '',
    ) {
    }
}
