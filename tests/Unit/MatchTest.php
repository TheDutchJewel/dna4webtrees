<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Dna\Classifier;
use Dna4Webtrees\Dna\GedcomWriter;
use Dna4Webtrees\Dna\MatchData;
use Dna4Webtrees\Dna\SegmentTable;
use Dna4Webtrees\Dna\SharedCm;
use Dna4Webtrees\Inheritance\Kinship;
use Dna4Webtrees\Inheritance\Pedigree;
use PHPUnit\Framework\TestCase;

final class MatchTest extends TestCase
{
    public function testSegmentTableWithHeaderAndComma(): void
    {
        $table = SegmentTable::parse("Chromosome,Start,End,cM,SNPs\n1,31096348,50093545,21.1,4795\n2,58299515,105875496,45.8,9914\nX,14136942,49846099,38.0,7246");

        self::assertNotNull($table);
        self::assertSame(104.9, $table->total);
        self::assertSame(3, $table->segments);
        self::assertSame(45.8, $table->longest);
        self::assertSame(1, $table->onX);
    }

    public function testSegmentTableWithSemicolonAndDecimalComma(): void
    {
        $table = SegmentTable::parse("Chromosom;Startposition;Endposition;cM;SNPs\n1;105339516;131551037;26,2;6121\n5;99376661;124978950;25,6;5490");

        self::assertNotNull($table);
        self::assertSame(51.8, $table->total);
        self::assertSame(2, $table->segments);
        self::assertSame(26.2, $table->longest);
        self::assertSame(0, $table->onX);
    }

    public function testSegmentTableWithoutHeaderAndWithTabs(): void
    {
        $table = SegmentTable::parse("3\t56950055\t64247327\t10.9\t1404\n23\t1\t2\t5.5\t100");

        self::assertNotNull($table);
        self::assertSame(16.4, $table->total);
        self::assertSame(1, $table->onX);
    }

    public function testSummaryLineOfAncestry(): void
    {
        $table = SegmentTable::parse('55,72,21');

        self::assertNotNull($table);
        self::assertSame(55.0, $table->total);
        self::assertNull($table->segments);
        self::assertSame(21.0, $table->longest);
    }

    public function testOrdinaryTextIsNotATable(): void
    {
        self::assertNull(SegmentTable::parse('Predicted relationship: 3rd cousins, 98 centimorgans shared across 5 DNA segments'));
        self::assertNull(SegmentTable::parse(''));
        self::assertNull(SegmentTable::parse("Segments: 25\nLongest segment: 46.9"));
    }

    public function testAMatchWithAnIndividualInTheTree(): void
    {
        $gedcom = MatchData::toGedcom(849.9, 'I12', 'ignored', 25, 46.9, '2024', 'AncestryDNA', "first line\nsecond", GedcomWriter::RESN_CONFIDENTIAL);

        self::assertSame(
            "1 FACT 849.9\n2 TYPE DNA Match\n2 DATE 2024\n2 AGNC AncestryDNA\n2 _ASSO @I12@\n3 RELA DNA\n2 NOTE Segments: 25\n3 CONT Longest segment: 46.9\n3 CONT first line\n3 CONT second\n2 RESN confidential",
            $gedcom
        );
        self::assertSame(Classifier::MATCH, Classifier::classify('FACT', '849.9', 'DNA Match'));

        $match = MatchData::fromGedcom($gedcom);

        self::assertSame('I12', $match->xref);
        self::assertSame(849.9, $match->cm);
        self::assertSame(25, $match->segments);
        self::assertSame(46.9, $match->longest);
        self::assertNull($match->onX);
        self::assertSame("first line\nsecond", $match->text);
    }

    public function testAMatchWithSomebodyOutsideTheTree(): void
    {
        $gedcom = MatchData::toGedcom(120.0, null, 'J. S.', null, null, '', '', '', GedcomWriter::RESN_CONFIDENTIAL);

        self::assertSame("1 FACT 120\n2 TYPE DNA Match\n2 NOTE Match: J. S.\n2 RESN confidential", $gedcom);

        $match = MatchData::fromGedcom($gedcom);

        self::assertNull($match->xref);
        self::assertSame('J. S.', $match->name);
        self::assertSame(120.0, $match->cm);
        self::assertNull($match->segments);
    }

