<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\Language;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LanguageTest extends TestCase
{
    // Tags as webtrees 2.2 has them.
    private const TAGS = ['cs', 'de', 'en-AU', 'en-GB', 'en-US', 'es', 'fr', 'fr-CA', 'nl', 'pt', 'pt-BR', 'zh-Hans'];

    /**
     * @return array<string,array{0:string,1:string|null}>
     */
    public static function tags(): array
    {
        return [
            'de-DE'      => ['de-DE', 'de'],
            'de-AT'      => ['de-AT', 'de'],
            'fr-FR'      => ['fr-FR', 'fr'],
            'fr-CA'      => ['fr-CA', 'fr-CA'],
            'nl-NL'      => ['nl-NL', 'nl'],
            'es-ES'      => ['es-ES', 'es'],
            'en-GB'      => ['en-GB', 'en-GB'],
            'en'         => ['en', 'en-US'],
            'en-NZ'      => ['en-NZ', 'en-US'],
            'de'         => ['de', 'de'],
            'de_DE'      => ['de_DE', 'de'],
            'DE-de'      => ['DE-de', 'de'],
            'pt-PT'      => ['pt-PT', 'pt'],
            'zh-CN'      => ['zh-CN', 'zh-Hans'],
            'zh-Hans-CN' => ['zh-Hans-CN', 'zh-Hans'],
            'unknown'    => ['xx-YY', null],
            'nonsense'   => ['../../etc', null],
            'markup'     => ['<script>', null],
            'empty'      => ['', null],
        ];
    }

    #[DataProvider('tags')]
    public function testMatch(string $wanted, string|null $expected): void
    {
        self::assertSame($expected, Language::match($wanted, self::TAGS));
    }

    public function testNothingActive(): void
    {
        self::assertNull(Language::match('de-DE', []));
    }
}
