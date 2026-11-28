<?php

declare(strict_types=1);

namespace Dna4Webtrees\Haplo;

/**
 * Finds the clade of the YFull tree that fits a list of tested Y-DNA SNPs such as "M269+, U106+, Z301-".
 *
 * The method is that of the Python library yclade by David Straub (MIT), which Gramps Web uses:
 * every clade gets the number of its SNPs tested positive minus the number tested negative;
 * a candidate is every clade with at least one positive SNP; its score is the sum over itself and all
 * clades above it; the candidate with the highest score is the result.
 *
 * yclade has no rule for equal scores. Here the clade deeper in the tree wins, then the name decides,
 * and the result says that there was a tie.
 */
final class YClade implements CladeTree
{
    public function __construct(private readonly YTreeIndex $tree)
    {
    }

    /**
     * Is this text a list of SNP results rather than the name of a haplogroup?
     */
    public static function isSnpList(string $text): bool
    {
        return preg_match('/^\s*[A-Za-z0-9._-]+[+-]\s*(?:,\s*[A-Za-z0-9._-]+[+-]\s*)*,?\s*$/', $text) === 1;
    }

    public function isList(string $text): bool
    {
        return self::isSnpList($text);
    }

    public function find(string $query): YCladeResult|null
    {
        $positive = [];
        $negative = [];
        $unknown  = [];

        foreach (explode(',', $query) as $token) {
            $token = trim($token);

            if ($token === '' || !in_array($token[-1], ['+', '-'], true)) {
                continue;
            }

            $name  = rtrim(substr($token, 0, -1));
            $place = $this->tree->snp($name) ?? $this->tree->snp(strtoupper($name));

            if ($place === null) {
                $unknown[] = $name;
            } elseif ($token[-1] === '+') {
                // Several names of the same SNP count once.
                $positive[$place['snp']] = $place['node'];
            } else {
                $negative[$place['snp']] = $place['node'];
            }
        }

        // A SNP given as both positive and negative says nothing.
        foreach (array_intersect_key($positive, $negative) as $snp => $node) {
            unset($positive[$snp], $negative[$snp]);
        }

        if ($positive === []) {
            return null;
        }

        $own = [];

        foreach ($positive as $node) {
            $own[$node] = ($own[$node] ?? 0) + 1;
        }

        foreach ($negative as $node) {
            $own[$node] = ($own[$node] ?? 0) - 1;
        }

        $best       = null;
        $best_score = PHP_INT_MIN;
        $best_depth = -1;
        $tie        = false;

        foreach (array_unique($positive) as $candidate) {
            $score = 0;
            $depth = 0;

            for ($node = $candidate; $node >= 0; $node = $this->tree->parent($node)) {
                $score += $own[$node] ?? 0;
                $depth++;
            }

            $better = $score > $best_score
                || ($score === $best_score && $depth > $best_depth)
                || ($score === $best_score && $depth === $best_depth && strcmp($this->tree->name($candidate), $this->tree->name((int) $best)) < 0);

            if ($score === $best_score) {
                $tie = true;
            } elseif ($score > $best_score) {
                $tie = false;
            }

            if ($better) {
                $best       = $candidate;
                $best_score = $score;
                $best_depth = $depth;
            }
        }

        if ($best === null) {
            return null;
        }

        return new YCladeResult(
            $best,
            $this->tree->name($best),
            $this->lineage($best),
            $best_score,
            count($positive),
            count($negative),
            $unknown,
            $tie,
            $this->tree->version(),
        );
    }

    /**
     * The clade for a haplogroup as people write it: "R-U106" as in the YFull tree,
     * or with a SNP after the hyphen as in "R1b-L21".
     */
    public function resolve(string $haplogroup): int|null
    {
        $haplogroup = trim($haplogroup);
        $node       = $this->tree->nodeByName($haplogroup);

        if ($node !== null) {
            return $node;
        }

        if (preg_match('/^[A-Z][A-Za-z0-9]*-([A-Za-z0-9._]+)$/', $haplogroup, $match) === 1) {
            $place = $this->tree->snp($match[1]) ?? $this->tree->snp(strtoupper($match[1]));

            return $place['node'] ?? null;
        }

        return null;
    }

    /**
     * Two clades fit one paternal line if one of them is above the other in the tree, or they are the same.
     */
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

        for (; $node >= 0; $node = $this->tree->parent($node)) {
            if ($this->tree->name($node) !== '') {
                $names[] = $this->tree->name($node);
            }
        }

        return array_reverse($names);
    }

    private function isAbove(int $upper, int $lower): bool
    {
        for ($node = $lower; $node >= 0; $node = $this->tree->parent($node)) {
            if ($node === $upper) {
                return true;
            }
        }

        return false;
    }
}
