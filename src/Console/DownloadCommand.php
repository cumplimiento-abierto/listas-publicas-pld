<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Console;

use CumplimientoAbierto\ListasPublicasPld\DownloadedList;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\DownloadException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\ListException;
use CumplimientoAbierto\ListasPublicasPld\Exceptions\ShrunkenListException;
use CumplimientoAbierto\ListasPublicasPld\ListDownloader;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use CumplimientoAbierto\ListasPublicasPld\SatPublicationPage;
use CumplimientoAbierto\ListasPublicasPld\SatReader;
use DateTimeImmutable;
use GuzzleHttp\ClientInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;

/** @internal */
#[AsCommand('descargar', 'Descarga las listas, o actualiza las que cambiaron')]
final class DownloadCommand extends ListsCommand
{
    public function __construct(private readonly ?ClientInterface $client = null)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        parent::configure();
        $this->addArgument('listas', InputArgument::OPTIONAL | InputArgument::IS_ARRAY, 'Sólo estas listas. Sin ninguna, descarga todas');
        $this->addOption('aceptar-reducida', null, InputOption::VALUE_NONE, 'Acepta una lista aunque traiga menos de la mitad de los registros de tu copia');
        $this->setHelp(self::listsHelp());
    }

    protected function perform(InputInterface $input, SymfonyStyle $io): int
    {
        $lists = self::lists($input->getArgument('listas')) ?: PublishedList::cases();
        $folder = self::folder($input);
        if (! is_dir($folder->path) && ! @mkdir($folder->path, recursive: true) && ! is_dir($folder->path)) {
            throw new UsageException("No se pudo crear la carpeta \"{$folder->path}\"");
        }

        $io->writeln('Descargando ' . Text::count(count($lists), 'lista', 'listas') . '. Puede tardar varios minutos.');
        $links = $this->links($lists, $io);
        $existed = array_filter($lists, $folder->has(...));
        $downloader = new ListDownloader($this->client, true === $input->getOption('aceptar-reducida') ? 0.0 : 0.5);
        $results = $downloader->downloadAll($lists, $folder->path, $links, $folder->previous());
        $isSaved = true;
        try {
            $folder->save($results, new DateTimeImmutable());
        } catch (DownloadException) {
            $isSaved = false;
        }

        $rows = $failures = [];
        foreach ($lists as $list) {
            $result = $results[$list->value];
            $hadCopy = in_array($list, $existed, true);
            if ($result instanceof DownloadedList) {
                $status = $result->changed ? ($hadCopy ? 'Actualizada' : 'Nueva') : 'Sin cambios';
                $rows[] = [Text::list($list), number_format($result->records), Text::date($result->updatedAt ?? $result->modifiedAt), $status];
            } else {
                $rows[] = [Text::list($list), Text::EMPTY, Text::EMPTY, '<error>Falló</error>'];
                $failures[] = [$list, $result, $hadCopy];
            }
        }

        $io->table(['Lista', 'Registros', 'Fecha', 'Resultado'], $rows);
        foreach ($failures as [$list, $exception, $hadCopy]) {
            $io->writeln('<comment>' . Text::list($list) . ':</comment> ' . OutputFormatter::escape(self::explain($folder, $list, $exception)));
            $io->writeln($hadCopy ? '  Tu copia anterior sigue intacta.' : '  No tienes una copia anterior: ahí no se podrá buscar.');
            $io->writeln('  ' . OutputFormatter::escape(Text::clean($exception->getMessage())), SymfonyStyle::VERBOSITY_VERBOSE);
        }
        if ([] !== $failures && ! $io->isVerbose()) {
            $io->writeln('Agrega -v para ver el detalle.');
        }

        $io->writeln(sprintf(
            '%d de %d listas descargadas o sin cambios, en la carpeta "%s".',
            count($lists) - count($failures),
            count($lists),
            OutputFormatter::escape($folder->path),
        ));

        if (! $isSaved) {
            self::warn($io, 'las listas se guardaron, pero no la fecha de esta descarga. Revisa que puedas escribir en la carpeta: mientras, se bajan completas cada vez.');
        }

        return [] === $failures && $isSaved ? self::SUCCESS : self::FAILURE;
    }

    /**
     * SAT moves its files and leaves the old ones online, without saying it.
     *
     * @param list<PublishedList> $lists
     * @return array<string, string>
     */
    private function links(array $lists, SymfonyStyle $io): array
    {
        $ofSat = array_values(array_filter($lists, static fn (PublishedList $list): bool => $list->reader() instanceof SatReader));
        if ([] === $ofSat) {
            return [];
        }

        try {
            $links = (new SatPublicationPage($this->client))->links();
        } catch (DownloadException $exception) {
            self::warn($io, 'no se pudo revisar en la página del SAT si movió sus listas. Se usan las direcciones conocidas, que pueden tener datos viejos.');
            $io->writeln('  ' . OutputFormatter::escape(Text::clean($exception->getMessage())), SymfonyStyle::VERBOSITY_VERBOSE);

            return [];
        }

        $notLinked = array_values(array_filter($ofSat, static fn (PublishedList $list): bool => ! isset($links[$list->value])));
        if ([] !== $notLinked) {
            self::warn($io, 'la página del SAT ya no enlaza ' . Text::lists($notLinked) . '. Se usa la dirección conocida, que puede tener datos viejos.');
        }

        return $links;
    }

    private static function explain(ListsFolder $folder, PublishedList $list, ListException $exception): string
    {
        return match (true) {
            $exception instanceof ShrunkenListException => 'trae menos de la mitad de los registros de tu copia. Revisa la fuente; si de verdad se redujo, corre: '
                . $folder->downloadCommand($list) . ' --aceptar-reducida',
            ! $exception instanceof DownloadException => 'lo que llegó no es la lista, o llegó dañado. Inténtalo más tarde; si sigue, revisa la fuente.',
            str_contains($exception->getMessage(), 'cURL error 60') => 'PHP no reconoce el certificado de la fuente. Actualiza su cacert.pem; no apagues la verificación.',
            default => 'no se pudo descargar. Inténtalo más tarde; si sigue, revisa la fuente.',
        };
    }
}
