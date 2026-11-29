<?php

declare(strict_types=1);

namespace Dna4Webtrees\Dna;

/**
 * Builds the GEDCOM that this module writes. No webtrees dependency.
 */
final class GedcomWriter
{
    public const TEST_Y         = 'Y-DNA';
    public const TEST_MT        = 'mtDNA';
    public const TEST_AUTOSOMAL = 'Autosomal';

    public const TEST_TYPES = [self::TEST_AUTOSOMAL, self::TEST_Y, self::TEST_MT];

    // GEDCOM 5.5.1 restriction notices. "none" records the decision to show the entry to everybody.
    public const RESN_CONFIDENTIAL = 'confidential';
    public const RESN_PRIVACY      = 'privacy';
    public const RESN_NONE         = 'none';

    public const RESTRICTIONS = [self::RESN_CONFIDENTIAL, self::RESN_PRIVACY, self::RESN_NONE];

    /**
     * The restriction for a new entry: the DNA of a living person is shown to managers only,
     * that of a dead person to members.
     */
    public static function defaultRestriction(bool $is_dead): string
    {
        return $is_dead ? self::RESN_PRIVACY : self::RESN_CONFIDENTIAL;
    }

    /**
     * 1 EVEN <test type> / 2 TYPE DNA Test
     */
    public static function test(string $test_type, string $date, string $provider, string $note, string $restriction): string
    {
        $gedcom = '1 EVEN ' . self::line($test_type) . "\n2 TYPE " . Classifier::TYPE_TEST;
        $gedcom .= self::subLine('DATE', self::date($date));
        $gedcom .= self::subLine('AGNC', self::line($provider));
        $gedcom .= self::note($note);

        return $gedcom . "\n2 RESN " . $restriction;
    }

    /**
     * 1 FACT <haplogroup> / 2 TYPE Y-DNA Haplogroup (or mtDNA Haplogroup)
     * Returns an empty string if the test type has no haplogroup or none is given.
     */
    public static function haplogroup(string $test_type, string $haplogroup, string $date, string $provider, string $restriction): string
    {
        $haplogroup = self::line($haplogroup);

        $type = match ($test_type) {
            self::TEST_Y  => Classifier::TYPE_Y_HAPLOGROUP,
            self::TEST_MT => Classifier::TYPE_MT_HAPLOGROUP,
            default       => null,
        };

        if ($type === null || $haplogroup === '') {
            return '';
        }

        $gedcom = '1 FACT ' . $haplogroup . "\n2 TYPE " . $type;
        $gedcom .= self::subLine('DATE', self::date($date));
        $gedcom .= self::subLine('AGNC', self::line($provider));

        return $gedcom . "\n2 RESN " . $restriction;
    }

    /**
     * A list of mtDNA mutations, as differences from the rCRS. It can show traits of health, so it is always for
     * managers only, whatever is chosen for the other entries.
     */
    public static function mtMutations(string $list, string $date, string $provider): string
    {
        $gedcom = '1 FACT ' . trim(preg_replace('/[\x00-\x1F\x7F@]+/', ' ', $list) ?? '') . "\n2 TYPE " . self::TEST_MT;
        $gedcom .= self::subLine('DATE', self::date($date));
        $gedcom .= self::subLine('AGNC', self::line($provider));

        return $gedcom . "\n2 RESN " . self::RESN_CONFIDENTIAL;
    }

    /**
     * Y-STR results in the normalised form of YStr. They get the restriction chosen for the test.
     */
    public static function yStr(string $list, string $date, string $provider, string $restriction): string
    {
        $gedcom = '1 FACT ' . trim(preg_replace('/[\x00-\x1F\x7F@]+/', ' ', $list) ?? '') . "\n2 TYPE " . Classifier::TYPE_Y_STR;
        $gedcom .= self::subLine('DATE', self::date($date));
        $gedcom .= self::subLine('AGNC', self::line($provider));

        return $gedcom . "\n2 RESN " . $restriction;
    }

    /**
     * Add a restriction to an entry that has none.
     */
    public static function addRestriction(string $gedcom, string $restriction): string
    {
        if (preg_match('/\n2 RESN\b/', $gedcom) === 1) {
            return $gedcom;
        }

        return rtrim($gedcom, "\r\n") . "\n2 RESN " . $restriction;
    }

    public static function hasRestriction(string $gedcom): bool
    {
        return preg_match('/\n2 RESN +\S/', $gedcom) === 1;
    }

    /**
     * A simple GEDCOM date in upper case. Anything else is dropped rather than written;
     * the date can be completed later with the normal editing of webtrees.
     */
    public static function date(string $date): string
    {
        $date = strtoupper(self::line($date));

        // A year, optionally with month and day and one of the usual qualifiers: 2022, MAR 2022, ABT 2020.
        $pattern = '/^(?:(?:ABT|CAL|EST|BEF|AFT) )?(?:(?:\d{1,2} )?[A-Z]{3} )?\d{4}$/';

        return preg_match($pattern, $date) === 1 ? $date : '';
    }

    /**
     * A value that fits on one GEDCOM line.
     */
    public static function line(string $text): string
    {
        $text = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text) ?? '';
        // An @ could be read as a pointer to another record.
        $text = str_replace('@', '', $text);

        return trim(mb_substr(trim($text), 0, 120));
    }

    private static function subLine(string $tag, string $value): string
    {
        return $value === '' ? '' : "\n2 " . $tag . ' ' . $value;
    }

    private static function note(string $note): string
    {
        $lines = preg_split('/\R/', trim($note)) ?: [];
        $lines = array_values(array_filter(array_map(self::line(...), $lines), static fn (string $line): bool => $line !== ''));

        if ($lines === []) {
            return '';
        }

        return "\n2 NOTE " . implode("\n3 CONT ", $lines);
    }
}
