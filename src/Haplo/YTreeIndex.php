<?php

declare(strict_types=1);

namespace Dna4Webtrees\Haplo;

use RuntimeException;

/**
 * A compact, searchable form of the YFull YTree (https://github.com/YFullTeam/YTree, CC BY 4.0).
 *
 * The tree is published as one nested JSON document of about 15 MB. Reading that on every request would be
 * far too slow, so it is converted once into two files:
 *
 *   ytree-nodes.json  version, and for every clade its name, parent, and age estimates (parallel lists)
 *   ytree-snps.txt    one line per SNP name: name, clade, SNP number; sorted, so a name is found by binary search
 *
 * A SNP often has several names ("FGC25750/YP2704/V2222"). All names of one SNP share one SNP number.
 *
 * No webtrees dependency.
 */
final class YTreeIndex
{
    public const Y  = 'ytree';
    public const MT = 'mtree';

    private const NODES_FILE = '-nodes.json';
    private const SNPS_FILE  = '-snps.txt';
    // Only for mtDNA: the mutations of each clade, one line per clade with its number, for MtClade.
    private const MUTATIONS_FILE = '-mutations.txt';

    /** @var array{version:string,names:list<string>,parents:list<int>,formed:list<int|null>,tmrca:list<int|null>,ranges?:list<list<int|null>>}|null */
    private array|null $nodes = null;

    /** @var array<string,int>|null */
    private array|null $by_name = null;

    /** @var resource|null */
    private $snps = null;

    private int $snps_size = 0;

    /**
     * @param string $name Y for the tree of Y-DNA, MT for the tree of mitochondrial DNA; both have the same form
     */
    public function __construct(private readonly string $directory, private readonly string $name = self::Y)
    {
    }

    public function exists(): bool
    {
        return is_file($this->directory . $this->name . self::NODES_FILE) && is_file($this->directory . $this->name . self::SNPS_FILE);
    }

    /**
     * Convert the JSON of the YFull tree. Needs about 100 MB of memory while it runs.
     *
     * @return array{clades:int,snps:int}
     */
    public static function build(string $json, string $version, string $directory, string $tree_name = self::Y): array
    {
        $tree = json_decode($json, true, 512);

        if (!is_array($tree) || !isset($tree['children'])) {
            throw new RuntimeException('This is not the YFull tree.');
        }

        unset($json);

        $names   = [];
        $parents = [];
        $formed  = [];
        $tmrca   = [];
        $ranges  = [];
        $snps    = [];
        $number  = 0;
        $mutations = '';

        // Walk the tree without recursion; it is deep.
        $stack = [[$tree, -1]];

        while ($stack !== []) {
            [$node, $parent] = array_pop($stack);

            $index           = count($names);
            $names[]         = (string) ($node['id'] ?? '');
            $parents[]       = $parent;
            $formed[]        = is_numeric($node['formed'] ?? null) ? (int) $node['formed'] : null;
            $tmrca[]         = is_numeric($node['tmrca'] ?? null) ? (int) $node['tmrca'] : null;
            // Since 0.22.0: the ranges of both estimates, low and high.
            $ranges[]        = array_map(static fn (string $key): int|null => is_numeric($node[$key] ?? null) ? (int) $node[$key] : null, ['formedlowage', 'formedhighage', 'tmrcalowage', 'tmrcahighage']);

            if ($tree_name === self::MT && trim((string) ($node['snps'] ?? '')) !== '') {
                $mutations .= $index . "\t" . str_replace(["\t", "\n", "\r"], ' ', (string) $node['snps']) . "\n";
            }

            foreach (explode(',', (string) ($node['snps'] ?? '')) as $snp) {
                $snp = trim($snp);

                if ($snp === '') {
                    continue;
                }

                $number++;

                foreach (explode('/', $snp) as $alias) {
                    $alias = trim($alias);

                    // A name that occurs twice keeps its first place.
                    if ($alias !== '' && !str_contains($alias, "\t") && !isset($snps[$alias])) {
                        $snps[$alias] = $index . "\t" . $number;
                    }
                }
            }

            foreach ($node['children'] ?? [] as $child) {
                $stack[] = [$child, $index];
            }
        }

        unset($tree, $stack);

        ksort($snps, SORT_STRING);

        $lines = '';

        foreach ($snps as $name => $place) {
            $lines .= $name . "\t" . $place . "\n";
        }

        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create the folder for the tree.');
        }

        $nodes = json_encode(['version' => $version, 'names' => $names, 'parents' => $parents, 'formed' => $formed, 'tmrca' => $tmrca, 'ranges' => $ranges]);

        if ($nodes === false || file_put_contents($directory . $tree_name . self::SNPS_FILE, $lines) === false || file_put_contents($directory . $tree_name . self::NODES_FILE, $nodes) === false) {
            throw new RuntimeException('Cannot write the tree.');
        }

