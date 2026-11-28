<?php

declare(strict_types=1);

namespace Dna4Webtrees\Haplo;

use RuntimeException;

/**
 * Reads the first file of a ZIP archive. YFull publishes its tree of mitochondrial DNA as a ZIP with one file.
 * webtrees does not require the zip extension of PHP, so this needs zlib only.
 */
final class Zip
{
    public static function firstFile(string $zip): string
    {
        // The central directory lists the files with their true sizes.
        $entry = strpos($zip, "PK\x01\x02");

        if ($entry === false || strlen($zip) < $entry + 46) {
            throw new RuntimeException('This is not a ZIP archive.');
        }

        $header = unpack('vmethod/x4/x4/Vcompressed/Vsize/vname/vextra/vcomment/x8/Voffset', substr($zip, $entry + 10, 36));

        if ($header === false || strlen($zip) < $header['offset'] + 30) {
            throw new RuntimeException('The ZIP archive cannot be read.');
        }

        // The file itself has its own header, whose name and extra field can differ in length.
        $local = unpack('vname/vextra', substr($zip, $header['offset'] + 26, 4));

        if ($local === false) {
            throw new RuntimeException('The ZIP archive cannot be read.');
        }

        $data = substr($zip, $header['offset'] + 30 + $local['name'] + $local['extra'], $header['compressed']);

        if ($header['method'] === 0) {
            return $data;
        }

        if ($header['method'] !== 8 || !function_exists('gzinflate')) {
            throw new RuntimeException('The ZIP archive needs the zlib extension of PHP.');
        }

        $file = @gzinflate($data);

        if ($file === false) {
            throw new RuntimeException('The ZIP archive is damaged.');
        }

        return $file;
    }
}
