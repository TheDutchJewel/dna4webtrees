<?php

declare(strict_types=1);

namespace Dna4Webtrees\Haplo;

/**
 * Places a list of mtDNA mutations in the MTree of YFull. No webtrees dependency.
 *
 * The method is that of HaploGrep (Kloss-Brandstätter et al. 2011; Weissensteiner et al. 2016; source of
 * haplogrep-core, KylczynskiResult and Phylotree, Apache-2.0), which YFull uses as well ("For the mtDNA haplogroup
 * classification YFull uses Kulczynski distance", yfull.com FAQ):
 *
 * - Every clade is described by its differences from the rCRS: the RSRS at the root, changed by the mutations on
 *   the way down. A back mutation takes a difference away again.
 * - Each difference has a weight. Found is the weight of the expected differences that the sample has. The score
 *   is half "found / weight of all differences of the sample" plus half "found / weight of all expected
 *   differences"; the clade with the highest score wins.
 * - The weight follows from how often the change occurs in the tree: 10 - 9 ln(n) / ln(n max). This reproduces the
 *   weights of HaploGrep for PhyloTree 17 (4462 of 4560 to one decimal, the others within 0.1); here it is applied
 *   to the YFull tree, which is finer than PhyloTree. For the orientation to the rCRS, the changes on the way from
 *   the root to H2a2a1 count in the other direction, as in the rCRS version of PhyloTree.
 * - Unstable positions are left out (MtReference::HOTSPOTS).
 *
 * Insertions and deletions of more than one base in the tree are not used.
 */
final class MtClade implements CladeTree
{
    /** @var array<string,self> */
    private static array $cache = [];

    /** @var list<list<int>> */
    private array $children = [];

    /** @var array<int,list<array{0:string,1:string,2:string}>> Clade => changes: key, from, to */
    private array $events = [];

    /** @var array<string,float> Variant => weight */
    private array $weights = [];

    /** @var array<string,int>|null */
    private array|null $by_name = null;

    private int $root = 0;

    /**
     * @param list<string>       $names
     * @param list<int>          $parents   -1 for the root
     * @param array<int,string>  $mutations Clade => mutations as in the YFull tree
     */
    public function __construct(private readonly array $names, private readonly array $parents, array $mutations, private readonly string $version)
    {
        foreach ($parents as $node => $parent) {
            $this->children[$node] ??= [];

            if ($parent >= 0) {
                $this->children[$parent][] = $node;
            } else {
                $this->root = $node;
            }
        }

        foreach ($mutations as $node => $list) {
            // The mutations of the root lead to it from outside the tree; the root itself is the RSRS.
            if ($node === $this->root) {
                continue;
            }

            foreach (explode(',', $list) as $mutation) {
                $event = self::event(trim($mutation));

                if ($event !== null) {
                    $this->events[$node][] = $event;
                }
            }
        }

        $this->weights = $this->countWeights();
    }

    public static function fromIndex(YTreeIndex $index): self|null
    {
        if (!$index->hasMutations()) {
            return null;
        }

        return self::$cache[$index->version()] ??= new self($index->names(), $index->parents(), $index->mutations(), $index->version());
    }

    public function isList(string $text): bool
    {
        return MtReference::isList($text);
    }

    public function find(string $query): YCladeResult|null
    {
        $sample = MtReference::parse($query);

        if ($sample === null) {
            return null;
        }

        return $this->classify($sample['variants']);
    }

