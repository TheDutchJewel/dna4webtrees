<?php

declare(strict_types=1);

namespace Dna4Webtrees\Inheritance;

/**
 * The inheritance rules for Y-DNA, mitochondrial DNA and the X chromosome.
 *
 * Y:  father to son.
 * mt: mother to every child; only daughters pass it on.
 * X:  a man has his X from his mother and passes it to his daughters;
 *     a woman has one X from each parent and passes X to every child.
 *
 * Sources are listed in the README.
 */
final class Lines
{
    public const Y  = 'y';
    public const MT = 'mt';
    public const X  = 'x';

    public const STOP_NON_BIOLOGICAL = 'non-biological';
    public const STOP_UNKNOWN_SEX    = 'unknown-sex';

    public function __construct(private readonly Pedigree $pedigree)
    {
    }

    /**
     * The ancestors from whom the start person can have the line, by generation.
     * Generation 0 is the start person.
     *
     * For the Y line of a woman, the line of her father is shown; she is marked as not carrying it.
     *
     * @return array<int,list<AncestorEntry>>
     */
    public function ancestors(string $start, string $line, int $generations): array
    {
        $result  = [];
        $current = [$start => [1]];

        for ($generation = 0; $generation <= $generations && $current !== []; $generation++) {
            $entries = [];
            $next    = [];

            foreach ($current as $id => $sosa) {
                $id       = (string) $id;
                $is_start = $generation === 0;
                $sex      = $this->pedigree->sex($id);
                $stop     = null;

                [$want_father, $want_mother] = match ($line) {
                    self::Y  => [$sex === Pedigree::MALE || ($is_start && $sex === Pedigree::FEMALE), false],
                    self::MT => [false, true],
                    default  => [$sex === Pedigree::FEMALE, $sex !== Pedigree::UNKNOWN],
                };

                if ($line !== self::MT && $sex === Pedigree::UNKNOWN) {
                    $stop = self::STOP_UNKNOWN_SEX;
                } else {
                    $parents = $this->pedigree->parents($id);

                    if ($parents->nonBiological) {
                        $stop = self::STOP_NON_BIOLOGICAL;
                    } elseif ($generation < $generations) {
                        foreach ($sosa as $number) {
                            if ($want_father && $parents->father !== null) {
                                $next[$parents->father][] = 2 * $number;
                            }
                            if ($want_mother && $parents->mother !== null) {
                                $next[$parents->mother][] = 2 * $number + 1;
                            }
                        }
                    }
                }

                $carrier   = !($is_start && $line === self::Y && $sex !== Pedigree::MALE);
                $entries[] = new AncestorEntry($id, $sosa, $carrier, $stop);
            }

            usort($entries, static fn (AncestorEntry $a, AncestorEntry $b): int => $a->sosa[0] <=> $b->sosa[0]);

            $result[$generation] = $entries;
            $current             = $next;
        }

        return $result;
    }

    /**
     * The descendants who can have the line from the start person.
     */
    public function descendants(string $start, string $line, int $generations): DescendantNode
    {
        $sex = $this->pedigree->sex($start);

        // Everybody has mitochondrial DNA and an X chromosome. Only men have a Y chromosome.
        $carrier = $line !== self::Y || $sex === Pedigree::MALE;

        return $this->descendantNode($start, $line, $generations, $carrier);
    }

    private function descendantNode(string $id, string $line, int $remaining, bool $carrier): DescendantNode
    {
        $sex = $this->pedigree->sex($id);

        $passes_on = $carrier && match ($line) {
            self::Y  => $sex === Pedigree::MALE,
            self::MT => $sex === Pedigree::FEMALE,
            default  => $sex !== Pedigree::UNKNOWN,
        };

        $stop     = $carrier && $sex === Pedigree::UNKNOWN ? self::STOP_UNKNOWN_SEX : null;
        $children = [];

        if ($passes_on && $remaining > 0) {
            foreach ($this->pedigree->children($id) as $child) {
                $child_sex = $this->pedigree->sex($child);

                $receives = match ($line) {
                    self::Y  => $child_sex === Pedigree::MALE,
                    self::MT => true,
                    // A mother passes X to every child, a father only to his daughters.
                    default  => $sex === Pedigree::FEMALE || $child_sex === Pedigree::FEMALE,
                };

                if ($receives) {
                    $children[] = $this->descendantNode($child, $line, $remaining - 1, true);
                }
            }
        }

        return new DescendantNode($id, $carrier, $passes_on, $stop, $children);
    }

    /**
     * The earliest known ancestor on the Y line or the mt line.
     * Two individuals have the same Y-DNA or mtDNA line exactly when this is the same person for both.
     *
     * For the Y line the individual must be a man; a woman is not on a Y line and the result is null.
     * An individual without recorded parents on the line is their own earliest ancestor.
     */
    public function earliestAncestor(string $id, string $line): string|null
    {
        if ($line === self::X || ($line === self::Y && $this->pedigree->sex($id) !== Pedigree::MALE)) {
            return null;
        }

        $seen = [];

        while (!isset($seen[$id])) {
            $seen[$id] = true;
            $parents   = $this->pedigree->parents($id);
            $parent    = $line === self::Y ? $parents->father : $parents->mother;

            if ($parents->nonBiological || $parent === null) {
                break;
            }

            $id = $parent;
        }

        return $id;
    }

    /**
     * How many ancestors a complete tree has on this line in a given generation.
     * For X this is a Fibonacci series: 1, 2, 3, 5 … for a man and 2, 3, 5, 8 … for a woman,
     * counted from the parents.
     */
    public static function possibleAncestors(string $line, string $sex, int $generation): int
    {
        if ($line !== self::X || $generation === 0) {
            return 1;
        }

        [$previous, $count] = $sex === Pedigree::FEMALE ? [1, 2] : [1, 1];

        for ($i = 1; $i < $generation; $i++) {
            [$previous, $count] = [$count, $previous + $count];
        }

        return $count;
    }
}
