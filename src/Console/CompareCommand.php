<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;

/** @internal */
#[AsCommand('comparar', 'Compara un CSV de clientes con las listas descargadas')]
final class CompareCommand extends ListsCommand
{
    protected function configure(): void
    {
        parent::configure();
        $this->addArgument('archivo', InputArgument::REQUIRED, 'CSV con las columnas nombre, apellidos, razón social, rfc, curp, nacimiento y tipo. Basta con el nombre o el RFC');
        $this->addOption('salida', null, InputOption::VALUE_REQUIRED, 'Dónde guardar las coincidencias. Si no lo dices, junto a tu archivo');
        $this->addOption('reemplazar', null, InputOption::VALUE_NONE, 'Reemplaza el archivo de coincidencias si ya existe');
        $this->addSearchOptions();
        $this->setHelp(self::listsHelp());
    }

    protected function perform(InputInterface $input, SymfonyStyle $io): int
    {
        $path = self::text($input->getArgument('archivo'));
        $destination = self::text($input->getOption('salida')) ?: preg_replace('/\.\w+$/', '', $path) . '-coincidencias.csv';
        $folder = self::folder($input);
        $lists = self::listsToSearch($input, $folder);
        $clients = new ClientsFile($path);
        if ($folder->owns($destination)) {
            throw new UsageException("\"$destination\" es de las listas: guarda las coincidencias con otro nombre");
        }
        self::checkDestination($io, $destination, $path, true === $input->getOption('reemplazar'));

        $io->writeln('Columnas usadas: ' . OutputFormatter::escape(Text::clean(implode(', ', $clients->usedColumns()))) . '.');
        if ([] !== $clients->ignoredColumns()) {
            self::warn($io, sprintf(
                'no se usó: %s. De cada dato se lee una sola columna, salvo los apellidos. Si aquí está el bueno, ponle ese nombre y quita la otra.',
                Text::clean(implode(', ', $clients->ignoredColumns())),
            ));
        }
        $search = self::search($io, $folder, $clients->inquiries, $lists);
        $matches = self::strongestFirst(true === $input->getOption('todas') ? [...$search->found, ...$search->discarded] : $search->found);
        if ([] !== $matches) {
            try {
                MatchesFile::write($destination, $clients, $matches);
            } catch (UsageException $exception) {
                throw new UsageException('Hay ' . Text::count(count($matches), 'coincidencia', 'coincidencias') . ' sin guardar. ' . $exception->getMessage());
            }
        } elseif (is_file($destination)) {
            self::warn($io, "\"$destination\" es de una comparación anterior: no se cambió.");
        }

        $io->writeln(Text::count(count($clients->inquiries), 'renglón comparado', 'renglones comparados') . '.');
        $io->newLine();
        $io->writeln(self::total($search));
        if ([] !== $search->found) {
            $io->writeln('Son de ' . Text::count(count(array_unique(array_column($search->found, 'key'))), 'renglón', 'renglones') . ' de tu archivo.');
        }
        if ([] !== $search->discarded) {
            $io->writeln(sprintf(
                '%s: mismo nombre, pero otro año de nacimiento.%s',
                Text::count(count($search->discarded), 'descartada', 'descartadas'),
                true === $input->getOption('todas') ? '' : ' Agrega --todas para incluirlas.',
            ));
        }
        if ([] !== $matches) {
            $io->writeln('Guardadas en <info>' . OutputFormatter::escape($destination) . '</info>');
            $io->writeln('Una coincidencia no es una acusación: revísala antes de decidir.');
        }

        foreach ($clients->problems as $problem => $rows) {
            self::warn($io, "$problem: " . Text::rows($rows, $io->isVerbose()) . '.');
        }
        if (! $io->isVerbose() && [] !== $clients->problems && max(array_map(count(...), $clients->problems)) > Text::ROWS) {
            $io->writeln('Agrega -v para ver todos los renglones.');
        }
        self::warnAboutLists($io, $input, $folder, $search);

        return self::exitCode($search, [] !== $clients->inquiries && $clients->isComplete);
    }

    /**
     * Whoever reviewed the matches could have written their notes there.
     *
     * @throws UsageException
     */
    private static function checkDestination(SymfonyStyle $io, string $destination, string $clients, bool $replace): void
    {
        if (! is_dir(dirname($destination))) {
            throw new UsageException('No existe la carpeta "' . dirname($destination) . '"');
        }
        if (! file_exists($destination)) {
            return;
        }
        if (realpath($destination) === realpath($clients)) {
            throw new UsageException('Las coincidencias no se pueden guardar en tu archivo de clientes');
        }
        if (! $replace && ! $io->confirm("Ya existe \"$destination\". ¿Lo reemplazo si hay coincidencias?", false)) {
            throw new UsageException("No se comparó nada: ya existe \"$destination\". Usa --reemplazar, o --salida con otro nombre");
        }
    }

    /**
     * The rows with the strongest match first, and all the matches of a row together.
     *
     * @param list<Found> $matches
     * @return list<Found>
     */
    private static function strongestFirst(array $matches): array
    {
        $strongest = [];
        foreach ($matches as $found) {
            $strongest[$found->key] = max($strongest[$found->key] ?? 0, $found->match->strength);
        }
        usort($matches, static fn (Found $a, Found $b): int => [$strongest[$b->key], $a->key, $b->match->strength] <=> [$strongest[$a->key], $b->key, $a->match->strength]);

        return $matches;
    }
}
