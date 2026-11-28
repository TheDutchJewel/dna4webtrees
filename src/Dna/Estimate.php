<?php

declare(strict_types=1);

namespace Dna4Webtrees\Dna;

/**
 * How likely each degree of relationship is, given the number of shared segments and their total length.
 * No webtrees dependency.
 *
 * This is the model of recent ancestry in ERSA: Huff CD et al., "Maximum-likelihood estimation of recent shared
 * ancestry (ERSA)", Genome Research 21 (2011), 768-774, doi:10.1101/gr.115972.110, equations 5 to 8.
 * Two people are related through d meioses and a common ancestors (one, or two for a couple):
 *
 * - the number of shared segments longer than a threshold t is Poisson with the mean
 *   a (r d + c) / 2^(d-1) * exp(-d t / 100), with c = 22 autosomes and r = 35.3 recombinations per generation;
 * - the length x of such a segment has the density d / 100 * exp(-d (x - t) / 100).
 *
 * So the likelihood of n segments with the lengths x depends on n and on the sum of x only, and the figures
 * that the companies report for a match are enough. Gramps Web estimates relationships with the same model.
 *
 * What is left out: the second half of ERSA, the DNA that two unrelated people of one population share. Without
 * it distant relationships are not calibrated.
 *
 * Parent and child and full siblings do not fit the model: they share whole chromosomes, or both copies. With a
 * table of segments with positions they are told by the coverage, the share of the chromosomes 1 to 22 (in cM of
 * the genetic map) covered by at least one shared segment, as Gramps Web does it. A parent and a child share all of
 * it; full siblings about 3/4, other relatives of the second degree about 1/2. The spread is that of a simulation,
 * tools/coverage-simulation.py, which reproduces the values of Hill and Weir (2011) for half siblings and
 * grandparents. Without positions they are not recognised, and amounts above MAXIMUM_CM get no estimate.
 *
 * Huff et al. report for the full method: within one degree for 97 % of relatives of the first to fifth
 * degree and for 80 % of the sixth and seventh degree; it "drops off rapidly beyond this point".
 */
final class Estimate
{
    public const RECOMBINATIONS = 35.3;
    public const AUTOSOMES      = 22;

    // The companies report segments from about this length. Gramps Web uses the same value.
    public const THRESHOLD = 7.0;

    public const MAXIMUM_MEIOSES = 14;

    // More distant degrees are shown as one.
    public const MAXIMUM_DEGREE = 9;

    // From here on the two can be parent and child (Shared cM Project 4.0: at least 2376 cM).
    public const MAXIMUM_CM = 2300.0;

    // The relationship in the tree is called unlikely below this share of the best likelihood, as in Gramps Web.
    public const CONFLICT = 0.01;

    // Coverage above which the two are parent and child. Of 20000 simulated pairs of full siblings the highest
    // coverage was 0.903, the 99.9th percentile 0.872.
    public const PARENT_CHILD_COVERAGE = 0.9;

    // Mean and standard deviation of the coverage (tools/coverage-simulation.py). For the second degree the
    // widest spread is taken, that of grandparent and grandchild.
    public const FULL_SIBLING_COVERAGE  = [0.75, 0.0435];
    public const SECOND_DEGREE_COVERAGE = [0.5, 0.0712];

    public const PARENT_CHILD  = 'parent-child';
    public const FULL_SIBLINGS = 'full-siblings';

    /**
     * The degree of a relationship: half siblings, grandparents and aunts are of the second degree,
     * first cousins of the third, second cousins of the fifth.
     */
    public static function degree(int $meioses, int $ancestors): int
    {
        return $meioses - $ancestors + 1;
    }

    /**
     * The natural logarithm of the likelihood of n segments with this total length.
     */
    public static function logLikelihood(int $segments, float $total, int $meioses, int $ancestors, float $threshold = self::THRESHOLD): float
    {
        $mean = $ancestors * (self::RECOMBINATIONS * $meioses + self::AUTOSOMES) / 2 ** ($meioses - 1) * exp(-$meioses * $threshold / 100);

        $log_factorial = 0.0;

        for ($i = 2; $i <= $segments; $i++) {
            $log_factorial += log($i);
        }

        return $segments * log($mean) - $mean - $log_factorial
            + $segments * log($meioses / 100)
            - $meioses / 100 * ($total - $segments * $threshold);
    }

