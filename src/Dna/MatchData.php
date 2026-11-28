<?php

declare(strict_types=1);

namespace Dna4Webtrees\Dna;

/**
 * The figures of one DNA match, read from the GEDCOM of the entry. No webtrees dependency.
 *
 * Form written by this module for a match with an individual in the tree and a table of segments: the form of
 * Gramps, so that Gramps and Gramps Web see the match after an import. The table comes first, since Gramps takes the
 * delimiter from the first line of the note; Gramps skips the lines after it, which have fewer than four fields.
 *
 *   1 ASSO @I12@
 *   2 RELA DNA
 *   2 NOTE Chromosome,Start,End,cM
 *   3 CONT 1,31096348,50093545,21.1
 *   3 CONT Provider: FamilyTreeDNA        AGNC and DATE have no place under ASSO
 *   3 CONT Date: MAR 2024
 *   3 CONT Segments: 25                   only if it differs from the table, also Longest segment
 *   3 CONT Shared matches: I88; M. K.
 *   2 RESN confidential                   outside the grammar of 5.5.1; webtrees honours it, Gramps drops it
 *
 * Form written by this module otherwise:
 *
 *   1 FACT 849.9                  shared cM
 *   2 TYPE DNA Match
 *   2 _ASSO @I12@                 the other individual, if they are in the tree
 *   3 RELA DNA
 *   2 NOTE Match: J. S.           name of the match, if they are not in the tree
 *   3 CONT Segments: 25
 *   3 CONT Longest segment: 46.9
 *   3 CONT Shared matches: I88; M. K.     other matches of this individual who also match this match
 *   3 CONT any other text, or the table of segments in the form of Gramps
 *
 * Form of the webtrees handbook in the GenWiki, read only: the note holds a Markdown table of the segments
 * (see SegmentTable) and a table of figures:
 *
 *   |Gemeinsame Segmente|3|
 *   |Gesamtgröße|0,6% (42.9 cM)|
 *   |Größtes Segment|27.5 cM|
 *
 * Form of Gramps:
 *
 *   1 ASSO @I12@
 *   2 RELA DNA
 *   2 NOTE Chromosome,Start,End,cM,SNPs
 *   3 CONT 1,31096348,50093545,21.1,4795
 */
final class MatchData
{
    public const KEY_NAME     = 'Match';
    public const KEY_SEGMENTS = 'Segments';
    public const KEY_LONGEST  = 'Longest segment';
    public const KEY_SHARED   = 'Shared matches';
    public const KEY_PROVIDER = 'Provider';
    public const KEY_DATE     = 'Date';

    private const KEYS = self::KEY_NAME . '|' . self::KEY_SEGMENTS . '|' . self::KEY_LONGEST . '|' . self::KEY_SHARED . '|'
        . self::KEY_PROVIDER . '|' . self::KEY_DATE;

    /**
     * @param string|null $xref     The other individual, null if they are not in the tree
     * @param string      $name     Name of a match who is not in the tree
     * @param float|null  $cm       Shared cM
     * @param int|null    $segments Number of shared segments
     * @param float|null  $longest  Longest segment in cM
     * @param int|null    $onX      Number of segments on the X chromosome, null if no segment table is recorded
     * @param string      $text     The rest of the note
     * @param list<array{chromosome:string,start:int,end:int,cm:float,side?:string}> $positions Segments with a position, if recorded
     * @param list<string> $shared Other matches of the same individual who also match this match: the XREF ("I88") for an
     *                             individual in the tree, otherwise the name as it is recorded at that other match
     * @param string      $provider Testing company from a note line, for the form of Gramps; empty if none
     * @param string      $date     Date from a note line as in GEDCOM, for the form of Gramps; empty if none
     */
    private function __construct(
        public readonly string|null $xref,
        public readonly string $name,
        public readonly float|null $cm,
        public readonly int|null $segments,
        public readonly float|null $longest,
        public readonly int|null $onX,
        public readonly string $text,
        public readonly array $positions = [],
        public readonly array $shared = [],
        public readonly string $provider = '',
        public readonly string $date = '',
    ) {
    }

