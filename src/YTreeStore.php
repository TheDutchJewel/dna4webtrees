<?php

declare(strict_types=1);

namespace Dna4Webtrees;

use Dna4Webtrees\Haplo\MtClade;
use Dna4Webtrees\Haplo\YClade;
use Dna4Webtrees\Haplo\YLine;
use Dna4Webtrees\Haplo\YTreeIndex;
use Dna4Webtrees\Haplo\Zip;
use Fisharebest\Webtrees\Registry;
use RuntimeException;

/**
 * Keeps the YFull YTree in the data folder of webtrees and fetches it from GitHub on request.
 *
 * The tree is not part of the module: it changes about once a month, and it has its own licence (CC BY 4.0).
 * Fetching it sends no data from the family tree anywhere.
 */
final class YTreeStore
{
    public const SOURCE      = 'https://github.com/YFullTeam/YTree';
    public const TREE_URL    = 'https://raw.githubusercontent.com/YFullTeam/YTree/master/current_tree.json';
    public const VERSION_URL = 'https://raw.githubusercontent.com/YFullTeam/YTree/master/current_version.txt';

    public const MT_SOURCE      = 'https://github.com/YFullTeam/MTree';
    public const MT_VERSION_URL = 'https://raw.githubusercontent.com/YFullTeam/MTree/master/current_version.txt';
    public const MT_TREE_URL    = 'https://raw.githubusercontent.com/YFullTeam/MTree/master/mtree/mtree_%s.zip';

    private static YTreeIndex|null $index = null;

    private static YTreeIndex|null $mt_index = null;

    public static function directory(): string
    {
        return Registry::filesystem()->dataName() . 'dna4webtrees' . DIRECTORY_SEPARATOR;
    }

    public static function index(): YTreeIndex|null
    {
        if (self::$index === null) {
            $index = new YTreeIndex(self::directory());

            if (!$index->exists()) {
                return null;
            }

            self::$index = $index;
        }

        return self::$index;
    }

    /**
     * The check of the entries on a paternal line: with the tree if it has been fetched, by first letter otherwise.
     */
    public static function line(): YLine
    {
        $index = self::index();

        return new YLine($index === null ? null : new YClade($index));
    }

    public static function mtIndex(): YTreeIndex|null
    {
        if (self::$mt_index === null) {
            $index = new YTreeIndex(self::directory(), YTreeIndex::MT);

            if (!$index->exists()) {
                return null;
            }

            self::$mt_index = $index;
        }

        return self::$mt_index;
    }

    /**
     * The check of the entries on a maternal line. The tree of mitochondrial DNA is used for the names of
     * haplogroups only; nothing is calculated from mutations.
     */
    public static function mtLine(): YLine
    {
        $index = self::mtIndex();

        // With the mutations of each clade a list of mutations can be placed; a tree fetched before 0.20.0 only
        // knows the names of the clades.
        return new YLine($index === null ? null : (MtClade::fromIndex($index) ?? new YClade($index)));
    }

    /**
     * Fetch the current trees and convert them.
     *
     * @return array{version:string,clades:int,mt_version:string,mt_clades:int}
     */
    public static function fetch(): array
    {
        // Converting the tree needs more memory than most sites allow by default.
        @ini_set('memory_limit', '512M');
        @set_time_limit(300);

        $version = trim(self::get(self::VERSION_URL));

        if (preg_match('/^\d+\.\d+(?:\.\d+)?$/', $version) !== 1) {
            throw new RuntimeException('The version of the tree could not be read.');
        }

        $result = YTreeIndex::build(self::get(self::TREE_URL), $version, self::directory());

        // The tree of mitochondrial DNA: the version is also the name of the file, for example 1.02.24043_2026-09-22.
        $mt_version = trim(self::get(self::MT_VERSION_URL));

        if (preg_match('/^[0-9A-Za-z._-]{1,40}$/', $mt_version) !== 1) {
            throw new RuntimeException('The version of the tree of mitochondrial DNA could not be read.');
        }

        $mt = YTreeIndex::build(Zip::firstFile(self::get(sprintf(self::MT_TREE_URL, $mt_version))), $mt_version, self::directory(), YTreeIndex::MT);

        self::$index    = null;
        self::$mt_index = null;

        return ['version' => $version, 'clades' => $result['clades'], 'mt_version' => $mt_version, 'mt_clades' => $mt['clades']];
    }

    private static function get(string $url): string
    {
        if (function_exists('curl_init')) {
            $curl = curl_init($url);

            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT        => 180,
                CURLOPT_USERAGENT      => 'webtrees module',
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            ]);

            $body   = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

            if (!is_string($body) || $status !== 200) {
                throw new RuntimeException('The download failed (HTTP ' . $status . ').');
            }

            return $body;
        }

        $context = stream_context_create(['http' => ['timeout' => 180, 'user_agent' => 'webtrees module']]);
        $body    = @file_get_contents($url, false, $context);

        if (!is_string($body)) {
            throw new RuntimeException('The download failed.');
        }

        return $body;
    }
}
