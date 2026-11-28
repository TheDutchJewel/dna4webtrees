<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Dna\Clusters;
use Dna4Webtrees\Dna\GeneticMap;
use Dna4Webtrees\Dna\MatchData;
use Dna4Webtrees\Dna\Triangulation;
use PHPUnit\Framework\TestCase;

final class ClustersTest extends TestCase
{
    /**
     * Four pairs of great-grandparents, two second or third cousins from each, who match each other.
     */
    public function testFourGroupsWithoutOverlap(): void
    {
        $matches = ['a1' => 310.0, 'a2' => 120.0, 'b1' => 280.0, 'b2' => 95.0, 'c1' => 250.0, 'c2' => 200.0, 'd1' => 230.0, 'd2' => 90.0];
        $shared  = [['a1', 'a2'], ['b1', 'b2'], ['c1', 'c2'], ['d2', 'd1']];

        $result = Clusters::leeds($matches, $shared);

        self::assertCount(4, $result['groups']);
        self::assertSame(['a1', 'b1', 'c1', 'd1'], array_column($result['groups'], 'starter'));
        self::assertSame(['a1', 'a2'], $result['groups'][0]['members']);
        self::assertSame([3], $result['of']['d2']);
        self::assertSame([], $result['overlaps']);
        self::assertSame(4, $result['pairs']);
    }

    /**
     * The example of Leeds: the next colour starts at the highest match without one,
     * and somebody who has a colour gets the new one as well.
     */
    public function testAMatchCanHaveSeveralColours(): void
    {
        $matches = ['p1' => 300.0, 'p2' => 250.0, 'p3' => 200.0, 'p4' => 150.0];
        $shared  = [['p1', 'p2'], ['p3', 'p2'], ['p3', 'p4']];

        $result = Clusters::leeds($matches, $shared);

        self::assertSame(['p1', 'p3'], array_column($result['groups'], 'starter'));
        self::assertSame([0, 1], $result['of']['p2']);
        self::assertSame(['p3', 'p2', 'p4'], $result['groups'][1]['members']);
        // One of the two in the first group is in the second as well: that is not most of them.
        self::assertSame([], $result['overlaps']);
    }

    public function testMostOfAGroupInAnotherIsReported(): void
    {
        $matches = ['p1' => 300.0, 'p2' => 250.0, 'p3' => 240.0, 'p4' => 200.0];
        // p4 does not match p1, so it starts a group, and p2 and p3 are in both.
        $shared = [['p1', 'p2'], ['p1', 'p3'], ['p4', 'p2'], ['p4', 'p3']];

        $result = Clusters::leeds($matches, $shared);

        self::assertCount(2, $result['groups']);
        self::assertSame([[0, 1], [1, 0]], $result['overlaps']);
    }

    /**
     * A first cousin descends from two grandparents: no group starts there, and the cousin gets
     * every colour of the people they match. The same goes for matches below 90 cM.
     */
    public function testCloserAndMoreDistantMatchesAreAddedAfterwards(): void
    {
        $matches = ['cousin' => 850.0, 'a1' => 300.0, 'a2' => 150.0, 'b1' => 200.0, 'far' => 40.0, 'alone' => 30.0, 'edge' => 400.0];
        $shared  = [['cousin', 'a1'], ['cousin', 'b1'], ['a1', 'a2'], ['far', 'a2'], ['cousin', 'far']];

        $result = Clusters::leeds($matches, $shared);

        self::assertSame(['edge', 'a1', 'b1'], array_column($result['groups'], 'starter'));
        self::assertSame([1, 2], $result['of']['cousin']);
        self::assertSame([1], $result['of']['far']);
        self::assertSame([], $result['of']['alone']);
        self::assertSame(['cousin', 'far'], $result['groups'][1]['added']);
        self::assertSame(['a1', 'a2'], $result['groups'][1]['members']);
    }

    public function testPairsWithUnknownMatchesAndDuplicatesAreIgnored(): void
    {
        $result = Clusters::leeds(['a' => 100.0, 'b' => 100.0], [['a', 'b'], ['b', 'a'], ['a', 'x'], ['a', 'a']]);

        self::assertSame(1, $result['pairs']);
        self::assertSame(['a', 'b'], $result['groups'][0]['members']);
    }

