<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every translation is a list of texts with the same placeholders as the English text, and no markup of its own.
 */
final class TranslationsTest extends TestCase
{
    /**
     * @return array<string,array{0:string}>
     */
    public static function files(): array
    {
        $files = [];

        foreach (glob(dirname(__DIR__, 2) . '/resources/lang/*.php') ?: [] as $file) {
            $files[basename($file)] = [$file];
        }

        return $files;
    }

    #[DataProvider('files')]
    public function testPlaceholdersAndMarkup(string $file): void
    {
        $texts = require $file;

        self::assertIsArray($texts);

        foreach ($texts as $english => $translated) {
            self::assertIsString($english);
            self::assertIsString($translated);
            self::assertNotSame('', trim($translated), $english);

            preg_match_all('/%(?:\d+\$)?[sd]/', $english, $wanted);
            preg_match_all('/%(?:\d+\$)?[sd]/', $translated, $found);
            sort($wanted[0]);
            sort($found[0]);
            self::assertSame($wanted[0], $found[0], $english);

            if (strip_tags($english) === $english) {
                self::assertSame(strip_tags($translated), $translated, $english);
            }
        }
    }
}
