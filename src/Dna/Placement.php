<?php

declare(strict_types=1);

namespace Dna4Webtrees\Dna;

use Dna4Webtrees\Inheritance\Kinship;
use Dna4Webtrees\Inheritance\Pedigree;

/**
 * Where in the tree could somebody hang who matches several tested individuals of the tree? No webtrees
 * dependency.
 *
 * Each hypothesis says: the unknown person descends from an individual P of the tree, g generations below P,
 * through a child of P who is not in the tree. P is one of the tested individuals or one of their ancestors.
 * The child is either one of P and a partner Q of P in the tree, so that the unknown person shares the ancestors
 * of both, or one of P and somebody else, which makes relationships through P half ones.
 *
 * For each hypothesis the tree gives the relationship to every tested individual. The likelihood of the recorded
 * number of segments and amount is that of the model in Estimate; the likelihoods of all matches are multiplied.
 * Hypotheses that give the same relationship to everybody cannot be told apart and are put together. This is how
 * "What Are The Odds?" of DNA Painter works (Leah Larkin, The DNA Geek: the probabilities of the matches are
 * multiplied, and a hypothesis is compared with the others).
 *
 * The matches are taken as independent of each other. That is not true for close relatives among the tested
 * individuals: if a parent and a child have both tested, only the parent counts, as in DNA Painter. Siblings are
 * kept, and the result is then too sure of itself.
 */
final class Placement
{
    // How far up from the tested individuals and how far down from P is looked.
    public const GENERATIONS_UP   = 5;
    public const GENERATIONS_DOWN = 6;

    public const RESULTS = 10;

    public function __construct(private readonly Pedigree $pedigree)
    {
    }

    /**
     * @param array<string,array{segments:int,total:float,threshold:float}> $matches Tested individual => figures
     * @param string|null $below Only hypotheses with P being this individual or a descendant of it
     * @param int         $limit How many groups are returned, the best first
     *
     * @return array{
     *     groups:list<array{log:float,ratio:float,hypotheses:list<array{anchor:string,down:int,partner:string|null}>,relationships:array<string,array{up:int,down:int,half:bool,code:string|null}>}>,
     *     used:list<string>,
     *     dropped:list<string>,
     *     siblings:bool,
     *     looked:int
     * } "ratio" is n in "1 : n" against the best group. "relationships": per tested individual, generations
     *   from the unknown person (up) and from the tested individual (down) to the common ancestors.
     *   "dropped": tested individuals left out because a parent of them has tested too.
     */
    public function hypotheses(array $matches, string|null $below = null, int $limit = self::RESULTS): array
    {
        // A child adds nothing to a parent who has tested.
        $dropped = [];

        foreach (array_keys($matches) as $tested) {
            $parents = $this->pedigree->parents((string) $tested);

            foreach ([$parents->father, $parents->mother] as $parent) {
                if ($parent !== null && isset($matches[$parent])) {
                    $dropped[] = (string) $tested;
                    break;
                }
            }
        }

        $matches = array_diff_key($matches, array_flip($dropped));
        $tested  = array_map(strval(...), array_keys($matches));

        $siblings = false;

        foreach ($tested as $i => $first) {
            foreach (array_slice($tested, $i + 1) as $second) {
                $kinship = Kinship::between($this->pedigree, $first, $second);
                $siblings = $siblings || ($kinship !== null && $kinship->up1 === 1 && $kinship->up2 === 1);
            }
        }

        $anchors = [];

        foreach ($tested as $individual) {
            foreach ($this->ancestors($individual, self::GENERATIONS_UP) as $anchor) {
                $anchors[$anchor] = true;
            }
        }

        $groups = [];
        $looked = 0;
        // A couple is the same place, whichever of the two is the anchor.
        $couples = [];

        foreach (array_map(strval(...), array_keys($anchors)) as $anchor) {
            if ($below !== null && $anchor !== $below && !in_array($below, $this->ancestors($anchor, Kinship::GENERATIONS), true)) {
                continue;
            }

            // null: with somebody who is not in the tree
            foreach ([...$this->partners($anchor), null] as $partner) {
                if ($partner !== null) {
                    $couple = min($anchor, $partner) . '|' . max($anchor, $partner);

                    if (isset($couples[$couple])) {
                        continue;
                    }

                    $couples[$couple] = true;
                }

                for ($down = 1; $down <= self::GENERATIONS_DOWN; $down++) {
                    $looked++;
                    $log           = 0.0;
                    $relationships = [];

                    foreach ($tested as $individual) {
                        $relationship = $this->relationship($anchor, $partner, $individual, $down);

                        if ($relationship === null) {
                            continue 2;
                        }

                        [$up, $from_tested, $half] = $relationship;
                        $meioses   = $up + $from_tested;
                        $ancestors = $half || $from_tested === 0 ? 1 : 2;

                        // Parents, children and full siblings are outside the model, as is the far distance.
                        if ($meioses < 2 || ($meioses === 2 && $ancestors === 2) || $meioses > Estimate::MAXIMUM_MEIOSES) {
                            continue 2;
                        }

                        $figures = $matches[$individual];
                        $log     += Estimate::logLikelihood($figures['segments'], $figures['total'], $meioses, $ancestors, $figures['threshold']);

                        $relationships[$individual] = ['up' => $up, 'down' => $from_tested, 'half' => $half, 'code' => Kinship::codeFor($up, $from_tested, $half)];
                    }

                    $key = json_encode(array_map(static fn (array $r): array => [$r['up'] + $r['down'], $r['half'] || $r['down'] === 0], $relationships));

                    $groups[$key] ??= ['log' => $log, 'ratio' => 1.0, 'hypotheses' => [], 'relationships' => $relationships];
                    $groups[$key]['hypotheses'][] = ['anchor' => $anchor, 'down' => $down, 'partner' => $partner];
                }
            }
        }

        usort($groups, static fn (array $a, array $b): int => $b['log'] <=> $a['log']);

        $groups = array_slice($groups, 0, $limit);
        $best   = $groups[0]['log'] ?? 0.0;

        foreach ($groups as $index => $group) {
            $groups[$index]['ratio'] = exp($best - $group['log']);
        }

        return ['groups' => $groups, 'used' => $tested, 'dropped' => $dropped, 'siblings' => $siblings, 'looked' => $looked];
    }

