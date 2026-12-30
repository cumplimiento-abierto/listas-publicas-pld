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

    public function __construct(
        public string $name,
        public string $rfc = '',
        public string $curp = '',
        public ?int $birthYear = null,
        public ?bool $isIndividual = null,
    ) {
    }

    /**
     * When it is not known if it is a person or a company, or the data do not agree, it is both: choosing one could hide a match.
     *
     * @return non-empty-list<Subject>
     */
    public function subjects(): array
    {
        $subjects = [];
        foreach ($this->kinds() as $isIndividual) {
            $subjects[] = new Subject($this->name, $isIndividual, $isIndividual ? $this->birthYear : null, $this->rfc, $this->curp);
            if ($isIndividual && $this->isAgeContradictory()) {
                $subjects[] = new Subject($this->name, true, null, $this->rfc, $this->curp);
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
        $years = [...MexicanId::birthYears($this->rfc), ...MexicanId::birthYears($this->curp)];

        return null !== $this->birthYear && [] !== $years && ! in_array($this->birthYear, $years, true);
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
        foreach ($this->kinds() as $isIndividual) {
            if (count(NameWords::of($this->name, $isIndividual)) >= ($isIndividual ? 2 : 1)) {
                return true;
            }
        }

        return false;
    }

    /** One word, of somebody who could be a person: as a person it was not looked for by name */
    public function hasOnlyCompanyName(): bool
    {
        $isCompany = MexicanId::isRfc($this->rfc) && 12 === mb_strlen(MexicanId::normalize($this->rfc));

        return ! $isCompany && $this->hasName() && in_array(true, $this->kinds(), true) && count(NameWords::of($this->name, true)) < 2;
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
