<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Haplo\AncientSamples;
use Dna4Webtrees\Haplo\YClade;
use Dna4Webtrees\Haplo\YTreeIndex;
use PHPUnit\Framework\TestCase;

final class AncientSamplesTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/dna4webtrees-ancient-' . getmypid() . '/';

        // A small Y tree: root > R > R-M269 > R-U106 > R-Z381, and R-M269 > R-L21.
        $tree = ['id' => '', 'children' => [[
            'id' => 'R', 'snps' => 'M207', 'children' => [[
                'id' => 'R-M269', 'snps' => 'M269', 'tmrca' => 6400, 'children' => [
                    ['id' => 'R-U106', 'snps' => 'U106/S21', 'tmrca' => 4600, 'children' => [['id' => 'R-Z381', 'snps' => 'Z381']]],
                    ['id' => 'R-L21', 'snps' => 'L21'],
                ],
            ]],
        ]]];

        YTreeIndex::build(json_encode($tree, JSON_THROW_ON_ERROR), 'test', $this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '*') ?: []);
        rmdir($this->directory);
    }

    /**
     * A table with the headings of AADR v66.p1 (shortened after their beginning) and rows in its form.
     */
    private function table(): string
    {
        $heading = ['Genetic ID (suffices…)', 'Individual ID', 'Publication abbreviation', 'doi for publication of this representation', 'Date mean in BP in years before 1950 CE', 'Full Date One of two formats', 'Locality', 'Political Entity', 'Latitude', 'Longitude', 'Y haplogroup in terminal mutation notation automatically called', 'Y haplogroup manually called if different from automatic', 'mtDNA haplogroup if >2x or published', 'ASSESSMENT'];
        $rows    = [
            ['I0001', 'Ind1', 'Paper2015', '10.1038/nature14317', '4500', '2600-2400 calBCE', 'Esperstedt', 'Germany', '51.42', '11.68', 'R-Z381', '..', 'U5a1+@16192', 'PASS'],
            ['I0002', 'Ind2', 'Paper2015', '10.1038/nature14317', '3900', '2000-1900 calBCE', 'Quedlinburg', 'Germany', '51.79', '11.15', 'R-U106', '..', 'H1a', 'PROVISIONAL_PASS'],
            ['I0003', 'Ind3', 'Paper2017', '', '4200', '2300-2200 BCE', 'Amesbury', 'United Kingdom', '51.17', '-1.78', 'R-L21', 'R1b1a1b1a1a2c1', 'K1', 'PASS'],
            ['I0004', 'Ind4', 'Paper2017', '', '5000', '3100-2900 BCE', 'Somewhere', 'Russia', '', '', 'R-M269', '..', 'n/a (<2x)', 'Questionable'],
            ['I0001.SG', 'Ind1', 'Paper2020', '', '4500', '"2600-2400 calBCE (4000±30 BP, X-1)"', 'Esperstedt', 'Germany', '', '', 'R-Z381', '..', 'U5a1', 'PASS'],
            ['I0005', 'Ind5', 'Paper2018', '', '4800', '2900-2800 BCE', 'Nowhere', 'Spain', '', '', 'n/a (female)', 'n/a (female)', 'H1a', 'PASS'],
        ];

        return implode("\n", array_map(static fn (array $row): string => implode("\t", $row), [$heading, ...$rows])) . "\n";
    }

    public function testParseKeepsThosePassedAndPlacesThem(): void
    {
        $rows = AncientSamples::parse($this->table());

        // The questionable individual is left out.
        self::assertSame(['I0001', 'I0002', 'I0003', 'I0005'], array_column($rows, 'id'));

        $index = new YTreeIndex($this->directory);
        $tree  = new YClade($index);

        // I0005 has no Y haplogroup and the mt tree is missing: not stored.
        self::assertSame(3, AncientSamples::store($this->directory, 'v66.p1', $rows, $tree, null));

        $stored = AncientSamples::load($this->directory);
        self::assertNotNull($stored);
        self::assertSame('v66.p1', $stored['version']);
        self::assertSame(['R-Z381', 'R-U106', 'R-L21'], array_column($stored['rows'], 'y'));
        // The haplogroup called by hand in the old long form cannot be placed; the automatic one is taken.
        self::assertSame('R1b1a1b1a1a2c1', $stored['rows'][2]['y_manual']);
    }

    public function testClosestSharesTheDeepestClade(): void
    {
        $index = new YTreeIndex($this->directory);
        $tree  = new YClade($index);
        AncientSamples::store($this->directory, 'v66.p1', AncientSamples::parse($this->table()), $tree, null);
        $rows = AncientSamples::load($this->directory)['rows'] ?? [];

        // For R-U106: I0002 is in it, I0001 below it; R-L21 only shares R-M269.
        $result = AncientSamples::closest($rows, 'y', (int) $tree->resolve('R-U106'), $index->names(), $index->parents());
        self::assertNotNull($result);
        self::assertSame('R-U106', $index->names()[$result['shared']]);
        self::assertSame(['I0001', 'I0002'], array_column($result['samples'], 'id'));
        self::assertSame(1, $result['below']);

        // For R-L21 the nearest is the sample in R-L21 itself.
        $result = AncientSamples::closest($rows, 'y', (int) $tree->resolve('R-L21'), $index->names(), $index->parents());
        self::assertSame(['I0003'], array_column($result['samples'] ?? [], 'id'));

        // For R-Z381: I0001 is in it.
        $result = AncientSamples::closest($rows, 'y', (int) $tree->resolve('R-Z381'), $index->names(), $index->parents());
        self::assertSame(['I0001'], array_column($result['samples'] ?? [], 'id'));
    }

    public function testShortDate(): void
    {
        self::assertSame('2194-2026 calBCE', AncientSamples::shortDate('2194-2026 calBCE (4060±84 BP, UCIAMS-282675)'));
        self::assertSame('2500-2100 BCE', AncientSamples::shortDate('2500-2100 BCE'));
        self::assertSame('21807-21243 calBCE', AncientSamples::shortDate('21807-21243 calBCE (19458±71 BP) [R_Combine: (19330±100 BP)]'));
    }

    public function testMtNotationIsCut(): void
    {
        $mt = ['id' => '', 'children' => [['id' => 'U5a1', 'snps' => 'A14793G'], ['id' => 'H1a', 'snps' => 'G73A']]];
        YTreeIndex::build(json_encode($mt, JSON_THROW_ON_ERROR), 'mt', $this->directory, YTreeIndex::MT);
        $mt_tree = new YClade(new YTreeIndex($this->directory, YTreeIndex::MT));

        AncientSamples::store($this->directory, 'v66.p1', AncientSamples::parse($this->table()), null, $mt_tree);

        self::assertSame(['U5a1', 'H1a', 'H1a'], array_column(AncientSamples::load($this->directory)['rows'] ?? [], 'mt'));
    }
}