    public static function fromGedcom(string $gedcom): self
    {
        $first = explode("\n", $gedcom, 2)[0];
        $xref  = null;

        if (preg_match('/^1 _?ASSO @([^@]+)@/', $first, $match) === 1 || preg_match('/\n2 _?ASSO @([^@]+)@/', $gedcom, $match) === 1) {
            $xref = $match[1];
        }

        $note = self::note($gedcom);
        $cm   = null;

        if (preg_match('/^1 (?:FACT|EVEN) (\d+(?:[.,]\d+)?)(?: ?cM)?$/i', trim($first), $match) === 1) {
            $cm = (float) str_replace(',', '.', $match[1]);
        }

        $name     = '';
        $segments = null;
        $longest  = null;
        $rest     = [];
        $shared   = [];
        $total    = null;
        $provider = '';
        $date     = '';

        foreach (preg_split('/\R/', $note) ?: [] as $line) {
            $figure = self::figure($line);

            if ($figure !== null) {
                [$key, $number] = $figure;

                if ($key === self::KEY_SEGMENTS) {
                    $segments ??= (int) $number;
                } elseif ($key === self::KEY_LONGEST) {
                    $longest ??= $number;
                } else {
                    $total ??= $number;
                }

                continue;
            }

            if (preg_match('/^(' . self::KEYS . '): *(.*)$/', $line, $match) === 1) {
                $value = trim($match[2]);

                if ($match[1] === self::KEY_NAME) {
                    $name = $value;
                } elseif ($match[1] === self::KEY_SHARED) {
                    array_push($shared, ...self::sharedList($value));
                } elseif ($match[1] === self::KEY_SEGMENTS && preg_match('/^\d+$/', $value) === 1) {
                    $segments = (int) $value;
                } elseif ($match[1] === self::KEY_LONGEST && preg_match('/^\d+(?:[.,]\d+)?/', $value, $number) === 1) {
                    $longest = (float) str_replace(',', '.', $number[0]);
                } elseif ($match[1] === self::KEY_PROVIDER) {
                    $provider = $value;
                } elseif ($match[1] === self::KEY_DATE) {
                    $date = GedcomWriter::date($value);
                }
            } else {
                $rest[] = $line;
            }
        }

        $on_x  = null;
        // The table follows the lines with a key, if there are any.
        $table = SegmentTable::parse(implode("\n", $rest));

        $cm ??= $total;

        if ($table !== null) {
            $cm       ??= $table->total;
            $segments ??= $table->segments;
            $longest  ??= $table->longest;
            $on_x     = $table->segments === null ? null : $table->onX;
            $rest     = [];
        }

        return new self($xref, $name, $cm, $segments, $longest, $on_x, trim(implode("\n", $rest)), $table?->rows ?? [], array_values(array_unique($shared)), $provider, $date);
    }

    /**
     * The GEDCOM for a new match.
     */
    public static function toGedcom(
        float $cm,
        string|null $xref,
        string $name,
        int|null $segments,
        float|null $longest,
        string $date,
        string $provider,
        string $note,
        string $restriction,
        SegmentTable|null $table = null,
        string $shared = ''
    ): string {
        $gramps = self::grampsForm($cm, $xref, $segments, $longest, GedcomWriter::date($date), GedcomWriter::line($provider), $restriction, $table, $shared);

        if ($gramps !== null) {
            return $gramps;
        }

        $gedcom = '1 FACT ' . self::format($cm) . "\n2 TYPE " . Classifier::TYPE_MATCH;

        $date = GedcomWriter::date($date);

        if ($date !== '') {
            $gedcom .= "\n2 DATE " . $date;
        }

        $provider = GedcomWriter::line($provider);

        if ($provider !== '') {
            $gedcom .= "\n2 AGNC " . $provider;
        }

        $lines = [];

        if ($xref !== null && preg_match('/^[A-Za-z0-9:_.-]{1,20}$/', $xref) === 1) {
            $gedcom .= "\n2 _ASSO @" . $xref . "@\n3 RELA DNA";
        } elseif (GedcomWriter::line($name) !== '') {
            $lines[] = self::KEY_NAME . ': ' . GedcomWriter::line($name);
        }

        if ($segments !== null) {
            $lines[] = self::KEY_SEGMENTS . ': ' . $segments;
        }

        if ($longest !== null) {
            $lines[] = self::KEY_LONGEST . ': ' . self::format($longest);
        }

        if (self::sharedList($shared) !== []) {
            $lines[] = self::KEY_SHARED . ': ' . implode('; ', self::sharedList($shared));
        }

        foreach (preg_split('/\R/', trim($note)) ?: [] as $line) {
            if (GedcomWriter::line($line) !== '') {
                $lines[] = GedcomWriter::line($line);
            }
        }

        // A table of segments replaces free text: both in one note could not be told apart when reading.
        if ($table !== null && $table->rows !== []) {
            $lines = array_values(array_filter($lines, static fn (string $line): bool => preg_match('/^(' . self::KEYS . '):/', $line) === 1));
            array_push($lines, ...explode("\n", $table->normalised()));
        }

        if ($lines !== []) {
            $gedcom .= "\n2 NOTE " . implode("\n3 CONT ", $lines);
        }

        return $gedcom . "\n2 RESN " . $restriction;
    }

