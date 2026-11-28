<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Dna\ChromosomeMap;
use Dna4Webtrees\Dna\MatchData;
use Dna4Webtrees\Dna\SegmentTable;
use PHPUnit\Framework\TestCase;

final class ChromosomeMapTest extends TestCase
{
    public function testPositionsAreReadFromATable(): void
    {
        $table = SegmentTable::parse("Chromosome,Start,End,cM,SNPs\n1,31096348,50093545,21.1,4795\nX,14136942,49846099,38.0,7246\n23,1,2,5,10\n99,5,9,1,1");

        self::assertNotNull($table);
        self::assertSame(4, $table->segments);
        self::assertSame(
            [
                ['chromosome' => '1', 'start' => 31096348, 'end' => 50093545, 'cm' => 21.1],
                ['chromosome' => 'X', 'start' => 14136942, 'end' => 49846099, 'cm' => 38.0],
                ['chromosome' => 'X', 'start' => 1, 'end' => 2, 'cm' => 5.0],
            ],
            $table->rows
        );
    }

    public function testPositionsWithSeparatorsAndOtherColumnOrder(): void
    {
        $table = SegmentTable::parse("Chr\tStart Location\tEnd Location\tCentimorgans (cM)\tSNPs\nchr5\t180,806,772\t181.538.259\t3,5\t900");

        self::assertNotNull($table);
        self::assertSame([['chromosome' => '5', 'start' => 180806772, 'end' => 181538259, 'cm' => 3.5]], $table->rows);
    }

    public function testAMatchKeepsThePositions(): void
    {
        $match = MatchData::fromGedcom("1 ASSO @I2@\n2 RELA DNA\n2 NOTE Chromosome,Start,End,cM,SNPs\n3 CONT 2,100,5000000,7.5,900");

        self::assertSame([['chromosome' => '2', 'start' => 100, 'end' => 5000000, 'cm' => 7.5]], $match->positions);
        self::assertSame([], MatchData::fromGedcom("1 FACT 50\n2 TYPE DNA Match")->positions);
    }

    public function testATableFromACompanyIsStoredInTheFormOfGramps(): void
    {
        // Header of the segment file of FamilyTreeDNA.
        $table = SegmentTable::parse("Name,Match Name,Chromosome,Start Location,End Location,Centimorgans,Matching SNPs\nMe,\"A B\",1,100,5000000,7.5,900\nMe,A B,X,200,9000000,12.25,1500");

        self::assertNotNull($table);
        self::assertSame(1, $table->matches);
        self::assertSame("Chromosome,Start,End,cM\n1,100,5000000,7.5\nX,200,9000000,12.25", $table->normalised());

        $gedcom = MatchData::toGedcom($table->total, 'I2', '', $table->segments, $table->longest, '', '', 'free text is dropped', 'confidential', $table);

        self::assertSame(
            "1 FACT 19.8\n2 TYPE DNA Match\n2 _ASSO @I2@\n3 RELA DNA\n2 NOTE Segments: 2\n3 CONT Longest segment: 12.3\n3 CONT Chromosome,Start,End,cM\n3 CONT 1,100,5000000,7.5\n3 CONT X,200,9000000,12.25\n2 RESN confidential",
            $gedcom
        );

        $match = MatchData::fromGedcom($gedcom);

        self::assertSame(19.8, $match->cm);
        self::assertSame(2, $match->segments);
        self::assertSame(1, $match->onX);
        self::assertCount(2, $match->positions);
    }

    public function testATableWithSeveralMatchesIsRecognised(): void
    {
        // Header of the segment file of MyHeritage.
        $table = SegmentTable::parse("Name,\"Match name\",Chromosome,\"Start Location\",\"End Location\",\"Start RSID\",\"End RSID\",Centimorgans,SNPs\nMe,One,1,100,5000000,rs1,rs2,7.5,900\nMe,Two,2,200,9000000,rs3,rs4,12,1500");

        self::assertNotNull($table);
        self::assertSame(2, $table->matches);
        self::assertSame(19.5, $table->total);
        self::assertSame(['chromosome' => '2', 'start' => 200, 'end' => 9000000, 'cm' => 12.0], $table->rows[1]);
    }