    public function testAMatchInTheFormOfGramps(): void
    {
        $match = MatchData::fromGedcom("1 ASSO @I94@\n2 RELA DNA\n2 NOTE Chromosom;Startposition;Endposition;cM;SNPs\n3 CONT 1;105339516;131551037;26,2;6121\n3 CONT X;99376661;124978950;25,6;5490");

        self::assertSame('I94', $match->xref);
        self::assertSame(51.8, $match->cm);
        self::assertSame(2, $match->segments);
        self::assertSame(26.2, $match->longest);
        self::assertSame(1, $match->onX);
        self::assertSame('', $match->text);
    }

    public function testAMatchWithATableIsWrittenInTheFormOfGramps(): void
    {
        $table = SegmentTable::parse("Chromosome,Start,End,cM\n1,31096348,50093545,21.1\nX,24300000,71900000,38.5");

        self::assertNotNull($table);

        $gedcom = MatchData::toGedcom(59.6, 'I88', 'ignored', null, null, 'mar 2024', 'FamilyTreeDNA', 'free text is dropped', GedcomWriter::RESN_CONFIDENTIAL, $table, 'I12; M. K.');

        self::assertSame(
            "1 ASSO @I88@\n2 RELA DNA\n2 NOTE Chromosome,Start,End,cM\n3 CONT 1,31096348,50093545,21.1\n3 CONT X,24300000,71900000,38.5"
            . "\n3 CONT Provider: FamilyTreeDNA\n3 CONT Date: MAR 2024\n3 CONT Shared matches: I12; M. K.\n2 RESN confidential",
            $gedcom
        );
        self::assertSame(Classifier::MATCH, Classifier::classify('ASSO', '@I88@', '', 'DNA'));

        $match = MatchData::fromGedcom($gedcom);

        self::assertSame('I88', $match->xref);
        self::assertSame(59.6, $match->cm);
        self::assertSame(2, $match->segments);
        self::assertSame(38.5, $match->longest);
        self::assertSame(1, $match->onX);
        self::assertCount(2, $match->positions);
        self::assertSame('FamilyTreeDNA', $match->provider);
        self::assertSame('MAR 2024', $match->date);
        self::assertSame(['I12', 'M. K.'], $match->shared);
        self::assertSame('', $match->text);
    }

    /**
     * The rules by which Gramps Web reads the note of a match (gramps_webapi/api/dna.py, parse_raw_dna_match_string):
     * the delimiter is a tab, comma or semicolon that occurs at least three times in the first line, and a line with
     * fewer than four fields is skipped.
     */
    public function testGrampsReadsOnlyTheSegments(): void
    {
        $table = SegmentTable::parse("Chromosome,Start,End,cM\n1,100,5000000,7.5\n2,200,9000000,12.25");

        self::assertNotNull($table);

        $gedcom = MatchData::toGedcom(19.75, 'I2', '', 9, 30.0, '2024', 'MyHeritage', '', GedcomWriter::RESN_CONFIDENTIAL, $table, 'Smith, J.; Doe, A.');
        $lines  = explode("\n", MatchData::note($gedcom));

        self::assertGreaterThanOrEqual(3, substr_count($lines[0], ','));

        $segments = array_filter($lines, static fn (string $line): bool => count(explode(',', $line)) >= 4);

        self::assertSame(['Chromosome,Start,End,cM', '1,100,5000000,7.5', '2,200,9000000,12.25'], array_values($segments));
        // Figures that differ from the table are kept for this module.
        self::assertSame(9, MatchData::fromGedcom($gedcom)->segments);
        self::assertSame(30.0, MatchData::fromGedcom($gedcom)->longest);
    }

