<?php

declare(strict_types=1);

namespace Dna4Webtrees\Dna;

/**
 * Reads the totals from a table of shared segments as Gramps and Gramps Web store it in a note:
 *
 *   Chromosome,Start,End,cM,SNPs
 *   1,31096348,50093545,21.1,4795
 *
 * Columns are separated by comma, semicolon or tab; decimals may use a comma or a point; the header is optional.
 *
 * A Markdown table is read as well, as the webtrees handbook in the GenWiki proposes it
 * (Webtrees Handbuch/Genealogischer Prozess, "Klärung von verwandtschaftlichen Beziehungen durch DNA-Tests"):
 *
 *   |Chromosom |Anfangsposition |Endposition|Größe |SNPs |
 *   |:--------:|---------------:|----------:|-----:|----:|
 *   |3 |26999999 |58599999 |27.5 cM|15488|
 *
 * Only the first table with a column for the chromosome counts; other text and tables in the note are left out.
 * A single line with three numbers is the summary form for AncestryDNA: shared cM, unweighted shared cM,
 * longest segment.
 *
 * A column "Side" with P (from the father) or M (from the mother), as Gramps Web allows it, is kept with the segment.
 */
final class SegmentTable
{
    /**
     * @param float      $total    Sum of all segments in cM, including segments on the X chromosome
     * @param int|null   $segments Number of segments, null if only a summary is given
     * @param float|null $longest  Longest segment in cM
     * @param int        $onX      Number of segments on the X chromosome
     * @param list<array{chromosome:string,start:int,end:int,cm:float,side?:string}> $rows The segments with a usable position;
     *        "side" is ChromosomeMap::PATERNAL or ChromosomeMap::MATERNAL if the table says so
     * @param int        $matches  Number of different matches in the table, if it has a column with their names
     */
    private function __construct(
        public readonly float $total,
        public readonly int|null $segments,
        public readonly float|null $longest,
        public readonly int $onX,
        public readonly array $rows = [],
        public readonly int $matches = 1,
    ) {
    }

    public static function parse(string $note): self|null
    {
        $lines = array_values(array_filter(array_map(trim(...), preg_split('/\R/', $note) ?: []), static fn (string $line): bool => $line !== ''));

        if (preg_match('/^\s*\|/m', $note) === 1) {
            $lines = self::markdownTable($lines);
        }

        if ($lines === []) {
            return null;
        }

        $delimiter = self::delimiter($lines[0]);

        if ($delimiter === null) {
            return null;
        }

        // AncestryDNA summary: shared, unweighted, longest
        if (count($lines) === 1) {
            $cells = self::cells($lines[0], $delimiter);

            if (count($cells) === 3 && self::number($cells[0]) !== null && self::number($cells[2]) !== null) {
                return new self((float) self::number($cells[0]), null, self::number($cells[2]), 0);
            }
        }

        // Without a header the order of Gramps applies: chromosome, start, end, cM.
        $chromosome = 0;
        $start      = 1;
        $end        = 2;
        $length     = 3;
        $match      = null;
        $side       = null;
        $header     = self::cells($lines[0], $delimiter);

        if (!self::hasNumber($header)) {
            array_shift($lines);

            foreach ($header as $index => $name) {
                $name = mb_strtolower($name);

                if ($name === 'side' || $name === 'seite') {
                    $side = $index;
                } elseif (str_contains($name, 'größe') || str_contains($name, 'groesse') || str_contains($name, 'länge') || str_contains($name, 'laenge') || str_contains($name, 'length')) {
                    // The size of a segment in cM, in the German form of the handbook.
                    $length = $index;
                } elseif (str_contains($name, 'match') && !str_contains($name, 'snp')) {
                    // "Match Name" in the files of FamilyTreeDNA and MyHeritage; not "Matching SNPs".
                    $match = $index;
                } elseif (str_starts_with($name, 'chr')) {
                    $chromosome = $index;
                } elseif (str_starts_with($name, 'cm') || str_contains($name, 'centimorgan')) {
                    $length = $index;
                } elseif (str_contains($name, 'rsid')) {
                    // "Start RSID" and "End RSID" in the files of MyHeritage are names of SNPs, not positions.
                    continue;
                } elseif (str_contains($name, 'start') || str_contains($name, 'anfang') || str_contains($name, 'beginn')) {
                    $start = $index;
                } elseif (str_contains($name, 'end') || str_contains($name, 'stop')) {
                    $end = $index;
                }
            }
        }

        $total   = 0.0;
        $count   = 0;
        $longest = 0.0;
        $on_x    = 0;
        $rows    = [];
        $names   = [];

        foreach ($lines as $line) {
            $cells = self::cells($line, $delimiter);
            $cm    = self::number($cells[$length] ?? '');

            if (count($cells) < 4 || $cm === null) {
                continue;
            }

            $total   += $cm;
            $longest = max($longest, $cm);
            $count++;

            if ($match !== null && ($cells[$match] ?? '') !== '') {
                $names[trim($cells[$match], '"')] = true;
            }

            $name = strtoupper(preg_replace('/^chr/i', '', $cells[$chromosome] ?? '') ?? '');
            $name = $name === '23' ? 'X' : $name;

            if ($name === 'X') {
                $on_x++;
            }

            // Positions may be written with separators: 180,806,772 or 180.806.772
            $from = (int) preg_replace('/\D/', '', $cells[$start] ?? '');
            $to   = (int) preg_replace('/\D/', '', $cells[$end] ?? '');

            if ($to > $from && (preg_match('/^(?:[1-9]|1\d|2[0-2]|X)$/', $name) === 1)) {
                $row = ['chromosome' => $name, 'start' => $from, 'end' => $to, 'cm' => $cm];

                if ($side !== null && self::side($cells[$side] ?? '') !== null) {
                    $row['side'] = self::side($cells[$side] ?? '');
                }

                $rows[] = $row;
            }
        }

        if ($count === 0) {
            return null;
        }

        return new self(round($total, 1), $count, $longest, $on_x, $rows, max(1, count($names)));
    }