    public function testTheMapDrawsEveryChromosomeAndEverySegment(): void
    {
        $svg = ChromosomeMap::svg([
            ['chromosome' => '1', 'start' => 10_000_000, 'end' => 60_000_000, 'cm' => 40.0, 'group' => 0, 'label' => 'A & B <x>', 'side' => ChromosomeMap::PATERNAL],
            ['chromosome' => '1', 'start' => 30_000_000, 'end' => 80_000_000, 'cm' => 42.0, 'group' => 1, 'label' => 'C', 'side' => ChromosomeMap::PATERNAL],
            ['chromosome' => '1', 'start' => 30_000_000, 'end' => 80_000_000, 'cm' => 42.0, 'group' => 2, 'label' => 'E', 'side' => ChromosomeMap::MATERNAL],
            ['chromosome' => 'X', 'start' => 1, 'end' => 5_000_000, 'cm' => 9.0, 'group' => null, 'label' => 'D', 'side' => ChromosomeMap::UNKNOWN],
        ]);

        self::assertStringStartsWith('<svg ', $svg);

        // A track for the father and one for the mother on each of the 23 chromosomes, and one for the unknown side on X.
        self::assertSame(23, substr_count($svg, 'class="dna4webtrees-track-p"'));
        self::assertSame(23, substr_count($svg, 'class="dna4webtrees-track-m"'));
        self::assertSame(1, substr_count($svg, 'class="dna4webtrees-track-u"'));
        self::assertSame(4, substr_count($svg, '<title>'));
        self::assertStringContainsString('A &amp; B &lt;x&gt;', $svg);
        self::assertStringContainsString(ChromosomeMap::COLOURS[0], $svg);
        self::assertStringContainsString(ChromosomeMap::GREY, $svg);

        // The two overlapping paternal segments on chromosome 1 are in two rows: the second is drawn lower.
        preg_match_all('/<rect x="[\d.]+" y="(\d+)" width="[\d.]+" height="\d+" fill="#/', $svg, $matches);
        self::assertNotSame($matches[1][0], $matches[1][1]);

        // The image is valid XML.
        self::assertNotFalse(simplexml_load_string($svg));
    }

    public function testAManHasNoPaternalTrackOnX(): void
    {
        $svg = ChromosomeMap::svg([], true);

        self::assertSame(22, substr_count($svg, 'class="dna4webtrees-track-p"'));
        self::assertSame(23, substr_count($svg, 'class="dna4webtrees-track-m"'));
    }

    public function testCoverageCountsOverlappingSegmentsOnce(): void
    {
        $autosomes = array_sum(ChromosomeMap::LENGTHS) - ChromosomeMap::LENGTHS['X'];

        self::assertSame(0.0, ChromosomeMap::coverage([]));
        self::assertSame(
            round(100 * 60_000_000 / $autosomes, 1),
            ChromosomeMap::coverage([
                ['chromosome' => '1', 'start' => 10_000_000, 'end' => 50_000_000],
                ['chromosome' => '1', 'start' => 30_000_000, 'end' => 60_000_000],
                ['chromosome' => '2', 'start' => 0, 'end' => 10_000_000],
                ['chromosome' => 'X', 'start' => 0, 'end' => 90_000_000],
            ])
        );
    }

    public function testOverlapsOfDifferentMatches(): void
    {
        $segments = [
            ['chromosome' => '2', 'start' => 10_000_000, 'end' => 60_000_000, 'cm' => 40.0, 'match' => 0, 'label' => 'A'],
            ['chromosome' => '2', 'start' => 50_000_000, 'end' => 90_000_000, 'cm' => 30.0, 'match' => 1, 'label' => 'B'],
            ['chromosome' => '2', 'start' => 55_000_000, 'end' => 58_000_000, 'cm' => 3.0, 'match' => 0, 'label' => 'A'],
            ['chromosome' => '3', 'start' => 50_000_000, 'end' => 90_000_000, 'cm' => 30.0, 'match' => 2, 'label' => 'C'],
            ['chromosome' => '1', 'start' => 1_000_000, 'end' => 9_000_000, 'cm' => 8.0, 'match' => 1, 'label' => 'B'],
            ['chromosome' => '1', 'start' => 8_500_000, 'end' => 20_000_000, 'cm' => 8.0, 'match' => 2, 'label' => 'C'],
        ];

        self::assertSame(
            [
                ['chromosome' => '2', 'start' => 50_000_000, 'end' => 60_000_000, 'first' => 'A', 'second' => 'B', 'matches' => [0, 1]],
                ['chromosome' => '2', 'start' => 55_000_000, 'end' => 58_000_000, 'first' => 'B', 'second' => 'A', 'matches' => [1, 0]],
            ],
            ChromosomeMap::overlaps($segments)
        );
    }
}
