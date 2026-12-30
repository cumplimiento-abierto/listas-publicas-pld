<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Console;

use Composer\InstalledVersions;
use GuzzleHttp\ClientInterface;
use Symfony\Component\Console\Application;

/**
 * What bin/listas-pld runs. Only its commands, their options, their exit codes and the columns of
 * the matches are public.
 *
 * @internal
 */
final class ListasPld extends Application
{
    /** As Composer installs it, so that what the messages say can be copied */
    public const COMMAND = 'vendor' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'listas-pld';

    /** @param ClientInterface|null $client only for the tests */
    public function __construct(?ClientInterface $client = null)
    {
        parent::__construct('listas-pld', InstalledVersions::getPrettyVersion('cumplimiento-abierto/listas-publicas-pld') ?? '');

        $this->addCommand(new DownloadCommand($client));
        $this->addCommand(new SearchCommand());
        $this->addCommand(new CompareCommand());
    }
}
