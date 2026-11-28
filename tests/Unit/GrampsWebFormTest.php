<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Dna\ChromosomeMap;
use Dna4Webtrees\Dna\Estimate;
use Dna4Webtrees\Dna\MatchData;
use Dna4Webtrees\Dna\SegmentTable;
use PHPUnit\Framework\TestCase;

/**
 * Agreement with Gramps Web (user guide "DNA matches"): the column Side and the ratio "1 : n".
 */
final class GrampsWebFormTest extends TestCase
{
    public function testTheExampleOfGrampsWebWithASide(): void
    {
        $table = SegmentTable::parse("Chromosome,Start Location,End Location,Centimorgans,SNPs,Side\n6,6358001,18115715,19.6,7424,P\n7,1000000,30000000,25.5,5000,m\n8,1000000,20000000,12,3000,");

        self::assertNotNull($table);
        self::assertSame(57.1, $table->total);
        self::assertSame(ChromosomeMap::PATERNAL, $table->rows[0]['side']);
        self::assertSame(ChromosomeMap::MATERNAL, $table->rows[1]['side']);
        self::assertArrayNotHasKey('side', $table->rows[2]);
        self::assertSame("Chromosome,Start,End,cM,Side\n6,6358001,18115715,19.6,P\n7,1000000,30000000,25.5,M\n8,1000000,20000000,12,", $table->normalised());
    }

    public function testWithoutASideNothingChanges(): void
    {
        $table = SegmentTable::parse("Chromosome,Start Location,End Location,Centimorgans,SNPs\n6,6358001,18115715,19.6,7424");

        self::assertNotNull($table);
        self::assertSame([['chromosome' => '6', 'start' => 6358001, 'end' => 18115715, 'cm' => 19.6]], $table->rows);
        self::assertSame("Chromosome,Start,End,cM\n6,6358001,18115715,19.6", $table->normalised());
    }

    public function testTheSideIsKeptAtTheMatch(): void
    {
        $data = MatchData::fromGedcom("1 ASSO @I2@\n2 RELA DNA\n2 NOTE Chromosome,Start,End,cM,Side\n3 CONT 1,1000000,30000000,25.5,M");

        self::assertSame(ChromosomeMap::MATERNAL, $data->positions[0]['side']);
    }

    /**
     * Gramps Web calls 1 : 500 unlikely. Here n is the inverse of the fit; above 100 is a conflict.
     */
    public function testTheRatioAgainstTheMostLikelyDegree(): void
    {
        $fit = (float) Estimate::fit(7, 180.0, 4, 2);

        self::assertGreaterThan(100, 1 / $fit);
        self::assertLessThan(Estimate::CONFLICT, $fit);
    }
}
