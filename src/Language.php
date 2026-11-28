<?php

declare(strict_types=1);

namespace Dna4Webtrees;

/**
 * Chooses the language of an answer from what a program asks for. No webtrees dependency.
 *
 * Programs send the language tag of the device, with a region: de-DE, fr-FR, en-GB. webtrees knows some
 * languages with a region (en-GB, pt-BR) and most without (de, fr), and fails on a tag it does not have.
 */
final class Language
{
    /**
     * The language of webtrees that fits the tag best: the same tag, else the language without the region,
     * else American English for any English, else another region of the same language.
     *
     * @param list<string> $tags The language tags that are active in this installation
     *
     * @return string|null Null if nothing fits; the language then stays as it is
     */
    public static function match(string $wanted, array $tags): string|null
    {
        $wanted = strtolower(str_replace('_', '-', trim($wanted)));

        if (preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,8})*$/', $wanted) !== 1) {
            return null;
        }

        $primary = explode('-', $wanted)[0];

        $rules = [
            static fn (string $tag): bool => strtolower($tag) === $wanted,
            static fn (string $tag): bool => strtolower($tag) === $primary,
            static fn (string $tag): bool => $tag === 'en-US' && $primary === 'en',
            static fn (string $tag): bool => str_starts_with(strtolower($tag), $primary . '-'),
        ];

        foreach ($rules as $rule) {
            foreach ($tags as $tag) {
                if ($rule($tag)) {
                    return $tag;
                }
            }
        }

        return null;
    }
}
