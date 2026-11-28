<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Dna\Classifier;
use Dna4Webtrees\Dna\GedcomWriter;
use Dna4Webtrees\Haplo\MtClade;
use Dna4Webtrees\Haplo\MtReference;
use PHPUnit\Framework\TestCase;

final class MtTest extends TestCase
{
    public function testTheReferenceSequence(): void
    {
        self::assertSame(MtReference::LENGTH, strlen(MtReference::rcrs()));
        self::assertSame('G', MtReference::rcrsBase('1'));
        self::assertSame('A', MtReference::rcrsBase('263'));
        self::assertSame('N', MtReference::rcrsBase('3107'));
        self::assertSame('', MtReference::rcrsBase('315.1'));
        self::assertSame('G', MtReference::rsrsBase('263'));
        self::assertSame('C', MtReference::rsrsBase('7028') === 'T' ? 'C' : 'x');
        self::assertCount(49, MtReference::RSRS);
    }

    public function testAListAgainstTheRcrs(): void
    {
        $parsed = MtReference::parse('73G 263G 315.1C 523-524d 3010A 16162G (C152T) 16129R 16519C');

        self::assertNotNull($parsed);
        self::assertSame(MtReference::RCRS, $parsed['reference']);
        self::assertSame(['(C152T)', '16129R'], $parsed['skipped']);
        self::assertSame('73G 263G 315.1C 523d 524d 3010A 16162G 16519C', MtReference::normalised($parsed['variants']));
    }

    public function testAListAgainstTheRsrs(): void
    {
        // Somebody of haplogroup L3, as an RSRS list would give them: the changes from the root down to L3.
        $list   = 'A11914G C10915T G13276A G16230A T10664C T4312C C146T C182T A2758G C2885T G7146A T8468C C152T A10688G A247G A825t C10810T G13105A T13506C T8655C G15301A T16187C A16129G C16189T C195T A7521G G4104A T13650C T3594C T7256C T16278C T182C! A1018G A769G C16311T';
        $parsed = MtReference::parse($list);

        self::assertNotNull($parsed);
        self::assertSame(MtReference::RSRS_NAME, $parsed['reference']);
        // Against the rCRS this person differs where the rCRS has the later changes of N, R, H and H2a2a1.
        self::assertArrayHasKey('263', $parsed['variants']);
        self::assertArrayHasKey('7028', $parsed['variants']);
        self::assertArrayNotHasKey('769', $parsed['variants']);
    }

    public function testWhatIsNotAList(): void
    {
        self::assertFalse(MtReference::isList('H1a1'));
        self::assertFalse(MtReference::isList('M269+, U106+, Z381+'));
        self::assertFalse(MtReference::isList('263G'));
        self::assertNull(MtReference::parse('Mitochondrial test of 2020'));
    }

    public function testTheListIsAlwaysForManagers(): void
    {
        $gedcom = GedcomWriter::mtMutations('73G 263G 315.1C', '2024', 'FamilyTreeDNA');

        self::assertStringEndsWith("\n2 RESN confidential", $gedcom);
        self::assertSame(Classifier::MT_OTHER, Classifier::classify('FACT', '73G 263G 315.1C', 'mtDNA'));
    }

    /**
     * A small part of the YFull MTree, with the mutations as there: L3, N, R, R0, HV, H, H1, H1a and the way to H2a2a1,
     * and U5 beside H.
     */
    private static function tree(): MtClade
    {
        $names   = ['L', 'L3', 'N', 'R', 'R0', 'HV', 'H', 'H1', 'H1a', 'H2', 'H2a', 'H2a2', 'H2a2a', 'H2a2a1', 'U', 'U5'];
        $parents = [-1, 0, 1, 2, 3, 4, 5, 6, 7, 6, 9, 10, 11, 12, 3, 14];

        // From L to L3 the tree has many more changes; here they are folded into L3.
        $mutations = [
            0  => '!G15649A, !C6266A',
            1  => 'A11914G, C10915T, G13276A, G16230A, T10664C, T4312C, C146T, C182T, A2758G, C2885T, G7146A, T8468C, C152T, A10688G, A247G, A825T, C10810T, G13105A, T13506C, T8655C, G15301A, T16187C, A16129G, C16189T, C195T, A7521G, G4104A, T13650C, T3594C, T7256C, T16278C, T182C!, A1018G, A769G, C16311T',
            2  => 'C9540T, C10873T, G10398A, G8701A, A15301G!, T16223C',
            3  => 'T12705C',
            4  => 'A11719G, G73A',
            5  => 'T14766C',
            6  => 'T7028C, G2706A',
            7  => 'G3010A',
            8  => 'A16162G, A73G!',
            9  => 'G1438A',
            10 => 'G4769A',
            11 => 'G750A',
            12 => 'G15326A, G8860A',
            13 => 'G263A',
            14 => 'A11467G, A12308G, G12372A',
            15 => 'T3197C, G9477A, C13617T, T16270C',
        ];

        return new MtClade($names, $parents, $mutations, 'test');
    }

    public function testTheRcrsItselfIsH2a2a1(): void
    {
        self::assertSame([], self::tree()->differences(13));
    }

    public function testAnH1aSample(): void
    {
        $tree   = self::tree();
        $result = $tree->find('73G 263G 750G 1438G 3010A 4769G 8860G 15326G 16162G');

        self::assertNotNull($result);
        self::assertSame('H1a', $result->clade);
        self::assertSame(100, $result->score);
        self::assertSame([], $result->unknown);
        self::assertSame(['L', 'L3', 'N', 'R', 'R0', 'HV', 'H', 'H1', 'H1a'], $result->lineage);
    }

    public function testAMissingMutationAndAPrivateOne(): void
    {
        // H without 3010A of H1; 16519C is unstable and left out; 12345C is private. 73G would belong to H1a only.
        $result = self::tree()->find('263G 750G 1438G 4769G 8860G 15326G 12345C 16519C');

        self::assertNotNull($result);
        self::assertSame('H', $result->clade);
        // A change that occurs nowhere in the tree has the weight 0, as in HaploGrep: it is listed, not counted.
        self::assertSame(['12345C'], $result->unknown);
        self::assertSame(100, $result->score);

        // A change that is in the tree but does not belong to H lowers the match.
        self::assertLessThan(100, (int) self::tree()->find('263G 750G 1438G 4769G 8860G 15326G 3197C')?->score);
    }

    public function testEveryCladeFindsItself(): void
    {
        $tree = self::tree();

        foreach ([1, 2, 3, 4, 5, 6, 7, 8, 15] as $node) {
            self::assertSame($node, $tree->find(implode(' ', array_keys($tree->differences($node))))?->node, (string) $node);
        }
    }

    public function testTheLineCheck(): void
    {
        $tree = self::tree();

        self::assertTrue($tree->fitOneLine((int) $tree->resolve('H'), (int) $tree->resolve('H1a')));
        self::assertFalse($tree->fitOneLine((int) $tree->resolve('H1a'), (int) $tree->resolve('U5')));
        self::assertNull($tree->resolve('X2'));
    }
}