        if ($tree_name === self::MT && file_put_contents($directory . $tree_name . self::MUTATIONS_FILE, $mutations) === false) {
            throw new RuntimeException('Cannot write the tree.');
        }

        return ['clades' => count($names), 'snps' => $number];
    }

    /**
     * Has the tree been fetched with the mutations of each clade? Only the tree of mtDNA has them, since 0.20.0.
     */
    public function hasMutations(): bool
    {
        return is_file($this->directory . $this->name . self::MUTATIONS_FILE);
    }

    /**
     * @return array<int,string> Clade => its mutations as in the YFull tree, comma separated
     */
    public function mutations(): array
    {
        $mutations = [];

        foreach (file($this->directory . $this->name . self::MUTATIONS_FILE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            [$node, $list] = array_pad(explode("\t", $line, 2), 2, '');
            $mutations[(int) $node] = $list;
        }

        return $mutations;
    }

    /**
     * @return list<int> The parent of each clade, -1 for the root
     */
    public function parents(): array
    {
        return $this->nodes()['parents'];
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return $this->nodes()['names'];
    }

    public function version(): string
    {
        return $this->nodes()['version'];
    }

    public function count(): int
    {
        return count($this->nodes()['names']);
    }

    public function name(int $node): string
    {
        return $this->nodes()['names'][$node] ?? '';
    }

    public function parent(int $node): int
    {
        return $this->nodes()['parents'][$node] ?? -1;
    }

    /**
     * Estimated years before present at which the clade formed and its most recent common ancestor lived.
     *
     * The ranges are there if the tree was fetched with 0.22.0 or later.
     *
     * @return array{formed:int|null,tmrca:int|null,formed_low:int|null,formed_high:int|null,tmrca_low:int|null,tmrca_high:int|null}
     */
    public function age(int $node): array
    {
        $range = $this->nodes()['ranges'][$node] ?? [null, null, null, null];

        return [
            'formed'      => $this->nodes()['formed'][$node] ?? null,
            'tmrca'       => $this->nodes()['tmrca'][$node] ?? null,
            'formed_low'  => $range[0] ?? null,
            'formed_high' => $range[1] ?? null,
            'tmrca_low'   => $range[2] ?? null,
            'tmrca_high'  => $range[3] ?? null,
        ];
    }

    /**
     * The clade with this name, for example "R-U106".
     */
    public function nodeByName(string $name): int|null
    {
        if ($this->by_name === null) {
            $this->by_name = array_flip($this->nodes()['names']);
        }

        return $this->by_name[$name] ?? null;
    }

    /**
     * Where a SNP is in the tree.
     *
     * @return array{node:int,snp:int}|null
     */
    public function snp(string $name): array|null
    {
        if ($this->snps === null) {
            $handle = fopen($this->directory . $this->name . self::SNPS_FILE, 'rb');

            if ($handle === false) {
                return null;
            }

            $this->snps      = $handle;
            $this->snps_size = (int) filesize($this->directory . $this->name . self::SNPS_FILE);
        }

        $low  = 0;
        $high = $this->snps_size;

        // Binary search for the line that starts with the name. $low is always at the start of a line.
        while ($low < $high) {
            $middle = intdiv($low + $high, 2);

            if ($middle > $low) {
                // Go to the first line that starts at or after the middle: read from one byte earlier
                // to the end of that line. If the middle is itself the start of a line, this reads only
                // the line break before it.
                fseek($this->snps, $middle - 1);
                fgets($this->snps);
            } else {
                fseek($this->snps, $middle);
            }

            $start = ftell($this->snps);
            $line  = $start < $high ? fgets($this->snps) : false;

            if ($line === false) {
                $high = $middle;
                continue;
            }

            [$found, $node, $number] = explode("\t", rtrim($line, "\n")) + ['', '0', '0'];

            $order = strcmp($name, $found);

            if ($order === 0) {
                return ['node' => (int) $node, 'snp' => (int) $number];
            }

            if ($order < 0) {
                $high = $middle;
            } else {
                $low = (int) ftell($this->snps);
            }
        }

        return null;
    }

    /**
     * @return array{version:string,names:list<string>,parents:list<int>,formed:list<int|null>,tmrca:list<int|null>,ranges?:list<list<int|null>>}
     */
    private function nodes(): array
    {
        if ($this->nodes === null) {
            $nodes = json_decode((string) file_get_contents($this->directory . $this->name . self::NODES_FILE), true);

            if (!is_array($nodes) || !isset($nodes['names'], $nodes['parents'])) {
                throw new RuntimeException('The tree cannot be read.');
            }

            $this->nodes = $nodes;
        }

        return $this->nodes;
    }
}
