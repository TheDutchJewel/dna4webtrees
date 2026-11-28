<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Dna\MatchList;
use PHPUnit\Framework\TestCase;

final class MatchListTest extends TestCase
{
    public function testAListWithOneLinePerMatch(): void
    {
        // Columns as in a list of Family Finder matches; a name with a comma is in quotes.
        $list = MatchList::parse(
            "Full Name,First Name,Last Name,Match Date,Relationship Range,Shared DNA,Longest Block,X-Match\n"
            . "\"Miller, Ann\",Ann,Miller,2024-01-05,1st Cousin,849.9,46.9,0\n"
            . "Bob Stone,Bob,Stone,2024-01-06,2nd Cousin,229,27.4,12\n"
            . ",,,,,,,\n"
        );

        self::assertNotNull($list);
        self::assertCount(2, $list);
        self::assertSame(['name' => 'Miller, Ann', 'cm' => 849.9, 'segments' => null, 'longest' => 46.9, 'table' => null], $list[0]);
        self::assertSame('Bob Stone', $list[1]['name']);
        self::assertSame(229.0, $list[1]['cm']);
    }

    public function testOtherColumnNamesSemicolonsAndDecimalCommas(): void
    {
        $list = MatchList::parse(
            "Name;Geschätzte Beziehung;Shared DNA (cM);Shared segments;Largest segment (cM)\n"
            . "C. D.;Cousin;1.234,5 cM;41;172,3\n"
            . "E. F.;;62;3;28,4\n"
        );

        self::assertNotNull($list);
        self::assertSame(['name' => 'C. D.', 'cm' => 1234.5, 'segments' => 41, 'longest' => 172.3, 'table' => null], $list[0]);
        self::assertSame(['name' => 'E. F.', 'cm' => 62.0, 'segments' => 3, 'longest' => 28.4, 'table' => null], $list[1]);
    }

    public function testAFileOfSegmentsIsPutTogetherPerMatch(): void
    {
        $list = MatchList::parse(
            "Name,Match Name,Chromosome,Start Location,End Location,Centimorgans,Matching SNPs\n"
            . "Me,One,1,100,5000000,7.5,900\n"
            . "Me,Two,2,200,9000000,12,1500\n"
            . "Me,One,X,300,8000000,10,1200\n"
        );

        self::assertNotNull($list);
        self::assertCount(2, $list);
        self::assertSame('One', $list[0]['name']);
        self::assertSame(17.5, $list[0]['cm']);
        self::assertSame(2, $list[0]['segments']);
        self::assertSame(10.0, $list[0]['longest']);
        self::assertNotNull($list[0]['table']);
        self::assertSame(1, $list[0]['table']->onX);
        self::assertSame("Chromosome,Start,End,cM\n1,100,5000000,7.5\nX,300,8000000,10", $list[0]['table']->normalised());
        self::assertSame('Two', $list[1]['name']);
        self::assertSame(12.0, $list[1]['cm']);
    }

    public function testTextThatIsNotAListOfMatches(): void
    {
        self::assertNull(MatchList::parse(''));
        self::assertNull(MatchList::parse('just one line'));
        self::assertNull(MatchList::parse("First Name,Last Name\nAnn,Miller"));
        self::assertNull(MatchList::parse("Name,Birth\nAnn,1950"));
        self::assertNull(MatchList::parse("Name,Shared DNA\nAnn,none"));
    }

    public function testTheKitNumberIsNotTakenForTheName(): void
    {
        $list = MatchList::parse("Kit\tName\tTotal cM\tLargest Segment\nA123456\tG. H.\t77.5\t20.1\n");

        self::assertNotNull($list);
        self::assertSame('G. H.', $list[0]['name']);
        self::assertSame(77.5, $list[0]['cm']);
        self::assertSame(20.1, $list[0]['longest']);
    }
}
