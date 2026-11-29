<?php

declare(strict_types=1);

namespace Dna4Webtrees;

/**
 * What the module reports for the privacy policy of hh_legal_notice (Hartenthaler), following its
 * docs/privacy-notices-contract.md: the external services the module contacts and the measures it takes. No
 * webtrees dependency; the module passes I18N::translate.
 *
 * Only what the module does itself is reported. Links to YFull, FamilyTreeDNA and DNA Painter are opened by the
 * visitor, not contacted by the module; the version check is listed by hh_legal_notice on its own.
 */
final class PrivacyNotices
{
    /**
     * @param callable(string):string $translate
     *
     * @return array{third_party_services:list<array{service_id:string,name:string,url:string,country:string,privacy_url:string,description:string,data:list<string>}>,security_measures:list<string>}
     */
    public static function build(callable $translate): array
    {
        return [
            'third_party_services' => [
                [
                    'service_id'  => 'github',
                    'name'        => 'GitHub',
                    'url'         => 'https://github.com/',
                    'country'     => 'United States',
                    'privacy_url' => 'https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement',
                    'description' => $translate('When an administrator starts it in the control panel, the web server downloads the Y-DNA and mtDNA trees of YFull from GitHub, to work out haplogroups. The browsers of visitors do not contact GitHub.'),
                    'data'        => [
                        $translate('The IP address of the web server and technical request metadata.'),
                    ],
                ],
            ],
            'security_measures' => [
                $translate('DNA entries made with the module get a restriction notice (RESN): entries about living individuals, and matches with a living individual, are visible to the managers of the tree only, other entries to its members. Lists of mtDNA mutations are always visible to the managers only.'),
                $translate('Managers see the DNA entries without a restriction notice and can add one.'),
                $translate('The chromosome map and the segments shared by three individuals are shown to members only.'),
                $translate('The module has no field for the kit numbers of testing companies. When a list of matches is imported, a match who is not in the tree is stored under initials.'),
            ],
        ];
    }
}
