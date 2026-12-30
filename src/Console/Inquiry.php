<?php

declare(strict_types=1);

namespace CumplimientoAbierto\ListasPublicasPld\Console;

use CumplimientoAbierto\ListasPublicasPld\MexicanId;
use CumplimientoAbierto\ListasPublicasPld\NameWords;
use CumplimientoAbierto\ListasPublicasPld\Subject;
use CumplimientoAbierto\ListasPublicasPld\Taxpayer;

/**
 * Who to look for, as somebody wrote it.
 *
 * @internal
 */
final readonly class Inquiry
{
    private const OLDEST = 110;

    /** @var non-empty-list<bool> whether it is a person */
    private array $kinds;

    /** Of the longest name, as a person and as a company */
    private int $personWords;

    private int $companyWords;

    /** @param list<string> $names all of them are looked for, such as the name of a branch and the one of its company */
    public function __construct(
        public array $names,
        public string $rfc = '',
        public string $curp = '',
        public ?int $birthYear = null,
        public ?bool $isIndividual = null,
    ) {
        $this->kinds = $this->kinds();
        $this->personWords = $this->longestName(true);
        $this->companyWords = $this->longestName(false);
    }

    /**
     * When it is not known if it is a person or a company, or the data do not agree, it is both: choosing one could hide a match.
     *
     * @return non-empty-list<Subject>
     */
    public function subjects(): array
    {
        $subjects = [];
        foreach ($this->names ?: [''] as $name) {
            foreach ($this->kinds as $isIndividual) {
                $subjects[] = new Subject($name, $isIndividual, $isIndividual ? $this->birthYear : null, $this->rfc, $this->curp);
                if ($isIndividual && $this->isAgeContradictory()) {
                    $subjects[] = new Subject($name, true, null, $this->rfc, $this->curp);
                }
            }
        }

        return $subjects;
    }

    /** Systems write 1900 when they do not know the date: it would discard the right person */
    public static function isPossibleYear(int $year): bool
    {
        return $year <= (int) date('Y') && $year >= (int) date('Y') - self::OLDEST;
    }

    /** One of them is wrong, and there is no way to know which one */
    public function isAgeContradictory(): bool
    {
        foreach ([MexicanId::birthYears($this->rfc), MexicanId::birthYears($this->curp)] as $years) {
            if (null !== $this->birthYear && [] !== $years && ! in_array($this->birthYear, $years, true)) {
                return true;
            }
        }

        return false;
    }

    /** One that identifies somebody, even if it is badly written: it is compared as it is */
    public function hasRfc(): bool
    {
        return ! in_array(MexicanId::normalize($this->rfc), ['', ...Taxpayer::SHARED_RFC], true);
    }

    public function hasCurp(): bool
    {
        return '' !== MexicanId::normalize($this->curp);
    }

    /** A person needs two words, such as a name and a surname. A company can have only one */
    public function hasName(): bool
    {
        return ($this->personWords >= 2 && in_array(true, $this->kinds, true)) || ($this->companyWords >= 1 && in_array(false, $this->kinds, true));
    }

    public function hasWrongId(): bool
    {
        return ($this->hasRfc() && ! MexicanId::isRfc($this->rfc)) || ($this->hasCurp() && ! MexicanId::isCurp($this->curp));
    }

    /** One word, of somebody who could be a person: as a person it was not looked for by name */
    public function hasOnlyCompanyName(): bool
    {
        $isCompany = MexicanId::isRfc($this->rfc) && 12 === mb_strlen(MexicanId::normalize($this->rfc));

        return ! $isCompany && $this->hasName() && in_array(true, $this->kinds, true) && $this->personWords < 2;
    }

    /** In words */
    private function longestName(bool $isIndividual): int
    {
        return max([0, ...array_map(static fn (string $name): int => count(NameWords::of($name, $isIndividual)), $this->names)]);
    }

    /**
     * The RFC of a company is not enough to know that it is one: it is also the one of a person without its first letter.
     *
     * @return non-empty-list<bool> whether it is a person. The person is always the first one, because it has the CURP
     */
    private function kinds(): array
    {
        $rfcLength = MexicanId::isRfc($this->rfc) ? mb_strlen(MexicanId::normalize($this->rfc)) : 0;
        $couldBePerson = true === $this->isIndividual || 13 === $rfcLength || MexicanId::isCurp($this->curp);

        return match (true) {
            $couldBePerson && false !== $this->isIndividual && 12 !== $rfcLength => [true],
            ! $couldBePerson && false === $this->isIndividual => [false],
            default => [true, false],
        };
    }
}
