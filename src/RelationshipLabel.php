<?php

declare(strict_types=1);

namespace Dna4Webtrees;

use Fisharebest\Webtrees\I18N;

/**
 * Names for the relationship codes of Kinship::code() and SharedCm.
 * The names do not distinguish the direction (parent or child) or the sex, because shared DNA does not.
 */
final class RelationshipLabel
{
    public static function of(string $code): string
    {
        $half = str_starts_with($code, 'H');
        $base = $half ? substr($code, 1) : $code;

        $name = match ($base) {
            'PC'     => I18N::translate('Parent or child'),
            'GP'     => I18N::translate('Grandparent or grandchild'),
            'GGP'    => I18N::translate('Great-grandparent or great-grandchild'),
            'SIB'    => I18N::translate('Sibling'),
            'AUNT'   => I18N::translate('Uncle, aunt, nephew or niece'),
            'GAUNT'  => I18N::translate('Great-uncle, great-aunt, great-nephew or great-niece'),
            'GGAUNT' => I18N::translate('Great-great-uncle, great-great-aunt or their counterpart'),
            default  => self::cousin($base),
        };

        return $half ? I18N::translate('Half: %s', $name) : $name;
    }

    private static function cousin(string $code): string
    {
        if (preg_match('/^(\d+)C(?:(\d+)R)?$/', $code, $match) !== 1) {
            return $code;
        }

        $degree  = I18N::number((int) $match[1]);
        $removed = (int) ($match[2] ?? 0);

        if ($removed === 0) {
            /* I18N: %s is a number: cousin of the first, second … degree */
            return I18N::translate('Cousin of degree %s', $degree);
        }

        if ($removed === 1) {
            /* I18N: %s is a number: cousin of the first degree, one generation removed */
            return I18N::translate('Cousin of degree %s, 1 generation removed', $degree);
        }

        /* I18N: %1$s and %2$s are numbers: cousin of the first degree, two generations removed */
        return I18N::translate('Cousin of degree %1$s, %2$s generations removed', $degree, I18N::number($removed));
    }
}
