<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Haplo\ExternalLinks;
use Dna4Webtrees\Haplo\YClade;
use Dna4Webtrees\Haplo\YLine;
use Dna4Webtrees\Haplo\YTreeIndex;
use Dna4Webtrees\Haplo\Zip;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class HaploTest extends TestCase
{
    private static string $directory;

    /**
     * A small tree in the format of the YFull tree:
     *
     *   (root)
     *   ├─ R-A        a1, a2 (also called a2x)
     *   │  ├─ R-A*    paragroup without SNPs
     *   │  ├─ R-B     b1, b2
     *   │  │  └─ R-C  c1
     *   │  └─ R-D     d1
     *   └─ I-E        e1
     */
    public static function setUpBeforeClass(): void
    {
        self::$directory = sys_get_temp_dir() . '/dna4webtrees-test-' . bin2hex(random_bytes(4)) . '/';

        $node = static fn (string $id, string $snps, array $children = []): array => [
            'id' => $id, 'snps' => $snps, 'formed' => 1000, 'tmrca' => 900, 'children' => $children,
        ];

        $tree = $node('', '', [
            $node('R-A', 'a1, a2/a2x', [
                $node('R-A*', ''),
                $node('R-B', 'b1, b2', [$node('R-C', 'c1')]),
                $node('R-D', 'd1'),
            ]),
            $node('I-E', 'e1'),
        ]);

        $tree['formed'] = '-';

        $result = YTreeIndex::build((string) json_encode($tree), '1.00.0', self::$directory);

        self::assertSame(['clades' => 7, 'snps' => 7], $result);
    }

    public static function tearDownAfterClass(): void
    {
        array_map(unlink(...), glob(self::$directory . '*') ?: []);
        rmdir(self::$directory);
    }

    private function clades(): YClade
    {
        return new YClade(new YTreeIndex(self::$directory));
    }

    public function testEverySnpNameIsFound(): void
    {
        $index = new YTreeIndex(self::$directory);

        foreach (['a1', 'a2', 'a2x', 'b1', 'b2', 'c1', 'd1', 'e1'] as $name) {
            self::assertNotNull($index->snp($name), $name);
        }

        self::assertSame($index->snp('a2'), $index->snp('a2x'));
        self::assertNull($index->snp('a'));
        self::assertNull($index->snp('zz'));
        self::assertNull($index->snp(''));
        self::assertSame('1.00.0', $index->version());
        self::assertTrue($index->exists());
        self::assertSame(['formed' => null, 'tmrca' => 900], array_slice($index->age(0), 0, 2));
    }

    public function testSomethingElseIsNotATree(): void
    {
        $this->expectException(RuntimeException::class);

        YTreeIndex::build('{"foo": 1}', '1', self::$directory . 'other/');
    }

    public function testTheDeepestCladeWithPositiveSnpsIsFound(): void
    {
        $result = $this->clades()->find('a1+, b1+, c1+');

        self::assertNotNull($result);
        self::assertSame('R-C', $result->clade);
        self::assertSame(['R-A', 'R-B', 'R-C'], $result->lineage);
        self::assertSame(3, $result->score);
        self::assertFalse($result->tie);
        self::assertSame('1.00.0', $result->version);
    }

    public function testANegativeSnpStopsTheDescent(): void
    {
        $result = $this->clades()->find('a1+, b1+, c1-');

        self::assertNotNull($result);
        self::assertSame('R-B', $result->clade);
        self::assertSame(2, $result->positives);
        self::assertSame(1, $result->negatives);
    }

    public function testTwoNamesOfOneSnpCountOnce(): void
    {
        $result = $this->clades()->find('a2+, a2x+');

        self::assertNotNull($result);
        self::assertSame('R-A', $result->clade);
        self::assertSame(1, $result->positives);
    }

    public function testConflictingAndUnknownResultsAreLeftOut(): void
    {
        $result = $this->clades()->find('a1+, b1+, b1-, nothing+, a1');

        self::assertNotNull($result);
        self::assertSame('R-A', $result->clade);
        self::assertSame(['nothing'], $result->unknown);

        self::assertNull($this->clades()->find('b1+, b1-'));
        self::assertNull($this->clades()->find('nothing+'));
        self::assertNull($this->clades()->find('a1-'));
    }

    public function testEqualScoresAreReportedAsATie(): void
    {
        // b1 and d1 are on two branches below R-A; both candidates have one positive SNP.
        $result = $this->clades()->find('b1+, d1+');

        self::assertNotNull($result);
        self::assertTrue($result->tie);
        self::assertSame('R-B', $result->clade);
    }

    public function testIsSnpList(): void
    {
        self::assertTrue(YClade::isSnpList('M269+, U106+, Z301-'));
        self::assertTrue(YClade::isSnpList('M269+'));
        self::assertFalse(YClade::isSnpList('R-U106'));
        self::assertFalse(YClade::isSnpList('R1b-L21'));
        self::assertFalse(YClade::isSnpList(''));
    }

    public function testHaplogroupNamesArePlacedInTheTree(): void
    {
        $clades = $this->clades();

        $b = $clades->resolve('R-B');
        $c = $clades->resolve('R1b-c1');
        $d = $clades->resolve(' R-D ');

        self::assertNotNull($b);
        self::assertNotNull($c);
        self::assertNotNull($d);
        self::assertNull($clades->resolve('Q-unknown'));

        self::assertTrue($clades->fitOneLine($b, $c));
        self::assertTrue($clades->fitOneLine($c, $b));
        self::assertTrue($clades->fitOneLine($b, $b));
        self::assertFalse($clades->fitOneLine($b, $d));
    }

    public function testEntriesOfOneLineAreCheckedAgainstTheTree(): void
    {
        $line = new YLine($this->clades());

        self::assertNull($line->contradiction(['R-B', 'a1+, b1+, c1+', 'R-A']));
        self::assertSame(['by' => 'tree', 'names' => ['R-B', 'R-D']], $line->contradiction(['R-B', 'R-D']));
        self::assertSame(['by' => 'tree', 'names' => ['R-C', 'I-E']], $line->contradiction(['a1+, c1+', 'I-E']));

        // An entry that is not in the tree is compared by its first letter.
        self::assertNull($line->contradiction(['R-B', 'R-whatever']));
        self::assertSame(['by' => 'letter', 'names' => ['Q', 'R']], $line->contradiction(['R-B', 'Q-whatever']));

        self::assertSame('R-C', $line->calculated('a1+, c1+')?->clade);
        self::assertNull($line->calculated('R-B'));
    }

    public function testATreeOfMitochondrialDnaIsKeptBesideTheOther(): void
    {
        $tree = ['id' => '', 'snps' => '', 'formed' => 'n/a', 'tmrca' => 'n/a', 'children' => [
            ['id' => 'H', 'snps' => 'G2706A', 'formed' => '12000', 'tmrca' => '11000', 'children' => [
                ['id' => 'H1', 'snps' => 'G3010A', 'formed' => '9000', 'tmrca' => '8000', 'children' => []],
                ['id' => 'H3', 'snps' => 'T6776C', 'formed' => '9000', 'tmrca' => '8000', 'children' => []],
            ]],
        ]];

        YTreeIndex::build((string) json_encode($tree), '1.02.1_2026-01-01', self::$directory, YTreeIndex::MT);

        $index = new YTreeIndex(self::$directory, YTreeIndex::MT);

        self::assertTrue($index->exists());
        self::assertSame('1.02.1_2026-01-01', $index->version());
        self::assertSame(['formed' => 12000, 'tmrca' => 11000], array_slice($index->age((int) $index->nodeByName('H')), 0, 2));

        // The tree of Y-DNA is untouched.
        self::assertSame('1.00.0', (new YTreeIndex(self::$directory))->version());

        $line = new YLine(new YClade($index));

        self::assertNull($line->contradiction(['H1', 'H']));
        self::assertSame(['by' => 'tree', 'names' => ['H1', 'H3']], $line->contradiction(['H1', 'H3']));
    }

    public function testTheFirstFileOfAZipArchiveIsRead(): void
    {
        $content = str_repeat('{"id": "", "children": []} ', 50);
        $name    = 'tree.json';

        foreach ([8 => (string) gzdeflate($content), 0 => $content] as $method => $data) {
            $sizes = pack('V', crc32($content)) . pack('V', strlen($data)) . pack('V', strlen($content));
            $local = "PK\x03\x04" . pack('vvvvv', 20, 0, $method, 0, 0) . $sizes . pack('vv', strlen($name), 0) . $name . $data;
            $index = "PK\x01\x02" . pack('vvvvvv', 20, 20, 0, $method, 0, 0) . $sizes . pack('vvvvvVV', strlen($name), 0, 0, 0, 0, 0, 0) . $name;

            self::assertSame($content, Zip::firstFile($local . $index));
        }

        $this->expectException(RuntimeException::class);

        Zip::firstFile('not a zip');
    }

    public function testLinksToOtherWebsites(): void
    {
        self::assertSame(
            ['YFull' => 'https://www.yfull.com/tree/R-U106/', 'FamilyTreeDNA Discover' => 'https://discover.familytreedna.com/y-dna/R-U106/'],
            ExternalLinks::yHaplogroup(' R-U106 ')
        );
        self::assertSame(['YFull' => 'https://www.yfull.com/tree/R-S263/'], ExternalLinks::yHaplogroup('R-S263', true));
        self::assertSame([], ExternalLinks::yHaplogroup('M269+, U106+'));
        self::assertSame([], ExternalLinks::yHaplogroup('R1b1a2a1a1'));
        self::assertSame(
            ['YFull' => 'https://www.yfull.com/mtree/H1a1/', 'FamilyTreeDNA Discover' => 'https://discover.familytreedna.com/mtdna/H1a1/'],
            ExternalLinks::mtHaplogroup('H1a1')
        );
        self::assertSame('https://discover.familytreedna.com/mtdna/H%2B10915/', ExternalLinks::mtHaplogroup('H+10915')['FamilyTreeDNA Discover']);
        self::assertSame([], ExternalLinks::mtHaplogroup('see note <b>'));
        self::assertSame('https://dnapainter.com/tools/sharedcmv4/850', ExternalLinks::sharedCm(849.9));
    }

    public function testWithoutTheTreeOnlyTheFirstLetterIsCompared(): void
    {
        $line = new YLine(null);

        self::assertNull($line->contradiction(['R-U106', 'R-L21']));
        self::assertSame(['by' => 'letter', 'names' => ['I', 'R']], $line->contradiction(['R-U106', 'I-DF29']));
        self::assertNull($line->calculated('M269+'));
    }
}
