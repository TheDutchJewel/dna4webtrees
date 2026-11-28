<?php

declare(strict_types=1);

namespace Dna4Webtrees\Dna;

/**
 * Finds the regions that three people all share with each other. No webtrees dependency.
 *
 * Two matches who share the same region with a third person need not share it with each other: everybody has
 * two copies of each chromosome, and the two matches can be on different copies. Only if all three pairs share
 * the region is it one segment, handed down from one ancestor. Blaine Bettinger ("A Triangulation Intervention",
 * 2016): "Triangulation requires that ALL of those test-takers share an overlapping segment of DNA in common
 * with each other." That two people have a match in common is not enough for this.
 *
 * The size that counts is that of the region common to all three, not of each segment. It is read from a
 * genetic map. The lower limits are those the MyHeritage wiki recommends ("Genetic triangulation"): 7 cM on
 * the chromosomes 1 to 22 and 15 cM on the X chromosome.
 */
final class Triangulation
{
    public const MINIMUM   = 7.0;
    public const MINIMUM_X = 15.0;

    /**
     * @param list<array{chromosome:string,start:int,end:int}> $first  Segments that A shares with B
     * @param list<array{chromosome:string,start:int,end:int}> $second Segments that A shares with C
     * @param list<array{chromosome:string,start:int,end:int}> $third  Segments that B shares with C
     *
     * @return list<array{chromosome:string,start:int,end:int,cm:float}> The regions common to all three
     */
    public static function regions(array $first, array $second, array $third, GeneticMap $map): array
    {
        $regions = [];

        foreach ($first as $a) {
            foreach ($second as $b) {
                if ($a['chromosome'] !== $b['chromosome'] || min($a['end'], $b['end']) <= max($a['start'], $b['start'])) {
                    continue;
                }

                foreach ($third as $c) {
                    if ($c['chromosome'] !== $a['chromosome']) {
                        continue;
                    }

                    $start = max($a['start'], $b['start'], $c['start']);
                    $end   = min($a['end'], $b['end'], $c['end']);

                    if ($end <= $start) {
                        continue;
                    }

                    $cm = $map->length($a['chromosome'], $start, $end);

                    if ($cm !== null && $cm >= ($a['chromosome'] === 'X' ? self::MINIMUM_X : self::MINIMUM)) {
                        $regions[$a['chromosome'] . ':' . $start . ':' . $end] = ['chromosome' => $a['chromosome'], 'start' => $start, 'end' => $end, 'cm' => round($cm, 1)];
                    }
                }
            }
        }

        $order = array_flip(array_map(strval(...), array_keys(ChromosomeMap::LENGTHS)));

        usort($regions, static fn (array $x, array $y): int => [$order[$x['chromosome']] ?? 99, $x['start']] <=> [$order[$y['chromosome']] ?? 99, $y['start']]);

        return $regions;
    }
}
