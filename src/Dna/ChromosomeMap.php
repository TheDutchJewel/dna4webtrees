<?php

declare(strict_types=1);

namespace Dna4Webtrees\Dna;

/**
 * Draws shared segments on the chromosomes 1 to 22 and X as an SVG image. No webtrees dependency, no JavaScript.
 *
 * The lengths are those of the human reference genome GRCh37 (hg19), in base pairs, from
 * https://hgdownload.soe.ucsc.edu/goldenPath/hg19/bigZips/hg19.chrom.sizes
 * The testing companies report segment positions in this build.
 */
final class ChromosomeMap
{
    public const BUILD = 'GRCh37';

    public const LENGTHS = [
        '1'  => 249250621, '2'  => 243199373, '3'  => 198022430, '4'  => 191154276, '5'  => 180915260,
        '6'  => 171115067, '7'  => 159138663, '8'  => 146364022, '9'  => 141213431, '10' => 135534747,
        '11' => 135006516, '12' => 133851895, '13' => 115169878, '14' => 107349540, '15' => 102531392,
        '16' => 90354753,  '17' => 81195210,  '18' => 78077248,  '19' => 59128983,  '20' => 63025520,
        '21' => 48129895,  '22' => 51304566,  'X'  => 155270560,
    ];

    // Colours that stay distinguishable for most people with a colour vision deficiency (Okabe and Ito).
    public const COLOURS = ['#0072B2', '#E69F00', '#009E73', '#CC79A7', '#56B4E9', '#D55E00', '#F0E442', '#000000'];
    public const GREY    = '#999999';

    private const WIDTH  = 1000;
    private const LABEL  = 34;
    private const LANE   = 9;
    private const GAP    = 9;
    private const MINIMUM_OVERLAP = 1_000_000;

    /**
     * @param list<array{chromosome:string,start:int,end:int,cm:float,group:int|null,label:string}> $segments
     *        "group" is the number of the colour, null for grey. "label" is shown when the mouse rests on a segment.
     */
    public static function svg(array $segments): string
    {
        $scale = (self::WIDTH - self::LABEL - 4) / self::LENGTHS['1'];
        $rows  = '';
        $y     = 4;

        foreach (self::LENGTHS as $chromosome => $length) {
            $lanes = self::lanes(array_values(array_filter(
                $segments,
                static fn (array $segment): bool => $segment['chromosome'] === (string) $chromosome
            )));

            $height = max(1, count($lanes)) * self::LANE;
            $width  = round($length * $scale, 1);

            $rows .= sprintf('<text x="%d" y="%s" text-anchor="end" class="dna4webtrees-label">%s</text>', self::LABEL - 6, $y + $height / 2 + 4, $chromosome);
            $rows .= sprintf('<rect x="%d" y="%d" width="%s" height="%d" rx="3" class="dna4webtrees-chromosome"/>', self::LABEL, $y, $width, $height);

            foreach ($lanes as $lane => $in_lane) {
                foreach ($in_lane as $segment) {
                    $x      = self::LABEL + round(min($segment['start'], $length) * $scale, 1);
                    $w      = max(1.5, round((min($segment['end'], $length) - min($segment['start'], $length)) * $scale, 1));
                    $colour = $segment['group'] === null ? self::GREY : self::COLOURS[$segment['group'] % count(self::COLOURS)];

                    $rows .= sprintf(
                        '<rect x="%s" y="%d" width="%s" height="%d" fill="%s"><title>%s</title></rect>',
                        $x,
                        $y + $lane * self::LANE + 1,
                        $w,
                        self::LANE - 2,
                        $colour,
                        htmlspecialchars($segment['label'], ENT_QUOTES | ENT_XML1)
                    );
                }
            }

            $y += $height + self::GAP;
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" role="img" class="dna4webtrees-map">'
            . '<style>.dna4webtrees-label{font:12px sans-serif;fill:currentColor}.dna4webtrees-chromosome{fill:currentColor;fill-opacity:.12}</style>%s</svg>',
            self::WIDTH,
            $y,
            $rows
        );
    }

    /**
     * Regions that two segments of different matches have in common.
     *
     * @param list<array{chromosome:string,start:int,end:int,cm:float,match:int,label:string}> $segments
     *        "match" numbers the match a segment belongs to.
     *
     * @return list<array{chromosome:string,start:int,end:int,first:string,second:string,matches:array{int,int}}>
     */
    public static function overlaps(array $segments): array
    {
        $overlaps = [];

        foreach ($segments as $i => $first) {
            foreach (array_slice($segments, $i + 1) as $second) {
                if ($first['chromosome'] !== $second['chromosome'] || $first['match'] === $second['match']) {
                    continue;
                }

                $start = max($first['start'], $second['start']);
                $end   = min($first['end'], $second['end']);

                if ($end - $start >= self::MINIMUM_OVERLAP) {
                    $overlaps[] = ['chromosome' => $first['chromosome'], 'start' => $start, 'end' => $end, 'first' => $first['label'], 'second' => $second['label'], 'matches' => [$first['match'], $second['match']]];
                }
            }
        }

        $order = array_flip(array_map(strval(...), array_keys(self::LENGTHS)));

        usort($overlaps, static fn (array $a, array $b): int => [$order[$a['chromosome']], $a['start']] <=> [$order[$b['chromosome']], $b['start']]);

        return $overlaps;
    }

    /**
     * Put the segments of one chromosome into as few rows as possible, so that none overlap within a row.
     *
     * @param list<array{chromosome:string,start:int,end:int,cm:float,group:int|null,label:string}> $segments
     *
     * @return list<list<array{chromosome:string,start:int,end:int,cm:float,group:int|null,label:string}>>
     */
    private static function lanes(array $segments): array
    {
        usort($segments, static fn (array $a, array $b): int => $a['start'] <=> $b['start']);

        $lanes = [];
        $ends  = [];

        foreach ($segments as $segment) {
            $placed = false;

            foreach ($ends as $lane => $end) {
                if ($segment['start'] >= $end) {
                    $lanes[$lane][] = $segment;
                    $ends[$lane]    = $segment['end'];
                    $placed         = true;
                    break;
                }
            }

            if (!$placed) {
                $lanes[] = [$segment];
                $ends[]  = $segment['end'];
            }
        }

        return $lanes;
    }
}
