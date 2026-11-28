<?php

declare(strict_types=1);

namespace Dna4Webtrees\Dna;

use Fisharebest\Webtrees\Date;
use Fisharebest\Webtrees\Fact;
use Fisharebest\Webtrees\Individual;

/**
 * One piece of DNA information at an individual.
 */
final class DnaEntry
{
    /**
     * @param string $kind One of the Classifier constants
     */
    public function __construct(
        public readonly Individual $individual,
        public readonly Fact $fact,
        public readonly string $kind,
    ) {
    }

    public function value(): string
    {
        return $this->fact->value();
    }

    public function type(): string
    {
        return $this->fact->attribute('TYPE');
    }

    /**
     * The testing company: AGNC, or for a match in the form of Gramps the note line "Provider:".
     */
    public function provider(): string
    {
        $agnc = $this->fact->attribute('AGNC');

        return $agnc !== '' || $this->kind !== Classifier::MATCH ? $agnc : MatchData::fromGedcom($this->fact->gedcom())->provider;
    }

    /**
     * The date as in GEDCOM: DATE, or for a match in the form of Gramps the note line "Date:".
     */
    public function dateGedcom(): string
    {
        $date = $this->fact->attribute('DATE');

        return $date !== '' || $this->kind !== Classifier::MATCH ? $date : MatchData::fromGedcom($this->fact->gedcom())->date;
    }

    public function date(): Date
    {
        return new Date($this->dateGedcom());
    }

    /**
     * The restriction notice in lower case, or an empty string if the entry has none.
     */
    public function restriction(): string
    {
        return strtolower(trim($this->fact->attribute('RESN')));
    }

    public function hasRestriction(): bool
    {
        return $this->restriction() !== '';
    }

    public function isOnYLine(): bool
    {
        return $this->kind === Classifier::Y_HAPLOGROUP || $this->kind === Classifier::Y_OTHER;
    }

    public function isOnMtLine(): bool
    {
        return $this->kind === Classifier::MT_HAPLOGROUP || $this->kind === Classifier::MT_OTHER;
    }
}
