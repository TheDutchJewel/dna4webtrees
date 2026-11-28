<?php

declare(strict_types=1);

namespace Dna4Webtrees\Inheritance;

/**
 * Which links between a child and a parent a DNA match between two relatives supports.
 *
 * The rules are those of WikiTree for a single autosomal match (Help:DNA Confirmation): the two are third
 * cousins or closer according to the tree, the shared DNA fits that relationship, and then every link from
 * each of the two up to and including their most recent common ancestors is supported. Third cousins, second
 * cousins twice removed and first cousins four times removed count alike, as they share the same amount on
 * average: eight generations lie between the two. A half relationship shares half as much, so it counts up to
 * seven generations; WikiTree itself names only half siblings for a single match.
 *
 * More distant cousins need three people who share the same segment. That is not looked at here.
 *
 * A link that is supported is not proven: the DNA fits the tree, and it could fit another tree as well.
 */
final class Evidence
{
    public const GENERATIONS_BETWEEN      = 8;
    public const GENERATIONS_BETWEEN_HALF = 7;

    /**
     * Is the relationship close enough for a single match to count?
     */
    public static function closeEnough(Kinship $kinship): bool
    {
        if ($kinship->multiple) {
            return false;
        }

        return $kinship->up1 + $kinship->up2 <= ($kinship->half ? self::GENERATIONS_BETWEEN_HALF : self::GENERATIONS_BETWEEN);
    }

    /**
     * The links that a match between the two supports, if the amount of shared DNA fits their relationship.
     *
     * @return list<array{0:string,1:string}> Child and parent
     */
    public static function links(Pedigree $pedigree, string $first, string $second, Kinship $kinship): array
    {
        if (!self::closeEnough($kinship)) {
            return [];
        }

        $links = [];

        foreach ($kinship->ancestors as $ancestor) {
            foreach ([[$first, $kinship->up1], [$second, $kinship->up2]] as [$from, $up]) {
                $path = self::path($pedigree, $from, $ancestor, $up);

                for ($index = 0; $index + 1 < count($path); $index++) {
                    $links[$path[$index] . '>' . $path[$index + 1]] = [$path[$index], $path[$index + 1]];
                }
            }
        }

        return array_values($links);
    }

    /**
     * The individuals from one individual up to an ancestor who is this many generations above.
     *
     * @return list<string> Empty if there is no such path
     */
    private static function path(Pedigree $pedigree, string $from, string $to, int $generations): array
    {
        if ($generations === 0) {
            return $from === $to ? [$from] : [];
        }

        $parents = $pedigree->parents($from);

        foreach ([$parents->father, $parents->mother] as $parent) {
            if ($parent !== null) {
                $path = self::path($pedigree, $parent, $to, $generations - 1);

                if ($path !== []) {
                    return [$from, ...$path];
                }
            }
        }

        return [];
    }
}
