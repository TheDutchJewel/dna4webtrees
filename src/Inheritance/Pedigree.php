<?php

declare(strict_types=1);

namespace Dna4Webtrees\Inheritance;

/**
 * What the inheritance rules need to know about a family tree.
 * The rules work on identifiers only, so they can be tested without webtrees.
 */
interface Pedigree
{
    public const MALE    = 'M';
    public const FEMALE  = 'F';
    public const UNKNOWN = 'U';

    /**
     * @return string One of MALE, FEMALE, UNKNOWN
     */
    public function sex(string $id): string;

    /**
     * The biological parents, as far as the tree records them.
     */
    public function parents(string $id): Parents;

    /**
     * The biological children.
     *
     * @return list<string>
     */
    public function children(string $id): array;
}
