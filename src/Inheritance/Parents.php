<?php

declare(strict_types=1);

namespace Dna4Webtrees\Inheritance;

final class Parents
{
    /**
     * @param bool $nonBiological The tree records parents for this person, but none of them as biological
     *                            (adopted, foster, sealing, rada). Father and mother are null in that case.
     */
    public function __construct(
        public readonly string|null $father = null,
        public readonly string|null $mother = null,
        public readonly bool $nonBiological = false,
    ) {
    }
}
