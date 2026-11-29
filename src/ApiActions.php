<?php

declare(strict_types=1);

namespace Dna4Webtrees;

use Dna4Webtrees\Dna\ChromosomeMap;
use Dna4Webtrees\Dna\Classifier;
use Dna4Webtrees\Dna\Clusters;
use Dna4Webtrees\Dna\DnaEntry;
use Dna4Webtrees\Dna\DnaReader;
use Dna4Webtrees\Dna\Estimate;
use Dna4Webtrees\Dna\MatchView;
use Dna4Webtrees\Dna\SharedCm;
use Dna4Webtrees\Dna\Triangulation;
use Dna4Webtrees\Haplo\ExternalLinks;
use Dna4Webtrees\Haplo\YCladeResult;
use Dna4Webtrees\Haplo\YLine;
use Dna4Webtrees\Haplo\YStr;
use Dna4Webtrees\Inheritance\Lines;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Throwable;

use function response;

/**
 * The same evaluations as the pages of the module, as JSON for other programs (the apps wtWin and wtAnd).
 *
 * Conventions, shared with the modules api4webtrees and Sammlungen:
 * - The caller comes with the session cookie of a webtrees user. Everything is read with the rights of that user,
 *   so the answers never contain more than the pages show.
 * - Individuals are given by their XREF only. Names, dates and pictures come from webtrees or api4webtrees.
 * - Every answer has "ok". An error is answered with HTTP 200, "ok": false, "error" (a code) and "status"
 *   (the HTTP status that is meant), because some web servers replace the body of a 4xx answer.
 * - "level" rises when an answer gets new fields. Existing fields stay.
 * - Warnings are codes; the caller has the words for them. The name of a relationship comes as text as well,
 *   because webtrees has it in every language. ?lang=de asks for the language of the answer.
 * - Writing needs POST and the CSRF token of the session, as a field "_csrf" or a header "X-CSRF-TOKEN".
 *
 * Routes: /module/_dna4webtrees_/<Action>/<tree>, with the actions below without "get", "post" and "Action".
 */
trait ApiActions
{
    public const API_LEVEL = 14;

    public const WARNING_UNRESTRICTED     = 'unrestricted';
    public const WARNING_OUTSIDE_RANGE    = 'outside-range';
    public const WARNING_X_NO_ANCESTOR    = 'x-segment-without-common-x-ancestor';
    public const WARNING_MULTIPLE         = 'multiple-relationships';
    public const WARNING_DISTANT          = 'distant-second-relationship';
    public const WARNING_UNLIKELY         = 'unlikely-for-relationship';

