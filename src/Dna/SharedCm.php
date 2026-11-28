<?php

declare(strict_types=1);

namespace Dna4Webtrees\Dna;

/**
 * Shared centimorgans by relationship.
 *
 * Source: Blaine T. Bettinger, The Shared cM Project, version 4.0 (March 2020),
 * https://thegeneticgenealogist.com/2020/03/27/version-4-0-march-2020-update-to-the-shared-cm-project/
 * Published by the author under "CC 4.0 Attribution License".
 *
 * The figures are reported by test-takers. Each range is the lowest and highest reported value after
 * 0.5 % of the submissions were removed at each end. They do not allow for pedigree collapse or endogamy.
 *
 * The keys are those of Kinship::code().
 */
final class SharedCm
{
    /** @var array<string,array{int,int,int}> Relationship => [average, minimum, maximum] */
    private const TABLE = [
        'PC'      => [3485, 2376, 3720],
        'SIB'     => [2613, 1613, 3488],
        'HSIB'    => [1759, 1160, 2436],
        'GP'      => [1754, 984, 2462],
        'AUNT'    => [1741, 1201, 2282],
        '1C'      => [866, 396, 1397],
        'GGP'     => [887, 485, 1486],
        'GAUNT'   => [850, 330, 1467],
        'HAUNT'   => [871, 492, 1315],
        '1C1R'    => [433, 102, 980],
        'H1C'     => [449, 156, 979],
        'GGAUNT'  => [420, 186, 713],
        'HGAUNT'  => [431, 184, 668],
        '2C'      => [229, 41, 592],
        '1C2R'    => [221, 33, 471],
        'H1C1R'   => [224, 62, 469],
        'HGGAUNT' => [208, 103, 284],
        '2C1R'    => [122, 14, 353],
        'H2C'     => [120, 10, 325],
        '1C3R'    => [117, 25, 238],
        'H1C2R'   => [125, 16, 269],
        '3C'      => [73, 0, 234],
        '2C2R'    => [71, 0, 244],
        'H2C1R'   => [66, 0, 190],
        'H1C3R'   => [60, 0, 120],
        '3C1R'    => [48, 0, 192],
        'H3C'     => [48, 0, 168],
        '2C3R'    => [51, 0, 154],
        'H2C2R'   => [48, 0, 144],
        '4C'      => [35, 0, 139],
        '3C2R'    => [36, 0, 166],
        'H3C1R'   => [37, 0, 139],
        '4C1R'    => [28, 0, 126],
        '3C3R'    => [27, 0, 98],
        'H3C2R'   => [27, 0, 78],
        'H4C'     => [30, 0, 74],
        '5C'      => [25, 0, 117],
        '4C2R'    => [22, 0, 93],
        '5C1R'    => [21, 0, 80],
        '4C3R'    => [19, 0, 60],
        '6C'      => [18, 0, 71],
        '5C2R'    => [18, 0, 65],
        '6C1R'    => [15, 0, 56],
        '5C3R'    => [13, 0, 30],
        '7C'      => [14, 0, 57],
        '6C2R'    => [13, 0, 45],
        '7C1R'    => [12, 0, 50],
        '8C'      => [11, 0, 42],
    ];

    /**
     * @return array{average:int,minimum:int,maximum:int}|null
     */
    public static function range(string $relationship): array|null
    {
        $row = self::TABLE[$relationship] ?? null;

        return $row === null ? null : ['average' => $row[0], 'minimum' => $row[1], 'maximum' => $row[2]];
    }

    public static function isWithinRange(string $relationship, float $cm): bool|null
    {
        $row = self::TABLE[$relationship] ?? null;

        return $row === null ? null : $cm >= $row[1] && $cm <= $row[2];
    }

    /**
     * The relationships for which this amount was reported, the ones with the closest average first.
     *
     * @return list<string>
     */
    public static function relationshipsFor(float $cm): array
    {
        $distance = [];

        foreach (self::TABLE as $relationship => [$average, $minimum, $maximum]) {
            if ($cm >= $minimum && $cm <= $maximum) {
                $distance[$relationship] = abs($cm - $average);
            }
        }

        asort($distance);

        return array_map(strval(...), array_keys($distance));
    }
}
