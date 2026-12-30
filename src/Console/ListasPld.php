<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Console;

use Composer\InstalledVersions;
use GuzzleHttp\ClientInterface;
use Symfony\Component\Console\Application;

/**
 * What bin/listas-pld runs. Only its commands, their options and their exit codes are public.
 *
 * @internal
 */
final class ListasPld extends Application
{
    /** @param ClientInterface|null $client only for the tests */
    public function __construct(?ClientInterface $client = null)
    {
        parent::__construct('listas-pld', InstalledVersions::getPrettyVersion('cumplimiento-abierto/listas-publicas-pld') ?? '');

        $this->addCommand(new DownloadCommand($client));
        $this->addCommand(new SearchCommand());
        $this->addCommand(new CompareCommand());
    }
}
