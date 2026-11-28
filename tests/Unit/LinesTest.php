<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Inheritance\DescendantNode;
use Dna4Webtrees\Inheritance\Lines;
use Dna4Webtrees\Inheritance\Parents;
use Dna4Webtrees\Inheritance\Pedigree;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LinesTest extends TestCase
{
    /**
     * A complete pedigree: every person is named by their Sosa number, "S1" is the start person.
     * Even numbers are fathers, odd numbers are mothers.
     */
    private function completePedigree(string $start_sex, int $depth): ArrayPedigree
    {
        $pedigree = new ArrayPedigree();
        $pedigree->add('S1', $start_sex);

        for ($n = 1; $n < 2 ** $depth; $n++) {
            $pedigree->add('S' . 2 * $n, Pedigree::MALE);
            $pedigree->add('S' . (2 * $n + 1), Pedigree::FEMALE);
            $pedigree->link('S' . $n, 'S' . 2 * $n, 'S' . (2 * $n + 1));
        }

        return $pedigree;
    }

    /**
     * @return array<string,array{string,list<int>}>
     */
    public static function fibonacci(): array
    {
        return [
            'man'   => [Pedigree::MALE, [1, 1, 2, 3, 5, 8, 13, 21]],
            'woman' => [Pedigree::FEMALE, [1, 2, 3, 5, 8, 13, 21, 34]],
        ];
    }

    /**
     * @param list<int> $expected
     */
    #[DataProvider('fibonacci')]
    public function testXAncestorsOfACompleteTreeFollowTheFibonacciSeries(string $sex, array $expected): void
    {
        $lines     = new Lines($this->completePedigree($sex, 7));
        $ancestors = $lines->ancestors('S1', Lines::X, 7);

        self::assertSame($expected, array_map('count', $ancestors));

        foreach ($expected as $generation => $count) {
            self::assertSame($count, Lines::possibleAncestors(Lines::X, $sex, $generation));
        }
    }

    public function testNoXPathHasTwoMenInARow(): void
    {
        $lines = new Lines($this->completePedigree(Pedigree::MALE, 7));

        foreach ($lines->ancestors('S1', Lines::X, 7) as $generation => $entries) {
            foreach ($entries as $entry) {
                self::assertSame(['S' . $entry->sosa[0]], [$entry->id]);

                // Walk down from the ancestor to the start person. An even number is a man.
                for ($n = $entry->sosa[0]; $n > 1; $n = intdiv($n, 2)) {
                    $child_is_male = intdiv($n, 2) % 2 === 0 || intdiv($n, 2) === 1;
                    self::assertFalse($n % 2 === 0 && $child_is_male, 'Sosa ' . $entry->sosa[0] . ' in generation ' . $generation);
                }
            }
        }
    }

    public function testYLineIsFatherAfterFather(): void
    {
        $lines     = new Lines($this->completePedigree(Pedigree::MALE, 5));
        $ancestors = $lines->ancestors('S1', Lines::Y, 5);

        self::assertSame(['S1', 'S2', 'S4', 'S8', 'S16', 'S32'], array_map(static fn (array $e): string => $e[0]->id, $ancestors));
        self::assertTrue($ancestors[0][0]->carrier);
    }

    public function testYLineOfAWomanIsTheLineOfHerFather(): void
    {
        $lines     = new Lines($this->completePedigree(Pedigree::FEMALE, 3));
        $ancestors = $lines->ancestors('S1', Lines::Y, 3);

        self::assertSame(['S1', 'S2', 'S4', 'S8'], array_map(static fn (array $e): string => $e[0]->id, $ancestors));
        self::assertFalse($ancestors[0][0]->carrier);
        self::assertTrue($ancestors[1][0]->carrier);
    }

    public function testMtLineIsMotherAfterMotherForMenAndWomen(): void
    {
        foreach ([Pedigree::MALE, Pedigree::FEMALE, Pedigree::UNKNOWN] as $sex) {
            $lines     = new Lines($this->completePedigree($sex, 4));
            $ancestors = $lines->ancestors('S1', Lines::MT, 4);

            self::assertSame(['S1', 'S3', 'S7', 'S15', 'S31'], array_map(static fn (array $e): string => $e[0]->id, $ancestors));
        }
    }

    public function testGenerationsLimitTheDepth(): void
    {
        $lines = new Lines($this->completePedigree(Pedigree::MALE, 6));

        self::assertCount(3, $lines->ancestors('S1', Lines::X, 2));
    }

    public function testNonBiologicalParentsEndTheLine(): void
    {
        $pedigree = $this->completePedigree(Pedigree::MALE, 4);
        $pedigree->nonBiological('S3');

        $lines = new Lines($pedigree);

        $mt = $lines->ancestors('S1', Lines::MT, 4);
        self::assertCount(2, $mt);
        self::assertSame(Lines::STOP_NON_BIOLOGICAL, $mt[1][0]->stop);

        $x = $lines->ancestors('S1', Lines::X, 4);
        self::assertCount(2, $x);

        // The Y line does not pass through the mother and is not affected.
        self::assertCount(5, $lines->ancestors('S1', Lines::Y, 4));
    }

    public function testUnknownSexEndsTheXAndYLineButNotTheMtLine(): void
    {
        $pedigree = $this->completePedigree(Pedigree::UNKNOWN, 3);
        $lines    = new Lines($pedigree);

        foreach ([Lines::X, Lines::Y] as $line) {
            $ancestors = $lines->ancestors('S1', $line, 3);
            self::assertCount(1, $ancestors);
            self::assertSame(Lines::STOP_UNKNOWN_SEX, $ancestors[0][0]->stop);
        }

        self::assertCount(4, $lines->ancestors('S1', Lines::MT, 3));
    }

    public function testAnAncestorReachedTwiceIsListedOnceWithBothNumbers(): void
    {
        // The parents of the start person (a woman) are half-siblings: they have the same mother.
        $pedigree = new ArrayPedigree();
        $pedigree->add('child', Pedigree::FEMALE);
        $pedigree->add('father', Pedigree::MALE);
        $pedigree->add('mother', Pedigree::FEMALE);
        $pedigree->add('grandmother', Pedigree::FEMALE);
        $pedigree->link('child', 'father', 'mother');
        $pedigree->link('father', null, 'grandmother');
        $pedigree->link('mother', null, 'grandmother');

        $ancestors = (new Lines($pedigree))->ancestors('child', Lines::X, 2);

        self::assertCount(1, $ancestors[2]);
        self::assertSame('grandmother', $ancestors[2][0]->id);
        self::assertSame([5, 7], $ancestors[2][0]->sosa);
    }

    /**
     * Grandparents GF and GM have a son S and a daughter D.
     * S has a son SS and a daughter SD. D has a son DS and a daughter DD.
     * SD has a son SDS. DS has a daughter DSD. DD has a son DDS.
     */
    private function family(): ArrayPedigree
    {
        $pedigree = new ArrayPedigree();

        foreach (['GF' => 'M', 'GM' => 'F', 'S' => 'M', 'D' => 'F', 'SW' => 'F', 'DH' => 'M', 'SS' => 'M', 'SD' => 'F', 'DS' => 'M', 'DD' => 'F', 'SDS' => 'M', 'DSD' => 'F', 'DDS' => 'M', 'X1' => 'M', 'X2' => 'F', 'X3' => 'M'] as $id => $sex) {
            $pedigree->add($id, $sex);
        }

        $pedigree->link('S', 'GF', 'GM');
        $pedigree->link('D', 'GF', 'GM');
        $pedigree->link('SS', 'S', 'SW');
        $pedigree->link('SD', 'S', 'SW');
        $pedigree->link('DS', 'DH', 'D');
        $pedigree->link('DD', 'DH', 'D');
        $pedigree->link('SDS', 'X1', 'SD');
        $pedigree->link('DSD', 'DS', 'X2');
        $pedigree->link('DDS', 'X3', 'DD');

        return $pedigree;
    }

    /**
     * @return list<string>
     */
    private function ids(DescendantNode $node): array
    {
        $ids = [];

        foreach ($node->children as $child) {
            $ids = [...$ids, $child->id, ...$this->ids($child)];
        }

        sort($ids);

        return $ids;
    }

    public function testYDescendantsAreSonsOfSons(): void
    {
        $lines = new Lines($this->family());

        self::assertSame(['S', 'SS'], $this->ids($lines->descendants('GF', Lines::Y, 5)));

        $woman = $lines->descendants('GM', Lines::Y, 5);
        self::assertFalse($woman->carrier);
        self::assertSame([], $woman->children);
    }

    public function testMtDescendantsAreAllChildrenOfDaughters(): void
    {
        $lines = new Lines($this->family());
        $root  = $lines->descendants('GM', Lines::MT, 5);

        self::assertSame(['D', 'DD', 'DDS', 'DS', 'S'], $this->ids($root));
        self::assertSame(5, $root->count());

        $man = $lines->descendants('GF', Lines::MT, 5);
        self::assertTrue($man->carrier);
        self::assertFalse($man->passesOn);
        self::assertSame([], $man->children);
    }

    public function testXDescendantsOfAManAreHisDaughtersAndTheirChildren(): void
    {
        $lines = new Lines($this->family());

        // GF: daughter D, her children DS and DD, then DSD (daughter of DS) and DDS (son of DD). Not S.
        self::assertSame(['D', 'DD', 'DDS', 'DS', 'DSD'], $this->ids($lines->descendants('GF', Lines::X, 5)));
    }

    public function testXDescendantsOfAWomanIncludeHerSonsButNotTheirSons(): void
    {
        $lines = new Lines($this->family());

        // GM: S and D. From S only his daughter SD and her son SDS, not SS.
        self::assertSame(['D', 'DD', 'DDS', 'DS', 'DSD', 'S', 'SD', 'SDS'], $this->ids($lines->descendants('GM', Lines::X, 5)));
    }

    public function testEarliestAncestorTellsWhoIsOnTheSameLine(): void
    {
        $lines = new Lines($this->family());

        // GF, his son S and his grandson SS are on one Y line. DS has the Y line of his father DH.
        self::assertSame('GF', $lines->earliestAncestor('SS', Lines::Y));
        self::assertSame('GF', $lines->earliestAncestor('GF', Lines::Y));
        self::assertSame('DH', $lines->earliestAncestor('DS', Lines::Y));
        self::assertNull($lines->earliestAncestor('SD', Lines::Y));

        // GM and all children of her daughters are on one mt line. SS has the mt line of his mother SW.
        self::assertSame('GM', $lines->earliestAncestor('DDS', Lines::MT));
        self::assertSame('GM', $lines->earliestAncestor('S', Lines::MT));
        self::assertSame('SW', $lines->earliestAncestor('SS', Lines::MT));

        self::assertNull($lines->earliestAncestor('GM', Lines::X));
    }

    public function testEarliestAncestorStopsAtNonBiologicalParents(): void
    {
        $pedigree = $this->family();
        $pedigree->nonBiological('S');

        self::assertSame('S', (new Lines($pedigree))->earliestAncestor('SS', Lines::Y));
    }

    public function testDescendantGenerationsLimitTheDepth(): void
    {
        $lines = new Lines($this->family());

        self::assertSame(['D', 'S'], $this->ids($lines->descendants('GM', Lines::X, 1)));
    }
}

final class ArrayPedigree implements Pedigree
{
    /** @var array<string,string> */
    private array $sex = [];

    /** @var array<string,array{string|null,string|null}> */
    private array $parents = [];

    /** @var array<string,list<string>> */
    private array $children = [];

    /** @var array<string,true> */
    private array $non_biological = [];

    public function add(string $id, string $sex): void
    {
        $this->sex[$id] = $sex;
    }

    public function link(string $child, string|null $father, string|null $mother): void
    {
        $this->parents[$child] = [$father, $mother];

        foreach ([$father, $mother] as $parent) {
            if ($parent !== null) {
                $this->children[$parent][] = $child;
            }
        }
    }

    public function nonBiological(string $child): void
    {
        $this->non_biological[$child] = true;
    }

    public function sex(string $id): string
    {
        return $this->sex[$id] ?? Pedigree::UNKNOWN;
    }

    public function parents(string $id): Parents
    {
        if (isset($this->non_biological[$id])) {
            return new Parents(null, null, true);
        }

        return new Parents(...($this->parents[$id] ?? [null, null]));
    }

    public function children(string $id): array
    {
        return $this->children[$id] ?? [];
    }
}
