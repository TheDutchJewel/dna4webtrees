<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Dna\Classifier;
use Dna4Webtrees\Dna\GedcomWriter;
use Dna4Webtrees\Haplo\YStr;
use PHPUnit\Framework\TestCase;

final class YStrTest extends TestCase
{
    /**
     * A result with every marker up to a panel, each with the value 10 (multi-copy markers with their usual copies).
     *
     * @param array<string,string> $change
     */
    private static function full(int $level, array $change = []): string
    {
        $parts = [];

        foreach (YStr::panel($level) as $name) {
            $value   = $change[$name] ?? implode('-', array_fill(0, YStr::MULTI_COPY[$name] ?? 1, '10'));
            $parts[] = $name . '=' . $value;
        }

        return implode(', ', $parts);
    }

    public function testPanelsHaveTheMarkerCountsOfFamilyTreeDna(): void
    {
        foreach ([12, 25, 37, 67, 111] as $level) {
            $str = YStr::parse(self::full($level));

            self::assertNotNull($str);
            self::assertSame($level, $str->count(), 'Y-' . $level);
            self::assertSame($level, $str->level(), 'Y-' . $level);
        }
    }

    public function testStepWise(): void
    {
        // FamilyTreeDNA: DYS19 15 against 17 is a distance of 2.
        self::assertSame(2, YStr::markerDistance([15.0], [17.0]));
    }

    public function testNullValueCountsOne(): void
    {
        // FamilyTreeDNA: DYS19=15 against DYS19=0 counts 1, not 15.
        self::assertSame(1, YStr::markerDistance([15.0], [0.0]));
    }

    public function testMultiCopyExamplesOfFamilyTreeDna(): void
    {
        self::assertSame(1, YStr::markerDistance([15.0, 15.0, 15.0, 16.0], [15.0, 15.0, 16.0, 16.0]));
        self::assertSame(0, YStr::markerDistance([15.0, 15.0, 15.0, 16.0], [15.0, 15.0, 16.0, 15.0]));
        self::assertSame(2, YStr::markerDistance([15.0, 15.0, 15.0, 16.0], [15.0, 15.0, 16.0, 16.0, 16.0]));
        self::assertSame(1, YStr::markerDistance([15.0, 15.0, 15.0, 16.0, 16.0, 16.0], [15.0, 15.0, 16.0, 16.0]));
    }

    public function testDistanceAtTheCommonPanel(): void
    {
        $first  = YStr::parse(self::full(67));
        $second = YStr::parse(self::full(37, ['DYS19' => '12', 'DYS464' => '10-10-11-11', 'CDY' => '10-10-10']));

        self::assertNotNull($first);
        self::assertNotNull($second);

        $result = $first->compare($second);

        // DYS19 2, DYS464 2, CDY one copy more 1.
        self::assertSame(37, $result['level']);
        self::assertSame(5, $result['distance']);
        self::assertSame(4, $result['limit']);
        self::assertSame(5, $result['distance_all']);
        self::assertSame(37, $result['markers']);
    }

    public function testCsvOfFamilyTreeDnaAndCopiesInColumns(): void
    {
        $csv = "DYS393,DYS390,DYS19,DYS391,DYS385a,DYS385b,DYS426,DYS388,DYS439,DYS389I,DYS392,DYS389II\n13,24,14,11,11,14,12,12,12,13,13,29";
        $str = YStr::parse($csv);

        self::assertNotNull($str);
        self::assertSame(12, $str->level());
        self::assertSame([11.0, 14.0], $str->markers['DYS385']);
        self::assertSame('DYS393=13, DYS390=24, DYS19=14, DYS391=11, DYS385=11-14, DYS426=12, DYS388=12, DYS439=12, DYS389I=13, DYS392=13, DYS389II=29', $str->normalised());
    }

    public function testOtherSpellings(): void
    {
        $str = YStr::parse("DYS394 14\nGATA H4: 11\nYCA IIa=19\nYCA IIb=23\nDYS576=–\nDYS442=12.2");

        self::assertNotNull($str);
        self::assertSame([14.0], $str->markers['DYS19']);
        self::assertSame([11.0], $str->markers['Y-GATA-H4']);
        self::assertSame([19.0, 23.0], $str->markers['YCAII']);
        // No call: not stored.
        self::assertArrayNotHasKey('DYS576', $str->markers);
        // A part of a repeat counts 1 against another value.
        self::assertSame(1, YStr::markerDistance($str->markers['DYS442'], [12.0]));
    }

    public function testNotAList(): void
    {
        self::assertNull(YStr::parse('R-U106'));
        self::assertFalse(YStr::isList('M269+, U106+, Z381+'));
        self::assertFalse(YStr::isList('DYS393=13'));
        self::assertTrue(YStr::isList('DYS393=13, DYS390=24, DYS19=14'));
    }

    public function testRecognisedAndWritten(): void
    {
        self::assertSame(Classifier::Y_STR, Classifier::classify('FACT', 'DYS393=13, DYS390=24, DYS19=14', 'Y-DNA STR'));
        // Under TYPE Y-DNA the markers tell Y-STR results apart from a haplogroup or SNPs.
        self::assertSame(Classifier::Y_STR, Classifier::classify('FACT', 'DYS393=13, DYS390=24, DYS19=14', 'Y-DNA'));
        self::assertSame(Classifier::Y_OTHER, Classifier::classify('FACT', 'M269+, U106+', 'Y-DNA'));

        $gedcom = GedcomWriter::yStr('DYS393=13, DYS390=24, DYS19=14', '1 MAR 2024', 'FamilyTreeDNA', 'privacy');
        self::assertSame("1 FACT DYS393=13, DYS390=24, DYS19=14\n2 TYPE Y-DNA STR\n2 DATE 1 MAR 2024\n2 AGNC FamilyTreeDNA\n2 RESN privacy", $gedcom);
    }
}
