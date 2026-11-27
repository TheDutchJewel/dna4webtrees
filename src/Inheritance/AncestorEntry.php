<?php

declare(strict_types=1);

namespace Dna4Webtrees\Inheritance;

final class AncestorEntry
{
    /**
     * @param list<int>   $sosa    All Sosa-Stradonitz numbers under which this person appears in this generation
     * @param bool        $carrier False only for a start person who does not carry the line (Y line of a woman)
     * @param string|null $stop    Lines::STOP_* if the line cannot be followed beyond this person
     */
    public function __construct(
        public readonly string $id,
        public readonly array $sosa,
        public readonly bool $carrier,
        public readonly string|null $stop,
    ) {
    }
}
