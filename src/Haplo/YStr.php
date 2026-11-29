<?php

declare(strict_types=1);

namespace Dna4Webtrees\Haplo;

/**
 * Y-STR results: reading them and the genetic distance between two men. No webtrees dependency.
 *
 * The rules are those of FamilyTreeDNA (help.familytreedna.com, "Understanding Y-DNA Genetic Distance",
 * "Understanding Y-DNA Multi-Copy Markers" and "Y-STR Results Guide", read on 29.11.2026):
 *
 * - A marker counts by the difference of its values (step-wise model): DYS19 15 against 17 is 2.
 * - A null value (0) against a value counts 1 (infinite alleles).
 * - A multi-copy marker such as DYS464=15-15-17-17 counts the differences of the copies regardless of their order,
 *   and once 1 if the number of copies differs, however many copies more. FamilyTreeDNA gives two examples:
 *   15-15-15-16 against 15-15-16-16-16 is 2, 15-15-15-16-16-16 against 15-15-16-16 is 1. Both come out only if the
 *   copies are paired so that the difference is smallest; that is how it is done here (derived, not stated).
 * - DYS389II is the sum of DYS389I and DYS389II, as FamilyTreeDNA reports it; it is compared as given. Whether
 *   FamilyTreeDNA subtracts DYS389I before comparing is not stated.
 * - The panels Y-12 to Y-111 in the order of FamilyTreeDNA, and the limit of the genetic distance for a match:
 *   0, 2, 4, 7, 10. The guide lists DYS456 twice in panel 3 and DYS413 once in panel 4; the counts of the panels
 *   (12, 13, 12, 30, 44 markers) only come out with DYS456 once and DYS413 with two copies, as here.
 * - A marker without a result ("no call", -) is not compared. For a part of a repeat (12.2) FamilyTreeDNA gives no
 *   rule; a difference there counts 1.
 */
final class YStr
{
    /** Markers with several copies, with the number of copies FamilyTreeDNA reports as usual. */
    public const MULTI_COPY = ['DYS385' => 2, 'DYS459' => 2, 'DYS464' => 4, 'YCAII' => 2, 'CDY' => 2, 'DYF395S1' => 2, 'DYS413' => 2];

    /** Level => limit of the genetic distance for a match (FamilyTreeDNA). */
    public const LIMITS = [12 => 0, 25 => 2, 37 => 4, 67 => 7, 111 => 10];

    /** The markers of each panel, added up: Y-25 has those of Y-12 and its own. */
    private const PANELS = [
        12  => ['DYS393', 'DYS390', 'DYS19', 'DYS391', 'DYS385', 'DYS426', 'DYS388', 'DYS439', 'DYS389I', 'DYS392', 'DYS389II'],
        25  => ['DYS458', 'DYS459', 'DYS455', 'DYS454', 'DYS447', 'DYS437', 'DYS448', 'DYS449', 'DYS464'],
        37  => ['DYS460', 'Y-GATA-H4', 'YCAII', 'DYS456', 'DYS607', 'DYS576', 'DYS570', 'CDY', 'DYS442', 'DYS438'],
        67  => [
            'DYS531', 'DYS578', 'DYF395S1', 'DYS590', 'DYS537', 'DYS641', 'DYS472', 'DYF406S1', 'DYS511',
            'DYS425', 'DYS413', 'DYS557', 'DYS594', 'DYS436', 'DYS490', 'DYS534', 'DYS450', 'DYS444', 'DYS481', 'DYS520', 'DYS446',
            'DYS617', 'DYS568', 'DYS487', 'DYS572', 'DYS640', 'DYS492', 'DYS565',
        ],
        111 => [
            'DYS710', 'DYS485', 'DYS632', 'DYS495', 'DYS540', 'DYS714', 'DYS716', 'DYS717',
            'DYS505', 'DYS556', 'DYS549', 'DYS589', 'DYS522', 'DYS494', 'DYS533', 'DYS636', 'DYS575', 'DYS638',
            'DYS462', 'DYS452', 'DYS445', 'Y-GATA-A10', 'DYS463', 'DYS441', 'Y-GGAAT-1B07', 'DYS525',
            'DYS712', 'DYS593', 'DYS650', 'DYS532', 'DYS715', 'DYS504', 'DYS513', 'DYS561', 'DYS552',
            'DYS726', 'DYS635', 'DYS587', 'DYS643', 'DYS497', 'DYS510', 'DYS434', 'DYS461', 'DYS435',
        ],
    ];