    /**
     * The best clade for differences from the rCRS. The score of YCladeResult is the match in percent; positives
     * and negatives count the expected differences found and missing; unknown lists the differences of the sample
     * that the clade does not explain.
     *
     * @param array<string,string> $variants Key => state, as MtReference::parse() gives them
     */
    public function classify(array $variants): YCladeResult|null
    {
        $sample = [];

        foreach ($variants as $key => $state) {
            $variant = MtReference::variant((string) $key, $state);

            if (!MtReference::isHotspot($variant)) {
                $sample[$variant] = true;
            }
        }

        $sample_weight = 0.0;

        foreach (array_keys($sample) as $variant) {
            $sample_weight += $this->weight((string) $variant);
        }

        // The state of every position that changes somewhere, starting with the RSRS at the root.
        $state    = [];
        $expected = 0.0;
        $found    = 0.0;

        foreach (MtReference::RSRS as $position => $base) {
            $state[(string) $position] = $base;
            $variant                   = MtReference::variant((string) $position, $base);
            $expected                  += $this->weight($variant);
            $found                     += isset($sample[$variant]) ? $this->weight($variant) : 0.0;
        }

        $best       = $this->root;
        $best_score = $this->score($found, $expected, $sample_weight);
        $tie        = false;

        // Depth first, undoing the changes of a clade when it is left.
        $stack = [[$this->root, false]];
        $undo  = [];

        while ($stack !== []) {
            [$node, $leaving] = array_pop($stack);

            if ($leaving) {
                foreach (array_reverse($undo[$node] ?? []) as [$key, $old]) {
                    [$expected, $found] = $this->change($state, $key, $old, $sample, $expected, $found);
                }

                unset($undo[$node]);
                continue;
            }

            if ($node !== $this->root) {
                foreach ($this->events[$node] ?? [] as [$key, , $to]) {
                    $undo[$node][] = [$key, $state[$key] ?? MtReference::rsrsBase($key)];
                    [$expected, $found] = $this->change($state, $key, $to, $sample, $expected, $found);
                }

                $score = $this->score($found, $expected, $sample_weight);

                if ($score > $best_score + 1e-12) {
                    $best       = $node;
                    $best_score = $score;
                    $tie        = false;
                } elseif (abs($score - $best_score) <= 1e-12 && !$this->isAbove($best, $node)) {
                    $tie = true;
                }
            }

            $stack[] = [$node, true];

            foreach (array_reverse($this->children[$node] ?? []) as $child) {
                $stack[] = [$child, false];
            }
        }

        $differences = $this->differences($best);
        $found_list  = array_intersect_key($differences, $sample);

        return new YCladeResult(
            $best,
            $this->names[$best] ?? '',
            $this->lineage($best),
            (int) round(100 * $best_score),
            count($found_list),
            count($differences) - count($found_list),
            array_map(strval(...), array_keys(array_diff_key($sample, $differences))),
            $tie,
            $this->version,
        );
    }

    /**
     * The differences from the rCRS that a clade has, without the unstable positions.
     *
     * @return array<string,true>
     */
    public function differences(int $node): array
    {
        $path = [];

        for (; $node >= 0; $node = $this->parents[$node] ?? -1) {
            $path[] = $node;
        }

        $state = [];

        foreach (MtReference::RSRS as $position => $base) {
            $state[(string) $position] = $base;
        }

        foreach (array_reverse($path) as $clade) {
            if ($clade === $this->root) {
                continue;
            }

            foreach ($this->events[$clade] ?? [] as [$key, , $to]) {
                $state[$key] = $to;
            }
        }

        $differences = [];

        foreach ($state as $key => $base) {
            $variant = MtReference::variant((string) $key, $base);

            if ($base !== MtReference::rcrsBase((string) $key) && $base !== '' && !MtReference::isHotspot($variant)) {
                $differences[$variant] = true;
            }
        }

        return $differences;
    }

    public function weight(string $variant): float
    {
        return MtReference::isHotspot($variant) ? 0.0 : ($this->weights[$variant] ?? 0.0);
    }

    public function resolve(string $haplogroup): int|null
    {
        $this->by_name ??= array_flip($this->names);

        return $this->by_name[trim($haplogroup)] ?? null;
    }

    public function fitOneLine(int $first, int $second): bool
    {
        return $this->isAbove($first, $second) || $this->isAbove($second, $first);
    }

    /**
     * @return list<string>
     */
    public function lineage(int $node): array
    {
        $names = [];

        for (; $node >= 0; $node = $this->parents[$node] ?? -1) {
            if (($this->names[$node] ?? '') !== '') {
                $names[] = $this->names[$node];
            }
        }

        return array_reverse($names);
    }

