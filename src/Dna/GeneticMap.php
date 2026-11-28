<?php

declare(strict_types=1);

namespace Dna4Webtrees\Dna;

/**
 * Length of a region of a chromosome in centimorgans, read from a genetic map. No webtrees dependency.
 *
 * The cM of a segment say how often it is broken up when it is passed on; they do not follow from its length
 * in base pairs. So the part that two segments have in common cannot be worked out from their own cM. The usual
 * way is a genetic map, read by linear interpolation between its points (Amy Williams, hapi-dna.org:
 * "the standard approach is to linearly interpolate using the map positions before and after"). DNA Painter
 * and Genetic Affairs do the same with a map of build 37.
 *
 * The companies each use their own map, so the result can differ from their figures by a centimorgan or two.
 */
final class GeneticMap
{
    private static self|null $grch37 = null;

    /**
     * @param array<int|string,array{0:list<int>,1:list<float|int>}> $map Chromosome => positions in base pairs, positions in cM
     */
    public function __construct(private readonly array $map)
    {
    }

    /**
     * The map of HapMap phase II for GRCh37 that comes with the module.
     */
    public static function grch37(): self
    {
        return self::$grch37 ??= new self(require dirname(__DIR__, 2) . '/resources/data/genetic-map-grch37.php');
    }

    /**
     * The position on the map in cM. Before the first and after the last point the map does not go on.
     *
     * @return float|null Null if the map does not have the chromosome
     */
    public function position(string $chromosome, int $base_pair): float|null
    {
        [$positions, $centimorgans] = $this->map[$chromosome] ?? [[], []];

        $last = count($positions) - 1;

        if ($last < 0) {
            return null;
        }

        if ($base_pair <= $positions[0]) {
            return (float) $centimorgans[0];
        }

        if ($base_pair >= $positions[$last]) {
            return (float) $centimorgans[$last];
        }

        // The last point at or before the position.
        $low  = 0;
        $high = $last;

        while ($high - $low > 1) {
            $middle = intdiv($low + $high, 2);

            if ($positions[$middle] <= $base_pair) {
                $low = $middle;
            } else {
                $high = $middle;
            }
        }

        $share = ($base_pair - $positions[$low]) / ($positions[$high] - $positions[$low]);

        return $centimorgans[$low] + $share * ($centimorgans[$high] - $centimorgans[$low]);
    }

    /**
     * The length of a region in cM.
     *
     * @return float|null Null if the map does not have the chromosome
     */
    public function length(string $chromosome, int $start, int $end): float|null
    {
        $from = $this->position($chromosome, $start);
        $to   = $this->position($chromosome, $end);

        return $from === null || $to === null ? null : max(0.0, $to - $from);
    }
}
