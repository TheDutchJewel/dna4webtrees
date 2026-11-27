<?php

declare(strict_types=1);

namespace Dna4Webtrees\Inheritance;

final class DescendantNode
{
    /**
     * @param bool                 $carrier  False only for a start person who does not carry the line
     * @param bool                 $passesOn Whether this person can pass the line on to any child
     * @param string|null          $stop     Lines::STOP_* if the line cannot be followed beyond this person
     * @param list<DescendantNode> $children Children who can carry the line
     */
    public function __construct(
        public readonly string $id,
        public readonly bool $carrier,
        public readonly bool $passesOn,
        public readonly string|null $stop,
        public readonly array $children,
    ) {
    }

    /**
     * Number of descendants below this person.
     */
    public function count(): int
    {
        $count = 0;

        foreach ($this->children as $child) {
            $count += 1 + $child->count();
        }

        return $count;
    }
}
