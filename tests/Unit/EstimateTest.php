<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Dna\Estimate;
use Dna4Webtrees\Dna\GeneticMap;
use Dna4Webtrees\Dna\MatchData;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EstimateTest extends TestCase
{
    public function testDegrees(): void
    {
        self::assertSame(2, Estimate::degree(2, 1)); // half siblings, grandparents
        self::assertSame(2, Estimate::degree(3, 2)); // aunt
        self::assertSame(3, Estimate::degree(4, 2)); // first cousins
        self::assertSame(5, Estimate::degree(6, 2)); // second cousins
        self::assertSame(5, Estimate::degree(5, 1)); // half first cousins once removed
        self::assertSame(7, Estimate::degree(8, 2)); // third cousins
    }

    /**
     * Equations 7 and 8 of Huff et al. 2011, worked out by hand for one case:
     * first cousins (d = 4, a = 2), threshold 7 cM, 2 segments of 30 cM together.
     */
    public function testLikelihoodFollowsTheEquations(): void
    {
        $mean     = 2 * (35.3 * 4 + 22) / 2 ** 3 * exp(-4 * 7 / 100);
        $number   = exp(-$mean) * $mean ** 2 / 2;
        $lengths  = (4 / 100) ** 2 * exp(-4 * (30 - 2 * 7) / 100);

        self::assertEqualsWithDelta(30.84, $mean, 0.01);
        self::assertEqualsWithDelta(log($number * $lengths), Estimate::logLikelihood(2, 30.0, 4, 2, 7.0), 1e-9);
    }

    /**
     * What the model itself expects for a relationship must come out as that degree:
     * the mean number of segments, each with the mean length 100/d above the threshold.
     *
     * @return array<string,array{0:int,1:int}>
     */
    public static function relationships(): array
    {
        return [
            'half siblings'          => [2, 1],
            'first cousins'          => [4, 2],
            'first cousins once rem' => [5, 2],
            'second cousins'         => [6, 2],
            'third cousins'          => [8, 2],
        ];
    }

    #[DataProvider('relationships')]
    public function testTheExpectedFiguresGiveTheDegree(int $meioses, int $ancestors): void
    {
        $segments = (int) round($ancestors * (35.3 * $meioses + 22) / 2 ** ($meioses - 1) * exp(-$meioses * 7 / 100));
        $total    = $segments * (100 / $meioses + 7);
        $degrees  = Estimate::degrees($segments, $total);

        self::assertNotNull($degrees);
        self::assertEqualsWithDelta(1.0, array_sum($degrees), 1e-9);
        self::assertSame(Estimate::degree($meioses, $ancestors), array_search(max($degrees), $degrees, true));
        self::assertGreaterThan(0.5, (float) Estimate::fit($segments, $total, $meioses, $ancestors));
    }

    /**
     * The matches of the test tree Falkenrath: the degree of the relationship in the tree is the most likely.
     */
    public function testKnownMatches(): void
    {
        $best = static fn (int $segments, float $total): int => (int) array_search(max((array) Estimate::degrees($segments, $total)), (array) Estimate::degrees($segments, $total), true);

        self::assertSame(3, $best(25, 849.9)); // first cousin
        self::assertSame(3, $best(27, 900.0)); // first cousin
        self::assertSame(4, $best(15, 429.9)); // first cousin once removed
        self::assertSame(4, $best(14, 400.0)); // first cousin once removed
        self::assertSame(5, $best(9, 229.9));  // second cousin
    }

    public function testFiguresThatSpeakAgainstTheTree(): void
    {
        // 180 cM in 7 segments between two who are first cousins in the tree.
        self::assertLessThan(Estimate::CONFLICT, (float) Estimate::fit(7, 180.0, 4, 2));
        // The same figures for second cousins are fine.
        self::assertGreaterThan(0.5, (float) Estimate::fit(7, 180.0, 6, 2));
    }

    public function testWhereTheModelDoesNotApply(): void
    {
        // Parent and child, full siblings.
        self::assertNull(Estimate::degrees(23, 3485.0));
        self::assertNull(Estimate::fit(40, 1700.0, 1, 1));
        self::assertNull(Estimate::fit(40, 1700.0, 2, 2));
        // Segments shorter than the threshold on average, no segments.
        self::assertNull(Estimate::degrees(10, 50.0));
        self::assertNull(Estimate::degrees(0, 0.0));
        // Beyond what the model covers.
        self::assertNull(Estimate::fit(1, 10.0, 20, 2));
    }

    public function testDistantDegreesAreShownAsOne(): void
    {
        $degrees = (array) Estimate::degrees(1, 9.0);

        self::assertSame(Estimate::MAXIMUM_DEGREE, max(array_keys($degrees)));
        self::assertGreaterThan(0.5, $degrees[Estimate::MAXIMUM_DEGREE]);
    }

    public function testInputFromAMatch(): void
    {
        // Without a table: the figures as recorded.
        $data = MatchData::fromGedcom("1 FACT 229.9\n2 TYPE DNA Match\n2 NOTE Segments: 9\n3 CONT Longest segment: 41");
        self::assertSame(['segments' => 9, 'total' => 229.9, 'threshold' => 7.0, 'coverage' => null], Estimate::input($data));

        // Without the number of segments there is nothing to compute.
        self::assertNull(Estimate::input(MatchData::fromGedcom("1 FACT 229.9\n2 TYPE DNA Match")));

        // With a table: the X chromosome is left out, and a shorter segment lowers the threshold.
        $data = MatchData::fromGedcom("1 ASSO @I2@\n2 RELA DNA\n2 NOTE Chromosome,Start,End,cM\n3 CONT 1,1000000,30000000,25.5\n3 CONT 2,1000000,9000000,6.5\n3 CONT X,1000000,40000000,30");
        $input = (array) Estimate::input($data);
        self::assertSame(2, $input['segments']);
        self::assertSame(32.0, $input['total']);
        self::assertSame(6.5, $input['threshold']);
        self::assertGreaterThan(0.0, $input['coverage']);
    }
    public function testCoverageCountsOverlapsOnce(): void
    {
        // Two chromosomes of 100 cM each, 1 cM per million base pairs; chromosome 2 stands for 2 to 22.
        $map = new GeneticMap(['1' => [[0, 100_000_000], [0.0, 100.0]], '2' => [[0, 100_000_000], [0.0, 100.0]]]);

        $positions = [
            ['chromosome' => '1', 'start' => 0, 'end' => 50_000_000],
            ['chromosome' => '1', 'start' => 40_000_000, 'end' => 60_000_000],
            ['chromosome' => '2', 'start' => 10_000_000, 'end' => 30_000_000],
            ['chromosome' => 'X', 'start' => 0, 'end' => 100_000_000],
        ];

        self::assertEqualsWithDelta(0.4, (float) Estimate::coverage($positions, $map), 1e-9);
        self::assertNull(Estimate::coverage([['chromosome' => 'X', 'start' => 0, 'end' => 9]], $map));
    }

    public function testParentAndChildByTheCoverage(): void
    {
        self::assertSame([1 => 1.0], Estimate::degrees(23, 3485.0, 7.0, 0.97));
        self::assertSame(Estimate::PARENT_CHILD, Estimate::firstDegree(0.97));
        self::assertSame(1.0, Estimate::fit(23, 3485.0, 1, 1, 7.0, 0.97));
        // Parent and child in the tree, but the segments cover far too little.
        self::assertSame(0.0, Estimate::fit(40, 1700.0, 1, 1, 7.0, 0.5));
        // The segments say parent and child, the tree says first cousins.
        self::assertSame(0.0, Estimate::fit(23, 3485.0, 4, 2, 7.0, 0.97));
        // Without positions nothing is said about parent and child.
        self::assertNull(Estimate::fit(23, 3485.0, 1, 1));
    }

    public function testFullSiblingsByTheCoverage(): void
    {
        $siblings = (array) Estimate::degrees(40, 2600.0, 7.0, 0.76);
        $half     = (array) Estimate::degrees(40, 1800.0, 7.0, 0.5);

        self::assertGreaterThan(0.95, $siblings[1]);
        self::assertSame(Estimate::FULL_SIBLINGS, Estimate::firstDegree(0.76));
        self::assertLessThan(0.01, $half[1] ?? 0.0);
        self::assertGreaterThan(0.5, $half[2]);
        self::assertEqualsWithDelta(1.0, array_sum($siblings), 1e-9);

        // Full siblings in the tree: fits with 3/4, not with 1/2.
        self::assertGreaterThan(0.5, (float) Estimate::fit(40, 2600.0, 2, 2, 7.0, 0.76));
        self::assertLessThan(Estimate::CONFLICT, (float) Estimate::fit(40, 1800.0, 2, 2, 7.0, 0.5));
        // Half siblings in the tree with a coverage of full siblings speak against the tree.
        self::assertLessThan(Estimate::CONFLICT, (float) Estimate::fit(40, 2600.0, 2, 1, 7.0, 0.76));
    }

    /**
     * A table that covers each of the chromosomes 1 to 22 from end to end, as for a parent and a child.
     */
    public function testATableOfAParentAndAChild(): void
    {
        $lines = ['Chromosome,Start,End,cM'];
        $map   = GeneticMap::grch37();

        foreach (\Dna4Webtrees\Dna\ChromosomeMap::LENGTHS as $chromosome => $length) {
            if ((string) $chromosome !== 'X') {
                $lines[] = $chromosome . ',100000,' . ($length - 100000) . ',' . round((float) $map->length((string) $chromosome, 100000, $length - 100000), 1);
            }
        }

        $data  = MatchData::fromGedcom("1 ASSO @I2@\n2 RELA DNA\n2 NOTE " . implode("\n3 CONT ", $lines));
        $input = (array) Estimate::input($data);

        self::assertGreaterThan(0.99, $input['coverage']);
        self::assertSame([1 => 1.0], Estimate::degrees($input['segments'], $input['total'], $input['threshold'], $input['coverage']));
    }
}
