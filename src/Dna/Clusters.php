<?php

declare(strict_types=1);

namespace Dna4Webtrees\Dna;

/**
 * Sorts the matches of one person into groups of people who also match each other. No webtrees dependency.
 *
 * This is the Leeds method of Dana Leeds (danaleeds.com, "DNA Color Clustering", 2018), which genealogists
 * do by hand with colours in a spreadsheet:
 *
 * - Take the matches who share between 90 and 400 cM: second and third cousins. Closer relatives are left out
 *   at first, because they descend from two of the grandparents and would tie two groups together.
 * - The highest match gets the first colour, and so does everybody who is a shared match of that match.
 * - The highest match without a colour gets the next colour, and so do the shared matches of that match, even
 *   if they have a colour already. This goes on until everybody has a colour.
 * - Then the closer matches are added: they get every colour of the people they match.
 *
 * With enough second cousins the result is four groups, one for each pair of great-grandparents. Leeds adds the
 * matches below 90 cM in the same way "until things get too messy"; that is done here as well.
 *
 * Leeds merges two colours by eye when "most of the people in one color cluster are also in another".
 * Nothing is merged here; such pairs of groups are reported.
 */
final class Clusters
{
    public const MINIMUM = 90.0;
    public const MAXIMUM = 400.0;

    /**
     * @param array<string,float>            $matches Shared cM of each match, by any key that names the match
     * @param list<array{0:string,1:string}> $shared  Pairs of matches who match each other
     *
     * @return array{
     *     groups:list<array{starter:string,members:list<string>,added:list<string>}>,
     *     of:array<string,list<int>>,
     *     overlaps:list<array{0:int,1:int}>,
     *     pairs:int
     * } "members" are the matches from 90 to 400 cM, "added" those outside who match a member.
     *   "of" gives the groups of every match. "overlaps": most members of the first group are in the second.
     *   "pairs" counts the pairs that were used.
     */
    public static function leeds(array $matches, array $shared): array
    {
        $neighbours = [];
        $pairs      = 0;

        foreach ($shared as [$first, $second]) {
            $first  = (string) $first;
            $second = (string) $second;

            if ($first !== $second && isset($matches[$first], $matches[$second]) && !isset($neighbours[$first][$second])) {
                $neighbours[$first][$second] = true;
                $neighbours[$second][$first] = true;
                $pairs++;
            }
        }

        $core = array_filter($matches, static fn (float $cm): bool => $cm >= self::MINIMUM && $cm <= self::MAXIMUM);

        // The highest first; the key decides between equal amounts so that the result does not depend on the input order.
        uksort($core, static fn (int|string $a, int|string $b): int => [$core[$b], (string) $a] <=> [$core[$a], (string) $b]);

        $groups = [];
        $of     = array_fill_keys(array_map(strval(...), array_keys($matches)), []);

        foreach (array_keys($core) as $starter) {
            $starter = (string) $starter;

            if ($of[$starter] !== []) {
                continue;
            }

            $number  = count($groups);
            $members = [$starter];

            foreach (array_keys($core) as $other) {
                if (isset($neighbours[$starter][(string) $other])) {
                    $members[] = (string) $other;
                }
            }

            foreach ($members as $member) {
                $of[$member][] = $number;
            }

            $groups[] = ['starter' => $starter, 'members' => $members, 'added' => []];
        }

        foreach (array_keys($matches) as $match) {
            $match = (string) $match;

            if (isset($core[$match])) {
                continue;
            }

            $numbers = [];

            foreach (array_keys($neighbours[$match] ?? []) as $other) {
                if (isset($core[$other])) {
                    foreach ($of[(string) $other] as $number) {
                        $numbers[$number] = true;
                    }
                }
            }

            ksort($numbers);

            foreach (array_keys($numbers) as $number) {
                $of[$match][]               = $number;
                $groups[$number]['added'][] = $match;
            }
        }

        $overlaps = [];

        foreach ($groups as $i => $one) {
            foreach ($groups as $j => $other) {
                if ($i !== $j && 2 * count(array_intersect($one['members'], $other['members'])) > count($one['members'])) {
                    $overlaps[] = [$i, $j];
                }
            }
        }

        return ['groups' => $groups, 'of' => $of, 'overlaps' => $overlaps, 'pairs' => $pairs];
    }
}
