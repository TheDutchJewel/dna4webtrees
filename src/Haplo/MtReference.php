<?php

declare(strict_types=1);

namespace Dna4Webtrees\Haplo;

/**
 * The reference sequences of mitochondrial DNA and the lists of mutations that testing companies report.
 * No webtrees dependency.
 *
 * rCRS: the revised Cambridge Reference Sequence, NCBI NC_012920.1, 16569 bases, in resources/data/rcrs.txt
 * (https://eutils.ncbi.nlm.nih.gov/entrez/eutils/efetch.fcgi?db=nuccore&id=NC_012920.1&rettype=fasta). NCBI places
 * no restrictions on the use of the data. Position 3107 is "N".
 *
 * RSRS: the Reconstructed Sapiens Reference Sequence (Behar et al. 2012), the root of the trees of PhyloTree and
 * YFull. It differs from the rCRS at the positions in RSRS below and at 523, 524 and 16519, which are left out as
 * unstable. The list is the one of PhyloTree ("RSRS vs rCRS", phylotree.org/resources/RSRS_vs_rCRS.htm); the path
 * from the root of the YFull MTree to H2a2a1, the haplogroup of the rCRS, gives the same 49 positions.
 *
 * A list is either the differences from the rCRS, as FamilyTreeDNA reports them ("263G 315.1C 523-524d"), or the
 * differences from the RSRS with the ancestral base ("A769G A825t C152T!"). Which one is told by the bases before
 * the positions. Uncertain results in parentheses and heteroplasmies (letters other than A, C, G, T) are left out.
 */
final class MtReference
{
    public const LENGTH = 16569;

    /** @var array<int,string> Position => base of the RSRS where it differs from the rCRS */
    public const RSRS = [
        73 => 'G', 146 => 'C', 152 => 'C', 195 => 'C', 247 => 'A', 263 => 'G', 750 => 'G', 769 => 'A', 825 => 'A',
        1018 => 'A', 1438 => 'G', 2706 => 'G', 2758 => 'A', 2885 => 'C', 3594 => 'T', 4104 => 'G', 4312 => 'T',
        4769 => 'G', 7028 => 'T', 7146 => 'G', 7256 => 'T', 7521 => 'A', 8468 => 'T', 8655 => 'T', 8701 => 'G',
        8860 => 'G', 9540 => 'C', 10398 => 'G', 10664 => 'T', 10688 => 'A', 10810 => 'C', 10873 => 'C', 10915 => 'C',
        11719 => 'A', 11914 => 'A', 12705 => 'T', 13105 => 'G', 13276 => 'G', 13506 => 'T', 13650 => 'T',
        14766 => 'T', 15326 => 'G', 16129 => 'A', 16187 => 'T', 16189 => 'C', 16223 => 'T', 16230 => 'G',
        16278 => 'T', 16311 => 'C',
    ];

    // Left out of the classification, as by HaploGrep (tree.yaml of phylotree-rcrs-17) and PhyloTree.
    public const HOTSPOTS = ['309.1C', '309.1CC', '315.1C', '523d', '524d', '524.1AC', '524.1ACAC', '3107d', '16182C', '16183C', '16193.1C', '16193.1CC', '16519C'];

    public const RCRS = 'rCRS';
    public const RSRS_NAME = 'RSRS';

    private static string|null $rcrs = null;

    public static function rcrs(): string
    {
        return self::$rcrs ??= trim((string) file_get_contents(dirname(__DIR__, 2) . '/resources/data/rcrs.txt'));
    }

    /**
     * The base of the rCRS at a position; an empty string for an inserted position such as "315.1".
     */
    public static function rcrsBase(string $key): string
    {
        if (!ctype_digit($key)) {
            return '';
        }

        $position = (int) $key;

        return $position >= 1 && $position <= self::LENGTH ? self::rcrs()[$position - 1] : '';
    }

    public static function rsrsBase(string $key): string
    {
        return ctype_digit($key) && isset(self::RSRS[(int) $key]) ? self::RSRS[(int) $key] : self::rcrsBase($key);
    }

    /**
     * The name of a variant as HaploGrep writes it: position and base, "d" for a deletion.
     */
    public static function variant(string $key, string $state): string
    {
        return $key . ($state === '-' ? 'd' : $state);
    }

    public static function isHotspot(string $variant): bool
    {
        return in_array($variant, self::HOTSPOTS, true);
    }