    /**
     * What this module can do. Needs no tree.
     */
    public function getApiInfoAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->api($request, fn (): array => [
            'module'    => $this->name(),
            'version'   => self::VERSION,
            'ytree'     => YTreeStore::index()?->version(),
            'mtree'     => YTreeStore::mtIndex()?->version(),
            // Since level 11: lists of mtDNA mutations can be placed (the tree was fetched with 0.20.0 or later).
            'mtreeMutations' => YTreeStore::mtIndex()?->hasMutations() ?? false,
            // Since level 14: version of the ancient samples of the AADR, or null if they were not fetched.
            'ancient' => YTreeStore::ancient()['version'] ?? null,
            // Since level 12: the administrator has switched on the look-up on WikiTree.
            'wikitree' => $this->wikiTreeEnabled(),
            'providers' => self::PROVIDERS,
            'testTypes' => Dna\GedcomWriter::TEST_TYPES,
            'restrictions' => Dna\GedcomWriter::RESTRICTIONS,
        ]);
    }

    /**
     * The inheritance line of an individual, as the chart shows it. Since level 3.
     * ?xref=I1&line=y|mt|x&direction=ancestors|descendants&generations=8
     */
    public function getApiLinesAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->api($request, function () use ($request): array {
            $individual = $this->apiIndividual($request);
            $query      = $request->getQueryParams();

            $line      = is_string($query['line'] ?? null) ? $query['line'] : Lines::X;
            $direction = is_string($query['direction'] ?? null) ? $query['direction'] : self::DIRECTION_ANCESTORS;

            if (!in_array($line, [Lines::Y, Lines::MT, Lines::X], true) || !in_array($direction, [self::DIRECTION_ANCESTORS, self::DIRECTION_DESCENDANTS], true)) {
                throw new RuntimeException('parameter-invalid', 400);
            }

            // The number of possible X ancestors grows with every generation, the other lines have one per generation.
            $maximum     = $line === Lines::X ? 12 : 30;
            $generations = is_numeric($query['generations'] ?? null) ? (int) $query['generations'] : self::DEFAULT_GENERATIONS;
            $generations = max(1, min($maximum, $generations));

            $pedigree = new WebtreesPedigree($individual->tree());
            $rules    = new Lines($pedigree);
            $sex      = WebtreesPedigree::sexOf($individual);

            $person = static function (string $xref) use ($pedigree): array {
                $individual = $pedigree->individual($xref);

                return [
                    'xref'    => $xref,
                    'private' => !$individual instanceof Individual || !$individual->canShow(),
                    'sex'     => $pedigree->sex($xref),
                ];
            };

            $answer = [
                'root'        => $individual->xref(),
                'line'        => $line,
                'direction'   => $direction,
                'generations' => $generations,
            ];

            if ($direction === self::DIRECTION_ANCESTORS) {
                $list = [];

                foreach ($rules->ancestors($individual->xref(), $line, $generations) as $generation => $entries) {
                    $list[] = [
                        'generation' => $generation,
                        'possible'   => Lines::possibleAncestors($line, $sex, $generation),
                        'people'     => array_map(static fn (Inheritance\AncestorEntry $entry): array => $person($entry->id) + [
                            'sosa'    => $entry->sosa,
                            'carrier' => $entry->carrier,
                            'stop'    => $entry->stop,
                        ], $entries),
                    ];
                }

                return $answer + ['generationsList' => $list];
            }

            $node = static function (Inheritance\DescendantNode $descendant) use (&$node, $person): array {
                return $person($descendant->id) + [
                    'carrier'  => $descendant->carrier,
                    'passesOn' => $descendant->passesOn,
                    'stop'     => $descendant->stop,
                    'children' => array_map($node, $descendant->children),
                ];
            };

            $tree = $rules->descendants($individual->xref(), $line, $generations);

            return $answer + ['count' => $tree->count(), 'tree' => $node($tree)];
        });
    }

    /**
     * Everything the tab "DNA" shows for an individual. ?xref=I1
     */
    public function getApiPersonAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->api($request, function () use ($request): array {
            $individual = $this->apiIndividual($request);
            $tree       = $individual->tree();
            $reader     = new DnaReader($tree);
            $y_line     = YTreeStore::line();
            $can_edit   = $individual->canEdit();

            $own = array_values(array_filter(
                $reader->entries($individual),
                static fn (DnaEntry $entry): bool => $entry->kind !== Classifier::MATCH
            ));

            $lines = [];

            foreach ([Lines::Y => $y_line, Lines::MT => YTreeStore::mtLine()] as $line => $check) {
                $same   = $reader->entriesOnSameLine($individual, $line);
                $mine   = array_values(array_filter($own, static fn (DnaEntry $entry): bool => $line === Lines::Y ? $entry->isOnYLine() : $entry->isOnMtLine()));
                $values = array_map(static fn (DnaEntry $entry): string => $entry->value(), [...$mine, ...$same]);

                $lines[$line] = [
                    'entries'       => array_map(fn (DnaEntry $entry): array => $this->apiEntry($entry, $y_line, false), $same),
                    'contradiction' => $check->contradiction($values),
                ];
            }

            return [
                'xref'        => $individual->xref(),
                'canEdit'     => $can_edit,
                'entries'     => array_map(fn (DnaEntry $entry): array => $this->apiEntry($entry, $y_line, $can_edit), $own),
                'lines'       => $lines,
                'matches'     => array_map(fn (MatchView $match): array => $this->apiMatch($match, $can_edit), $reader->matches($individual)),
                'unprotected' => Auth::isManager($tree) ? count($reader->unprotectedEntries()) : null,
                // Since level 13: the genetic distance of the Y-STR result to the other men with one, closest first.
                'yStr'        => array_map(static fn (array $row): array => [
                    'xref'        => $row['individual']->xref(),
                    'level'       => $row['level'],
                    'distance'    => $row['distance'],
                    'limit'       => $row['limit'],
                    'markers'     => $row['markers'],
                    'distanceAll' => $row['distance_all'],
                    'sameLine'    => $row['same_line'],
                ], $reader->yStrComparisons($individual)),
                // Since level 12: the WikiTree ID, if the look-up is on and the user is a member; then ApiWikiTree answers.
                'wikiTreeId'  => $this->wikiTreeId($individual),
            ];
        });
    }

    /**
     * The ancient samples nearest to the paternal and the maternal line of an individual. Since level 14. ?xref=I1
     */
    public function getApiAncientAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->api($request, function () use ($request): array {
            $individual = $this->apiIndividual($request);
            $lines      = [];
            $status     = [];

            foreach ($this->ancientResult($individual) as $line => $result) {
                // Since level 14: null unless status is "ok"; statusOf* gives the reason.
                $status[$line] = $result['status'];
                $lines[$line]  = $result['status'] !== 'ok' ? null : [
                    'haplogroup' => $result['haplogroup'],
                    'from'       => $result['from']->xref(),
                    'calculated' => $result['calculated'],
                    'contradiction' => $result['contradiction'],
                    'shared'     => $result['shared'],
                    'tmrca'      => $result['age']['tmrca'] ?? null,
                    'count'      => $result['closest']['count'],
                    'below'      => $result['closest']['below'],
                    'samples'    => array_map(static fn (array $sample): array => [
                        'id'          => $sample['id'],
                        'haplogroup'  => $sample[$line === Lines::Y ? 'y' : 'mt'],
                        'date'        => $sample['date'],
                        'dateBp'      => is_numeric($sample['date_bp']) ? (int) $sample['date_bp'] : null,
                        'locality'    => $sample['locality'],
                        'country'     => $sample['country'],
                        'latitude'    => is_numeric($sample['latitude']) ? (float) $sample['latitude'] : null,
                        'longitude'   => is_numeric($sample['longitude']) ? (float) $sample['longitude'] : null,
                        'publication' => $sample['publication'],
                        'doi'         => $sample['doi'],
                    ], $result['closest']['samples']),
                ];
            }

            return ['xref' => $individual->xref(), 'version' => YTreeStore::ancient()['version'] ?? null, 'lines' => $lines, 'status' => $status];
        });
    }

    /**
     * The DNA tests that WikiTree connects to an individual. Since level 12. ?xref=I1
     *
     * Asks WikiTree on every call and stores nothing, as the rules of WikiTree require; call it only when the user
     * asks for it (a tap), not when a page opens. Members only, and only if the administrator has switched it on.
     * Who took a test, kit numbers and GEDmatch IDs are not passed on.
     */
    public function getApiWikiTreeAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->api($request, function () use ($request): array {
            $individual = $this->apiIndividual($request);

            if (!Auth::isMember($individual->tree())) {
                throw new RuntimeException(Auth::check() ? 'not-member' : 'not-logged-in', 403);
            }

            if (!$this->wikiTreeEnabled()) {
                throw new RuntimeException('wikitree-off', 403);
            }

            $id = $this->wikiTreeId($individual);

            if ($id === null) {
                throw new RuntimeException('no-wikitree-id', 404);
            }

            $result      = $this->wikiTreeResult($individual, $id);
            $connections = $result['connections'];

            return [
                'xref'          => $individual->xref(),
                'wikiTreeId'    => $id,
                'url'           => $result['url'],
                // null, or "not-found" (WikiTree does not know the ID), "unreachable", "unreadable".
                'wikiTreeError' => $connections->error,
                'counts'        => $connections->counts,
                'yHaplogroups'  => $connections->y_haplogroups,
                'mtHaplogroups' => $connections->mt_haplogroups,
                // As in ApiPerson: null if nothing contradicts; compared* says whether there was anything to compare.
                'yContradiction'  => $result['y_contradiction'],
                'mtContradiction' => $result['mt_contradiction'],
                'comparedY'       => $result['compared_y'],
                'comparedMt'      => $result['compared_mt'],
            ];
        });
    }

    /**
     * Who could take a test for the Y-DNA and the mtDNA line of an individual. ?xref=I1
     */
    public function getApiTestersAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->api($request, function () use ($request): array {
            $individual = $this->apiIndividual($request);
            $lines      = [];

            foreach ((new DnaReader($individual->tree()))->testers($individual, self::MAXIMUM_GENERATIONS) as $line => $data) {
                $ancestor = $data['ancestor'];

                $lines[$line] = [
                    'earliestAncestor' => $ancestor instanceof Individual && $ancestor->canShowName() ? $ancestor->xref() : null,
                    'onLine'           => $data['total'],
                    'living'           => array_map(static fn (array $row): array => ['xref' => $row[0]->xref(), 'hasEntry' => $row[1]], $data['living']),
                ];
            }

            return ['xref' => $individual->xref(), 'lines' => $lines];
        });
    }

    /**
     * How much of the autosomal DNA of an individual their tested descendants cover, and whose test would add
     * most. Since level 4. ?xref=I1
     */
    public function getApiCoverageAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->api($request, function () use ($request): array {
            $individual = $this->apiIndividual($request);
            $data       = (new DnaReader($individual->tree()))->coverage($individual, self::COVERAGE_GENERATIONS);

            return [
                'xref'        => $individual->xref(),
                'generations' => self::COVERAGE_GENERATIONS,
                'coverage'    => round($data['coverage'], 4),
                // The individual has a test or a match of their own, so the coverage is 1. Since level 8.
                'selfTested'  => $data['self_tested'],
                'descendants' => $data['descendants'],
                'tested'      => array_map(static fn (Individual $tested): string => $tested->xref(), $data['tested']),
                'candidates'  => array_map(static fn (array $row): array => ['xref' => $row[0]->xref(), 'gain' => round($row[1], 4)], $data['candidates']),
            ];
        });
    }

    /**
     * The links between child and parent among the ancestors of an individual, with the matches that
     * support each. Since level 5. ?xref=I1
     */
    public function getApiEvidenceAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->api($request, function () use ($request): array {
            $individual = $this->apiIndividual($request);
            $links      = [];

            foreach ((new DnaReader($individual->tree()))->evidence($individual, self::EVIDENCE_GENERATIONS) as $row) {
                $links[] = [
                    'generation' => $row['generation'],
                    'child'      => $row['child']->xref(),
                    'parent'     => $row['parent']->xref(),
                    'supported'  => $row['matches'] !== [],
                    'matches'    => array_map(static fn (MatchView $match): array => [
                        'recordedAt'   => $match->entry->individual->xref(),
                        'factId'       => $match->entry->fact->id(),
                        'other'        => $match->other?->xref(),
                        'cm'           => $match->data->cm,
                        'relationship' => $match->kinship?->code(),
                    ], $row['matches']),
                ];
            }

            return [
                'xref'        => $individual->xref(),
                'generations' => self::EVIDENCE_GENERATIONS,
                'rule'        => 'wikitree-single-match',
                'links'       => $links,
            ];
        });
    }

    /**
     * The matches of an individual in groups of people who also match each other (Leeds method), and the
     * regions that the individual and two matches all share. Since level 6. ?xref=I1
     * The regions carry positions, so they are null unless the user is a member of the tree.
     */
    public function getApiClustersAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->api($request, function () use ($request): array {
            $individual = $this->apiIndividual($request);
            $reader     = new DnaReader($individual->tree());
            $data       = $reader->clusters($individual);
            $triangles  = null;

            if (Auth::isMember($individual->tree())) {
                $found     = $reader->triangulations($individual);
                $triangles = [
                    'minimumCm'  => Triangulation::MINIMUM,
                    'minimumCmX' => Triangulation::MINIMUM_X,
                    'build'      => ChromosomeMap::BUILD,
                    'unchecked'  => $found['unchecked'],
                    'groups'     => array_map(static fn (array $row): array => [
                        'members'     => [$individual->xref(), $row['first']->xref(), $row['second']->xref()],
                        'independent' => $row['independent'],
                        'regions'     => $row['regions'],
                    ], $found['rows']),
                ];
            }

            return [
                'xref'      => $individual->xref(),
                'method'    => 'leeds',
                'minimumCm' => Clusters::MINIMUM,
                'maximumCm' => Clusters::MAXIMUM,
                'pairs'     => $data['pairs'],
                'matches'   => array_map(static fn (array $row): array => [
                    'other'   => $row['individual']?->xref(),
                    // In the tree, but the user may not see who it is.
                    'private' => $row['individual'] === null && $row['name'] === '',
                    'name'    => $row['name'] === '' ? null : $row['name'],
                    'cm'      => $row['cm'],
                    'inRange' => $row['core'],
                    'groups'  => $row['groups'],
                ], $data['matches']),
                'groups' => array_map(static fn (array $group): array => [
                    'size'  => count($group['members']),
                    'added' => count($group['added']),
                ], $data['groups']),
                // Most of the members of the first group are in the second as well.
                'overlaps'           => $data['overlaps'],
                'unknownSharedNames' => $data['unknown'],
                'triangulation'      => $triangles,
            ];
        });
    }

    /**
     * Where somebody outside the tree could hang, from the matches recorded under their name. Since level 10.
     * ?xref= an individual the user may see (as for the page), name=, optional below=
     */
    public function getApiPlacementAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->api($request, function () use ($request): array {
            $individual     = $this->apiIndividual($request);
            [$name, $below] = $this->placementParameters($request);

            if ($name === '') {
                throw new RuntimeException('name-missing', 400);
            }

            $reader = new DnaReader($individual->tree());
            $data   = $reader->placement($name, $below);
            $xref   = static function (string $id) use ($reader): string|null {
                $person = $reader->pedigree()->individual($id);

                return $person instanceof Individual && $person->canShowName() ? $id : null;
            };

            $groups = [];

            foreach ($data['result']['groups'] ?? [] as $group) {
                $relationships = [];

                foreach ($group['relationships'] as $tested => $r) {
                    $relationships[] = [
                        'tested' => (string) $tested,
                        'code'   => $r['code'],
                        'text'   => $r['code'] === null ? null : RelationshipLabel::of($r['code']),
                        'up'     => $r['up'],
                        'down'   => $r['down'],
                        'half'   => $r['half'],
                    ];
                }

                $groups[] = [
                    'ratio'         => round($group['ratio'], 2),
                    // anchor is null for an individual whose name the user may not see
                    'places'        => array_map(static fn (array $h): array => ['anchor' => $xref($h['anchor']), 'down' => $h['down'], 'withPartner' => $h['partner'] !== null, 'partner' => $h['partner'] === null ? null : $xref($h['partner'])], $group['hypotheses']),
                    'relationships' => $relationships,
                ];
            }

            return [
                'name'     => $name,
                'below'    => $below,
                'method'   => 'product-of-likelihoods',
                'model'    => 'ersa-recent-ancestry',
                'used'     => $data['result']['used'] ?? [],
                'dropped'  => $data['result']['dropped'] ?? [],
                'siblings' => $data['result']['siblings'] ?? false,
                'without'  => array_map(static fn (MatchView $match): string => $match->entry->individual->xref(), $data['without']),
                'groups'   => $groups,
            ];
        });
    }

    /**
     * Everything the list "DNA" shows for a tree.
     */
    public function getApiOverviewAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->api($request, function () use ($request): array {
            $tree       = $this->apiTree($request);
            $reader     = new DnaReader($tree);
            $y_line     = YTreeStore::line();
            $is_manager = Auth::isManager($tree);
            $lines      = [];

            foreach ([Lines::Y => $y_line, Lines::MT => YTreeStore::mtLine()] as $line => $check) {
                $lines[$line] = [];

                foreach ($reader->entriesByLine($line) as $xref => $group) {
                    $ancestor = $xref === '' ? null : $reader->pedigree()->individual((string) $xref);

                    $lines[$line][] = [
                        'earliestAncestor' => $ancestor instanceof Individual && $ancestor->canShowName() ? $ancestor->xref() : null,
                        // Y-DNA recorded for a woman is on no Y line.
                        'onLine'           => $xref !== '',
                        'entries'          => array_map(fn (DnaEntry $entry): array => $this->apiEntry($entry, $y_line, $is_manager), $group),
                        'contradiction'    => $check->contradiction(array_map(static fn (DnaEntry $entry): string => $entry->value(), $group)),
                    ];
                }
            }

            $entries = array_values(array_filter($reader->allEntries(), static fn (DnaEntry $entry): bool => $entry->kind !== Classifier::MATCH));

            return [
                'tree'        => $tree->name(),
                'lines'       => $lines,
                'matches'     => array_map(fn (MatchView $match): array => $this->apiMatch($match, $is_manager), $reader->allMatches()),
                'entries'     => array_map(fn (DnaEntry $entry): array => $this->apiEntry($entry, $y_line, $is_manager), $entries),
                'unprotected' => $is_manager ? count($reader->unprotectedEntries()) : null,
            ];
        });
    }

    /**
     * The chromosome map of an individual: the image as SVG, the legend and the overlaps. ?xref=I1
     * As on the page: never for visitors.
     */
    public function getApiChromosomesAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->api($request, function () use ($request): array {
            $individual = $this->apiIndividual($request);

            if (!Auth::isMember($individual->tree())) {
                throw new RuntimeException(Auth::check() ? 'not-member' : 'not-logged-in', 403);
            }

            $data   = $this->chromosomeData($individual);
            $legend = [];

            foreach ($data['legend'] as $entry) {
                $legend[] = [
                    'colour'          => $entry['colour'],
                    'commonAncestors' => array_map(static fn (Individual $ancestor): string => $ancestor->xref(), $entry['ancestors']),
                    'matches'         => array_values(array_unique(array_filter($entry['xrefs'] ?? []))),
                ];
            }

            return [
                'xref'     => $individual->xref(),
                'build'    => $data['build'],
                'svg'      => $data['svg'],
                'legend'   => $legend,
                'coverage' => $data['coverage'],
                'overlaps' => array_map(static fn (array $overlap): array => [
                    'chromosome' => $overlap['chromosome'],
                    'start'      => $overlap['start'],
                    'end'        => $overlap['end'],
                    'first'      => $overlap['first'],
                    'second'     => $overlap['second'],
                ], $data['overlaps']),
                'overlapsLeftOut'        => $data['left_out'],
                'matchesWithoutSegments' => $data['without'],
            ];
        });
    }

    /**
     * Add a DNA test, with a haplogroup for Y-DNA and mtDNA. ?xref=I1, fields as in the form of the module:
     * test_type, provider, date, haplogroup, note, restriction (optional).
     */
    public function postApiAddTestAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->api($request, function () use ($request): array {
            $individual = $this->apiEditable($request);
            $error      = $this->saveTest($individual, (array) $request->getParsedBody());

            if ($error !== null) {
                throw new RuntimeException($error, 400);
            }

            return ['xref' => $individual->xref()];
        });
    }

    /**
     * Add a DNA match. ?xref=I1, fields as in the form of the module: other (XREF) or name, cm, segments, longest,
     * provider, date, note, table (segments of one match), restriction (optional).
     */
    public function postApiAddMatchAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->api($request, function () use ($request): array {
            $individual = $this->apiEditable($request);
            $error      = $this->saveMatch($individual, (array) $request->getParsedBody());

            if ($error !== null) {
                throw new RuntimeException($error, 400);
            }

            return ['xref' => $individual->xref()];
        });
    }

    /**
     * @param callable():array<string,mixed> $answer
     */
    private function api(ServerRequestInterface $request, callable $answer): ResponseInterface
    {
        try {
            // A tag that webtrees does not have (de-DE, nonsense) must not fail: the nearest language is taken,
            // and without one the language of the session stays.
            $wanted   = $request->getQueryParams()['lang'] ?? '';
            $language = is_string($wanted) && $wanted !== '' ? Language::match($wanted, $this->activeLanguageTags()) : null;

            if ($language !== null && $language !== I18N::languageTag()) {
                I18N::init($language);
            }

            $data = ['ok' => true, 'level' => self::API_LEVEL] + $answer();
        } catch (RuntimeException $exception) {
            $status = $exception->getCode() >= 400 ? $exception->getCode() : 500;
            $data   = ['ok' => false, 'level' => self::API_LEVEL, 'error' => $status === 500 ? 'server-error' : $exception->getMessage(), 'status' => $status];
        } catch (Throwable) {
            $data = ['ok' => false, 'level' => self::API_LEVEL, 'error' => 'server-error', 'status' => 500];
        }

        return response($data, headers: ['Cache-Control' => 'private, no-store']);
    }

    /**
     * @return list<string>
     */
    private function activeLanguageTags(): array
    {
        // webtrees 2.3 lists the languages by tag, webtrees 2.2 as locales.
        if (method_exists(I18N::class, 'activeLanguages')) {
            return array_map(strval(...), array_keys(I18N::activeLanguages()));
        }

        return array_values(array_map(static fn ($locale): string => $locale->languageTag(), I18N::activeLocales()));
    }

    private function apiTree(ServerRequestInterface $request): Tree
    {
        try {
            return Validator::attributes($request)->tree();
        } catch (Throwable) {
            throw new RuntimeException('tree-not-found', 404);
        }
    }

    private function apiIndividual(ServerRequestInterface $request): Individual
    {
        $tree       = $this->apiTree($request);
        $xref       = Validator::queryParams($request)->string('xref', '');
        $individual = preg_match('/^[A-Za-z0-9:_.-]{1,20}$/', $xref) === 1 ? Registry::individualFactory()->make($xref, $tree) : null;

        if (!$individual instanceof Individual || !$individual->canShow()) {
            throw new RuntimeException('individual-not-found', 404);
        }

        return $individual;
    }

    private function apiEditable(ServerRequestInterface $request): Individual
    {
        $individual = $this->apiIndividual($request);

        if (!$individual->canEdit()) {
            throw new RuntimeException(Auth::check() ? 'not-editor' : 'not-logged-in', 403);
        }

        return $individual;
    }

    /**
     * @return array<string,mixed>
     */
    private function apiEntry(DnaEntry $entry, YLine $y_line, bool $with_restriction): array
    {
        // Since level 11 also for a list of mtDNA mutations; "match" is then the agreement in percent.
        $calculated = $entry->isOnYLine() ? $y_line->calculated($entry->value()) : ($entry->isOnMtLine() ? YTreeStore::mtLine()->calculated($entry->value()) : null);

        $data = [
            'xref'       => $entry->individual->xref(),
            'factId'     => $entry->fact->id(),
            'kind'       => $entry->kind,
            'value'      => $entry->value(),
            'type'       => $entry->type(),
            'provider'   => $entry->provider(),
            'date'       => $entry->dateGedcom(),
            'calculated' => $calculated instanceof YCladeResult ? [
                'clade'   => $calculated->clade,
                'lineage' => $calculated->lineage,
                'tree'    => 'YFull ' . $calculated->version,
                'tie'     => $calculated->tie,
                'unknown' => $calculated->unknown,
                'match'   => $entry->isOnMtLine() ? $calculated->score : null,
            ] : null,
        ];

        // Y-STR results read: markers as FamilyTreeDNA counts them, the largest complete panel, the values. Since level 13.
        if ($entry->kind === Dna\Classifier::Y_STR) {
            $str         = YStr::parse($entry->value());
            $data['str'] = $str === null ? null : ['markers' => $str->count(), 'level' => $str->level(), 'values' => $str->markers];
        }

        // The age of the haplogroup in the YFull tree, years before present. Since level 13; the ranges need the trees
        // fetched with 0.22.0 or later.
        $data['age'] = $entry->isOnYLine() || $entry->isOnMtLine() ? YTreeStore::age($entry->value(), $entry->isOnMtLine()) : null;

        // Pages on other websites about the haplogroup. Since level 2.
        $links = $entry->isOnYLine()
            ? ExternalLinks::yHaplogroup($calculated?->clade ?? $entry->value(), $calculated !== null)
            : ($entry->isOnMtLine() ? ExternalLinks::mtHaplogroup($calculated?->clade ?? $entry->value()) : []);

        $data['links'] = array_map(static fn (string $site, string $url): array => ['site' => $site, 'url' => $url], array_keys($links), $links);

        // How an entry is restricted is for those who can change it.
        if ($with_restriction) {
            $data['restriction'] = $entry->restriction();
        }

        return $data;
    }

    /**
     * @return array<string,mixed>
     */
    private function apiMatch(MatchView $match, bool $with_restriction): array
    {
        $kinship  = $match->kinship;
        $code     = $kinship?->code();
        $range    = $code === null || $kinship === null || $kinship->multiple ? null : SharedCm::range($code);
        $outside  = $range !== null && $match->data->cm !== null ? !SharedCm::isWithinRange((string) $code, $match->data->cm) : null;
        $warnings = [];
        $estimate = $match->estimate();

        if ($estimate !== null && $estimate['conflict']) {
            $warnings[] = self::WARNING_UNLIKELY;
        }

        if ($with_restriction && !$match->entry->hasRestriction()) {
            $warnings[] = self::WARNING_UNRESTRICTED;
        }

        if ($outside === true) {
            $warnings[] = self::WARNING_OUTSIDE_RANGE;
        }

        if ($kinship !== null && $kinship->multiple) {
            $warnings[] = self::WARNING_MULTIPLE;
        } elseif ($kinship !== null && $kinship->distant) {
            $warnings[] = self::WARNING_DISTANT;
        }

        if (($match->data->onX ?? 0) > 0 && $match->commonX === []) {
            $warnings[] = self::WARNING_X_NO_ANCESTOR;
        }

        $data = [
            'recordedAt' => $match->entry->individual->xref(),
            'factId'     => $match->entry->fact->id(),
            'other'      => $match->other?->xref(),
            // In the tree, but the user may not see who it is.
            'private'    => $match->other === null && $match->data->xref !== null,
            // Only for a match with somebody who is not in the tree.
            'name'       => $match->data->xref === null ? $match->data->name : null,
            'cm'         => $match->data->cm,
            'segments'   => $match->data->segments,
            'longest'    => $match->data->longest,
            'segmentsOnX' => $match->data->onX,
            'hasSegmentTable' => $match->data->positions !== [],
            'provider'   => $match->entry->provider(),
            'date'       => $match->entry->dateGedcom(),
            'relationship' => $kinship === null ? null : [
                'code'     => $code,
                'text'     => $match->relationship !== '' ? $match->relationship : ($code === null ? I18N::translate('Direct line') : RelationshipLabel::of($code)),
                'half'     => $kinship->half,
                'multiple' => $kinship->multiple,
                'distant'  => $kinship->distant,
            ],
            'commonAncestors' => array_map(static fn (Individual $ancestor): string => $ancestor->xref(), $match->commonAncestors),
            'usual'           => $range,
            'outsideRange'    => $outside,
            // For a match without a relationship in the tree: the relationships for which this amount was reported.
            'candidates'      => array_map(static fn (string $candidate): array => ['code' => $candidate, 'text' => RelationshipLabel::of($candidate)], array_slice($match->candidates, 0, 8)),
            'x' => $match->commonX === null ? null : [
                'possible'              => $match->commonX !== [],
                'nearestCommonAncestor' => $match->commonX === [] ? null : $match->commonX[0]->xref(),
            ],
            'warnings' => $warnings,
            // The tool for the Shared cM Project at DNA Painter with this amount. Since level 2.
            'sharedCmUrl' => $match->data->cm === null ? null : ExternalLinks::sharedCm($match->data->cm),
            // Other matches who also match this match, as recorded: an XREF or a name. Since level 6.
            'sharedMatches' => $match->data->shared,
            // How likely each degree of relationship is for these figures (model of Huff et al. 2011). Since level 7.
            'estimate' => $estimate === null ? null : [
                'model'      => 'ersa-recent-ancestry',
                'segments'   => $estimate['segments'],
                'cm'         => round($estimate['total'], 1),
                'threshold'  => $estimate['threshold'],
                'degrees'    => array_map(static fn (int $degree, float $probability): array => [
                    'degree'      => $degree,
                    'orMore'      => $degree === Estimate::MAXIMUM_DEGREE,
                    'probability' => round($probability, 4),
                ], array_keys($estimate['degrees']), array_values($estimate['degrees'])),
                'treeDegree' => $estimate['treeDegree'],
                // n in "1 : n" against the most likely degree, as Gramps Web shows it. Since level 9.
                'treeRatio'  => $estimate['ratio'],
                // Since level 10: share of the chromosomes 1 to 22 covered by the segments (null without positions),
                // and what degree 1 stands for: parent-child or full-siblings (null if degree 1 is not listed).
                'coverage'    => $estimate['coverage'] === null ? null : round($estimate['coverage'], 3),
                'firstDegree' => $estimate['firstDegree'],
                'conflict'   => $estimate['conflict'],
            ],
        ];

        if ($with_restriction) {
            $data['restriction'] = $match->entry->restriction();
        }

        return $data;
    }
}
