<?php

declare(strict_types=1);

namespace Dna4Webtrees\Haplo;

use Dna4Webtrees\Dna\Classifier;

/**
 * Do the Y-DNA entries of one paternal line fit together?
 *
 * With the YFull tree: every entry is placed in the tree (a SNP list by calculation, a haplogroup by its name),
 * and two entries contradict each other if neither clade is above the other.
 * Without the tree, or for entries that cannot be placed: only the first letter of the haplogroup is compared.
 */
final class YLine
{
    public function __construct(private readonly CladeTree|null $clades)
    {
    }

    /**
     * The clade calculated from a list of SNP results, or null if this is not such a list or the tree is missing.
     */
    public function calculated(string $value): YCladeResult|null
    {
        return $this->clades !== null && $this->clades->isList($value) ? $this->clades->find($value) : null;
    }

    /**
     * @param list<string> $values The values of the entries on one line
     *
     * @return array{by:string,names:list<string>}|null Null if nothing contradicts. "by" is "tree" or "letter".
     */
    public function contradiction(array $values): array|null
    {
        $nodes   = [];
        $letters = [];

        foreach ($values as $value) {
            $node = null;

            if ($this->clades !== null) {
                $node = $this->clades->isList($value) ? $this->clades->find($value)?->node : $this->clades->resolve($value);
            }

            if ($node !== null) {
                $nodes[$node] = $node;
            } else {
                $letter = Classifier::haplogroupLetter($value);

                if ($letter !== null) {
                    $letters[$letter] = $letter;
                }
            }
        }

        $nodes = array_values($nodes);

        foreach ($nodes as $i => $first) {
            foreach (array_slice($nodes, $i + 1) as $second) {
                if ($this->clades !== null && !$this->clades->fitOneLine($first, $second)) {
                    return ['by' => 'tree', 'names' => [$this->name($first), $this->name($second)]];
                }
            }
        }

        // Entries that could not be placed in the tree are compared by letter, also with the placed ones.
        foreach ($nodes as $node) {
            $letter           = substr($this->name($node), 0, 1);
            $letters[$letter] = $letter;
        }

        if (count($letters) > 1) {
            sort($letters);

            return ['by' => 'letter', 'names' => array_values($letters)];
        }

        return null;
    }

    private function name(int $node): string
    {
        $lineage = $this->clades?->lineage($node) ?? [];

        return $lineage === [] ? '' : $lineage[count($lineage) - 1];
    }
}