    private function isAbove(int $upper, int $lower): bool
    {
        for ($node = $lower; $node >= 0; $node = $this->parents[$node] ?? -1) {
            if ($node === $upper) {
                return true;
            }
        }

        return false;
    }

    /**
     * Set a position to a new state and keep the sums of expected and found weights up to date.
     *
     * @param array<string,string> $state
     * @param array<string,true>   $sample
     *
     * @return array{0:float,1:float} Expected and found
     */
    private function change(array &$state, string $key, string $to, array $sample, float $expected, float $found): array
    {
        $reference = MtReference::rcrsBase($key);
        $old       = $state[$key] ?? MtReference::rsrsBase($key);

        if ($old === $to) {
            return [$expected, $found];
        }

        foreach ([[$old, -1.0], [$to, 1.0]] as [$base, $sign]) {
            if ($base !== $reference && $base !== '') {
                $variant  = MtReference::variant($key, $base);
                $weight   = $this->weight($variant);
                $expected += $sign * $weight;
                $found    += isset($sample[$variant]) ? $sign * $weight : 0.0;
            }
        }

        $state[$key] = $to;

        return [$expected, $found];
    }

    /**
     * The Kulczynski measure as HaploGrep computes it.
     */
    private function score(float $found, float $expected, float $sample_weight): float
    {
        $in_sample = $sample_weight > 0 ? $found / $sample_weight : 0.0;
        $in_clade  = $expected > 1e-9 ? $found / $expected : 1.0;

        if ($in_sample > 0 && $in_clade > 0) {
            return 0.5 * $in_sample + 0.5 * $in_clade;
        }

        return 0.5 * max($in_sample, $in_clade, 0.0);
    }

    /**
     * How often each change occurs in the tree, turned into a weight, as seen from the rCRS.
     *
     * @return array<string,float>
     */
    private function countWeights(): array
    {
        $on_path = [];
        $node    = array_flip($this->names)['H2a2a1'] ?? null;

        for (; $node !== null && $node >= 0; $node = $this->parents[$node] ?? -1) {
            $on_path[$node] = true;
        }

        $count = [];

        foreach ($this->events as $node => $events) {
            foreach ($events as [$key, $from, $to]) {
                if (isset($on_path[$node])) {
                    // Seen from the rCRS the change goes the other way.
                    [$from, $to] = [$to, $from];
                }

                if ($to !== '') {
                    $variant         = MtReference::variant($key, $to);
                    $count[$variant] = ($count[$variant] ?? 0) + 1;
                }
            }
        }

        $maximum = $count === [] ? 1 : max($count);

        return array_map(static fn (int $n): float => $maximum > 1 ? 10 - 9 * log($n) / log($maximum) : 10.0, $count);
    }

    /**
     * One mutation of the YFull tree: a substitution, a deletion or an insertion of one base.
     *
     * @return array{0:string,1:string,2:string}|null Key, state before, state after; "-" for deleted, "" for absent
     */
    private static function event(string $mutation): array|null
    {
        // T7028C, A73G!, C16519T!!
        if (preg_match('/^([ACGT])(\d{1,5})([ACGT])!*$/', $mutation, $match) === 1) {
            return [$match[2], $match[1], $match[3]];
        }

        // T15940d
        if (preg_match('/^([ACGT])(\d{1,5})d!*$/', $mutation, $match) === 1) {
            return [$match[2], $match[1], '-'];
        }

        // A955AC: a C inserted after position 955
        if (preg_match('/^([ACGT])(\d{1,5})\1([ACGT])!*$/', $mutation, $match) === 1) {
            return [$match[2] . '.1', '', $match[3]];
        }

        // TA2150T!: the inserted base is gone again
        if (preg_match('/^([ACGT])([ACGT])(\d{1,5})\1!*$/', $mutation, $match) === 1) {
            return [$match[3] . '.1', $match[2], ''];
        }

        return null;
    }
}
