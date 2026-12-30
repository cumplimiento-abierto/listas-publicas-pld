<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Console;

use CumplimientoAbierto\ListasPublicasPld\ListedParty;
use CumplimientoAbierto\ListasPublicasPld\MexicanId;
use Normalizer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Style\SymfonyStyle;

/** @internal */
#[AsCommand('buscar', 'Busca a una persona o empresa en las listas descargadas')]
final class SearchCommand extends ListsCommand
{
    protected function configure(): void
    {
        parent::configure();
        $this->addArgument('datos', InputArgument::OPTIONAL | InputArgument::IS_ARRAY, 'Nombre, RFC y CURP, en cualquier orden. Sin nada, te los pide');
        $this->addOption('nacimiento', null, InputOption::VALUE_REQUIRED, 'Año en que nació');
        $this->addOption('empresa', null, InputOption::VALUE_NONE, 'Es una empresa. Si no se sabe, busca de las dos formas');
        $this->addSearchOptions();
        $this->setHelp('Ejemplo:' . "\n  <info>" . OutputFormatter::escape(ListasPld::COMMAND) . " buscar Juan Antonio Prueba Inventado PUIJ650731AB1</info>\n\n"
            . "Si el RFC lleva &, corre sólo <info>buscar</info>, sin datos, y escríbelo cuando lo pida: la terminal cortaría la orden ahí.\n\n" . self::listsHelp());
    }

    protected function perform(InputInterface $input, SymfonyStyle $io): int
    {
        $folder = self::folder($input);
        $lists = self::listsToSearch($input, $folder);
        $inquiry = self::inquiry($input, $io);

        $search = self::search($io, $folder, [$inquiry], $lists);
        $shown = true === $input->getOption('todas') ? [...$search->found, ...$search->discarded] : $search->found;
        foreach ($search->searched as $list) {
            $ofList = array_filter($shown, static fn (Found $found): bool => $found->list === $list);
            foreach (array_values($ofList) as $number => $found) {
                if (0 === $number) {
                    $io->newLine();
                    $io->writeln('<info>' . Text::list($list) . '</info>' . (null === $found->listDate ? '' : ', al ' . Text::date($found->listDate)));
                }
                self::write($io, $found);
            }
        }

        $io->newLine();
        $io->writeln(self::total($search));
        if ([] !== $search->discarded) {
            $io->writeln(sprintf(
                '%s: mismo nombre, pero otro año de nacimiento.%s',
                Text::count(count($search->discarded), 'descartada', 'descartadas'),
                true === $input->getOption('todas') ? '' : ' Agrega --todas para ver.',
            ));
        }
        if ([] !== $shown) {
            $io->writeln('Una coincidencia no es una acusación: revísala antes de decidir.');
        }

        if ($inquiry->hasWrongId()) {
            self::warn($io, 'el RFC o la CURP está mal escrito: esa fecha no existe. Así no se encuentra.');
        } elseif ('' !== $inquiry->rfc && ! $inquiry->hasRfc()) {
            self::warn($io, "el RFC {$inquiry->rfc} es genérico: no identifica a nadie.");
        }
        if ([] !== $search->withoutRfc) {
            self::warn($io, 'sin el RFC NO se buscó en las listas del SAT. Agrégalo.');
        }
        if (! $inquiry->hasName()) {
            self::warn($io, 'falta el nombre completo. En OFAC y en la ONU pocos traen RFC: sin el nombre puede que no lo encuentres.');
        }
        if ($inquiry->isAgeContradictory()) {
            self::warn($io, 'el año de nacimiento no concuerda con el RFC o la CURP: uno está mal. Se buscó con los dos.');
        }
        if ($inquiry->hasOnlyCompanyName()) {
            self::warn($io, 'con una sola palabra sólo se buscó como empresa. Si es una persona, agrega un apellido.');
        }
        self::warnAboutLists($io, $input, $folder, $search);

        return self::exitCode($search, ! $inquiry->hasWrongId());
    }

