<?php

declare(strict_types=1);

namespace Dna4Webtrees\Haplo;

/**
 * Addresses of pages on other websites about a haplogroup or an amount of shared DNA.
 *
 * These are plain links. Nothing is fetched by the server; a website learns the name of the haplogroup or the
 * number of centimorgans only when somebody follows the link.
 *
 * - YFull has a page for every clade of its trees: yfull.com/tree/R-U106/ and yfull.com/mtree/H1a1/
 * - FamilyTreeDNA Discover has a page for every haplogroup of its trees:
 *   discover.familytreedna.com/y-dna/R-U106/ and /mtdna/H1a1/
 * - DNA Painter hosts the tool for the Shared cM Project: dnapainter.com/tools/sharedcmv4/250
 */
final class ExternalLinks
{
    /**
     * @param bool $calculated The name is a clade that the module worked out from a list of SNPs
     *
     * @return array<string,string> Name of the website => address. Empty if the text is not the name of a haplogroup.
     */
    public static function yHaplogroup(string $haplogroup, bool $calculated = false): array
    {
        $haplogroup = trim($haplogroup);

        // The short form with a SNP, as both websites use it: R-U106
        if (preg_match('/^[A-Z][A-Z0-9]{0,2}-[A-Za-z0-9.]+\*?$/', $haplogroup) !== 1) {
            return [];
        }

        $links = ['YFull' => 'https://www.yfull.com/tree/' . rawurlencode($haplogroup) . '/'];

        // A clade calculated from the YFull tree has the name YFull gives it. FamilyTreeDNA often names the
        // same branch after another SNP, so its page is offered for recorded haplogroups only.
        if (!$calculated) {
            $links['FamilyTreeDNA Discover'] = 'https://discover.familytreedna.com/y-dna/' . rawurlencode(rtrim($haplogroup, '*')) . '/';
        }

        return $links;
    }

    /**
     * @return array<string,string>
     */
    public static function mtHaplogroup(string $haplogroup): array
    {
        $haplogroup = trim($haplogroup);

        if (preg_match('/^[A-Z][A-Za-z0-9\'+!*.-]{0,30}$/', $haplogroup) !== 1) {
            return [];
        }

        return [
            'YFull'                 => 'https://www.yfull.com/mtree/' . rawurlencode($haplogroup) . '/',
            'FamilyTreeDNA Discover' => 'https://discover.familytreedna.com/mtdna/' . rawurlencode(rtrim($haplogroup, '*')) . '/',
        ];
    }

    /**
     * The tool of DNA Painter for the Shared cM Project, with the amount filled in.
     */
    public static function sharedCm(float $cm): string
    {
        return 'https://dnapainter.com/tools/sharedcmv4/' . max(1, (int) round($cm));
    }
}