    public function testMatchesThatGrampsCannotHoldKeepTheFormOfThisModule(): void
    {
        $table = SegmentTable::parse("Chromosome,Start,End,cM\n1,100,5000000,7.5\n2,200,9000000,12.25");

        self::assertNotNull($table);

        $fact = static fn (string $gedcom): bool => str_starts_with($gedcom, "1 FACT ");

        // Somebody outside the tree: Gramps can only link an individual.
        self::assertTrue($fact(MatchData::toGedcom(19.75, null, 'J. S.', null, null, '', '', '', 'confidential', $table)));
        // No table: Gramps would show 0 cM.
        self::assertTrue($fact(MatchData::toGedcom(849.9, 'I12', '', 25, null, '', '', '', 'confidential')));
        // A total that is not the sum of the table would be lost.
        self::assertTrue($fact(MatchData::toGedcom(55.0, 'I12', '', null, null, '', '', '', 'confidential', $table)));
        // A line with three commas would be a segment for Gramps.
        self::assertTrue($fact(MatchData::toGedcom(19.75, 'I12', '', null, null, '', '', '', 'confidential', $table, 'A, B; C, D; E, F')));
        // An XREF that is not plain stays out of a pointer.
        self::assertTrue($fact(MatchData::toGedcom(19.75, "I1@\n1 NAME X", '', null, null, '', '', '', 'confidential', $table)));
    }

    public function testInputCannotBreakTheGedcomOfAMatch(): void
    {
        $gedcom = MatchData::toGedcom(50.0, "I1@\n1 NAME X", "A\n1 SEX M", null, null, 'x', "P\n2 RESN none", '', GedcomWriter::RESN_CONFIDENTIAL);

        self::assertSame("1 FACT 50\n2 TYPE DNA Match\n2 AGNC P 2 RESN none\n2 NOTE Match: A 1 SEX M\n2 RESN confidential", $gedcom);
    }

    public function testSharedCm(): void
    {
        self::assertSame(['average' => 866, 'minimum' => 396, 'maximum' => 1397], SharedCm::range('1C'));
        self::assertNull(SharedCm::range('9C'));
        self::assertTrue(SharedCm::isWithinRange('1C', 849.9));
        self::assertFalse(SharedCm::isWithinRange('1C', 229.9));
        self::assertNull(SharedCm::isWithinRange('9C', 10.0));

        // 229.9 cM: second cousin is the closest average.
        $candidates = SharedCm::relationshipsFor(229.9);
        self::assertSame('2C', $candidates[0]);
        self::assertContains('1C1R', $candidates);
        self::assertNotContains('1C', $candidates);
        self::assertSame(['PC'], SharedCm::relationshipsFor(3600.0));
    }

    /**
     * GF and GM have S and D. S and SW have SS and SD. D and DH have DS and DD.
     * SD has SDS, DD has DDS. GF also has a son H with another woman; H has a daughter HD.
     */
    private function family(): ArrayPedigree
    {
        $pedigree = new ArrayPedigree();

        foreach (['GF' => 'M', 'GM' => 'F', 'S' => 'M', 'D' => 'F', 'SW' => 'F', 'DH' => 'M', 'SS' => 'M', 'SD' => 'F', 'DS' => 'M', 'DD' => 'F', 'SDS' => 'M', 'DDS' => 'M', 'X1' => 'M', 'X3' => 'M', 'OW' => 'F', 'H' => 'M', 'HW' => 'F', 'HD' => 'F'] as $id => $sex) {
            $pedigree->add($id, $sex);
        }

        $pedigree->link('S', 'GF', 'GM');
        $pedigree->link('D', 'GF', 'GM');
        $pedigree->link('SS', 'S', 'SW');
        $pedigree->link('SD', 'S', 'SW');
        $pedigree->link('DS', 'DH', 'D');
        $pedigree->link('DD', 'DH', 'D');
        $pedigree->link('SDS', 'X1', 'SD');
        $pedigree->link('DDS', 'X3', 'DD');
        $pedigree->link('H', 'GF', 'OW');
        $pedigree->link('HD', 'H', 'HW');

        return $pedigree;
    }

    private function code(Pedigree $pedigree, string $first, string $second): string|null
    {
        return Kinship::between($pedigree, $first, $second)?->code();
    }