    /** @throws UsageException */
    private static function inquiry(InputInterface $input, SymfonyStyle $io): Inquiry
    {
        $words = $input->getArgument('datos');
        $text = implode(' ', array_map(self::text(...), is_array($words) ? $words : []));
        $year = self::text($input->getOption('nacimiento'));
        if ('' === $text) {
            // what is written here does not stay in the history of the terminal
            $text = self::text($io->ask('Nombre completo')) . ' ' . self::text($io->ask('RFC o CURP'));
            $year = $year ?: (true === $input->getOption('empresa') ? '' : self::text($io->ask('Año en que nació')));
        }

        // the Ñ copied from a PDF or from macOS can come as an N and a tilde
        $normalized = Normalizer::normalize($text);
        $text = is_string($normalized) ? $normalized : $text;
        [$text, $curps] = self::take('/(?<![\w&])[A-Z]{4}[ -]?\d{6}[ -]?[HMX][A-Z]{5}[ -]?[A-Z0-9]\d(?![\w&])/iu', $text);
        // after a space, the last three can be a name: "PUIJ650731 Ana"
        [$text, $rfcs] = self::take('/(?<![\w&])[A-ZÑ&]{3,4}[ -]?\d{6}(?:-?| (?=[A-Z]*\d))[A-Z0-9]{3}(?![\w&])/iu', $text);
        if (count($curps) > 1 || count($rfcs) > 1) {
            throw new UsageException('Busca a uno por uno: escribe un solo RFC y una sola CURP. Para muchos usa comparar');
        }
        // a number alone can be the name of a company, but not after the letters of an RFC: "PUIJ 650731 ABA"
        if (1 === preg_match('/(?=\S*\pL)\S*\d{5,}\S*|(?<![\w&])[A-ZÑ&]{3,4} \d{6}(?!\w)/iu', $text, $match)) {
            throw new UsageException("\"$match[0]\" no es un RFC ni una CURP: revisa que esté completo y sin espacios");
        }
        // the label, but not a company that is called like that
        $colon = [] === $rfcs && [] === $curps ? '\.?:' : '[.:]*';
        $text = (string) preg_replace("/(?<![\\w.])(?:R\\.?F\\.?C|C\\.?U\\.?R\\.?P)(?!\\w)$colon/iu", ' ', $text);

        $isCompany = true === $input->getOption('empresa');
        $isIndividual = $isCompany ? false : ('' === $year ? null : true);
        $inquiry = new Inquiry([Text::clean($text)], $rfcs[0] ?? '', $curps[0] ?? '', self::year($year), $isIndividual);
        if ($isCompany && ('' !== $year || $inquiry->hasCurp() || (MexicanId::isRfc($inquiry->rfc) && 13 === mb_strlen(MexicanId::normalize($inquiry->rfc))))) {
            throw new UsageException('Una empresa no tiene CURP, año de nacimiento ni RFC de 13 letras: quita --empresa');
        }
        if (! $inquiry->hasRfc() && ! $inquiry->hasCurp() && ! $inquiry->hasName()) {
            throw new UsageException('Escribe el nombre con al menos un apellido, el RFC o la CURP');
        }

        return $inquiry;
    }

    /** @return array{string, list<string>} the text without them, and what was taken */
    private static function take(string $pattern, string $text): array
    {
        preg_match_all($pattern, $text, $matches);

        return [(string) preg_replace($pattern, ' ', $text), $matches[0]];
    }

    /** @throws UsageException */
    private static function year(string $year): ?int
    {
        if ('' === $year) {
            return null;
        }
        if (1 !== preg_match('/^\d{4}$/', $year) || ! Inquiry::isPossibleYear((int) $year)) {
            throw new UsageException("\"$year\" no puede ser su año de nacimiento. Escríbelo con cuatro números, como 1965");
        }

        return (int) $year;
    }

    private static function write(SymfonyStyle $io, Found $found): void
    {
        $details = new MatchDetails($found);
        $party = $found->match->party;

        $lines = [$details->name . ('' === $details->rfc ? '' : ", {$details->rfc}")];
        if ($details->matchedName !== $details->name) {
            $lines[] = "También conocido como {$details->matchedName}";
        }
        if ('' !== $details->situation) {
            $lines[] = $details->situation . ('' === $details->since ? '' : " desde el {$details->since}");
        }
        if ($found->match->isAnotherAge) {
            $lines[] = 'Nació en otro año: seguramente es otra persona';
        }
        $lines[] = $details->reason
            . ($details->isSameId() || $found->match->isAnotherAge ? '' : ", fuerza {$details->strength} de 10")
            . ('' === $details->births ? '' : ". En la lista nació: {$details->births}");
        $lines[] = $party instanceof ListedParty ? ('' === $details->url ? "Registro {$details->id}" : "Ficha: {$details->url}") : '';

        foreach (array_filter($lines) as $number => $line) {
            $io->writeln(str_repeat(' ', 0 === $number ? 2 : 4) . OutputFormatter::escape($line));
        }
    }
}
