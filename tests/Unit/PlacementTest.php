<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Dna\Placement;
use PHPUnit\Framework\TestCase;

/**
 * A and B have the children C and D. C has the child E, D has the child F; E and F are first cousins.
 * The unknown person X is a first cousin of both, through a third child of A and B who is not in the tree.
 */
final class PlacementTest extends TestCase
{
    private ArrayPedigree $pedigree;

    protected function setUp(): void
    {
        $this->pedigree = new ArrayPedigree();

        foreach (['A' => 'M', 'B' => 'F', 'C' => 'M', 'Cw' => 'F', 'D' => 'F', 'Dh' => 'M', 'E' => 'F', 'E2' => 'M', 'F' => 'M', 'G' => 'M'] as $id => $sex) {
            $this->pedigree->add($id, $sex);
        }

        $this->pedigree->link('C', 'A', 'B');
        $this->pedigree->link('D', 'A', 'B');
        $this->pedigree->link('E', 'C', 'Cw');
        $this->pedigree->link('E2', 'C', 'Cw');
        $this->pedigree->link('F', 'Dh', 'D');
        $this->pedigree->link('G', null, 'E');
    }

    /**
     * The figures the model expects for first cousins: the mean number of segments, each of the mean length.
     *
     * @return array{segments:int,total:float,threshold:float}
     */
    private static function firstCousins(): array
    {
        $segments = (int) round(2 * (35.3 * 4 + 22) / 2 ** 3 * exp(-4 * 7 / 100));

        return ['segments' => $segments, 'total' => $segments * (100 / 4 + 7), 'threshold' => 7.0];
    }

    public function testTheGrandparentsComeFirst(): void
    {
        $result = (new Placement($this->pedigree))->hypotheses(['E' => self::firstCousins(), 'F' => self::firstCousins()]);
        $best   = $result['groups'][0];

        $anchors = array_map(static fn (array $h): string => $h['anchor'] . $h['down'] . ($h['partner'] !== null ? '+' : ''), $best['hypotheses']);
        sort($anchors);

        // A and B, two generations down: the couple counts once.
        self::assertSame(['A2+'], $anchors);
        self::assertSame('B', $best['hypotheses'][0]['partner']);
        self::assertSame(1.0, $best['ratio']);
        self::assertSame('1C', $best['relationships']['E']['code']);
        self::assertSame('1C', $best['relationships']['F']['code']);
        self::assertGreaterThan(10, $result['groups'][1]['ratio']);
        self::assertSame(['E', 'F'], $result['used']);
        self::assertFalse($result['siblings']);
    }

    public function testAHalfRelationshipThroughAnotherPartner(): void
    {
        // Half first cousins share half as much, so this is far down the list.
        $result = (new Placement($this->pedigree))->hypotheses(['E' => self::firstCousins(), 'F' => self::firstCousins()], null, 100);

        foreach ($result['groups'] as $group) {
            foreach ($group['hypotheses'] as $hypothesis) {
                if ($hypothesis['anchor'] === 'A' && $hypothesis['down'] === 2 && $hypothesis['partner'] === null) {
                    self::assertSame('H1C', $group['relationships']['E']['code']);
                    self::assertGreaterThan(1000.0, $group['ratio']);

                    return;
                }
            }
        }

        self::fail('The half relationship through A alone is not among the results.');
    }

    public function testOnlyBelowAGivenIndividual(): void
    {
        $result = (new Placement($this->pedigree))->hypotheses(['E' => self::firstCousins(), 'F' => self::firstCousins()], 'C');

        foreach ($result['groups'] as $group) {
            foreach ($group['hypotheses'] as $hypothesis) {
                self::assertContains($hypothesis['anchor'], ['C', 'E']);
            }
        }
    }

    public function testAChildOfATestedParentIsLeftOut(): void
    {
        $result = (new Placement($this->pedigree))->hypotheses(['E' => self::firstCousins(), 'F' => self::firstCousins(), 'G' => self::firstCousins()]);

        self::assertSame(['G'], $result['dropped']);
        self::assertSame(['E', 'F'], $result['used']);
    }

    public function testSiblingsAreReported(): void
    {
        $result = (new Placement($this->pedigree))->hypotheses(['E' => self::firstCousins(), 'E2' => self::firstCousins()]);

        self::assertTrue($result['siblings']);
    }
    /**
     * The unknown person is a grandchild of C and Cw, so related to E through both, and to F only through C:
     * the place must count the partner as well, not only the anchor.
     */
    public function testThroughTheAnchorAndThePartner(): void
    {
        $niece   = self::figures(3, 2);   // E is aunt of the unknown person
        $cousin  = self::figures(5, 2);   // F is first cousin once removed
        $result  = (new Placement($this->pedigree))->hypotheses(['E' => $niece, 'F' => $cousin]);
        $best    = $result['groups'][0];
        $places  = array_map(static fn (array $h): string => $h['anchor'] . $h['down'] . ($h['partner'] !== null ? '+' . $h['partner'] : ''), $best['hypotheses']);

        self::assertContains('C2+Cw', $places);
        self::assertSame('AUNT', $best['relationships']['E']['code']);
        self::assertSame('1C1R', $best['relationships']['F']['code']);
    }

    /**
     * @return array{segments:int,total:float,threshold:float}
     */
    private static function figures(int $meioses, int $ancestors): array
    {
        $segments = (int) round($ancestors * (35.3 * $meioses + 22) / 2 ** ($meioses - 1) * exp(-$meioses * 7 / 100));

        return ['segments' => $segments, 'total' => $segments * (100 / $meioses + 7), 'threshold' => 7.0];
    }
}
