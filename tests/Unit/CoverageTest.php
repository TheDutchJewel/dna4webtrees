<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Inheritance\Coverage;
use Dna4Webtrees\Inheritance\Pedigree;
use PHPUnit\Framework\TestCase;

final class CoverageTest extends TestCase
{
    /**
     * G has the children A and B. A has five children A1 to A5, each of whom has a child A1c to A5c.
     */
    private function family(): ArrayPedigree
    {
        $pedigree = new ArrayPedigree();

        foreach (['G', 'A', 'B', 'A1', 'A2', 'A3', 'A4', 'A5', 'A1c', 'A2c', 'A3c', 'A4c', 'A5c', 'B1'] as $id) {
            $pedigree->add($id, Pedigree::FEMALE);
        }

        $pedigree->link('A', null, 'G');
        $pedigree->link('B', null, 'G');
        $pedigree->link('B1', null, 'B');

        foreach ([1, 2, 3, 4, 5] as $n) {
            $pedigree->link('A' . $n, null, 'A');
            $pedigree->link('A' . $n . 'c', null, 'A' . $n);
        }

        return $pedigree;
    }

    /**
     * @param list<string> $tested
     */
    private function coverage(string $ancestor, array $tested): float
    {
        return (new Coverage($this->family(), $ancestor, array_fill_keys($tested, true)))->coverage();
    }

    public function testFiguresOfTheArticle(): void
    {
        // One child 50 %, two children 75 %, five children about 97 %.
        self::assertSame(0.0, $this->coverage('A', []));
        self::assertSame(0.5, $this->coverage('A', ['A1']));
        self::assertSame(0.75, $this->coverage('A', ['A1', 'A2']));
        self::assertSame(0.96875, $this->coverage('A', ['A1', 'A2', 'A3', 'A4', 'A5']));

        // A great-grandchild alone: about 12 % of the great-grandmother.
        self::assertSame(0.125, $this->coverage('G', ['A1c']));

        // Two siblings: 75 % of their parent, about 19 % of the great-grandmother.
        $pedigree = new ArrayPedigree();
        foreach (['GG', 'G', 'P', 'me', 'sib'] as $id) {
            $pedigree->add($id, Pedigree::FEMALE);
        }
        $pedigree->link('G', null, 'GG');
        $pedigree->link('P', null, 'G');
        $pedigree->link('me', null, 'P');
        $pedigree->link('sib', null, 'P');

        self::assertSame(0.1875, (new Coverage($pedigree, 'GG', ['me' => true, 'sib' => true]))->coverage());
    }

    public function testATestedChildCoversItsOwnDescendants(): void
    {
        self::assertSame(0.5, $this->coverage('A', ['A1', 'A1c']));
        self::assertSame(0.625, $this->coverage('A', ['A1', 'A2c']));
    }

    public function testDifferentBranchesAddMoreThanTheSameBranch(): void
    {
        // Two grandchildren through the same child: 0.5 * 0.75. Through two children: 1 - 0.75 * 0.75.
        self::assertSame(0.4375, $this->coverage('G', ['A1', 'B1']));
        self::assertSame(0.375, $this->coverage('G', ['A1', 'A2']));
    }

    public function testWhatAFurtherTestWouldAdd(): void
    {
        $coverage = new Coverage($this->family(), 'G', ['A1' => true]);

        self::assertSame(0.25, $coverage->coverage());
        self::assertSame(0.375, $coverage->coverageWith('A2'));
        self::assertSame(0.4375, $coverage->coverageWith('B1'));
        self::assertSame(0.625, $coverage->coverageWith('B'));
        self::assertSame(1.0, $coverage->coverageWith('G'));
        self::assertContains('B1', $coverage->descendants());
        self::assertNotContains('G', $coverage->descendants());

        // Below the tested A1 nobody is followed.
        self::assertNotContains('A1c', $coverage->descendants());
    }

    public function testGenerationsLimitTheDepth(): void
    {
        self::assertSame(0.0, (new Coverage($this->family(), 'G', ['A1c' => true], 2))->coverage());
        self::assertSame(0.125, (new Coverage($this->family(), 'G', ['A1c' => true], 3))->coverage());
    }
}