    public function testGeneticMapInterpolates(): void
    {
        $map = new GeneticMap(['1' => [[1000, 2000, 4000], [0.0, 10.0, 12.0]]]);

        self::assertSame(0.0, $map->position('1', 500));
        self::assertSame(5.0, $map->position('1', 1500));
        self::assertSame(11.0, $map->position('1', 3000));
        self::assertSame(12.0, $map->position('1', 9000));
        self::assertSame(6.0, $map->length('1', 1500, 3000));
        self::assertNull($map->length('Y', 1, 2));
    }

    /**
     * The map that comes with the module: the lengths are those of the source files.
     */
    public function testGeneticMapOfTheModule(): void
    {
        $map = GeneticMap::grch37();

        self::assertEqualsWithDelta(286.28, (float) $map->length('1', 0, 300_000_000), 0.01);
        self::assertEqualsWithDelta(180.84, (float) $map->length('X', 0, 300_000_000), 0.01);
        self::assertEqualsWithDelta(0.4395, (float) $map->position('1', 254996), 0.0001);

        $total = 0.0;

        for ($chromosome = 1; $chromosome <= 22; $chromosome++) {
            $total += (float) $map->length((string) $chromosome, 0, 300_000_000);
        }

        self::assertEqualsWithDelta(3545.8, $total, 0.1);
    }

    public function testTriangulationNeedsAllThreePairs(): void
    {
        // 1 cM per million base pairs.
        $map = new GeneticMap(['1' => [[0, 100_000_000], [0.0, 100.0]], 'X' => [[0, 100_000_000], [0.0, 100.0]]]);

        $ab = [['chromosome' => '1', 'start' => 10_000_000, 'end' => 40_000_000]];
        $ac = [['chromosome' => '1', 'start' => 20_000_000, 'end' => 50_000_000]];

        // B and C do not match each other there: the two are on different copies of the chromosome.
        self::assertSame([], Triangulation::regions($ab, $ac, [['chromosome' => '1', 'start' => 60_000_000, 'end' => 90_000_000]], $map));
        self::assertSame([], Triangulation::regions($ab, $ac, [], $map));

        $regions = Triangulation::regions($ab, $ac, [['chromosome' => '1', 'start' => 15_000_000, 'end' => 32_000_000]], $map);

        self::assertSame([['chromosome' => '1', 'start' => 20_000_000, 'end' => 32_000_000, 'cm' => 12.0]], $regions);
    }

    public function testTriangulationCountsTheCommonRegionOnly(): void
    {
        $map = new GeneticMap(['1' => [[0, 100_000_000], [0.0, 100.0]], 'X' => [[0, 100_000_000], [0.0, 100.0]]]);

        // Three segments of 30 cM each, but only 5 cM are common to all.
        $ab = [['chromosome' => '1', 'start' => 10_000_000, 'end' => 40_000_000]];
        $ac = [['chromosome' => '1', 'start' => 35_000_000, 'end' => 65_000_000]];
        $bc = [['chromosome' => '1', 'start' => 20_000_000, 'end' => 50_000_000]];

        self::assertSame([], Triangulation::regions($ab, $ac, $bc, $map));

        // On the X chromosome 12 cM are not enough, 15 cM are.
        $x = static fn (int $start, int $end): array => [['chromosome' => 'X', 'start' => $start, 'end' => $end]];

        self::assertSame([], Triangulation::regions($x(0, 12_000_000), $x(0, 12_000_000), $x(0, 12_000_000), $map));
        self::assertCount(1, Triangulation::regions($x(0, 15_000_000), $x(0, 20_000_000), $x(0, 15_000_000), $map));
    }

    public function testSharedMatchesInTheNoteOfAMatch(): void
    {
        $gedcom = MatchData::toGedcom(62.0, null, 'J. S.', 3, 28.4, '2023', 'MyHeritage', 'A remark', 'confidential', null, "I88; M. K.\nI88;; @I97@ ");

        self::assertStringContainsString("\n3 CONT Shared matches: I88; M. K.; I97\n", $gedcom);

        $data = MatchData::fromGedcom($gedcom);

        self::assertSame(['I88', 'M. K.', 'I97'], $data->shared);
        self::assertSame('J. S.', $data->name);
        self::assertSame(3, $data->segments);
        self::assertSame('A remark', $data->text);

        self::assertSame([], MatchData::fromGedcom("1 FACT 62\n2 TYPE DNA Match\n2 NOTE Match: J. S.")->shared);
    }
}
