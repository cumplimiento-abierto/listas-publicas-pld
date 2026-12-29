<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld;

use DateTimeImmutable;

/**
 * SAT publishes each situation of a procedure on its page and in the DOF, sometimes more than once.
 */
final readonly class Article69BPublication
{
    public function __construct(
        public Article69BSituation $situation,
        public PublicationMedium $medium,
        public DateTimeImmutable $date,
    ) {
    }
}
