<?php

declare(strict_types=1);

namespace Dna4Webtrees\Dna;

use Dna4Webtrees\Inheritance\Kinship;
use Fisharebest\Webtrees\Individual;

/**
 * One match as the tab shows it at one of the two individuals.
 */
final class MatchView
{
    /**
     * @param Individual|null       $other           The other individual; null if not in the tree or not visible
     * @param list<Individual>      $commonAncestors The nearest common ancestors that the user may see
     * @param list<Individual>|null $commonX         Common possible X ancestors; null if not determined
     * @param list<string>          $candidates      Relationships for which this amount of cM was reported
     * @param string                $relationship    How webtrees names the relationship, or an empty string
     */
    public function __construct(
        public readonly DnaEntry $entry,
        public readonly MatchData $data,
        public readonly Individual|null $other,
        public readonly Kinship|null $kinship,
        public readonly array $commonAncestors,
        public readonly array|null $commonX,
        public readonly array $candidates,
        public readonly string $relationship = '',
    ) {
    }
}