    /**
     * A new match in the form of Gramps, or null if the match does not fit it without loss: the other individual must
     * be in the tree, the table must have segments, its total must be the shared cM (Gramps adds up the table and has
     * no other place for the total), and no line after the table may have three commas, since Gramps would read it as a
     * segment.
     */
    private static function grampsForm(
        float $cm,
        string|null $xref,
        int|null $segments,
        float|null $longest,
        string $date,
        string $provider,
        string $restriction,
        SegmentTable|null $table,
        string $shared
    ): string|null {
        if ($xref === null || preg_match('/^[A-Za-z0-9:_.-]{1,20}$/', $xref) !== 1 || $table === null || $table->rows === []) {
            return null;
        }

        if (abs(round($cm, 1) - round($table->total, 1)) >= 0.05) {
            return null;
        }

        $lines = [];

        if ($provider !== '') {
            $lines[] = self::KEY_PROVIDER . ': ' . $provider;
        }

        if ($date !== '') {
            $lines[] = self::KEY_DATE . ': ' . $date;
        }

        if ($segments !== null && $segments !== $table->segments) {
            $lines[] = self::KEY_SEGMENTS . ': ' . $segments;
        }

        if ($longest !== null && ($table->longest === null || abs(round($longest, 1) - round($table->longest, 1)) >= 0.05)) {
            $lines[] = self::KEY_LONGEST . ': ' . self::format($longest);
        }

        if (self::sharedList($shared) !== []) {
            $lines[] = self::KEY_SHARED . ': ' . implode('; ', self::sharedList($shared));
        }

        foreach ($lines as $line) {
            if (substr_count($line, ',') >= 3) {
                return null;
            }
        }

        return '1 ASSO @' . $xref . "@\n2 RELA DNA\n2 NOTE " . implode("\n3 CONT ", [...explode("\n", $table->normalised()), ...$lines])
            . "\n2 RESN " . $restriction;
    }

    /**
     * The text of the first note of an entry, with CONT and CONC resolved.
     */
    public static function note(string $gedcom): string
    {
        if (preg_match('/\n2 NOTE ?(.*(?:\n3 CON[CT] ?.*)*)/', $gedcom, $match) !== 1) {
            return '';
        }

        $note = preg_replace('/\n3 CONC ?/', '', $match[1]) ?? '';

        return preg_replace('/\n3 CONT ?/', "\n", $note) ?? '';
    }

    /**
     * A row of the table of figures in the form of the webtrees handbook: number of segments, total, longest segment.
     * The total counts only if it is given in cM; a share of the genome depends on the company.
     *
     * @return array{0:string,1:float}|null The key of this class and the number
     */
    private static function figure(string $line): array|null
    {
        if (preg_match('/^\s*\|\s*([^|]+?)\s*\|\s*([^|]*?)\s*\|?\s*$/u', $line, $match) !== 1) {
            return null;
        }

        $name  = mb_strtolower($match[1]);
        $value = str_replace(',', '.', $match[2]);

        if (in_array($name, ['gemeinsame segmente', 'anzahl segmente', 'segmente', 'shared segments', 'segments'], true) && preg_match('/^\d+$/', $value) === 1) {
            return [self::KEY_SEGMENTS, (float) $value];
        }

        if (in_array($name, ['größtes segment', 'längstes segment', 'longest segment', 'largest segment'], true) && preg_match('/(\d+(?:\.\d+)?)\s*cm/i', $value, $number) === 1) {
            return [self::KEY_LONGEST, (float) $number[1]];
        }

        if (in_array($name, ['gesamtgröße', 'gesamtgroesse', 'gesamt', 'gemeinsame dna', 'total', 'shared dna', 'total cm'], true) && preg_match('/(\d+(?:\.\d+)?)\s*cm/i', $value, $number) === 1) {
            return ['total', (float) $number[1]];
        }

        return null;
    }

    /**
     * The names in a list of shared matches, separated by semicolons or line breaks.
     *
     * @return list<string>
     */
    public static function sharedList(string $text): array
    {
        $names = [];

        foreach (preg_split('/[;\r\n]+/', $text) ?: [] as $name) {
            $name = GedcomWriter::line($name);

            if ($name !== '') {
                $names[$name] = true;
            }
        }

        return array_map(strval(...), array_keys($names));
    }

    private static function format(float $number): string
    {
        return rtrim(rtrim(number_format($number, 1, '.', ''), '0'), '.');
    }
}