    // Other spellings of marker names, as letters and digits only.
    private const ALIASES = ['DYS394' => 'DYS19', 'YGATAH4' => 'Y-GATA-H4', 'GATAH4' => 'Y-GATA-H4', 'YGATAA10' => 'Y-GATA-A10', 'GATAA10' => 'Y-GATA-A10', 'YGGAAT1B07' => 'Y-GGAAT-1B07', 'GGAAT1B07' => 'Y-GGAAT-1B07'];

    /**
     * @param array<string,list<float>> $markers Marker => values of its copies; a null value is [0.0]
     */
    private function __construct(public readonly array $markers)
    {
    }

    /**
     * Read a list such as "DYS393=13, DYS390=24, DYS385=11-14", one marker per line ("DYS393 13", "DYS393: 13"), or
     * the CSV file of FamilyTreeDNA: a line of marker names and a line of values. Null if nothing can be read.
     */
    public static function parse(string $text): self|null
    {
        $lines = array_values(array_filter(array_map(trim(...), preg_split('/\R/', $text) ?: []), static fn (string $line): bool => $line !== ''));
        $pairs = [];

        // Two lines, names above values.
        if (count($lines) === 2 && !str_contains($lines[0], '=') && preg_match('/\bDYS\s*\d/i', $lines[0]) === 1 && preg_match('/\bDYS/i', $lines[1]) !== 1) {
            $names  = self::csv($lines[0]);
            $values = self::csv($lines[1]);

            if (count($names) === count($values)) {
                $pairs = array_map(null, $names, $values);
            }
        } else {
            foreach (preg_split('/[,;\t]|\R/', $text) ?: [] as $token) {
                if (preg_match('/^\s*([A-Za-z][A-Za-z0-9 ._-]*?)\s*(?:=|:|\s)\s*([0-9][0-9.\-–\s]*|[-–])\s*$/u', $token, $match) === 1) {
                    $pairs[] = [$match[1], $match[2]];
                }
            }
        }

        $markers = [];

        foreach ($pairs as [$name, $value]) {
            self::add($markers, (string) $name, (string) $value);
        }

        return $markers === [] ? null : new self($markers);
    }

    public static function isList(string $text): bool
    {
        $str = self::parse($text);

        return $str !== null && count($str->markers) >= 3;
    }

    /**
     * The normalised form for storing: markers in the order of the panels, then the others by name.
     */
    public function normalised(): string
    {
        $parts = [];

        foreach ($this->orderedNames() as $name) {
            $parts[] = $name . '=' . implode('-', array_map(self::number(...), $this->markers[$name]));
        }

        return implode(', ', $parts);
    }

    /**
     * The number of markers as FamilyTreeDNA counts them: each copy of a multi-copy marker counts once.
     */
    public function count(): int
    {
        $count = 0;

        foreach ($this->markers as $name => $values) {
            $count += max(count($values), self::MULTI_COPY[$name] ?? 1);
        }

        return $count;
    }

    /**
     * The largest panel that is complete: 111, 67, 37, 25, 12, or 0.
     */
    public function level(): int
    {
        $level = 0;
        $names = [];

        foreach (self::PANELS as $panel => $markers) {
            array_push($names, ...$markers);

            foreach ($names as $name) {
                if (!isset($this->markers[$name])) {
                    return $level;
                }
            }

            $level = $panel;
        }

        return $level;
    }

    /**
     * The genetic distance to another result.
     *
     * @return array{level:int,distance:int|null,limit:int|null,markers:int,distance_all:int} level and distance at
     *     the largest panel both have (0 and null if none), the number of markers both have and the distance over all
     */
    public function compare(self $other): array
    {
        $level    = min($this->level(), $other->level());
        $panel    = $level > 0 ? self::panel($level) : [];
        $distance = 0;
        $all      = 0;
        $markers  = 0;

        foreach ($this->markers as $name => $values) {
            if (!isset($other->markers[$name])) {
                continue;
            }

            $step = self::markerDistance($values, $other->markers[$name]);
            $all += $step;
            // Counted as FamilyTreeDNA counts the markers of a panel: a copy more or less is no marker more.
            $markers += max(min(count($values), count($other->markers[$name])), self::MULTI_COPY[$name] ?? 1);

            if (in_array($name, $panel, true)) {
                $distance += $step;
            }
        }

        return [
            'level'        => $level,
            'distance'     => $level > 0 ? $distance : null,
            'limit'        => self::LIMITS[$level] ?? null,
            'markers'      => $markers,
            'distance_all' => $all,
        ];
    }

