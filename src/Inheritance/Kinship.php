<?php

declare(strict_types=1);

namespace Dna4Webtrees\Inheritance;

use WeakMap;

/**
 * How two individuals are related through their biological parents, as far as the tree records it.
 */
final class Kinship
{
    public const GENERATIONS = 12;

    // The ancestors of an individual are needed for every relationship that involves them.
    /** @var WeakMap<Pedigree,array<string,array<string,list<int>>>>|null */
    private static WeakMap|null $cache = null;

    /**
     * @param list<string> $ancestors The nearest common ancestors. For a direct line: the older of the two.
     * @param int          $up1       Generations from the first individual to these ancestors
     * @param int          $up2       Generations from the second individual to these ancestors
     * @param bool         $half      Only one common ancestor instead of a couple
     * @param bool         $multiple  The two are related in more than one way of similar closeness
     * @param bool         $distant   There is a further, much more distant relationship (pedigree collapse)
     */
    private function __construct(
        public readonly array $ancestors,
        public readonly int $up1,
        public readonly int $up2,
        public readonly bool $half,
        public readonly bool $multiple,
        public readonly bool $distant,
    ) {
    }

    /**
     * @return self|null Null if the tree shows no common ancestor within GENERATIONS generations
     */
    public static function between(Pedigree $pedigree, string $first, string $second): self|null
    {
        if ($first === $second) {
            return null;
        }

        $depth1 = self::ancestorDepths($pedigree, $first);
        $depth2 = self::ancestorDepths($pedigree, $second);
        $common = array_intersect_key($depth1, $depth2);

        if ($common === []) {
            return null;
        }

        // The nearest common ancestors are those with the fewest generations in between.
        $best = null;

        foreach ($common as $id => $unused) {
            $sum  = min($depth1[$id]) + min($depth2[$id]);
            $best = $best === null ? $sum : min($best, $sum);
        }

        $nearest = [];

        foreach ($common as $id => $unused) {
            if (min($depth1[$id]) + min($depth2[$id]) === $best) {
                $nearest[] = (string) $id;
            }
        }

        $up1 = min($depth1[$nearest[0]]);
        $up2 = min($depth2[$nearest[0]]);

        // A single way of being related: one ancestor or one couple, each reached on one path only,
        // and every path to any other common ancestor leads through them.
        $multiple = count($nearest) > 2;

        foreach ($nearest as $id) {
            if (min($depth1[$id]) !== $up1 || min($depth2[$id]) !== $up2 || count($depth1[$id]) > 1 || count($depth2[$id]) > 1) {
                $multiple = true;
            }
        }

        if (count($nearest) === 2 && !(self::areParentsOfOne($pedigree, $nearest, $depth1) && self::areParentsOfOne($pedigree, $nearest, $depth2))) {
            $multiple = true;
        }

        // Paths to a common ancestor that do not lead through the nearest ones are a further relationship.
        // It counts as a second way of being related if it is at most three generations more distant in total;
        // beyond that it adds little shared DNA and is only noted.
        $through1 = [];
        $through2 = [];

        foreach ($nearest as $id) {
            foreach (self::ancestorDepths($pedigree, $id) as $ancestor => $depths) {
                foreach ($depths as $depth) {
                    $through1[$ancestor][] = $up1 + $depth;
                    $through2[$ancestor][] = $up2 + $depth;
                }
            }
        }

        $distant = false;

        foreach ($common as $id => $unused) {
            $other1 = self::without($depth1[$id], $through1[$id] ?? []);
            $other2 = self::without($depth2[$id], $through2[$id] ?? []);

            if ($other1 === [] && $other2 === []) {
                continue;
            }

            $sum = min(
                $other1 === [] ? PHP_INT_MAX : min($other1) + min($depth2[$id]),
                $other2 === [] ? PHP_INT_MAX : min($other2) + min($depth1[$id]),
            );

            if ($sum <= $best + 3) {
                $multiple = true;
            } else {
                $distant = true;
            }
        }

        $direct = $up1 === 0 || $up2 === 0;

        return new self($nearest, $up1, $up2, !$direct && count($nearest) === 1, $multiple, $distant && !$multiple);
    }

    /**
     * A short code for the relationship, as used in genetic genealogy:
     * PC parent or child, GP grandparent, GGP great-grandparent, SIB sibling, AUNT aunt or uncle,
     * GAUNT great-aunt or great-uncle, GGAUNT great-great-aunt or -uncle, 1C first cousin,
     * 1C1R first cousin once removed and so on. A leading H means half.
     *
     * @return string|null Null for a direct line beyond great-grandparents, which has no usual name here
     */
    public function code(): string|null
    {
        return self::codeFor($this->up1, $this->up2, $this->half);
    }

    /**
     * The code for a relationship given by the generations from each of the two up to the common ancestors,
     * also for somebody who is not in the tree.
     */
    public static function codeFor(int $up1, int $up2, bool $half): string|null
    {
        $near = min($up1, $up2);
        $far  = max($up1, $up2);
        $half = $half ? 'H' : '';

        if ($near === 0) {
            return [1 => 'PC', 2 => 'GP', 3 => 'GGP'][$far] ?? null;
        }

        if ($near === 1) {
            return match ($far) {
                1       => $half . 'SIB',
                2       => $half . 'AUNT',
                3       => $half . 'GAUNT',
                4       => $half . 'GGAUNT',
                default => null,
            };
        }

        $removed = $far - $near;

        return $half . ($near - 1) . 'C' . ($removed > 0 ? $removed . 'R' : '');
    }

    /**
     * The first list without the values of the second, each value removed once.
     *
     * @param list<int> $all
     * @param list<int> $remove
     *
     * @return list<int>
     */
    private static function without(array $all, array $remove): array
    {
        foreach ($remove as $value) {
            $key = array_search($value, $all, true);

            if ($key !== false) {
                unset($all[$key]);
            }
        }

        return array_values($all);
    }

    /**
     * Are these two the father and mother of one of the individuals in the list?
     *
     * @param list<string>            $couple
     * @param array<string,list<int>> $individuals
     */
    private static function areParentsOfOne(Pedigree $pedigree, array $couple, array $individuals): bool
    {
        foreach ($individuals as $id => $unused) {
            $parents = $pedigree->parents((string) $id);

            if (in_array($parents->father, $couple, true) && in_array($parents->mother, $couple, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every ancestor with the generations at which they are reached; the individual itself is generation 0.
     * An ancestor reached on two paths has two entries.
     *
     * @return array<string,list<int>>
     */
    private static function ancestorDepths(Pedigree $pedigree, string $id): array
    {
        self::$cache ??= new WeakMap();

        $cached = self::$cache[$pedigree] ?? [];

        if (!isset($cached[$id])) {
            $cached[$id]            = self::findAncestorDepths($pedigree, $id);
            self::$cache[$pedigree] = $cached;
        }

        return $cached[$id];
    }

    /**
     * @return array<string,list<int>>
     */
    private static function findAncestorDepths(Pedigree $pedigree, string $id): array
    {
        $depths  = [$id => [0]];
        $current = [$id];

        for ($generation = 1; $generation <= self::GENERATIONS && $current !== []; $generation++) {
            $next = [];

            foreach ($current as $child) {
                $parents = $pedigree->parents($child);

                foreach ([$parents->father, $parents->mother] as $parent) {
                    if ($parent !== null) {
                        $depths[$parent][] = $generation;
                        $next[]            = $parent;
                    }
                }
            }

            $current = $next;
        }

        return $depths;
    }
}
