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
     * @param bool                    $wikitree The look-up on WikiTree is switched on
     *
     * @return array{third_party_services:list<array{service_id:string,name:string,url:string,country:string,privacy_url:string,description:string,data:list<string>}>,security_measures:list<string>}
     */
    public static function build(callable $translate, bool $wikitree = false): array
    {
        $services = [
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
        ];

        $services[] = [
            'service_id'  => 'harvard-dataverse',
            'name'        => 'Harvard Dataverse',
            'url'         => 'https://dataverse.harvard.edu/',
            'country'     => 'United States',
            'privacy_url' => 'https://support.dataverse.harvard.edu/harvard-dataverse-privacy-policy',
            'description' => $translate('When an administrator starts it in the control panel, the web server downloads the table of ancient DNA samples of the Allen Ancient DNA Resource from Harvard Dataverse. The browsers of visitors do not contact Harvard Dataverse.'),
            'data'        => [
                $translate('The IP address of the web server and technical request metadata.'),
            ],
        ];

        if ($wikitree) {
            $services[] = [
                'service_id'  => 'wikitree',
                'name'        => 'WikiTree',
                'url'         => 'https://www.wikitree.com/',
                'country'     => 'United States',
                'privacy_url' => 'https://www.wikitree.com/wiki/Help:Privacy_Policy',
                'description' => $translate('When a member asks for it on the DNA tab, the web server asks WikiTree which DNA tests are connected to the WikiTree profile recorded for the individual. The answer is shown and not stored. The browsers of visitors do not contact WikiTree.'),
                'data'        => [
                    $translate('The WikiTree ID recorded for the individual.'),
                    $translate('The IP address of the web server and technical request metadata.'),
                ],
            ];
        }

        return [
            'third_party_services' => $services,
            'security_measures' => [
                $translate('DNA entries made with the module get a restriction notice (RESN): entries about living individuals, and matches with a living individual, are visible to the managers of the tree only, other entries to its members. Lists of mtDNA mutations are always visible to the managers only.'),
                $translate('Managers see the DNA entries without a restriction notice and can add one.'),
                $translate('The chromosome map and the segments shared by three individuals are shown to members only.'),
                $translate('The module has no field for the kit numbers of testing companies. When a list of matches is imported, a match who is not in the tree is stored under initials.'),
            ],
        ];
    }
}
