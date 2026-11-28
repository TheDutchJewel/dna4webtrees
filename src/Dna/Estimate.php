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
 * it distant relationships are not calibrated. Parent and child and full siblings do not fit the model either:
 * they share whole chromosomes, or both copies, and are not estimated here.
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
    public static function degrees(int $segments, float $total, float $threshold = self::THRESHOLD): array|null
    {
        if (!self::applies($segments, $total, $threshold)) {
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

        ksort($degrees);

        return array_map(static fn (float $weight): float => $weight / $sum, $degrees);
    }

    /**
     * How the likelihood of one relationship compares with that of the best one: 1 for the best, towards 0
     * for a relationship that the figures speak against.
     *
     * @return float|null Null if the model does not apply to these figures or to this relationship
     */
    public static function fit(int $segments, float $total, int $meioses, int $ancestors, float $threshold = self::THRESHOLD): float|null
    {
        // Parent and child, and full siblings.
        if (!self::applies($segments, $total, $threshold) || $meioses < 2 || $meioses > self::MAXIMUM_MEIOSES || ($meioses === 2 && $ancestors === 2)) {
            return null;
        }

        $best = -INF;

        foreach (self::classes() as [$d, $a]) {
            $best = max($best, self::logLikelihood($segments, $total, $d, $a, $threshold));
        }

        return exp(self::logLikelihood($segments, $total, $meioses, $ancestors, $threshold) - $best);
    }

    /**
     * The figures of a match that the model needs: segments on the chromosomes 1 to 22 and their total length.
     * With a table of segments the X chromosome is left out and the threshold is lowered to the shortest segment.
     *
     * @return array{segments:int,total:float,threshold:float}|null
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

            return ['segments' => count($lengths), 'total' => array_sum($lengths), 'threshold' => min(self::THRESHOLD, min($lengths))];
        }

        if ($data->cm === null || $data->segments === null || $data->segments < 1) {
            return null;
        }

        return ['segments' => $data->segments, 'total' => $data->cm, 'threshold' => self::THRESHOLD];
    }

    private static function applies(int $segments, float $total, float $threshold): bool
    {
        return $segments >= 1 && $threshold >= 0.0 && $total <= self::MAXIMUM_CM && $total >= $segments * $threshold;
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
