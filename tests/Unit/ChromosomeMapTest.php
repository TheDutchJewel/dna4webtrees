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

    public function testTheMapDrawsEveryChromosomeAndEverySegment(): void
    {
        $svg = ChromosomeMap::svg([
            ['chromosome' => '1', 'start' => 10_000_000, 'end' => 60_000_000, 'cm' => 40.0, 'group' => 0, 'label' => 'A & B <x>'],
            ['chromosome' => '1', 'start' => 30_000_000, 'end' => 80_000_000, 'cm' => 42.0, 'group' => 1, 'label' => 'C'],
            ['chromosome' => 'X', 'start' => 1, 'end' => 5_000_000, 'cm' => 9.0, 'group' => null, 'label' => 'D'],
        ]);

        self::assertStringStartsWith('<svg ', $svg);
        self::assertSame(23, substr_count($svg, 'class="dna4webtrees-chromosome"'));
        self::assertSame(3, substr_count($svg, '<title>'));
        self::assertStringContainsString('A &amp; B &lt;x&gt;', $svg);
        self::assertStringContainsString(ChromosomeMap::COLOURS[0], $svg);
        self::assertStringContainsString(ChromosomeMap::COLOURS[1], $svg);
        self::assertStringContainsString(ChromosomeMap::GREY, $svg);

        // The two overlapping segments on chromosome 1 are in two rows: the second is drawn lower.
        preg_match_all('/<rect x="[\d.]+" y="(\d+)" width="[\d.]+" height="\d+" fill="#/', $svg, $matches);
        self::assertNotSame($matches[1][0], $matches[1][1]);

        // The image is valid XML.
        self::assertNotFalse(simplexml_load_string($svg));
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
