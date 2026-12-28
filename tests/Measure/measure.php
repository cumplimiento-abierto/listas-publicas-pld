<?php

declare(strict_types=1);

use CumplimientoAbierto\ListasPublicasPld\Tests\Measure\MatcherMeasure;

require __DIR__ . '/../../vendor/autoload.php';

// the parties and the taxpayers are kept in memory, so the files can be deleted as soon as they are read
ini_set('memory_limit', '1G');

(new MatcherMeasure())->run();
