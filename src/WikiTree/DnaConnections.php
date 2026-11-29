<?php

declare(strict_types=1);

namespace Dna4Webtrees\WikiTree;

use Dna4Webtrees\Http;
use JsonException;
use RuntimeException;

/**
 * The DNA tests that WikiTree connects to a profile (API action getConnectedDNATestsByProfile). No webtrees dependency.
 *
 * What a connection means (Help:DNA_Test_Connections): an autosomal test is connected to all blood relatives of the
 * test taker up to eight degrees; a Y test to all men of the paternal line, from its earliest known man down; an
 * mtDNA test to all descendants of the earliest known woman of the maternal line through her daughters.
 *
 * So the haplogroup of a Y test belongs to the paternal line of the profile, that of an mtDNA test to its maternal
 * line. The haplogroups that an autosomal test lists are those of its test taker and say nothing about the profile;
 * they are left out.
 *
 * Rules of WikiTree for other websites (Help:App_Policies): an appId with every request, the data only after a click
 * of the user, nothing kept beyond the session. Who took a test, kit numbers and GEDmatch IDs are not passed on: the
 * test takers are mostly living, and the terms forbid collecting personal information.
 */
final class DnaConnections
{
    public const API     = 'https://api.wikitree.com/api.php';
    public const APP_ID  = 'dna4webtrees';
    public const TIMEOUT = 20;

    /**
     * @param array{au:int,y:int,mt:int,other:int}  $counts
     * @param list<string>                         $y_haplogroups
     * @param list<string>                         $mt_haplogroups
     */
    private function __construct(
        public readonly string $id,
        public readonly string|null $error,
        public readonly array $counts,
        public readonly array $y_haplogroups,
        public readonly array $mt_haplogroups,
    ) {
    }

    /**
     * Ask WikiTree. A failed request gives an error, not an exception.
     */
    public static function fetch(string $id): self
    {
        $url = self::API . '?' . http_build_query(['action' => 'getConnectedDNATestsByProfile', 'key' => $id, 'appId' => self::APP_ID]);

        try {
            return self::fromJson($id, Http::get($url, self::TIMEOUT));
        } catch (RuntimeException) {
            return self::failed($id, 'unreachable');
        }
    }

    public static function fromJson(string $id, string $json): self
    {
        try {
            $data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return self::failed($id, 'unreadable');
        }

        $answer = is_array($data) && array_is_list($data) ? ($data[0] ?? null) : null;

        if (!is_array($answer)) {
            return self::failed($id, 'unreadable');
        }

        // "status" is 0 if all went well, otherwise a message such as "Illegal WikiTree ID".
        if (($answer['status'] ?? null) !== 0) {
            return self::failed($id, 'not-found');
        }

        $counts = ['au' => 0, 'y' => 0, 'mt' => 0, 'other' => 0];
        $y      = [];
        $mt     = [];

        foreach (is_array($answer['dnaTests'] ?? null) ? $answer['dnaTests'] : [] as $test) {
            if (!is_array($test)) {
                continue;
            }

            $type = $test['dna_type'] ?? '';

            if ($type === 'auDNA') {
                $counts['au']++;
            } elseif ($type === 'yDNA') {
                $counts['y']++;
                self::add($y, $test['haplo'] ?? null);
            } elseif ($type === 'mtDNA') {
                $counts['mt']++;
                self::add($mt, $test['haplom'] ?? null);
            } else {
                $counts['other']++;
            }
        }

        return new self($id, null, $counts, array_map(strval(...), array_keys($y)), array_map(strval(...), array_keys($mt)));
    }

    public function total(): int
    {
        return array_sum($this->counts);
    }

    private static function failed(string $id, string $error): self
    {
        return new self($id, $error, ['au' => 0, 'y' => 0, 'mt' => 0, 'other' => 0], [], []);
    }

    /**
     * @param array<string,true> $list
     */
    private static function add(array &$list, mixed $haplogroup): void
    {
        if (is_string($haplogroup)) {
            $haplogroup = trim($haplogroup);

            if ($haplogroup !== '' && mb_strlen($haplogroup) <= 40) {
                $list[$haplogroup] = true;
            }
        }
    }
}