    /**
     * The relationship of the unknown person, g generations below the anchor (and the partner), to a tested
     * individual: the nearest way through the anchor or through the partner. It is a whole relationship only if
     * the anchor and the partner are both on it.
     *
     * @return array{0:int,1:int,2:bool}|null Generations up from the unknown person, up from the tested individual,
     *                                        half; null if the tree shows no single relationship
     */
    private function relationship(string $anchor, string|null $partner, string $individual, int $down): array|null
    {
        // The unknown person descends from the tested individual.
        if ($anchor === $individual || $partner === $individual) {
            return [$down, 0, false];
        }

        $ways = [];

        foreach (array_filter([$anchor, $partner]) as $parent) {
            $kinship = $this->kinship($parent, $individual);

            if ($kinship === null) {
                continue;
            }

            if ($kinship->multiple) {
                return null;
            }

            $ways[$parent] = $kinship;
        }

        if ($ways === []) {
            return null;
        }

        uasort($ways, static fn (Kinship $a, Kinship $b): int => $a->up1 + $a->up2 <=> $b->up1 + $b->up2);

        $parent  = (string) array_key_first($ways);
        $kinship = $ways[$parent];

        // The tested individual descends from the anchor or the partner.
        if ($kinship->up1 === 0) {
            $other = $parent === $anchor ? $partner : $anchor;
            $both  = $other !== null && isset($ways[$other]) && $ways[$other]->up1 === 0 && $ways[$other]->up2 === $kinship->up2;

            return [$down, $kinship->up2, !$both];
        }

        // Related above the anchor: through the ancestors of the anchor or of the partner.
        return [$kinship->up1 + $down, $kinship->up2, $kinship->half];
    }

    /** @var array<string,Kinship|null> */
    private array $kinships = [];

    private function kinship(string $first, string $second): Kinship|null
    {
        $key = $first . '|' . $second;

        if (!array_key_exists($key, $this->kinships)) {
            $this->kinships[$key] = Kinship::between($this->pedigree, $first, $second);
        }

        return $this->kinships[$key];
    }

    /**
     * The partners of an individual: the other parents of their children in the tree.
     *
     * @return list<string>
     */
    private function partners(string $individual): array
    {
        $partners = [];

        foreach ($this->pedigree->children($individual) as $child) {
            $parents = $this->pedigree->parents($child);

            foreach ([$parents->father, $parents->mother] as $parent) {
                if ($parent !== null && $parent !== $individual) {
                    $partners[$parent] = true;
                }
            }
        }

        return array_map(strval(...), array_keys($partners));
    }

    /**
     * The individual and their ancestors up to this many generations.
     *
     * @return list<string>
     */
    private function ancestors(string $individual, int $generations): array
    {
        $all     = [$individual => true];
        $current = [$individual];

        for ($generation = 1; $generation <= $generations && $current !== []; $generation++) {
            $next = [];

            foreach ($current as $id) {
                $parents = $this->pedigree->parents($id);

                foreach ([$parents->father, $parents->mother] as $parent) {
                    if ($parent !== null && !isset($all[$parent])) {
                        $all[$parent] = true;
                        $next[]       = $parent;
                    }
                }
            }

            $current = $next;
        }

        return array_map(strval(...), array_keys($all));
    }
}