    /**
     * The probability of each degree, with every kind of relationship equally likely beforehand.
     *
     * @return array<int,float>|null Degree => probability, the degrees from MAXIMUM_DEGREE on as one.
     *                               Null if the model does not apply to these figures.
     */
    public static function degrees(int $segments, float $total, float $threshold = self::THRESHOLD, float|null $coverage = null): array|null
    {
        if ($coverage !== null && $coverage > self::PARENT_CHILD_COVERAGE) {
            // Parent and child: degree 1, see firstDegree()
            return [1 => 1.0];
        }

        if (!self::applies($segments, $total, $threshold, $coverage)) {
            return null;
        }

        $logs = [];

        foreach (self::classes() as [$meioses, $ancestors]) {
            $logs[] = [min(self::MAXIMUM_DEGREE, self::degree($meioses, $ancestors)), self::logLikelihood($segments, $total, $meioses, $ancestors, $threshold)];
        }

        $best    = max(array_column($logs, 1));
        $degrees = [];
        $sum     = 0.0;

        foreach ($logs as [$degree, $log]) {
            $weight           = exp($log - $best);
            $degrees[$degree] = ($degrees[$degree] ?? 0.0) + $weight;
            $sum              += $weight;
        }

        $degrees = array_map(static fn (float $weight): float => $weight / $sum, $degrees);

        // With the coverage the second degree is split between full siblings (degree 1) and the others.
        if ($coverage !== null && isset($degrees[2])) {
            $share      = 1 / (1 + exp(-self::siblingLogRatio($coverage)));
            $degrees[1] = $degrees[2] * $share;
            $degrees[2] *= 1 - $share;
        }

        ksort($degrees);

        return $degrees;
    }

    /**
     * What degree 1 stands for: parent and child if the coverage says so, otherwise full siblings.
     * Null without a coverage, as degree 1 does not occur then.
     */
    public static function firstDegree(float|null $coverage): string|null
    {
        if ($coverage === null) {
            return null;
        }

        return $coverage > self::PARENT_CHILD_COVERAGE ? self::PARENT_CHILD : self::FULL_SIBLINGS;
    }

    /**
     * The share of the chromosomes 1 to 22 covered by at least one of the segments, in cM of the genetic map.
     * Overlapping segments count once.
     *
     * @param list<array{chromosome:string,start:int,end:int}> $positions
     *
     * @return float|null Null without a segment on the chromosomes 1 to 22
     */
    public static function coverage(array $positions, GeneticMap $map): float|null
    {
        $by_chromosome = [];

        foreach ($positions as $position) {
            if ($position['chromosome'] !== 'X' && $position['end'] > $position['start']) {
                $by_chromosome[$position['chromosome']][] = [$position['start'], $position['end']];
            }
        }

        if ($by_chromosome === []) {
            return null;
        }

        $covered = 0.0;
        $total   = 0.0;

        for ($number = 1; $number <= 22; $number++) {
            $total += (float) $map->length((string) $number, 0, PHP_INT_MAX);
        }

        foreach ($by_chromosome as $chromosome => $intervals) {
            sort($intervals);
            $current = null;

            foreach ([...$intervals, null] as $interval) {
                if ($interval !== null && $current !== null && $interval[0] <= $current[1]) {
                    $current[1] = max($current[1], $interval[1]);
                    continue;
                }

                if ($current !== null) {
                    $covered += (float) $map->length((string) $chromosome, $current[0], $current[1]);
                }

                $current = $interval;
            }
        }

        return $total > 0.0 ? min(1.0, $covered / $total) : null;
    }