    /**
     * Is this text a list of mtDNA mutations? At least two items, nearly all of them readable.
     */
    public static function isList(string $text): bool
    {
        $tokens = self::tokens($text);

        if (count($tokens) < 2 || str_contains($text, '+')) {
            return false;
        }

        $readable = count(array_filter($tokens, static fn (string $token): bool => self::token($token) !== null || self::isUncertain($token)));

        return $readable >= 0.8 * count($tokens);
    }

    /**
     * The differences of a list from the rCRS.
     *
     * @return array{variants:array<string,string>,skipped:list<string>,reference:string}|null Key => state ("-" for
     *         a deletion), sorted by position; null if the text is not a list
     */
    public static function parse(string $text): array|null
    {
        if (!self::isList($text)) {
            return null;
        }

        $changes = [];
        $skipped = [];
        $rsrs    = 0;
        $rcrs    = 0;

        foreach (self::tokens($text) as $token) {
            $parsed = self::token($token);

            if ($parsed === null) {
                $skipped[] = $token;
                continue;
            }

            foreach ($parsed['changes'] as $key => $state) {
                $changes[$key] = $state;
            }

            // The ancestral base tells the reference, where the two references differ.
            if ($parsed['ancestral'] !== '' && isset(self::RSRS[(int) $parsed['key']])) {
                if ($parsed['ancestral'] === self::RSRS[(int) $parsed['key']]) {
                    $rsrs++;
                } elseif ($parsed['ancestral'] === self::rcrsBase($parsed['key'])) {
                    $rcrs++;
                }
            }
        }

        $reference = $rsrs > $rcrs ? self::RSRS_NAME : self::RCRS;
        $keys      = array_keys($changes);

        if ($reference === self::RSRS_NAME) {
            array_push($keys, ...array_map(strval(...), array_keys(self::RSRS)));
        }

        $variants = [];

        foreach (array_unique(array_map(strval(...), $keys)) as $key) {
            $state = $changes[$key] ?? ($reference === self::RSRS_NAME ? self::rsrsBase($key) : self::rcrsBase($key));

            if ($state !== self::rcrsBase($key)) {
                $variants[$key] = $state;
            }
        }

        uksort($variants, static fn (string $a, string $b): int => [(float) $a] <=> [(float) $b]);

        return ['variants' => $variants, 'skipped' => $skipped, 'reference' => $reference];
    }

    /**
     * The differences from the rCRS in the notation of FamilyTreeDNA, as the module stores them: "73G 263G 315.1C 523d".
     *
     * @param array<string,string> $variants
     */
    public static function normalised(array $variants): string
    {
        return implode(' ', array_map(static fn (string $key, string $state): string => self::variant($key, $state), array_map(strval(...), array_keys($variants)), array_values($variants)));
    }

    /**
     * @return list<string>
     */
    private static function tokens(string $text): array
    {
        return array_values(array_filter(preg_split('/[\s,;]+/', trim($text)) ?: [], static fn (string $token): bool => $token !== ''));
    }

    private static function isUncertain(string $token): bool
    {
        return preg_match('/^\(.+\)$/', $token) === 1;
    }

    /**
     * One item of a list.
     *
     * @return array{key:string,ancestral:string,changes:array<string,string>}|null
     */
    private static function token(string $token): array|null
    {
        // A range of deleted positions: 523-524d
        if (preg_match('/^(\d{1,5})-(\d{1,5})d$/i', $token, $match) === 1 && (int) $match[1] <= (int) $match[2] && (int) $match[2] - (int) $match[1] < 50) {
            $changes = [];

            for ($position = (int) $match[1]; $position <= (int) $match[2]; $position++) {
                $changes[(string) $position] = '-';
            }

            return ['key' => $match[1], 'ancestral' => '', 'changes' => $changes];
        }

        // 263G, 315.1C, 315.1CC, A769G, A825t, C152T!, 3107d, A249d
        if (preg_match('/^([ACGT])?(\d{1,5})(?:\.(\d{1,2}))?([ACGTacgt]+|d)!*$/', $token, $match) !== 1 || (int) $match[2] < 1 || (int) $match[2] > self::LENGTH) {
            return null;
        }

        $derived = $match[4] === 'd' ? '-' : strtoupper($match[4]);

        if ($match[3] !== '') {
            // An insertion: one inserted position per base.
            $changes = [];

            foreach (str_split($derived === '-' ? '' : $derived) as $offset => $base) {
                $changes[$match[2] . '.' . ((int) $match[3] + $offset)] = $base;
            }

            return $changes === [] ? null : ['key' => $match[2], 'ancestral' => '', 'changes' => $changes];
        }

        if (strlen($derived) > 1) {
            return null;
        }

        return ['key' => $match[2], 'ancestral' => $match[1], 'changes' => [$match[2] => $derived]];
    }
}
