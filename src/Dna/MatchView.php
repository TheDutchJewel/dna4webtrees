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

    /**
     * How likely each degree of relationship is for the recorded figures, and how well the relationship
     * in the tree fits them. See Estimate.
     *
     * @return array{degrees:array<int,float>,firstDegree:string|null,treeDegree:int|null,fit:float|null,ratio:int|null,conflict:bool,segments:int,total:float,threshold:float,coverage:float|null}|null
     *         "ratio" is n in "1 : n": how many times more likely the best degree is than the relationship in the tree
     *         Null if the number of segments is not recorded or the model does not apply
     */
    public function estimate(): array|null
    {
        $input   = Estimate::input($this->data);
        $degrees = $input === null ? null : Estimate::degrees($input['segments'], $input['total'], $input['threshold'], $input['coverage']);

        if ($input === null || $degrees === null) {
            return null;
        }

        $fit    = null;
        $degree = null;

        if ($this->kinship !== null && !$this->kinship->multiple) {
            $meioses = $this->kinship->up1 + $this->kinship->up2;
            // One common ancestor in a direct line and for half relatives, a couple otherwise.
            $ancestors = $this->kinship->up1 === 0 || $this->kinship->up2 === 0 || $this->kinship->half ? 1 : 2;
            $fit       = Estimate::fit($input['segments'], $input['total'], $meioses, $ancestors, $input['threshold'], $input['coverage']);
            $degree    = $fit === null ? null : min(Estimate::MAXIMUM_DEGREE, Estimate::degree($meioses, $ancestors));
        }

        return [
            'degrees'     => $degrees,
            'firstDegree' => isset($degrees[1]) ? Estimate::firstDegree($input['coverage']) : null,
            'treeDegree' => $degree,
            'fit'        => $fit,
            'ratio'      => $fit === null || $fit <= 0.0 ? null : (int) min(PHP_INT_MAX, round(1 / $fit)),
            'conflict'   => $fit !== null && $fit < Estimate::CONFLICT,
        ] + $input;
    }
}
