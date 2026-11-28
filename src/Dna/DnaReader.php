<?php

declare(strict_types=1);

namespace Dna4Webtrees\Dna;

use Dna4Webtrees\Inheritance\Lines;
use Dna4Webtrees\WebtreesPedigree;
use Fisharebest\Webtrees\DB;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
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

    public function __construct(private readonly Tree $tree)
    {
    }

    /**
     * The DNA entries of an individual that the current user may see.
     *
     * @return list<DnaEntry>
     */
    public function entries(Individual $individual): array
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
        $pedigree = new WebtreesPedigree($this->tree);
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
     * Entries without a restriction notice, for the managers of the tree.
     * Matches (ASSO with RELA DNA) are returned as well; GEDCOM 5.5.1 has no RESN for them.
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
            foreach (['DNA', 'dna', 'aplogroup', 'utosomal', 'itochondrial'] as $word) {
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
