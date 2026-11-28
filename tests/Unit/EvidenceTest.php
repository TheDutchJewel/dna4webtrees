<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Inheritance\Evidence;
use Dna4Webtrees\Inheritance\Kinship;
use Dna4Webtrees\Inheritance\Pedigree;
use PHPUnit\Framework\TestCase;

final class EvidenceTest extends TestCase
{
    /**
     * Two lines of descent from the couple GF and GM: a1, a2 … and b1, b2 …, each with a spouse from outside.
     * H is a child of GF with another woman, with descendants h2 …
     */
    private function family(int $depth = 6): ArrayPedigree
    {
        $pedigree = new ArrayPedigree();
        $pedigree->add('GF', Pedigree::MALE);
        $pedigree->add('GM', Pedigree::FEMALE);
        $pedigree->add('W2', Pedigree::FEMALE);

        foreach (['a', 'b', 'h'] as $line) {
            for ($n = 1; $n <= $depth; $n++) {
                $pedigree->add($line . $n, Pedigree::MALE);
                $pedigree->add($line . $n . 'w', Pedigree::FEMALE);
            }

            $pedigree->link($line . '1', 'GF', $line === 'h' ? 'W2' : 'GM');

            for ($n = 2; $n <= $depth; $n++) {
                $pedigree->link($line . $n, $line . ($n - 1), $line . ($n - 1) . 'w');
            }
        }

        return $pedigree;
    }

    /**
     * @return list<string>
     */
    private function links(string $first, string $second): array
    {
        $pedigree = $this->family();
        $kinship  = Kinship::between($pedigree, $first, $second);
        self::assertNotNull($kinship);

        $links = array_map(static fn (array $link): string => $link[0] . '>' . $link[1], Evidence::links($pedigree, $first, $second, $kinship));
        sort($links);

        return $links;
    }

    public function testSiblingsSupportBothParents(): void
    {
        self::assertSame(['a1>GF', 'a1>GM', 'b1>GF', 'b1>GM'], $this->links('a1', 'b1'));
    }

    public function testHalfSiblingsSupportTheSharedParentOnly(): void
    {
        self::assertSame(['a1>GF', 'h1>GF'], $this->links('a1', 'h1'));
    }

    public function testFirstCousinsSupportEveryLinkUpToTheCouple(): void
    {
        self::assertSame(['a1>GF', 'a1>GM', 'a2>a1', 'b1>GF', 'b1>GM', 'b2>b1'], $this->links('a2', 'b2'));
    }

    public function testDirectLine(): void
    {
        self::assertSame(['a1>GF'], $this->links('a1', 'GF'));
        self::assertSame(['a1>GF', 'a2>a1'], $this->links('GF', 'a2'));
    }

    public function testThirdCousinsAndTheirEquals(): void
    {
        // Third cousins: four generations each.
        self::assertCount(10, $this->links('a4', 'b4'));
        // Second cousins twice removed and first cousins four times removed share as much.
        self::assertCount(10, $this->links('a3', 'b5'));
        self::assertCount(10, $this->links('a2', 'b6'));
        // Third cousins once removed need triangulation.
        self::assertSame([], $this->links('a4', 'b5'));
        self::assertSame([], $this->links('a5', 'b5'));
    }

    public function testHalfRelationshipsCountOneGenerationLess(): void
    {
        // Half second cousins once removed: 3 + 4 generations.
        self::assertCount(7, $this->links('a3', 'h4'));
        // Half third cousins: 4 + 4.
        self::assertSame([], $this->links('a4', 'h4'));
    }

    public function testRelatedInTwoWaysIsNotCounted(): void
    {
        // The parents of x are first cousins of the parents of y on both sides.
        $pedigree = $this->family(2);
        $pedigree->add('C', Pedigree::MALE);
        $pedigree->add('D', Pedigree::FEMALE);
        $pedigree->add('c1', Pedigree::FEMALE);
        $pedigree->add('d1', Pedigree::FEMALE);
        $pedigree->add('x', Pedigree::MALE);
        $pedigree->add('y', Pedigree::MALE);
        $pedigree->link('c1', 'C', 'D');
        $pedigree->link('d1', 'C', 'D');
        $pedigree->link('x', 'a1', 'c1');
        $pedigree->link('y', 'b1', 'd1');

        $kinship = Kinship::between($pedigree, 'x', 'y');
        self::assertNotNull($kinship);
        self::assertTrue($kinship->multiple);
        self::assertSame([], Evidence::links($pedigree, 'x', 'y', $kinship));
    }
}
