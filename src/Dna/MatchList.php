<?php

declare(strict_types=1);

namespace Dna4Webtrees\Dna;

/**
 * Reads a list of matches from a file that a user exported from a testing company, or copied from its website.
 * No webtrees dependency.
 *
 * Two kinds of files are understood, with comma, semicolon or tab between the columns:
 *
 * - a list with one line per match: a column with the name and a column with the shared cM, and where the
 *   company gives them the longest segment and the number of segments;
 * - a file with one line per segment and a column with the name of the match, as FamilyTreeDNA, MyHeritage and
 *   GEDmatch export it. The lines of one match are put together.
 *
 * The companies name their columns differently and change them over time, so the columns are found by words
 * in the header, not by position.
 */
final class MatchList
{
    public const MAXIMUM = 500;

    /**
     * @return list<array{name:string,cm:float,segments:int|null,longest:float|null,table:SegmentTable|null}>|null
     *         Null if the text is not a list of matches
     */
    public static function parse(string $text): array|null
    {
        $lines = array_values(array_filter(preg_split('/\R/', $text) ?: [], static fn (string $line): bool => trim($line) !== ''));

        if (count($lines) < 2) {
            return null;
        }

        $delimiter = null;

        foreach (["\t", ';', ','] as $candidate) {
            if (substr_count($lines[0], $candidate) >= 1) {
                $delimiter = $candidate;
                break;
            }
        }

        if ($delimiter === null) {
            return null;
        }

        $cells  = static fn (string $line): array => array_map(static fn (string|null $cell): string => trim((string) $cell), str_getcsv($line, $delimiter, '"', ''));
        $header = array_map(strtolower(...), $cells($lines[0]));

        $name = self::column($header, ['match name', 'matchname', 'full name', 'display name', 'name', 'match'], ['first', 'last', 'middle', 'sur', 'user', 'file', 'kit', 'date', 'range', 'relationship', 'x-match']);

        if ($name === null) {
            return null;
        }

        $rows = array_map($cells, array_slice($lines, 1));

        // A file of segments has a column for the chromosome.
        if (self::column($header, ['chromosome', 'chr'], []) !== null) {
            return self::fromSegments($lines[0], array_slice($lines, 1), $rows, $name);
        }

        $cm       = self::column($header, ['shared dna', 'shared cm', 'total cm', 'total shared', 'shared centimorgan', 'centimorgan', 'cm'], ['longest', 'largest', 'block', 'x-match', 'unweighted']);
        $longest  = self::column($header, ['longest', 'largest'], []);
        $segments = self::column($header, ['segments', 'shared segment'], ['longest', 'largest']);

        if ($cm === null) {
            return null;
        }

        $matches = [];

        foreach ($rows as $row) {
            $amount = self::number($row[$cm] ?? '');

            if (($row[$name] ?? '') === '' || $amount === null || $amount <= 0.0) {
                continue;
            }

            $count = $segments === null ? null : self::number($row[$segments] ?? '');

            $matches[] = [
                'name'     => $row[$name],
                'cm'       => $amount,
                'segments' => $count === null ? null : (int) $count,
                'longest'  => $longest === null ? null : self::number($row[$longest] ?? ''),
                'table'    => null,
            ];

            if (count($matches) >= self::MAXIMUM) {
                break;
            }
        }

        return $matches === [] ? null : $matches;
    }

    /**
     * @param list<string>       $lines Lines after the header
     * @param list<list<string>> $rows  The same lines in cells
     *
     * @return list<array{name:string,cm:float,segments:int|null,longest:float|null,table:SegmentTable|null}>|null
     */
    private static function fromSegments(string $header, array $lines, array $rows, int $name): array|null
    {
        $by_match = [];

        foreach ($rows as $index => $row) {
            if (($row[$name] ?? '') !== '') {
                $by_match[$row[$name]][] = $lines[$index];
            }
        }

        $matches = [];

        foreach ($by_match as $match => $match_lines) {
            $table = SegmentTable::parse($header . "\n" . implode("\n", $match_lines));

            if ($table !== null && $table->total > 0.0) {
                $matches[] = [
                    'name'     => (string) $match,
                    'cm'       => $table->total,
                    'segments' => $table->segments,
                    'longest'  => $table->longest,
                    'table'    => $table->rows === [] ? null : $table,
                ];
            }

            if (count($matches) >= self::MAXIMUM) {
                break;
            }
        }

        return $matches === [] ? null : $matches;
    }

    /**
     * The first column whose header contains one of the words, in the order of the words,
     * and none of the words that mark another column.
     *
     * @param list<string> $header
     * @param list<string> $words
     * @param list<string> $not
     */
    private static function column(array $header, array $words, array $not): int|null
    {
        foreach ($words as $word) {
            foreach ($header as $index => $title) {
                $fits = $word === 'cm' || $word === 'chr' || $word === 'name' || $word === 'match'
                    ? preg_match('/(?<![a-z])' . preg_quote($word, '/') . '(?![a-z])/', $title) === 1
                    : str_contains($title, $word);

                if (!$fits) {
                    continue;
                }

                foreach ($not as $other) {
                    if (str_contains($title, $other)) {
                        continue 2;
                    }
                }

                return $index;
            }
        }

        return null;
    }

    private static function number(string $text): float|null
    {
        // "1,234.5", "1.234,5", "849,9 cM", "25"
        $text = trim(preg_replace('/\s*(cm|%)\s*$/i', '', trim($text)) ?? '');

        if (preg_match('/^\d{1,3}(?:[.,]\d{3})+(?:[.,]\d{1,2})?$/', $text) === 1) {
            $decimal = preg_match('/[.,]\d{1,2}$/', $text) === 1 ? substr($text, (int) strrpos(strtr($text, ',', '.'), '.') + 1) : '';
            $whole   = preg_replace('/\D/', '', $decimal === '' ? $text : substr($text, 0, -strlen($decimal) - 1)) ?? '';

            return (float) ($whole . ($decimal === '' ? '' : '.' . $decimal));
        }

        $text = str_replace(',', '.', $text);

        return preg_match('/^\d+(?:\.\d+)?$/', $text) === 1 ? (float) $text : null;
    }
}
