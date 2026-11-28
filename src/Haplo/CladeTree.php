<?php

declare(strict_types=1);

namespace Dna4Webtrees\Haplo;

/**
 * A tree of haplogroups that can place a list of test results: YClade for Y-SNPs, MtClade for mtDNA mutations.
 */
interface CladeTree
{
    /**
     * Is this text a list of results that find() can place?
     */
    public function isList(string $text): bool;

    public function find(string $query): YCladeResult|null;

    /**
     * The clade for a haplogroup as people write it, or null if it is not in the tree.
     */
    public function resolve(string $haplogroup): int|null;

    /**
     * Two clades fit one line if one of them is above the other in the tree, or they are the same.
     */
    public function fitOneLine(int $first, int $second): bool;

    /**
     * @return list<string> Names of the clades from the root to this clade
     */
    public function lineage(int $node): array;
}
