<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Dna\Classifier;
use Dna4Webtrees\Dna\MatchData;
use Dna4Webtrees\Dna\SegmentTable;
use PHPUnit\Framework\TestCase;

/**
 * The form that the webtrees handbook in the GenWiki proposes for a match
 * (Webtrees Handbuch/Genealogischer Prozess, as of 8 April 2026).
 */
final class HandbookFormTest extends TestCase
{
    private const EXAMPLE = "1 ASSO @Ixxx@\n2 RELA DNA\n2 NOTE ### Gemeinsame DNA\n"
        . "3 CONT |Chromosom |Anfangsposition |Endposition|Größe |SNPs |\n"
        . "3 CONT |:--------:|---------------:|----------:|-----:|----:|\n"
        . "3 CONT |3 |26999999 |58599999 |27.5 cM|15488|\n"
        . "3 CONT |10 |54000000 |61000000 |8 cM|4224|\n"
        . "3 CONT |11 |131000000 |134000000 |7.4 cM|2559|\n"
        . "3 CONT\n"
        . "3 CONT |Merkmal |Wert |\n"
        . "3 CONT |:-------|:---:|\n"
        . "3 CONT |Gemeinsame Segmente|3|\n"
        . "3 CONT |Gesamtgröße|0,6% (42.9 cM)|\n"
        . "3 CONT |Größtes Segment|27.5 cM|\n"
        . "3 CONT |Wahrscheinlichkeit für Cousine 4. Grades|17%|\n"
        . "2 SOUR @Syyy@\n2 SOUR @Sxxx@\n3 DATA\n4 TEXT DNA-Match: nnn - mmm\n3 QUAY 3";

    public function testTheExampleOfTheHandbook(): void
    {
        self::assertSame(Classifier::MATCH, Classifier::classify('ASSO', '@Ixxx@', '', 'DNA'));

        $data = MatchData::fromGedcom(self::EXAMPLE);

        self::assertSame('Ixxx', $data->xref);
        self::assertSame(42.9, $data->cm);
        self::assertSame(3, $data->segments);
        self::assertSame(27.5, $data->longest);
        self::assertSame(0, $data->onX);
        self::assertSame([
            ['chromosome' => '3', 'start' => 26999999, 'end' => 58599999, 'cm' => 27.5],
            ['chromosome' => '10', 'start' => 54000000, 'end' => 61000000, 'cm' => 8.0],
            ['chromosome' => '11', 'start' => 131000000, 'end' => 134000000, 'cm' => 7.4],
        ], $data->positions);
    }

    public function testWithoutTheTableOfFiguresTheSegmentsAreSummedUp(): void
    {
        $gedcom = preg_replace('/\n3 CONT\n3 CONT \|Merkmal.*?(?=\n2 SOUR)/s', '', self::EXAMPLE) ?? '';
        $data   = MatchData::fromGedcom($gedcom);

        self::assertSame(42.9, $data->cm);
        self::assertSame(3, $data->segments);
        self::assertSame(27.5, $data->longest);
    }

    public function testATotalGivenOnlyAsAShareIsNotUsed(): void
    {
        $data = MatchData::fromGedcom("1 ASSO @I2@\n2 RELA DNA\n2 NOTE |Merkmal|Wert|\n3 CONT |---|---|\n3 CONT |Gemeinsame Segmente|3|\n3 CONT |Gesamtgröße|0,6%|");

        self::assertNull($data->cm);
        self::assertSame(3, $data->segments);
    }

    public function testAMarkdownTablePastedIntoTheForm(): void
    {
        $table = SegmentTable::parse("|Chromosom|Anfangsposition|Endposition|Größe|SNPs|\n|---|---|---|---|---|\n|1|1000000|30000000|25,5 cM|5000|\n|X|1000000|40000000|30 cM|4000|");

        self::assertNotNull($table);
        self::assertSame(55.5, $table->total);
        self::assertSame(2, $table->segments);
        self::assertSame(1, $table->onX);
        self::assertSame("Chromosome,Start,End,cM\n1,1000000,30000000,25.5\nX,1000000,40000000,30", $table->normalised());
    }

    public function testATableWithoutAChromosomeIsNoTableOfSegments(): void
    {
        self::assertNull(SegmentTable::parse("|Merkmal|Wert|\n|---|---|\n|Gemeinsame Segmente|3|"));
    }

    /**
     * The handbook names the form of Gramps in a footnote: comma separated, no header.
     */
    public function testTheFormOfGrampsFromTheFootnote(): void
    {
        $data = MatchData::fromGedcom("1 ASSO @I2@\n2 RELA DNA\n2 NOTE 3,26999999,58599999,27.5,15488\n3 CONT 10,54000000,61000000,8,4224\n3 CONT 11,131000000,134000000,7.4,2559");

        self::assertSame(42.9, $data->cm);
        self::assertCount(3, $data->positions);
    }
}
