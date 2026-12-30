<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Console;

use CumplimientoAbierto\ListasPublicasPld\Exceptions\ListException;
use CumplimientoAbierto\ListasPublicasPld\PublishedList;
use DateTimeImmutable;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * What the commands have in common.
 *
 * Exit codes, for whoever schedules them: 2 when there are matches to review; 1 when something could not be done, and there could be
 * matches (Symfony also uses it for a wrong option); and 0 when there are none. A client without RFC is a warning, not a 1: there is
 * nothing to correct, and with only one of them it would never be 0.
 *
 * @internal
 */
abstract class ListsCommand extends Command
{
    protected const MATCHES = 2;

    /** In days. OFAC changes its lists many times a month */
    private const OLD_AFTER = 7;

    /**
     * @throws UsageException
     * @throws ListException
     */
    abstract protected function perform(InputInterface $input, SymfonyStyle $io): int;

    protected function configure(): void
    {
        $this->addOption('carpeta', null, InputOption::VALUE_REQUIRED, 'Carpeta de las listas', ListsFolder::DEFAULT);
    }

    final protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            return $this->perform($input, $io);
        } catch (UsageException $exception) {
            $message = $exception->getMessage();
        } catch (ListException $exception) {
            $message = "no se pudo terminar. {$exception->getMessage()}";
        }
        // not in a block: it would cut the command to copy in two lines
        $io->getErrorStyle()->writeln('<error>Error:</error> ' . OutputFormatter::escape(Text::clean($message)));

        return self::FAILURE;
    }

    protected function addSearchOptions(): void
    {
        $this->addOption('lista', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Sólo en esta lista. Se puede repetir');
        $this->addOption('todas', null, InputOption::VALUE_NONE, 'También las que nacieron en otro año');
    }

    protected static function listsHelp(): string
    {
        $lines = array_map(
            static fn (PublishedList $list): string => sprintf('  <info>%s</info> %s', str_pad($list->value, 26), Text::list($list)),
            PublishedList::cases(),
        );

        return "Listas:\n" . implode("\n", $lines);
    }

    protected static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    /**
     * @return list<PublishedList>
     * @throws UsageException
     */
    protected static function lists(mixed $names): array
    {
        $lists = [];
        foreach (is_array($names) ? $names : [] as $name) {
            $name = strtolower(self::text($name));
            $lists[$name] = PublishedList::tryFrom($name) ?? throw new UsageException(
                "No existe la lista \"$name\". Son: " . implode(', ', array_column(PublishedList::cases(), 'value')),
            );
        }

        return array_values($lists);
    }

    protected static function folder(InputInterface $input): ListsFolder
    {
        return new ListsFolder(self::text($input->getOption('carpeta')) ?: '.');
    }

    /**
     * The ones that were asked for, or all the downloaded ones.
     *
     * @return list<PublishedList>
     * @throws UsageException
     */
    protected static function listsToSearch(InputInterface $input, ListsFolder $folder): array
    {
        $lists = self::lists($input->getOption('lista'));
        $missing = array_values(array_filter($lists, static fn (PublishedList $list): bool => ! $folder->has($list)));
        if ([] !== $missing) {
            throw new UsageException('Falta descargar ' . Text::lists($missing) . '. Corre: ' . $folder->downloadCommand(...$missing));
        }

        $lists = $lists ?: array_values(array_filter(PublishedList::cases(), $folder->has(...)));
        if ([] === $lists) {
            throw new UsageException("No hay listas en la carpeta \"{$folder->path}\". Corre primero: {$folder->downloadCommand()}");
        }

        return $lists;
    }

    /**
     * It takes some seconds: without a word, it looks like it stopped.
     *
     * @param array<int, Inquiry> $inquiries
     * @param list<PublishedList> $lists
     */
    protected static function search(SymfonyStyle $io, ListsFolder $folder, array $inquiries, array $lists): ListSearch
    {
        $io->writeln('Buscando en ' . Text::count(count($lists), 'lista', 'listas') . '...');

        return new ListSearch($folder, $inquiries, $lists);
    }

    /** How many matches, and in how many lists */
    protected static function total(ListSearch $search): string
    {
        if ([] === $search->searched) {
            return 'No se buscó en ninguna lista.';
        }

        return sprintf(
            '%s en %s.',
            [] === $search->found ? 'Sin coincidencias' : Text::count(count($search->found), 'coincidencia', 'coincidencias'),
            Text::count(count($search->searched), 'lista', 'listas'),
        );
    }

    protected static function warn(SymfonyStyle $io, string $message): void
    {
        $io->writeln('<comment>Aviso:</comment> ' . OutputFormatter::escape($message));
    }

    /** @param bool $isComplete whether everybody could be looked for */
    protected static function exitCode(ListSearch $search, bool $isComplete): int
    {
        return match (true) {
            [] !== $search->found => self::MATCHES,
            ! $isComplete, [] !== $search->unreadable, [] === $search->searched => self::FAILURE,
            default => self::SUCCESS,
        };
    }

    /** What could make somebody think that a person is not in a list, when the truth is that nobody looked */
    protected static function warnAboutLists(SymfonyStyle $io, InputInterface $input, ListsFolder $folder, ListSearch $search): void
    {
        if ([] !== $search->unreadable) {
            self::warn($io, sprintf(
                'no se pudo leer %s: ahí NO se buscó. Descárgala otra vez: %s',
                Text::lists($search->unreadable),
                $folder->downloadCommand(...$search->unreadable),
            ));
        }

        $missing = array_values(array_filter(PublishedList::cases(), static fn (PublishedList $list): bool => ! $folder->has($list)));
        if ([] !== $missing && [] === $input->getOption('lista')) {
            self::warn($io, sprintf(
                'no has descargado %s: ahí NO se buscó. Corre: %s',
                count($missing) > 3 ? count($missing) . ' de las ' . count(PublishedList::cases()) . ' listas' : Text::lists($missing),
                $folder->downloadCommand(...(count($missing) > 3 ? [] : $missing)),
            ));
        }

        if ([] === $search->searched) {
            return;
        }
        $checkedAt = $folder->oldestCheck($search->searched);
        $days = $checkedAt?->diff(new DateTimeImmutable())->days;
        if (! is_int($days)) {
            self::warn($io, 'no se sabe cuándo se descargaron algunas listas. Corre: ' . $folder->downloadCommand());
        } elseif ($days > self::OLD_AFTER) {
            self::warn($io, "hace $days días que no actualizas algunas listas. Corre: {$folder->downloadCommand()}");
        }
    }
}
