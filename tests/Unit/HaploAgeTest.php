<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Haplo\YClade;
use Dna4Webtrees\Haplo\YTreeIndex;
use PHPUnit\Framework\TestCase;

final class HaploAgeTest extends TestCase
{
    public function testAgesWithRangesFromTheYFullTree(): void
    {
        // The fields of the YFull tree, with the values of R-U106 in YTree 14 (read on 29.11.2026).
        $json = json_encode([
            'id'       => '',
            'children' => [[
                'id' => 'R-U106', 'snps' => 'M405/S21/U106',
                'formed' => 4800, 'formedlowage' => 4300, 'formedhighage' => 5300,
                'tmrca' => 4600, 'tmrcalowage' => 4000, 'tmrcahighage' => 5300,
                'children' => [['id' => 'R-Z381', 'snps' => 'Z381']],
            ]],
        ], JSON_THROW_ON_ERROR);

        $directory = sys_get_temp_dir() . '/dna4webtrees-age-' . getmypid() . '/';
        YTreeIndex::build($json, 'test', $directory);

        $index = new YTreeIndex($directory);
        $node  = (new YClade($index))->resolve('R1b-U106');

        self::assertNotNull($node);
        self::assertSame(['formed' => 4800, 'tmrca' => 4600, 'formed_low' => 4300, 'formed_high' => 5300, 'tmrca_low' => 4000, 'tmrca_high' => 5300], $index->age($node));

        // A clade without ages.
        $child = (new YClade($index))->resolve('R-Z381');
        self::assertNotNull($child);
        self::assertSame([null, null], [$index->age($child)['formed'], $index->age($child)['tmrca']]);

        array_map(unlink(...), glob($directory . '*') ?: []);
        rmdir($directory);
    }
}
