<?php

declare(strict_types=1);

namespace Dna4Webtrees\Dna;

use Dna4Webtrees\Haplo\YStr;
use Dna4Webtrees\Inheritance\Coverage;
use Dna4Webtrees\Inheritance\Evidence;
use Dna4Webtrees\Inheritance\Kinship;
use Dna4Webtrees\Inheritance\Lines;
use Dna4Webtrees\WebtreesPedigree;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\RelationshipService;
use Fisharebest\Webtrees\Tree;

/**
 * Finds DNA information in a webtrees tree.
 *
 * Everything is read with Individual::facts() and the access level of the current user,
 * so an entry that webtrees hides from the user is never returned.
 */
final class DnaReader
{
    /** @var array<int,list<string>> */
    private static array $candidates = [];

    private readonly WebtreesPedigree $pedigree;

    /** @var array<string,list<DnaEntry>> */
    private array $entries = [];

    /** @var array<string,array<string,int>> */
    private array $x_ancestors = [];

    public function __construct(private readonly Tree $tree)
    {
        $this->pedigree = new WebtreesPedigree($tree);
    }

    public function pedigree(): WebtreesPedigree
    {
        return $this->pedigree;
    }

    /**
     * The DNA entries of an individual that the current user may see.
     *
     * @return list<DnaEntry>
     */
    public function entries(Individual $individual): array
    {
        return $this->entries[$individual->xref()] ??= $this->findEntries($individual);
    }

    /**
     * @return list<DnaEntry>
     */
    private function findEntries(Individual $individual): array
    {
        $entries = [];

        foreach ($individual->facts(Classifier::TAGS) as $fact) {
            if ($fact->isPendingDeletion()) {
                continue;
            }

            // Fact::tag() is INDI:FACT, the classifier wants FACT.
            $tag  = substr($fact->tag(), strlen($individual->tag()) + 1);
            $kind = Classifier::classify($tag, $fact->value(), $fact->attribute('TYPE'), $fact->attribute('RELA'));

            if ($kind !== null) {
                $entries[] = new DnaEntry($individual, $fact, $kind);
            }
        }

        return $entries;
    }

    /**
     * The individuals in the tree whose record mentions DNA.
     * This is a coarse search in the database; entries() decides what really is a DNA entry.
     *
     * @return list<Individual>
     */
    public function individualsWithDna(): array
    {
        $individuals = [];

        foreach ($this->candidateXrefs() as $xref) {
            $individual = Registry::individualFactory()->make($xref, $this->tree);

            if ($individual instanceof Individual && $individual->canShow()) {
                $individuals[] = $individual;
            }
        }

        return $individuals;
    }

    public function treeHasDna(): bool
    {
        return $this->candidateXrefs() !== [];
    }

    /**
     * Other individuals with a visible entry on the same Y line or mt line as this individual.
     * For the Y line of a woman this is the line of her father.
     *
     * @return list<DnaEntry>
     */
    public function entriesOnSameLine(Individual $individual, string $line): array
    {
        $pedigree = $this->pedigree;
        $rules    = new Lines($pedigree);
        $start    = $individual->xref();

        if ($line === Lines::Y && WebtreesPedigree::sexOf($individual) === 'F') {
            $start = $pedigree->parents($start)->father;
        }

        $ancestor = $start === null ? null : $rules->earliestAncestor($start, $line);

        if ($ancestor === null) {
            return [];
        }

        $entries = [];

        foreach ($this->individualsWithDna() as $other) {
            if ($other->xref() === $individual->xref()) {
                continue;
            }

            $on_line = array_values(array_filter(
                $this->entries($other),
                static fn (DnaEntry $entry): bool => $line === Lines::Y ? $entry->isOnYLine() : $entry->isOnMtLine()
            ));

            if ($on_line !== [] && $rules->earliestAncestor($other->xref(), $line) === $ancestor) {
                array_push($entries, ...$on_line);
            }
        }

        return $entries;
    }

