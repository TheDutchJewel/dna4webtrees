<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Dna\Classifier;
use Dna4Webtrees\Dna\GedcomWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DnaTest extends TestCase
{
    /**
     * @return array<string,array{string,string,string,string,string|null}>
     */
    public static function conventions(): array
    {
        return [
            'this module: test'             => ['EVEN', 'Y-DNA', 'DNA Test', '', Classifier::TEST],
            'this module: Y haplogroup'     => ['FACT', 'R-U106', 'Y-DNA Haplogroup', '', Classifier::Y_HAPLOGROUP],
            'this module: mt haplogroup'    => ['FACT', 'H3', 'mtDNA Haplogroup', '', Classifier::MT_HAPLOGROUP],
            'privacy assistant: test'       => ['EVEN', 'Direct-to-consumer DNA test', 'DNA Test', '', Classifier::TEST],
            'case does not matter'          => ['FACT', 'H3', 'MTDNA HAPLOGROUP', '', Classifier::MT_HAPLOGROUP],
            'Falkenrath, Gramps: SNP list'  => ['FACT', 'M269+, U106+, Z381+, Z301-', 'Y-DNA', '', Classifier::Y_OTHER],
            'forum: mtDNA as type'          => ['FACT', 'H1a1', 'mtDNA', '', Classifier::MT_OTHER],
            'forum: Mitochondrial as type'  => ['FACT', 'H1a1', 'Mitochondrial', '', Classifier::MT_OTHER],
            'forum: Autosomal as type'      => ['FACT', '98 cM', 'Autosomal', '', Classifier::AUTOSOMAL],
            'forum: free text'              => ['FACT', 'DNA Connection - Irish Cousins', '', '', Classifier::OTHER],
            'forum: own type'               => ['FACT', 'see note', 'DNA Relationship', '', Classifier::OTHER],
            'custom tag'                    => ['_DNA', 'anything', '', '', Classifier::OTHER],
            'Falkenrath, Gramps: match'     => ['ASSO', '@I12@', '', 'DNA', Classifier::MATCH],
            'forum: match with text'        => ['_ASSO', '@I12@', '', 'dna match', Classifier::MATCH],
            'association without DNA'       => ['ASSO', '@I12@', '', 'Godfather', null],
            'ordinary fact'                 => ['FACT', 'Blue eyes', 'Eye colour', '', null],
            'DNA inside a word is not DNA'  => ['FACT', 'Ednah', 'Nickname', '', null],
            'another tag'                   => ['OCCU', 'DNA researcher', '', '', null],
        ];
    }

    #[DataProvider('conventions')]
    public function testClassify(string $tag, string $value, string $type, string $rela, string|null $expected): void
    {
        self::assertSame($expected, Classifier::classify($tag, $value, $type, $rela));
    }

    public function testHaplogroupLetter(): void
    {
        self::assertSame('R', Classifier::haplogroupLetter('R-U106'));
        self::assertSame('R', Classifier::haplogroupLetter('R1b-L21'));
        self::assertSame('H', Classifier::haplogroupLetter(' H1a1 '));
        self::assertNull(Classifier::haplogroupLetter('M269+, U106+, Z381+'));
        self::assertNull(Classifier::haplogroupLetter(''));
    }

    public function testTheModuleWritesWhatItReads(): void
    {
        $test = GedcomWriter::test(GedcomWriter::TEST_Y, 'mar 2022', 'FamilyTreeDNA', "Big Y-700\nsecond line", GedcomWriter::RESN_CONFIDENTIAL);

        self::assertSame(
            "1 EVEN Y-DNA\n2 TYPE DNA Test\n2 DATE MAR 2022\n2 AGNC FamilyTreeDNA\n2 NOTE Big Y-700\n3 CONT second line\n2 RESN confidential",
            $test
        );
        self::assertSame(Classifier::TEST, Classifier::classify('EVEN', 'Y-DNA', 'DNA Test'));

        $haplogroup = GedcomWriter::haplogroup(GedcomWriter::TEST_Y, 'R-U106', '2022', '', GedcomWriter::RESN_PRIVACY);

        self::assertSame("1 FACT R-U106\n2 TYPE Y-DNA Haplogroup\n2 DATE 2022\n2 RESN privacy", $haplogroup);
        self::assertSame(
            "1 FACT H1a1\n2 TYPE mtDNA Haplogroup\n2 RESN none",
            GedcomWriter::haplogroup(GedcomWriter::TEST_MT, 'H1a1', '', '', GedcomWriter::RESN_NONE)
        );
    }

    public function testAnAutosomalTestOrAnEmptyValueHasNoHaplogroup(): void
    {
        self::assertSame('', GedcomWriter::haplogroup(GedcomWriter::TEST_AUTOSOMAL, 'R-U106', '', '', GedcomWriter::RESN_PRIVACY));
        self::assertSame('', GedcomWriter::haplogroup(GedcomWriter::TEST_Y, '  ', '', '', GedcomWriter::RESN_PRIVACY));
    }

    public function testInputCannotStartANewGedcomLine(): void
    {
        $test = GedcomWriter::test(GedcomWriter::TEST_MT, "2022\n1 NAME Evil", "Lab\r\n1 SEX M", '@I1@', GedcomWriter::RESN_CONFIDENTIAL);

        self::assertSame("1 EVEN mtDNA\n2 TYPE DNA Test\n2 AGNC Lab 1 SEX M\n2 NOTE I1\n2 RESN confidential", $test);
    }

    public function testNewEntriesAreRestricted(): void
    {
        self::assertSame(GedcomWriter::RESN_CONFIDENTIAL, GedcomWriter::defaultRestriction(false));
        self::assertSame(GedcomWriter::RESN_PRIVACY, GedcomWriter::defaultRestriction(true));
    }

    public function testAddRestriction(): void
    {
        $fact = "1 FACT M269+, U106+\n2 TYPE Y-DNA";

        self::assertFalse(GedcomWriter::hasRestriction($fact));

        $restricted = GedcomWriter::addRestriction($fact, GedcomWriter::RESN_CONFIDENTIAL);

        self::assertSame("1 FACT M269+, U106+\n2 TYPE Y-DNA\n2 RESN confidential", $restricted);
        self::assertTrue(GedcomWriter::hasRestriction($restricted));

        // An existing restriction is never replaced.
        self::assertSame($restricted, GedcomWriter::addRestriction($restricted, GedcomWriter::RESN_NONE));
    }
}
