<?php

declare(strict_types=1);

namespace Dna4Webtrees\Tests\Unit;

use Dna4Webtrees\PrivacyNotices;
use PHPUnit\Framework\TestCase;

/**
 * The rules of docs/privacy-notices-contract.md in hh_legal_notice: name and url not empty, lists of plain text,
 * no HTML, absolute HTTPS URLs, every text translated by the module.
 */
final class PrivacyNoticesTest extends TestCase
{
    public function testFollowsTheContract(): void
    {
        $notices = PrivacyNotices::build(static fn (string $text): string => $text);

        self::assertSame(['third_party_services', 'security_measures'], array_keys($notices));
        self::assertTrue(array_is_list($notices['third_party_services']));
        self::assertTrue(array_is_list($notices['security_measures']));

        foreach ($notices['third_party_services'] as $service) {
            self::assertNotSame('', trim($service['name']));
            self::assertStringStartsWith('https://', $service['url']);
            self::assertStringStartsWith('https://', $service['privacy_url']);
            self::assertTrue(array_is_list($service['data']));
        }

        foreach ($this->texts($notices) as $text) {
            self::assertNotSame('', trim($text));
            self::assertSame(strip_tags($text), $text);
        }
    }

    public function testEveryTextIsTranslated(): void
    {
        $translated = [];
        PrivacyNotices::build(static function (string $text) use (&$translated): string {
            $translated[] = $text;

            return $text;
        });

        $german = require dirname(__DIR__, 2) . '/resources/lang/de.php';

        foreach ($translated as $text) {
            self::assertArrayHasKey($text, $german, $text);
        }

        self::assertCount(8, $translated);
    }

    public function testWikiTreeOnlyWhenSwitchedOn(): void
    {
        $off = PrivacyNotices::build(static fn (string $text): string => $text);
        $on  = PrivacyNotices::build(static fn (string $text): string => $text, true);

        self::assertSame(["github", "harvard-dataverse"], array_column($off['third_party_services'], 'service_id'));
        self::assertSame(["github", "harvard-dataverse", "wikitree"], array_column($on['third_party_services'], 'service_id'));

        $german = require dirname(__DIR__, 2) . '/resources/lang/de.php';

        foreach ($this->texts($on) as $text) {
            self::assertArrayHasKey($text, $german, $text);
            self::assertSame(strip_tags($text), $text);
        }
    }

    /**
     * @param array<string,mixed> $notices
     *
     * @return list<string>
     */
    private function texts(array $notices): array
    {
        $texts = $notices['security_measures'];

        foreach ($notices['third_party_services'] as $service) {
            $texts[] = $service['description'];
            array_push($texts, ...$service['data']);
        }

        return $texts;
    }
}