    /**
     * @param list<float> $first
     * @param list<float> $second
     */
    public static function markerDistance(array $first, array $second): int
    {
        if (count($first) === 1 && count($second) === 1) {
            return self::step($first[0], $second[0]);
        }

        // The shorter list is paired with as many copies of the longer one, keeping the order of the sorted values,
        // so that the sum of the differences is smallest.
        sort($first);
        sort($second);

        [$short, $long] = count($first) <= count($second) ? [$first, $second] : [$second, $first];

        $n    = count($short);
        $m    = count($long);
        $cost = array_fill(0, $n + 1, array_fill(0, $m + 1, PHP_INT_MAX));

        for ($j = 0; $j <= $m; $j++) {
            $cost[0][$j] = 0;
        }

        for ($i = 1; $i <= $n; $i++) {
            for ($j = $i; $j <= $m; $j++) {
                $take = $cost[$i - 1][$j - 1] === PHP_INT_MAX ? PHP_INT_MAX : $cost[$i - 1][$j - 1] + self::step($short[$i - 1], $long[$j - 1]);
                $skip = $j > $i ? $cost[$i][$j - 1] : PHP_INT_MAX;
                $cost[$i][$j] = min($take, $skip);
            }
        }

        return $cost[$n][$m] + ($n === $m ? 0 : 1);
    }

    private static function step(float $first, float $second): int
    {
        if ($first === $second) {
            return 0;
        }

        // A null value against a value: one event.
        if ($first === 0.0 || $second === 0.0) {
            return 1;
        }

        // A part of a repeat: no rule of FamilyTreeDNA, one event.
        if (floor($first) !== $first || floor($second) !== $second) {
            return 1;
        }

        return (int) abs($first - $second);
    }

    /**
     * The markers up to and including a panel of FamilyTreeDNA (12, 25, 37, 67, 111), in their order.
     *
     * @return list<string>
     */
    public static function panel(int $level): array
    {
        $names = [];

        foreach (self::PANELS as $panel => $markers) {
            array_push($names, ...$markers);

            if ($panel === $level) {
                break;
            }
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    private function orderedNames(): array
    {
        $known  = array_merge(...array_values(self::PANELS));
        $names  = array_values(array_filter($known, fn (string $name): bool => isset($this->markers[$name])));
        $others = array_values(array_diff(array_keys($this->markers), $known));
        sort($others);

        return [...$names, ...array_map(strval(...), $others)];
    }

    /**
     * @param array<string,list<float>> $markers
     */
    private static function add(array &$markers, string $name, string $value): void
    {
        $value = trim(str_replace('–', '-', $value));

        // No result: not compared, not stored.
        if ($value === '' || $value === '-') {
            return;
        }

        if (preg_match('/^\d{1,3}(?:\.\d)?(?:\s*-\s*\d{1,3}(?:\.\d)?)*$/', $value) !== 1) {
            return;
        }

        $values = array_map(static fn (string $part): float => (float) trim($part), explode('-', $value));
        $key    = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $name) ?? '');

        // DYS385a, DYS385b, YCAIIa, DYS464a-b-c-d, CDYa-b: copies of one marker.
        foreach (array_keys(self::MULTI_COPY) as $multi) {
            if (preg_match('/^' . $multi . '([A-F]*)$/', $key, $match) === 1) {
                $markers[$multi] = $match[1] === '' ? $values : [...($markers[$multi] ?? []), ...$values];

                return;
            }
        }

        $key = self::ALIASES[$key] ?? $key;

        if (preg_match('/^(DYS|DYF|Y)[A-Z0-9-]{1,12}$/', $key) === 1 || in_array($key, ['Y-GATA-H4', 'Y-GATA-A10', 'Y-GGAAT-1B07'], true)) {
            $markers[$key] = $values;
        }
    }

    /**
     * @return list<string>
     */
    private static function csv(string $line): array
    {
        $separator = substr_count($line, "\t") > substr_count($line, ',') ? "\t" : (substr_count($line, ';') > substr_count($line, ',') ? ';' : ',');

        return array_map(static fn (?string $cell): string => trim((string) $cell, " \"'"), str_getcsv($line, $separator, '"', '\\'));
    }

    private static function number(float $value): string
    {
        return floor($value) === $value ? (string) (int) $value : (string) $value;
    }
}
