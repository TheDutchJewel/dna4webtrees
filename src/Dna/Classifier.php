<?php

declare(strict_types=1);

namespace Dna4Webtrees\Dna;

use Dna4Webtrees\Haplo\YStr;

/**
 * Recognises the ways in which DNA information is written in GEDCOM 5.5.1 files today.
 * GEDCOM has no structure for DNA, so all of these are conventions:
 *
 *   1 EVEN Y-DNA               the form this module writes; also used by hh_privacy_assistant
 *   2 TYPE DNA Test
 *
 *   1 FACT R-U106              the form this module writes; also used by hh_privacy_assistant
 *   2 TYPE Y-DNA Haplogroup    (or: mtDNA Haplogroup)
 *
 *   1 FACT DYS393=13, DYS390=24, …   Y-STR results, the form this module writes
 *   2 TYPE Y-DNA STR           (a list of STR markers under TYPE Y-DNA counts as well)
 *
 *   1 FACT M269+, U106+        test type as TYPE, result as value (webtrees forum, Gramps Web)
 *   2 TYPE Y-DNA               (or: mtDNA, Mitochondrial, Autosomal)
 *
 *   1 FACT DNA Connection …    free text that names DNA (webtrees forum)
 *   1 _DNA …                   custom tag of RootsMagic and Family Tree Maker
 *
 *   1 FACT 849.9               a match, the form this module writes
 *   2 TYPE DNA Match
 *   2 _ASSO @I2@               the other individual, if they are in the tree
 *   3 RELA DNA
 *
 *   1 ASSO @I2@                a match with another individual (Gramps)
 *   2 RELA DNA
 */
final class Classifier
{
    public const TEST          = 'test';
    public const Y_HAPLOGROUP  = 'y-haplogroup';
    public const MT_HAPLOGROUP = 'mt-haplogroup';
    public const Y_OTHER       = 'y-other';
    public const Y_STR         = 'y-str';
    public const MT_OTHER      = 'mt-other';
    public const AUTOSOMAL     = 'autosomal';
    public const OTHER         = 'other';
    public const MATCH         = 'match';

    // The TYPE values that this module writes.
    public const TYPE_TEST          = 'DNA Test';
    public const TYPE_Y_HAPLOGROUP  = 'Y-DNA Haplogroup';
    public const TYPE_MT_HAPLOGROUP = 'mtDNA Haplogroup';
    public const TYPE_Y_STR         = 'Y-DNA STR';
    public const TYPE_MATCH         = 'DNA Match';

    // The level 1 tags in which DNA information can be found.
    public const TAGS = ['EVEN', 'FACT', '_DNA', 'ASSO', '_ASSO'];

    private const TYPES = [
        'dna test'         => self::TEST,
        'dna match'        => self::MATCH,
        'y-dna haplogroup' => self::Y_HAPLOGROUP,
        'ydna haplogroup'  => self::Y_HAPLOGROUP,
        'mtdna haplogroup' => self::MT_HAPLOGROUP,
        'y-dna str'        => self::Y_STR,
        'ydna str'         => self::Y_STR,
        'y-str'            => self::Y_STR,
        'ystr'             => self::Y_STR,
        'y-dna'            => self::Y_OTHER,
        'ydna'             => self::Y_OTHER,
        'y dna'            => self::Y_OTHER,
        'mtdna'            => self::MT_OTHER,
        'mt-dna'           => self::MT_OTHER,
        'mitochondrial'    => self::MT_OTHER,
        'autosomal'        => self::AUTOSOMAL,
        'autosomal dna'    => self::AUTOSOMAL,
        'atdna'            => self::AUTOSOMAL,
        'at-dna'           => self::AUTOSOMAL,
    ];

    private const NAMES_DNA = '/(?<![A-Za-z])(?:mt|y-?|at)?dna(?![A-Za-z])/i';

    /**
     * @param string $tag   Level 1 tag without the record type, e.g. FACT
     * @param string $value Value of the level 1 line
     * @param string $type  Value of 2 TYPE
     * @param string $rela  Value of 2 RELA
     *
     * @return string|null One of the constants above, or null if this is not DNA information
     */
    public static function classify(string $tag, string $value, string $type, string $rela = ''): string|null
    {
        if ($tag === '_DNA') {
            return self::OTHER;
        }

        if ($tag === 'ASSO' || $tag === '_ASSO') {
            return preg_match(self::NAMES_DNA, $rela) === 1 ? self::MATCH : null;
        }

        if ($tag !== 'EVEN' && $tag !== 'FACT') {
            return null;
        }

        $known = self::TYPES[strtolower(trim($type))] ?? null;

        // Y-STR results recorded as "Y-DNA" are told apart from a haplogroup or a list of SNPs by their markers.
        if ($known === self::Y_OTHER && YStr::isList($value)) {
            return self::Y_STR;
        }

        if ($known !== null) {
            return $known;
        }

        if (preg_match(self::NAMES_DNA, $type) === 1 || preg_match(self::NAMES_DNA, $value) === 1) {
            return self::OTHER;
        }

        return null;
    }

    /**
     * The first letter of a haplogroup such as R-U106, R1b-L21 or H1a1.
     * Returns null for anything that is not a single haplogroup name, for example a list of SNPs.
     */
    public static function haplogroupLetter(string $value): string|null
    {
        if (preg_match('/^([A-Z])[A-Za-z0-9]*(?:-[A-Za-z0-9]+)?$/', trim($value), $match) === 1) {
            return $match[1];
        }

        return null;
    }
}
