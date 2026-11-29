<?php

declare(strict_types=1);

namespace Dna4Webtrees\Haplo;

use Dna4Webtrees\Http;
use RuntimeException;

/**
 * Ancient DNA samples from the Allen Ancient DNA Resource (AADR), to show where a paternal or maternal line and its
 * nearest relatives lived in the past. No webtrees dependency.
 *
 * AADR: Mallick et al., "The Allen Ancient DNA Resource (AADR): a curated compendium of ancient human genomes",
 * Scientific Data 11, 182 (2024), doi:10.1038/s41597-024-03031-7; data at Harvard Dataverse, doi:10.7910/DVN/FFIDCW, licence CC0 1.0. Only the table
 * of annotations is used (the file ending in "_1240K.aadr.PUB.anno", about 13 MB), not the genotypes.
 *
 * Kept are individuals whose assessment contains PASS. The Y haplogroup is the one called by hand if it can be placed
 * in the YFull tree, otherwise the one called automatically (terminal mutation notation, based on YFull 12.03). The
 * mtDNA haplogroup is cut at the first sign of notation ("U5a1+@16192" gives U5a1). Both are placed in the current
 * YFull trees when the samples are fetched and again whenever the trees are fetched.
 */
final class AncientSamples
{
    public const DATASET = 'doi:10.7910/DVN/FFIDCW';
    public const SOURCE  = 'https://doi.org/10.7910/DVN/FFIDCW';

    private const API  = 'https://dataverse.harvard.edu/api/';
    private const FILE = 'ancient-samples.tsv';

    // Columns of the table, found by the beginning of their heading.
    private const COLUMNS = [
        'id'          => 'Genetic ID',
        'individual'  => 'Individual ID',
        'publication' => 'Publication abbreviation',
        'doi'         => 'doi for publication',
        'date_bp'     => 'Date mean in BP',
        'date'        => 'Full Date',
        'locality'    => 'Locality',
        'country'     => 'Political Entity',
        'latitude'    => 'Latitude',
        'longitude'   => 'Longitude',
        'y_auto'      => 'Y haplogroup in terminal mutation notation',
        'y_manual'    => 'Y haplogroup manually called',
        'mt'          => 'mtDNA haplogroup if',
        'assessment'  => 'ASSESSMENT',
    ];

    /**
     * Download the current table from Harvard Dataverse and store what is needed.
     *
     * @return array{version:string,samples:int}
     */
    public static function fetch(string $directory, CladeTree|null $y, CladeTree|null $mt): array
    {
        $dataset = json_decode(Http::get(self::API . 'datasets/:persistentId/?persistentId=' . rawurlencode(self::DATASET), 60), true);
        $latest  = is_array($dataset) ? ($dataset['data']['latestVersion'] ?? null) : null;

        if (!is_array($latest)) {
            throw new RuntimeException('The list of files of the AADR could not be read.');
        }

        $file = null;

        foreach ($latest['files'] ?? [] as $entry) {
            $name = (string) ($entry['dataFile']['filename'] ?? '');

            if (str_ends_with($name, '_1240K.aadr.PUB.anno')) {
                $file = $entry['dataFile'];
                break;
            }
        }

        if (!is_array($file) || !is_numeric($file['id'] ?? null)) {
            throw new RuntimeException('The table of the AADR was not found.');
        }

        $version = preg_replace('/_1240K\.aadr\.PUB\.anno$/', '', (string) $file['filename']) ?? '';
        $rows    = self::parse(Http::get(self::API . 'access/datafile/' . (int) $file['id'], 300));

        return ['version' => $version, 'samples' => self::store($directory, $version, $rows, $y, $mt)];
    }

    /**
     * The rows of the table that passed the assessment, with the columns that are used.
     *
     * @return list<array<string,string>>
     */
    public static function parse(string $table): array
    {
        $lines   = preg_split('/\r?\n/', $table) ?: [];
        $heading = str_getcsv((string) array_shift($lines), "\t", '"', '\\');
        $index   = [];

        foreach (self::COLUMNS as $key => $start) {
            foreach ($heading as $i => $title) {
                if (str_starts_with(trim((string) $title), $start)) {
                    $index[$key] = $i;
                    break;
                }
            }
        }

        if (count($index) !== count(self::COLUMNS)) {
            throw new RuntimeException('The table of the AADR has other columns than expected.');
        }

        $rows = [];
        $seen = [];

        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }

            $cells = explode("\t", $line);
            $row   = [];

            foreach ($index as $key => $i) {
                // Cells with a comma are in quotes.
                $row[$key] = trim(trim(str_replace(["\t", "\r", "\n"], ' ', $cells[$i] ?? '')), '"');
            }

            // One individual can have several rows (libraries, publications); the first that passed is kept.
            if (stripos($row['assessment'], 'PASS') !== false && !isset($seen[$row['individual']])) {
                $seen[$row['individual']] = true;
                unset($row['assessment'], $row['individual']);
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * Place the samples in the trees and write them. Returns the number of samples placed in at least one tree.
     *
     * @param list<array<string,string>> $rows
     */
    public static function store(string $directory, string $version, array $rows, CladeTree|null $y, CladeTree|null $mt): int
    {
        $lines  = '# ' . $version . "\n";
        $placed = 0;

        foreach ($rows as $row) {
            $y_name  = self::placeY($row['y_manual'], $row['y_auto'], $y);
            $mt_name = self::placeMt($row['mt'], $mt);

            if ($y_name === '' && $mt_name === '') {
                continue;
            }

            $placed++;
            $lines .= implode("\t", [
                $row['id'], $y_name, $mt_name, $row['date_bp'], $row['date'], $row['locality'], $row['country'],
                $row['latitude'], $row['longitude'], $row['publication'], $row['doi'], $row['y_manual'], $row['y_auto'], $row['mt'],
            ]) . "\n";
        }

        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create the folder for the samples.');
        }

        if (file_put_contents($directory . self::FILE, $lines) === false) {
            throw new RuntimeException('Cannot write the samples.');
        }

        return $placed;
    }

