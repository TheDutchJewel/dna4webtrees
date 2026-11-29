<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\WikiTree\DnaConnections;
use Dna4Webtrees\WikiTree\WikiTreeId;
use PHPUnit\Framework\TestCase;

final class WikiTreeTest extends TestCase
{
    public function testExidInTheRegisteredForm(): void
    {
        self::assertSame('Whitten-1', WikiTreeId::find("0 @I1@ INDI\n1 NAME Chris /Whitten/\n1 EXID Whitten-1\n2 TYPE https://www.wikitree.com/wiki/"));
    }

    public function testExidOfAnotherAuthorityIsNotRead(): void
    {
        self::assertNull(WikiTreeId::find("0 @I1@ INDI\n1 EXID LZ7V-VQK\n2 TYPE https://www.familysearch.org/tree/person/"));
    }

    public function testWwwAsTheExportOfWikiTreeWritesIt(): void
    {
        // From an export of WikiTree (Gramps forum, "Import from Wikitree", 2025).
        self::assertSame('Washington-11', WikiTreeId::find("0 @I1@ INDI\n1 NAME George /Washington/\n1 WWW https://www.WikiTree.com/wiki/Washington-11\n1 FAMC @F1@"));
    }

    public function testSurnameWithSpaceAndApostrophe(): void
    {
        self::assertSame("Van Der Berg-12", WikiTreeId::find("0 @I1@ INDI\n1 WWW https://www.wikitree.com/wiki/Van_Der_Berg-12"));
        self::assertSame("O'Brien-3", WikiTreeId::find("0 @I1@ INDI\n1 WWW https://www.wikitree.com/wiki/O%27Brien-3"));
        self::assertSame('https://www.wikitree.com/wiki/Van_Der_Berg-12', WikiTreeId::url('Van Der Berg-12'));
    }

    public function testUserIdFromRefn(): void
    {
        self::assertSame('5049', WikiTreeId::find("0 @I1@ INDI\n1 REFN 5049\n2 TYPE wikitree.user_id\n1 REFN 6936\n2 TYPE wikitree.page_id\n1 REFN 60\n2 TYPE wikitree.privacy"));
    }

    public function testExidWinsOverWwwAndRefn(): void
    {
        self::assertSame('Whitten-1', WikiTreeId::find("0 @I1@ INDI\n1 REFN 32\n2 TYPE wikitree.user_id\n1 WWW https://www.wikitree.com/wiki/Other-2\n1 EXID Whitten-1\n2 TYPE https://www.wikitree.com/wiki/"));
    }

    public function testLinksElsewhereAreNotRead(): void
    {
        // A page that is not a profile, a link in a note, a link below a fact: none of them is the individual.
        self::assertNull(WikiTreeId::find("0 @I1@ INDI\n1 WWW https://www.wikitree.com/wiki/Help:DNA_Test_Connections"));
        self::assertNull(WikiTreeId::find("0 @I1@ INDI\n1 NOTE see https://www.wikitree.com/wiki/Whitten-1"));
        self::assertNull(WikiTreeId::find("0 @I1@ INDI\n1 RESI\n2 WWW https://www.wikitree.com/wiki/Whitten-1"));
        self::assertNull(WikiTreeId::find("0 @I1@ INDI\n1 REFN 32"));
    }

    public function testConnectionsAsTheApiAnswers(): void
    {
        // The form of the answer of getConnectedDNATestsByProfile for Whitten-1 (28.11.2026), shortened.
        $json = json_encode([[
            'page_name' => 'Whitten-1',
            'status'    => 0,
            'dnaTests'  => [
                ['dna_type' => 'auDNA', 'dna_slug' => '23andme_audna', 'haplo' => 'R1b1b2a1a1*', 'haplom' => 'U5a1a1', 'gedmatch' => 'A123', 'taker' => ['Id' => '32', 'Name' => 'Whitten-1']],
                ['dna_type' => 'auDNA', 'dna_slug' => 'ancestry_audna', 'haplo' => null, 'haplom' => null],
                ['dna_type' => 'yDNA', 'dna_slug' => 'ftdna_ydna', 'haplo' => 'R-FTJ31860', 'haplom' => '', 'ftdna' => '123456'],
                ['dna_type' => 'yDNA', 'dna_slug' => 'ftdna_ydna', 'haplo' => 'R-M269', 'haplom' => null],
                ['dna_type' => 'yDNA', 'dna_slug' => 'ftdna_ydna', 'haplo' => 'R-M269', 'haplom' => null],
                ['dna_type' => 'mtDNA', 'dna_slug' => 'ftdna_mtdna', 'haplo' => '', 'haplom' => 'U5a1a1aj'],
            ],
        ]], JSON_THROW_ON_ERROR);

        $connections = DnaConnections::fromJson('Whitten-1', $json);

        self::assertNull($connections->error);
        self::assertSame(['au' => 2, 'y' => 3, 'mt' => 1, 'other' => 0], $connections->counts);
        // The haplogroups of autosomal test takers say nothing about the profile and are left out.
        self::assertSame(['R-FTJ31860', 'R-M269'], $connections->y_haplogroups);
        self::assertSame(['U5a1a1aj'], $connections->mt_haplogroups);
        self::assertSame(6, $connections->total());
    }

    public function testNothingAboutTheTestTakersIsKept(): void
    {
        $json        = json_encode([['status' => 0, 'dnaTests' => [['dna_type' => 'yDNA', 'haplo' => 'R-M269', 'ftdna' => '123456', 'gedmatch' => 'A123', 'taker' => ['Name' => 'Someone-1']]]]], JSON_THROW_ON_ERROR);
        $connections = DnaConnections::fromJson('X-1', $json);
        $dump        = var_export($connections, true);

        foreach (['123456', 'A123', 'Someone-1'] as $private) {
            self::assertStringNotContainsString($private, $dump);
        }
    }

    public function testUnknownProfileAndBrokenAnswers(): void
    {
        self::assertSame('not-found', DnaConnections::fromJson('Bad', '[{"page_name":"Bad","status":"Illegal WikiTree ID"}]')->error);
        self::assertSame('unreadable', DnaConnections::fromJson('X-1', '<html>')->error);
        self::assertSame('unreadable', DnaConnections::fromJson('X-1', '{"status":0}')->error);

        // A private profile answers with status 0 and no tests.
        $private = DnaConnections::fromJson('Burk-1', '[{"page_name":"Burk-1","status":0}]');
        self::assertNull($private->error);
        self::assertSame(0, $private->total());
    }
}
