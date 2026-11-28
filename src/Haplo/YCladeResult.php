<?php

declare(strict_types=1);

namespace Dna4Webtrees\Haplo;

final class YCladeResult
{
    /**
     * @param string       $clade     Name of the clade in the YFull tree, for example "R-S263"
     * @param list<string> $lineage   Names of the clades from the root to this clade
     * @param int          $score     Positive minus negative SNPs on the way to this clade
     * @param int          $positives Tested SNPs with a positive result that are in the tree
     * @param int          $negatives Tested SNPs with a negative result that are in the tree
     * @param list<string> $unknown   SNP names that are not in the tree
     * @param bool         $tie       Another clade has the same score
     */
    public function __construct(
        public readonly int $node,
        public readonly string $clade,
        public readonly array $lineage,
        public readonly int $score,
        public readonly int $positives,
        public readonly int $negatives,
        public readonly array $unknown,
        public readonly bool $tie,
        public readonly string $version,
    ) {
    }
}