    /**
     * The table in the form of Gramps: one line per segment with chromosome, start, end and cM, after a header.
     * Only segments with a usable position are kept.
     */
    public function normalised(): string
    {
        $with_side = array_filter($this->rows, static fn (array $row): bool => isset($row['side'])) !== [];
        $lines     = [$with_side ? 'Chromosome,Start,End,cM,Side' : 'Chromosome,Start,End,cM'];

        foreach ($this->rows as $row) {
            $line = $row['chromosome'] . ',' . $row['start'] . ',' . $row['end'] . ',' . rtrim(rtrim(number_format($row['cm'], 2, '.', ''), '0'), '.');

            $lines[] = $with_side ? $line . ',' . ($row['side'] ?? '') : $line;
        }

        return implode("\n", $lines);
    }

    /**
     * The rows of the first Markdown table in the lines that has a column for the chromosome,
     * without the line under the header. Empty if there is none.
     *
     * @param list<string> $lines
     *
     * @return list<string>
     */
    private static function markdownTable(array $lines): array
    {
        $tables = [];
        $table  = [];

        foreach ([...$lines, ''] as $line) {
            if (str_starts_with($line, '|')) {
                // |:---|---:| under the header
                if (preg_match('/^\|[\s:|-]+$/', $line) !== 1) {
                    $table[] = $line;
                }
            } elseif ($table !== []) {
                $tables[] = $table;
                $table    = [];
            }
        }

        foreach ($tables as $rows) {
            foreach (self::cells($rows[0], '|') as $cell) {
                if (str_starts_with(mb_strtolower($cell), 'chr')) {
                    return $rows;
                }
            }
        }

        return [];
    }

    /**
     * The delimiter must occur at least twice in the first line. A comma is tried last,
     * because a table with semicolons can use the comma for decimals.
     */
    private static function delimiter(string $line): string|null
    {
        if (str_starts_with($line, '|')) {
            return '|';
        }

        foreach (["\t", ';', ','] as $delimiter) {
            if (substr_count($line, $delimiter) >= 2) {
                return $delimiter;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function cells(string $line, string $delimiter): array
    {
        if ($delimiter === '|') {
            // The outer bars of a Markdown row
            $line = trim(trim($line), '|');
        }

        return array_map(static fn (string $cell): string => trim(trim($cell), '"'), explode($delimiter, $line));
    }

    /**
     * @param list<string> $cells
     */
    private static function hasNumber(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (self::number($cell) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * P or M as Gramps Web writes it, or the words for it.
     */
    private static function side(string $text): string|null
    {
        return match (mb_strtolower(trim($text))) {
            'p', 'paternal', 'father', 'v', 'väterlich', 'vater' => ChromosomeMap::PATERNAL,
            'm', 'maternal', 'mother', 'mütterlich', 'mutter'    => ChromosomeMap::MATERNAL,
            default                                               => null,
        };
    }

    private static function number(string $text): float|null
    {
        // "27.5 cM" in the handbook
        $text = str_replace(',', '.', trim(preg_replace('/\s*cm$/i', '', trim($text)) ?? ''));

        return preg_match('/^\d+(?:\.\d+)?$/', $text) === 1 ? (float) $text : null;
    }
}
