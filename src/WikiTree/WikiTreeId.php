<?php

declare(strict_types=1);

namespace Dna4Webtrees\WikiTree;

/**
 * The WikiTree ID of an individual, from the GEDCOM of the record. No webtrees dependency.
 *
 * Three forms are read, in this order:
 *
 *   1 EXID Whitten-1            GEDCOM 7, the type registered by FamilySearch for WikiTree
 *   2 TYPE https://www.wikitree.com/wiki/   (registry: uri/exid-types/WikiTree-PersonId.yaml)
 *
 *   1 WWW https://www.WikiTree.com/wiki/Whitten-1     the GEDCOM export of WikiTree
 *
 *   1 REFN 32                   the GEDCOM export of WikiTree, the user ID (a number), which the API takes as well
 *   2 TYPE wikitree.user_id
 *
 * A link to WikiTree anywhere else (a note, a source) is not read: it could be the profile of somebody else.
 */
final class WikiTreeId
{
    public const EXID_TYPE = 'https://www.wikitree.com/wiki/';

    // Surname (letters, also with spaces, apostrophes, dots and hyphens), a hyphen and a number: Whitten-1, O'Brien-12.
    private const NAME = "[\\p{L}\\p{M}][\\p{L}\\p{M}0-9 '._-]{0,59}-\\d{1,9}";

    public static function find(string $gedcom): string|null
    {
        $lines = preg_split('/\R/', $gedcom) ?: [];
        $found = ['exid' => null, 'www' => null, 'refn' => null];

        foreach ($lines as $i => $line) {
            if (preg_match('/^1 (EXID|WWW|REFN) (.+)$/', trim($line), $match) !== 1) {
                continue;
            }

            $value = trim($match[2]);
            $type  = self::type($lines, $i);

            if ($match[1] === 'EXID' && $type !== null && self::isWikiTreeType($type)) {
                $found['exid'] ??= self::name($value);
            } elseif ($match[1] === 'WWW') {
                $found['www'] ??= self::fromUrl($value);
            } elseif ($match[1] === 'REFN' && $type !== null && strtolower($type) === 'wikitree.user_id' && preg_match('/^\d{1,10}$/', $value) === 1) {
                $found['refn'] ??= $value;
            }
        }

        return $found['exid'] ?? $found['www'] ?? $found['refn'];
    }

    /**
     * The address of the profile on WikiTree.
     */
    public static function url(string $id): string
    {
        return self::EXID_TYPE . rawurlencode(str_replace(' ', '_', $id));
    }

    /**
     * The TYPE right below the line, if there is one.
     *
     * @param list<string> $lines
     */
    private static function type(array $lines, int $index): string|null
    {
        for ($i = $index + 1; $i < count($lines); $i++) {
            $line = trim($lines[$i]);

            if (!str_starts_with($line, '2 ') && !preg_match('/^[3-9] /', $line)) {
                return null;
            }

            if (preg_match('/^2 TYPE (.+)$/', $line, $match) === 1) {
                return trim($match[1]);
            }
        }

        return null;
    }

    private static function isWikiTreeType(string $type): bool
    {
        return preg_match('~^https?://(www\.)?wikitree\.com/wiki/?$~i', $type) === 1;
    }

    private static function fromUrl(string $url): string|null
    {
        if (preg_match('~^https?://(www\.)?wikitree\.com/wiki/([^/?#]+)/?$~i', $url, $match) !== 1) {
            return null;
        }

        return self::name(str_replace('_', ' ', rawurldecode($match[2])));
    }

    private static function name(string $value): string|null
    {
        $value = str_replace('_', ' ', trim($value));

        return preg_match('/^' . self::NAME . '$/u', $value) === 1 ? $value : null;
    }
}