    /**
     * The Y-STR result of an individual: the entry with the most markers, or null.
     *
     * @return array{entry:DnaEntry,str:YStr}|null
     */
    public function yStr(Individual $individual): array|null
    {
        $best = null;

        foreach ($this->entries($individual) as $entry) {
            if ($entry->kind !== Classifier::Y_STR) {
                continue;
            }

            $str = YStr::parse($entry->value());

            if ($str !== null && ($best === null || $str->count() > $best['str']->count())) {
                $best = ['entry' => $entry, 'str' => $str];
            }
        }

        return $best;
    }

    /**
     * The genetic distance of the Y-STR result of an individual to every other visible man with one, closest first.
     * same_line says whether the tree puts both on one paternal line (the same earliest ancestor of the Y line).
     *
     * @return list<array{individual:Individual,level:int,distance:int|null,limit:int|null,markers:int,distance_all:int,same_line:bool}>
     */
    public function yStrComparisons(Individual $individual): array
    {
        $own = $this->yStr($individual);

        if ($own === null) {
            return [];
        }

        $rules    = new Lines($this->pedigree);
        $ancestor = $rules->earliestAncestor($individual->xref(), Lines::Y);
        $rows     = [];

        foreach ($this->individualsWithDna() as $other) {
            if ($other->xref() === $individual->xref()) {
                continue;
            }

            $theirs = $this->yStr($other);

            if ($theirs === null) {
                continue;
            }

            $result = $own['str']->compare($theirs['str']);

            if ($result['markers'] === 0) {
                continue;
            }

            $rows[] = ['individual' => $other] + $result + [
                'same_line' => $ancestor !== null && $rules->earliestAncestor($other->xref(), Lines::Y) === $ancestor,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => [$b['level'], $a['distance'] ?? PHP_INT_MAX, $a['distance_all']] <=> [$a['level'], $b['distance'] ?? PHP_INT_MAX, $b['distance_all']]);

        return $rows;
    }

    /**
     * The matches of an individual that the current user may see: those recorded at the individual
     * and those recorded at the other individual of the match.
     *
     * @return list<MatchView>
     */
    public function matches(Individual $individual): array
    {
        $pedigree = $this->pedigree;
        $views    = [];

        foreach ($this->entries($individual) as $entry) {
            if ($entry->kind === Classifier::MATCH) {
                $data    = MatchData::fromGedcom($this->gedcomWithNote($entry));
                $views[] = $this->matchView($pedigree, $individual, $entry, $data, $data->xref);
            }
        }

        foreach ($this->individualsWithDna() as $other) {
            if ($other->xref() === $individual->xref()) {
                continue;
            }

            foreach ($this->entries($other) as $entry) {
                if ($entry->kind === Classifier::MATCH) {
                    $data = MatchData::fromGedcom($this->gedcomWithNote($entry));

                    if ($data->xref === $individual->xref()) {
                        $views[] = $this->matchView($pedigree, $individual, $entry, $data, $other->xref());
                    }
                }
            }
        }

        return $views;
    }

    /**
     * All DNA entries of the tree that the current user may see.
     *
     * @return list<DnaEntry>
     */
    public function allEntries(): array
    {
        $entries = [];

        foreach ($this->individualsWithDna() as $individual) {
            array_push($entries, ...$this->entries($individual));
        }

        return $entries;
    }

    /**
     * All matches of the tree that the current user may see, each one once, at the individual where it is recorded.
     *
     * @return list<MatchView>
     */
    public function allMatches(): array
    {
        $pedigree = $this->pedigree;
        $views    = [];

        foreach ($this->allEntries() as $entry) {
            if ($entry->kind === Classifier::MATCH) {
                $data    = MatchData::fromGedcom($this->gedcomWithNote($entry));
                $views[] = $this->matchView($pedigree, $entry->individual, $entry, $data, $data->xref);
            }
        }

        return $views;
    }

    /**
     * The entries for Y-DNA or mtDNA, grouped by line. The key is the XREF of the earliest known ancestor
     * of the line, or an empty string for entries that cannot be on such a line (Y-DNA at a woman).
     *
     * @return array<string,list<DnaEntry>>
     */
    public function entriesByLine(string $line): array
    {
        $rules  = new Lines($this->pedigree);
        $groups = [];

        foreach ($this->allEntries() as $entry) {
            if ($line === Lines::Y ? $entry->isOnYLine() : $entry->isOnMtLine()) {
                $groups[$rules->earliestAncestor($entry->individual->xref(), $line) ?? ''][] = $entry;
            }
        }

        return $groups;
    }

    /**
     * The other individual of a match, or null if they are not in the tree.
     */
    public function matchPartner(DnaEntry $entry): Individual|null
    {
        $xref = MatchData::fromGedcom($entry->fact->gedcom())->xref;

        return $xref === null ? null : Registry::individualFactory()->make($xref, $this->tree);
    }

    private function matchView(WebtreesPedigree $pedigree, Individual $individual, DnaEntry $entry, MatchData $data, string|null $other_xref): MatchView
    {
        $other = $other_xref === null ? null : Registry::individualFactory()->make($other_xref, $this->tree);

        if ($other instanceof Individual && !$other->canShowName()) {
            $other = null;
        }

        $kinship  = null;
        $common   = [];
        $common_x = null;

        if ($other instanceof Individual) {
            $kinship  = Kinship::between($pedigree, $individual->xref(), $other->xref());
            $common   = $kinship === null ? [] : $this->visible($kinship->ancestors);
            $common_x = $this->visible($this->commonXAncestors($pedigree, $individual->xref(), $other->xref()));
        }

        $candidates = $kinship === null && $data->cm !== null ? SharedCm::relationshipsFor($data->cm) : [];

        // webtrees names relationships in the language of the user, with direction and sex ("great-aunt").
        // It is used for display only; the comparison with the usual cM uses the code of Kinship.
        $relationship = '';

        if ($kinship !== null && $other instanceof Individual) {
            $relationship = strip_tags(Registry::container()->get(RelationshipService::class)->getCloseRelationshipName($individual, $other));
        }

        return new MatchView($entry, $data, $other, $kinship, $common, $common_x, $candidates, $relationship);
    }

    /**
     * Individuals from whom both can have X-DNA according to the tree, the nearest first.
     * Each of the two counts as their own "ancestor", so a mother and her son have her in common.
     *
     * @return list<string>
     */
    private function commonXAncestors(WebtreesPedigree $pedigree, string $first, string $second): array
    {
        $sets = [];

        foreach ([$first, $second] as $index => $id) {
            if (!isset($this->x_ancestors[$id])) {
                $this->x_ancestors[$id] = [];

                foreach ((new Lines($pedigree))->ancestors($id, Lines::X, Kinship::GENERATIONS) as $generation => $entries) {
                    foreach ($entries as $entry) {
                        $this->x_ancestors[$id][$entry->id] ??= $generation;
                    }
                }
            }

            $sets[$index] = $this->x_ancestors[$id];
        }

        $common = array_intersect_key($sets[0] ?? [], $sets[1] ?? []);

        foreach ($common as $id => $generation) {
            $common[$id] = $generation + $sets[1][$id];
        }

        asort($common);

        return array_map(strval(...), array_keys($common));
    }

    /**
     * @param list<string> $xrefs
     *
     * @return list<Individual>
     */
    private function visible(array $xrefs): array
    {
        $individuals = [];

        foreach ($xrefs as $xref) {
            $individual = Registry::individualFactory()->make($xref, $this->tree);

            if ($individual instanceof Individual && $individual->canShowName()) {
                $individuals[] = $individual;
            }
        }

        return $individuals;
    }

    /**
     * The GEDCOM of an entry. A note that is a link to a shared note is replaced by its text.
     */
    private function gedcomWithNote(DnaEntry $entry): string
    {
        $gedcom = $entry->fact->gedcom();

        if (preg_match('/\n2 NOTE @([^@]+)@/', $gedcom, $match) === 1) {
            $note = Registry::noteFactory()->make($match[1], $this->tree);

            if ($note !== null && $note->canShow()) {
                $text   = str_replace("\n", "\n3 CONT ", str_replace("\r", '', $note->getNote()));
                $gedcom = str_replace($match[0], "\n2 NOTE " . $text, $gedcom);
            }
        }

        return $gedcom;
    }

    /**
     * Who could take a test for the Y-DNA line and the mtDNA line of an individual: the living individuals on the
     * line that the current user may see. For the Y line of a woman this is the line of her father.
     *
     * @return array<string,array{ancestor:Individual|null,living:list<array{0:Individual,1:bool}>,total:int}>
     */
    public function testers(Individual $individual, int $generations): array
    {
        $rules = new Lines($this->pedigree);
        $lines = [];

        foreach ([Lines::Y, Lines::MT] as $line) {
            $start = $individual->xref();

            if ($line === Lines::Y && WebtreesPedigree::sexOf($individual) === 'F') {
                $start = $this->pedigree->parents($start)->father;
            }

            $ancestor = $start === null ? null : $rules->earliestAncestor($start, $line);
            $living   = [];
            $total    = 0;

            if ($ancestor !== null) {
                $carriers = [$ancestor => true];
                $stack    = [$rules->descendants($ancestor, $line, $generations)];

                while ($stack !== []) {
                    foreach (array_pop($stack)->children as $child) {
                        $carriers[$child->id] = true;
                        $stack[]              = $child;
                    }
                }

                $total = count($carriers);

                foreach (array_keys($carriers) as $xref) {
                    $carrier = $this->pedigree->individual((string) $xref);

                    if ($carrier instanceof Individual && $carrier->canShow() && !$carrier->isDead()) {
                        $has_entry = array_filter(
                            $this->entries($carrier),
                            static fn (DnaEntry $entry): bool => $line === Lines::Y ? $entry->isOnYLine() : $entry->isOnMtLine()
                        ) !== [];

                        $living[] = [$carrier, $has_entry];
                    }
                }
            }

            $lines[$line] = [
                'ancestor' => $ancestor === null ? null : $this->pedigree->individual($ancestor),
                'living'   => $living,
                'total'    => $total,
            ];
        }

        return $lines;
    }

    /**
     * The individuals who have taken an autosomal test, as far as the current user may see it:
     * those with such a test recorded, and both sides of every recorded match.
     *
     * @return array<string,bool> XREF => true
     */
    public function autosomalTesters(): array
    {
        $tested = [];

        foreach ($this->allEntries() as $entry) {
            if ($entry->kind === Classifier::AUTOSOMAL || ($entry->kind === Classifier::TEST && stripos($entry->value(), 'auto') !== false)) {
                $tested[$entry->individual->xref()] = true;
            } elseif ($entry->kind === Classifier::MATCH) {
                $tested[$entry->individual->xref()] = true;

                $other = MatchData::fromGedcom($entry->fact->gedcom())->xref;

                if ($other !== null) {
                    $tested[$other] = true;
                }
            }
        }

        return $tested;
    }

    /**
     * How much of the autosomal DNA of an individual their tested descendants cover, and whose test would add most.
     *
     * @return array{coverage:float,self_tested:bool,descendants:int,tested:list<Individual>,candidates:list<array{0:Individual,1:float}>}
     */
    public function coverage(Individual $ancestor, int $generations): array
    {
        $tested   = $this->autosomalTesters();
        $coverage = new Coverage($this->pedigree, $ancestor->xref(), $tested, $generations);
        $now      = $coverage->coverage();
        $have     = [];
        $could    = [];

        foreach ($coverage->descendants() as $index => $xref) {
            $descendant = $this->pedigree->individual($xref);

            if (!$descendant instanceof Individual || !$descendant->canShow()) {
                continue;
            }

            if (isset($tested[$xref])) {
                $have[] = $descendant;
            } elseif (!$descendant->isDead() && count($could) < 400) {
                $gain = $coverage->coverageWith($xref) - $now;

                if ($gain > 0.00005) {
                    $could[] = [$descendant, $gain];
                }
            }
        }

        usort($could, static fn (array $a, array $b): int => $b[1] <=> $a[1]);

        return [
            'coverage'    => $now,
            // Somebody who has tested is covered completely, whatever the descendants have done.
            'self_tested' => isset($tested[$ancestor->xref()]),
            'descendants' => count($coverage->descendants()),
            'tested'      => $have,
            'candidates'  => array_slice($could, 0, 20),
        ];
    }

    /**
     * The links between a child and a parent among the ancestors of an individual, each with the matches
     * that support it. A match counts if the two are related closely enough in the tree and the amount of
     * shared DNA is within the range reported for that relationship.
     *
     * @return list<array{generation:int,child:Individual,parent:Individual,matches:list<MatchView>}>
     */
    public function evidence(Individual $individual, int $generations): array
    {
        $supported = [];

        foreach ($this->allMatches() as $match) {
            $code = $match->kinship?->code();

            if ($match->kinship === null || $match->other === null || $code === null || $match->data->cm === null) {
                continue;
            }

            if (SharedCm::isWithinRange($code, $match->data->cm) !== true) {
                continue;
            }

            foreach (Evidence::links($this->pedigree, $match->entry->individual->xref(), $match->other->xref(), $match->kinship) as [$child, $parent]) {
                $supported[$child . '>' . $parent][] = $match;
            }
        }

        $rows    = [];
        $current = [$individual->xref()];
        $seen    = [];

        for ($generation = 1; $generation <= $generations && $current !== []; $generation++) {
            $next = [];

            foreach ($current as $child_xref) {
                $parents = $this->pedigree->parents($child_xref);
                $child   = $this->pedigree->individual($child_xref);

                foreach ([$parents->father, $parents->mother] as $parent_xref) {
                    $parent = $parent_xref === null ? null : $this->pedigree->individual($parent_xref);

                    if (!$child instanceof Individual || !$parent instanceof Individual || !$parent->canShowName() || isset($seen[$child_xref . '>' . $parent_xref])) {
                        continue;
                    }

                    $seen[$child_xref . '>' . $parent_xref] = true;
                    $next[]                                 = $parent->xref();

                    $rows[] = [
                        'generation' => $generation,
                        'child'      => $child,
                        'parent'     => $parent,
                        'matches'    => $supported[$child_xref . '>' . $parent_xref] ?? [],
                    ];
                }
            }

            $current = $next;
        }

        return $rows;
    }

    /**
     * The matches of an individual, sorted into groups of people who also match each other (Leeds method).
     *
     * Two matches count as matching each other if a match between them is recorded in the tree, or if the entry
     * of one of them at this individual names the other in its line "Shared matches". Somebody outside the tree
     * is known by the recorded name only.
     *
     * @return array{
     *     matches:list<array{key:string,individual:Individual|null,name:string,cm:float,groups:list<int>,core:bool}>,
     *     groups:list<array{starter:string,members:list<string>,added:list<string>}>,
     *     overlaps:list<array{0:int,1:int}>,
     *     pairs:int,
     *     unknown:list<string>
     * }
     */
    public function clusters(Individual $individual): array
    {
        $focus    = $individual->xref();
        $rows     = [];
        $declared = [];

        foreach ($this->matches($individual) as $match) {
            $at_focus = $match->entry->individual->xref() === $focus;
            $partner  = $at_focus ? $match->data->xref : $match->entry->individual->xref();

            if ($match->data->cm === null || $partner === $focus) {
                continue;
            }

            if ($partner !== null) {
                $key = 'x:' . $partner;
            } elseif ($match->data->name !== '') {
                $key = 'n:' . $match->data->name;
            } else {
                continue;
            }

            $rows[$key] ??= ['key' => $key, 'individual' => $match->other, 'name' => $partner === null ? $match->data->name : '', 'cm' => 0.0];

            // The same person can be recorded twice, from two companies. The higher amount counts.
            $rows[$key]['cm'] = max($rows[$key]['cm'], $match->data->cm);

            if ($at_focus) {
                foreach ($match->data->shared as $name) {
                    $declared[] = [$key, $name];
                }
            }
        }

        $pairs   = [];
        $unknown = [];

        foreach ($declared as [$key, $name]) {
            if (isset($rows['x:' . $name])) {
                $pairs[] = [$key, 'x:' . $name];
            } elseif (isset($rows['n:' . $name])) {
                $pairs[] = [$key, 'n:' . $name];
            } else {
                $unknown[$name] = true;
            }
        }

        foreach ($this->allMatches() as $match) {
            $first  = 'x:' . $match->entry->individual->xref();
            $second = 'x:' . ($match->data->xref ?? '');

            if (isset($rows[$first], $rows[$second])) {
                $pairs[] = [$first, $second];
            }
        }

        $result = Clusters::leeds(array_map(static fn (array $row): float => $row['cm'], $rows), $pairs);

        usort($rows, static fn (array $a, array $b): int => [$b['cm'], $a['key']] <=> [$a['cm'], $b['key']]);

        $matches = [];

        foreach ($rows as $row) {
            $matches[] = $row + [
                'groups' => $result['of'][$row['key']] ?? [],
                'core'   => $row['cm'] >= Clusters::MINIMUM && $row['cm'] <= Clusters::MAXIMUM,
            ];
        }

        return [
            'matches'  => $matches,
            'groups'   => $result['groups'],
            'overlaps' => $result['overlaps'],
            'pairs'    => $result['pairs'],
            'unknown'  => array_map(strval(...), array_keys($unknown)),
        ];
    }

    /**
     * Where somebody outside the tree could hang, from all visible matches recorded under this name.
     * Of several matches of one tested individual with the same name the one with the higher amount counts.
     *
     * @return array{
     *     matches:list<MatchView>,
     *     without:list<MatchView>,
     *     result:array<string,mixed>|null,
     *     anchors:list<Individual>
     * } "without": matches without the number of segments, which are not used. "anchors": the individuals the
     *   search can be limited to, the tested individuals and their ancestors that the user may see.
     */
    public function placement(string $name, string|null $below): array
    {
        $figures = [];
        $views   = [];
        $without = [];

        foreach ($this->allMatches() as $match) {
            if ($match->data->xref !== null || $match->data->name !== $name || $name === '') {
                continue;
            }

            $input  = Estimate::input($match->data);
            $tested = $match->entry->individual->xref();

            if ($input === null) {
                $without[] = $match;
            } elseif (!isset($figures[$tested]) || $input['total'] > $figures[$tested]['total']) {
                $figures[$tested] = ['segments' => $input['segments'], 'total' => $input['total'], 'threshold' => $input['threshold']];
                $views[$tested]   = $match;
            }
        }

        $result  = $figures === [] ? null : (new Placement($this->pedigree))->hypotheses($figures, $below);
        $anchors = [];

        foreach (array_keys($figures) as $tested) {
            $current = [(string) $tested];

            for ($generation = 0; $generation <= Placement::GENERATIONS_UP && $current !== []; $generation++) {
                $next = [];

                foreach ($current as $xref) {
                    $individual = $this->pedigree->individual($xref);

                    if ($individual instanceof Individual && $individual->canShowName()) {
                        $anchors[$xref] = $individual;
                    }

                    $parents = $this->pedigree->parents($xref);
                    array_push($next, ...array_filter([$parents->father, $parents->mother]));
                }

                $current = $next;
            }
        }

        return ['matches' => array_values($views), 'without' => $without, 'result' => $result, 'anchors' => array_values($anchors)];
    }

    /**
     * Regions that an individual and two of their matches all share with each other. This needs three tables
     * of segments: one for each pair. The positions are sensitive; the caller decides who may see them.
     *
     * @return array{
     *     rows:list<array{first:Individual,second:Individual,independent:bool,regions:list<array{chromosome:string,start:int,end:int,cm:float}>}>,
     *     unchecked:int
     * } "independent" is false if two of the three are parent and child, grandparent and grandchild or
     *   siblings: they say the same thing twice. "unchecked" counts the pairs of matches with overlapping
     *   segments for whom no table of their own match is recorded.
     */
    public function triangulations(Individual $individual): array
    {
        $focus    = $individual->xref();
        $segments = [];

        foreach ($this->allMatches() as $match) {
            $first  = $match->entry->individual->xref();
            $second = $match->data->xref;

            if ($second !== null && $second !== $first && $match->data->positions !== []) {
                $key            = strcmp($first, $second) < 0 ? $first . '|' . $second : $second . '|' . $first;
                $segments[$key] = [...($segments[$key] ?? []), ...$match->data->positions];
            }
        }

        $with = [];

        foreach ($segments as $key => $positions) {
            [$first, $second] = explode('|', (string) $key);

            if ($first === $focus || $second === $focus) {
                $with[$first === $focus ? $second : $first] = $positions;
            }
        }

        ksort($with);

        $map       = GeneticMap::grch37();
        $close     = fn (string $a, string $b): bool => (($kinship = Kinship::between($this->pedigree, $a, $b)) !== null) && $kinship->up1 + $kinship->up2 <= 2;
        $partners  = array_map(strval(...), array_keys($with));
        $rows      = [];
        $unchecked = 0;

        foreach ($partners as $index => $first) {
            foreach (array_slice($partners, $index + 1) as $second) {
                $one   = $this->pedigree->individual($first);
                $other = $this->pedigree->individual($second);

                if (!$one instanceof Individual || !$other instanceof Individual || !$one->canShowName() || !$other->canShowName()) {
                    continue;
                }

                $key   = strcmp($first, $second) < 0 ? $first . '|' . $second : $second . '|' . $first;
                $third = $segments[$key] ?? null;

                if ($third === null) {
                    // What the two would share with each other if they are on the same copy of the chromosome.
                    if (Triangulation::regions($with[$first], $with[$second], [...$with[$first], ...$with[$second]], $map) !== []) {
                        $unchecked++;
                    }

                    continue;
                }

                $regions = Triangulation::regions($with[$first], $with[$second], $third, $map);

                if ($regions !== []) {
                    $rows[] = [
                        'first'       => $one,
                        'second'      => $other,
                        'independent' => !$close($focus, $first) && !$close($focus, $second) && !$close($first, $second),
                        'regions'     => $regions,
                    ];
                }
            }
        }

        return ['rows' => $rows, 'unchecked' => $unchecked];
    }

    /**
     * Entries without a restriction notice, for the managers of the tree.
     *
     * @return list<DnaEntry>
     */
    public function unprotectedEntries(): array
    {
        $entries = [];

        foreach ($this->individualsWithDna() as $individual) {
            foreach ($this->entries($individual) as $entry) {
                if (!$entry->hasRestriction()) {
                    $entries[] = $entry;
                }
            }
        }

        return $entries;
    }

    /**
     * @return list<string>
     */
    private function candidateXrefs(): array
    {
        $tree_id = $this->tree->id();

        if (!isset(self::$candidates[$tree_id])) {
            $xrefs = [];

            // Without the first letter, so that the search finds both upper and lower case
            // in databases that compare LIKE case-sensitively.
            foreach (['DNA', 'dna', 'aplogroup', 'utosomal', 'itochondrial', '-STR', '-str', 'YSTR', 'ystr'] as $word) {
                foreach ($this->xrefsLike('%' . $word . '%') as $xref) {
                    $xrefs[(string) $xref] = true;
                }
            }

            self::$candidates[$tree_id] = array_map(strval(...), array_keys($xrefs));
        }

        return self::$candidates[$tree_id];
    }

    /**
     * @return iterable<mixed>
     */
    private function xrefsLike(string $pattern): iterable
    {
        $query = DB::query()->from('individuals');

        // webtrees 2.3 has its own query builder, webtrees 2.2 uses the one from Laravel.
        if (method_exists($query, 'whereEqual')) {
            return $query->whereEqual('i_file', $this->tree->id())->whereLike('i_gedcom', $pattern)->pluck('i_id');
        }

        return $query->where('i_file', '=', $this->tree->id())->where('i_gedcom', 'LIKE', $pattern)->pluck('i_id');
    }
}