    public function testKinship(): void
    {
        $family = $this->family();

        self::assertSame('PC', $this->code($family, 'S', 'GF'));
        self::assertSame('PC', $this->code($family, 'GF', 'S'));
        self::assertSame('GP', $this->code($family, 'SS', 'GM'));
        self::assertSame('GGP', $this->code($family, 'SDS', 'GF'));
        self::assertSame('SIB', $this->code($family, 'S', 'D'));
        self::assertSame('HSIB', $this->code($family, 'S', 'H'));
        self::assertSame('AUNT', $this->code($family, 'SS', 'D'));
        self::assertSame('HAUNT', $this->code($family, 'HD', 'S'));
        self::assertSame('GAUNT', $this->code($family, 'SDS', 'D'));
        self::assertSame('1C', $this->code($family, 'SS', 'DS'));
        self::assertSame('H1C', $this->code($family, 'SS', 'HD'));
        self::assertSame('1C1R', $this->code($family, 'SDS', 'DS'));
        self::assertSame('2C', $this->code($family, 'SDS', 'DDS'));
        self::assertSame('H1C1R', $this->code($family, 'SDS', 'HD'));

        self::assertNull(Kinship::between($family, 'SW', 'DH'));
        self::assertNull(Kinship::between($family, 'S', 'S'));

        $cousins = Kinship::between($family, 'SS', 'DS');
        self::assertNotNull($cousins);
        self::assertEqualsCanonicalizing(['GF', 'GM'], $cousins->ancestors);
        self::assertFalse($cousins->half);
        self::assertFalse($cousins->multiple);
        self::assertFalse($cousins->distant);

        $grandson = Kinship::between($family, 'SS', 'GF');
        self::assertNotNull($grandson);
        self::assertSame(['GF'], $grandson->ancestors);
        self::assertFalse($grandson->multiple);
    }

    public function testDoubleCousinsAreRelatedInMoreThanOneWay(): void
    {
        // Two brothers marry two sisters.
        $pedigree = new ArrayPedigree();

        foreach (['A' => 'M', 'B' => 'F', 'C' => 'M', 'E' => 'F', 'B1' => 'M', 'B2' => 'M', 'S1' => 'F', 'S2' => 'F', 'K1' => 'M', 'K2' => 'F'] as $id => $sex) {
            $pedigree->add($id, $sex);
        }

        $pedigree->link('B1', 'A', 'B');
        $pedigree->link('B2', 'A', 'B');
        $pedigree->link('S1', 'C', 'E');
        $pedigree->link('S2', 'C', 'E');
        $pedigree->link('K1', 'B1', 'S1');
        $pedigree->link('K2', 'B2', 'S2');

        $kinship = Kinship::between($pedigree, 'K1', 'K2');

        self::assertNotNull($kinship);
        self::assertTrue($kinship->multiple);
    }

    public function testAFarMoreDistantSecondRelationshipIsOnlyNoted(): void
    {
        $pedigree = $this->family();

        // SS and DS are first cousins. Far back, the mother of SS and the father of DS share an ancestor Z.
        $pedigree->add('Z', 'F');
        $previous = ['SW' => 'Z', 'DH' => 'Z'];

        foreach (['SW', 'DH'] as $start) {
            $child = $start;

            foreach (['a', 'b', 'c'] as $step) {
                $parent = $start . $step;
                $pedigree->add($parent, 'F');
                $pedigree->link($child, null, $parent);
                $child = $parent;
            }

            $pedigree->link($child, null, $previous[$start]);
        }

        $kinship = Kinship::between($pedigree, 'SS', 'DS');

        self::assertNotNull($kinship);
        self::assertSame('1C', $kinship->code());
        self::assertFalse($kinship->multiple);
        self::assertTrue($kinship->distant);
    }

    public function testCousinsWhoAreAlsoSecondCousinsAreRelatedInMoreThanOneWay(): void
    {
        $pedigree = $this->family();

        // SS and DS are first cousins. Their other parents SW and DH are made first cousins as well.
        foreach (['P' => 'M', 'Q' => 'F', 'SWF' => 'M', 'DHM' => 'F'] as $id => $sex) {
            $pedigree->add($id, $sex);
        }

        $pedigree->link('SWF', 'P', 'Q');
        $pedigree->link('DHM', 'P', 'Q');
        $pedigree->link('SW', 'SWF', null);
        $pedigree->link('DH', null, 'DHM');

        $kinship = Kinship::between($pedigree, 'SS', 'DS');

        self::assertNotNull($kinship);
        self::assertSame('1C', $kinship->code());
        self::assertTrue($kinship->multiple);
    }
}
