<?php

declare(strict_types=1);

namespace Dna4Webtrees\Inheritance;

/**
 * How much of the autosomal DNA of an ancestor is represented by descendants who have taken a test.
 *
 * The estimate is that of Paul Woodbury, "Covering your bases: introduction to autosomal DNA coverage"
 * (Legacy Tree Genealogists, 2018): a child has half of the DNA of a parent; two children together about 75 %,
 * because half of what the second has is what the first has too; and so on. For an individual who has not
 * tested, with children whose own coverage is c1, c2 …:
 *
 *   coverage = 1 − (1 − c1 / 2) × (1 − c2 / 2) × …
 *
 * An individual who has tested is covered completely. The figures are averages; what a descendant really
 * inherited varies.
 */
final class Coverage
{
    /** @var array<string,list<string>> */
    private array $children = [];

    /**
     * @param array<string,bool> $tested      The individuals with an autosomal test, as keys
     * @param int                $generations How far down the descendants are followed
     */
    public function __construct(
        private readonly Pedigree $pedigree,
        private readonly string $ancestor,
        private readonly array $tested,
        private readonly int $generations = 8,
    ) {
        $this->collect($ancestor, $generations);
    }

    /**
     * The share of the DNA of the ancestor that is covered, between 0 and 1.
     */
    public function coverage(): float
    {
        $memo = [];

        return $this->of($this->ancestor, null, $memo);
    }

    /**
     * What the coverage would be if this descendant took a test as well.
     */
    public function coverageWith(string $descendant): float
    {
        $memo = [];

        return $this->of($this->ancestor, $descendant, $memo);
    }

    /**
     * All descendants that were followed, without the ancestor.
     *
     * @return list<string>
     */
    public function descendants(): array
    {
        $all = [];

        foreach ($this->children as $children) {
            foreach ($children as $child) {
                $all[$child] = true;
            }
        }

        return array_map(strval(...), array_keys($all));
    }

    /**
     * @param array<string,float> $memo
     */
    private function of(string $id, string|null $also_tested, array &$memo): float
    {
        if (isset($this->tested[$id]) || $id === $also_tested) {
            return 1.0;
        }

        if (isset($memo[$id])) {
            return $memo[$id];
        }

        $missing = 1.0;

        foreach ($this->children[$id] ?? [] as $child) {
            $missing *= 1.0 - $this->of($child, $also_tested, $memo) / 2;
        }

        return $memo[$id] = 1.0 - $missing;
    }

    private function collect(string $id, int $remaining): void
    {
        if (isset($this->children[$id]) || $remaining <= 0) {
            return;
        }

        $this->children[$id] = $this->pedigree->children($id);

        // Below somebody who has tested, nothing can add to the coverage.
        if (isset($this->tested[$id]) && $id !== $this->ancestor) {
            $this->children[$id] = [];

            return;
        }

        foreach ($this->children[$id] as $child) {
            $this->collect($child, $remaining - 1);
        }
    }
}