    /**
     * The log likelihood ratio of the coverage for full siblings against the other relatives of the second degree,
     * under a normal approximation.
     */
    private static function siblingLogRatio(float $coverage): float
    {
        $log_normal = static fn (array $distribution): float => -log($distribution[1]) - (($coverage - $distribution[0]) ** 2) / (2 * $distribution[1] ** 2);

        return $log_normal(self::FULL_SIBLING_COVERAGE) - $log_normal(self::SECOND_DEGREE_COVERAGE);
    }

    /**
     * How the likelihood of one relationship compares with that of the best one: 1 for the best, towards 0
     * for a relationship that the figures speak against.
     *
     * @return float|null Null if the model does not apply to these figures or to this relationship
     */
    public static function fit(int $segments, float $total, int $meioses, int $ancestors, float $threshold = self::THRESHOLD, float|null $coverage = null): float|null
    {
        $parent_child = $meioses === 1;
        $siblings     = $meioses === 2 && $ancestors === 2;

        // Parent and child are told by the coverage alone: it fits or it does not.
        if ($coverage !== null && ($parent_child || $coverage > self::PARENT_CHILD_COVERAGE)) {
            return $parent_child === ($coverage > self::PARENT_CHILD_COVERAGE) ? 1.0 : 0.0;
        }

        if ($parent_child || ($siblings && $coverage === null) || $meioses > self::MAXIMUM_MEIOSES || !self::applies($segments, $total, $threshold, $coverage)) {
            return null;
        }

        $best          = -INF;
        $second_degree = -INF;

        foreach (self::classes() as [$d, $a]) {
            $log  = self::logLikelihood($segments, $total, $d, $a, $threshold);
            $best = max($best, $log);

            if (self::degree($d, $a) === 2) {
                $second_degree = max($second_degree, $log);
            }
        }

        // Full siblings: the best of the second degree, weighed by the coverage.
        $siblings_log = $coverage === null ? -INF : $second_degree + self::siblingLogRatio($coverage);
        $best         = max($best, $siblings_log);
        $tree         = $siblings ? $siblings_log : self::logLikelihood($segments, $total, $meioses, $ancestors, $threshold);

        return exp($tree - $best);
    }

    /**
     * The figures of a match that the model needs: segments on the chromosomes 1 to 22 and their total length.
     * With a table of segments the X chromosome is left out and the threshold is lowered to the shortest segment.
     *
     * @return array{segments:int,total:float,threshold:float,coverage:float|null}|null
     */
    public static function input(MatchData $data): array|null
    {
        if ($data->positions !== []) {
            $lengths = [];

            foreach ($data->positions as $position) {
                if ($position['chromosome'] !== 'X') {
                    $lengths[] = $position['cm'];
                }
            }

            if ($lengths === []) {
                return null;
            }

            return [
                'segments'  => count($lengths),
                'total'     => array_sum($lengths),
                'threshold' => min(self::THRESHOLD, min($lengths)),
                'coverage'  => self::coverage($data->positions, GeneticMap::grch37()),
            ];
        }

        if ($data->cm === null || $data->segments === null || $data->segments < 1) {
            return null;
        }

        return ['segments' => $data->segments, 'total' => $data->cm, 'threshold' => self::THRESHOLD, 'coverage' => null];
    }

    /**
     * Above MAXIMUM_CM the two can be parent and child, which only the coverage tells.
     */
    private static function applies(int $segments, float $total, float $threshold, float|null $coverage = null): bool
    {
        return $segments >= 1 && $threshold >= 0.0 && ($coverage !== null || $total <= self::MAXIMUM_CM) && $total >= $segments * $threshold;
    }

    /**
     * @return list<array{0:int,1:int}> Meioses and common ancestors, without full siblings
     */
    private static function classes(): array
    {
        $classes = [];

        for ($meioses = 2; $meioses <= self::MAXIMUM_MEIOSES; $meioses++) {
            foreach ([1, 2] as $ancestors) {
                if ($meioses > 2 || $ancestors === 1) {
                    $classes[] = [$meioses, $ancestors];
                }
            }
        }

        return $classes;
    }
}