    /**
     * Place the stored samples again, after the trees were fetched. Returns the number placed, or null if there are none.
     */
    public static function placeAgain(string $directory, CladeTree|null $y, CladeTree|null $mt): int|null
    {
        $samples = self::load($directory);

        if ($samples === null) {
            return null;
        }

        $rows = array_map(static fn (array $sample): array => [
            'id' => $sample['id'], 'date_bp' => $sample['date_bp'], 'date' => $sample['date'], 'locality' => $sample['locality'],
            'country' => $sample['country'], 'latitude' => $sample['latitude'], 'longitude' => $sample['longitude'],
            'publication' => $sample['publication'], 'doi' => $sample['doi'],
            'y_manual' => $sample['y_manual'], 'y_auto' => $sample['y_auto'], 'mt' => $sample['mt_raw'],
        ], $samples['rows']);

        return self::store($directory, $samples['version'], $rows, $y, $mt);
    }

    /**
     * @return array{version:string,rows:list<array{id:string,y:string,mt:string,date_bp:string,date:string,locality:string,country:string,latitude:string,longitude:string,publication:string,doi:string,y_manual:string,y_auto:string,mt_raw:string}>}|null
     */
    public static function load(string $directory): array|null
    {
        $path = $directory . self::FILE;

        if (!is_file($path)) {
            return null;
        }

        $version = '';
        $rows    = [];
        $keys    = ['id', 'y', 'mt', 'date_bp', 'date', 'locality', 'country', 'latitude', 'longitude', 'publication', 'doi', 'y_manual', 'y_auto', 'mt_raw'];

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (str_starts_with($line, '# ')) {
                $version = substr($line, 2);
                continue;
            }

            $rows[] = array_combine($keys, array_pad(explode("\t", $line), count($keys), ''));
        }

        return ['version' => $version, 'rows' => $rows];
    }

    /**
     * The samples whose line parts latest from the line of a clade: the deepest clade they share with it, its
     * samples (oldest first, at most $limit) and how many there are.
     *
     * @param list<array<string,string>> $rows
     * @param list<string>               $names   The names of the clades of the tree, by node
     * @param list<int>                  $parents The parent of each node, -1 for the root
     *
     * @return array{shared:int,samples:list<array<string,string>>,count:int,below:int}|null below: how many of them are
     *     in a clade below the given one
     */
    public static function closest(array $rows, string $line, int $node, array $names, array $parents, int $limit = 10): array|null
    {
        $depth = [];
        $path  = [];

        for ($at = $node; $at >= 0; $at = $parents[$at] ?? -1) {
            $path[] = $at;
        }

        foreach (array_reverse($path) as $level => $at) {
            $depth[$at] = $level;
        }

        $by_name = array_flip($names);
        $best    = -1;
        $found   = [];

        foreach ($rows as $row) {
            $sample = $by_name[$row[$line]] ?? null;

            if ($row[$line] === '' || $sample === null) {
                continue;
            }

            $below = false;
            $at    = $sample;

            while ($at >= 0 && !isset($depth[$at])) {
                $at = $parents[$at] ?? -1;
            }

            if ($at < 0) {
                continue;
            }

            // A sample in a clade below the given one shares the whole line.
            if ($at === $node && $sample !== $node) {
                $below = true;
            }

            // The root says nothing.
            if ($depth[$at] === 0) {
                continue;
            }

            if ($depth[$at] > $best) {
                $best  = $depth[$at];
                $found = [];
            }

            if ($depth[$at] === $best) {
                $found[] = $row + ['below' => $below ? '1' : ''];
            }
        }

        if ($found === []) {
            return null;
        }

        usort($found, static fn (array $a, array $b): int => (float) $b['date_bp'] <=> (float) $a['date_bp']);

        return [
            'shared'  => array_search($best, $depth, true) ?: $node,
            'samples' => array_slice($found, 0, $limit),
            'count'   => count($found),
            'below'   => count(array_filter($found, static fn (array $row): bool => $row['below'] === '1')),
        ];
    }

    /**
     * The date without the laboratory details: "2194-2026 calBCE (4060±84 BP, UCIAMS-282675)" gives
     * "2194-2026 calBCE".
     */
    public static function shortDate(string $date): string
    {
        return trim((string) preg_replace('/\s*[(\[].*$/s', '', $date));
    }

    private static function placeY(string $manual, string $automatic, CladeTree|null $tree): string
    {
        if ($tree === null) {
            return '';
        }

        foreach ([$manual, $automatic] as $name) {
            $name = trim($name);

            if ($name === '' || $name === '..' || str_starts_with($name, 'n/a')) {
                continue;
            }

            $node = $tree->resolve($name);

            if ($node !== null) {
                return $tree->lineage($node)[count($tree->lineage($node)) - 1] ?? '';
            }
        }

        return '';
    }

    private static function placeMt(string $value, CladeTree|null $tree): string
    {
        $name = trim((string) preg_replace("/[+@!'*?~(\\s;\\/].*$/", '', $value));

        if ($tree === null || $name === '' || $name === '..' || $name === 'n' || str_starts_with($value, 'n/a')) {
            return '';
        }

        $node = $tree->resolve($name);

        return $node === null ? '' : ($tree->lineage($node)[count($tree->lineage($node)) - 1] ?? '');
    }
}
