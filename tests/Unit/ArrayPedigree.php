<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Inheritance\Parents;
use Dna4Webtrees\Inheritance\Pedigree;

/**
 * A pedigree in memory, for the tests.
 */
final class ArrayPedigree implements Pedigree
{
    /** @var array<string,string> */
    private array $sex = [];

    /** @var array<string,array{string|null,string|null}> */
    private array $parents = [];

    /** @var array<string,list<string>> */
    private array $children = [];

    /** @var array<string,true> */
    private array $non_biological = [];

    public function add(string $id, string $sex): void
    {
        $this->sex[$id] = $sex;
    }

    public function link(string $child, string|null $father, string|null $mother): void
    {
        $this->parents[$child] = [$father, $mother];

        foreach ([$father, $mother] as $parent) {
            if ($parent !== null) {
                $this->children[$parent][] = $child;
            }
        }
    }

    public function nonBiological(string $child): void
    {
        $this->non_biological[$child] = true;
    }

    public function sex(string $id): string
    {
        return $this->sex[$id] ?? Pedigree::UNKNOWN;
    }

    public function parents(string $id): Parents
    {
        if (isset($this->non_biological[$id])) {
            return new Parents(null, null, true);
        }

        return new Parents(...($this->parents[$id] ?? [null, null]));
    }

    public function children(string $id): array
    {
        return $this->children[$id] ?? [];
    }
}
