<?php

declare(strict_types=1);

namespace Dna4Webtrees;

use Dna4Webtrees\Dna\ChromosomeMap;
use Dna4Webtrees\Dna\Classifier;
use Dna4Webtrees\Dna\Clusters;
use Dna4Webtrees\Dna\DnaEntry;
use Dna4Webtrees\Dna\DnaReader;
use Dna4Webtrees\Dna\GedcomWriter;
use Dna4Webtrees\Dna\MatchData;
use Dna4Webtrees\Dna\MatchList;
use Dna4Webtrees\Dna\SegmentTable;
use Dna4Webtrees\Dna\Triangulation;
use Dna4Webtrees\Haplo\AncientSamples;
use Dna4Webtrees\Haplo\MtReference;
use Dna4Webtrees\Haplo\YClade;
use Dna4Webtrees\Haplo\YStr;
use Dna4Webtrees\Inheritance\Kinship;
use Dna4Webtrees\Inheritance\Lines;
use Dna4Webtrees\WikiTree\DnaConnections;
use Dna4Webtrees\WikiTree\WikiTreeId;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\FlashMessages;
use Fisharebest\Webtrees\Http\Exceptions\HttpNotFoundException;
use Fisharebest\Webtrees\Http\RequestHandlers\ModuleAction;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Menu;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleChartInterface;
use Fisharebest\Webtrees\Module\ModuleChartTrait;
use Fisharebest\Webtrees\Module\ModuleConfigInterface;
use Fisharebest\Webtrees\Module\ModuleConfigTrait;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use Fisharebest\Webtrees\Module\ModuleListInterface;
use Fisharebest\Webtrees\Module\ModuleListTrait;
use Fisharebest\Webtrees\Module\ModuleTabInterface;
use Fisharebest\Webtrees\Module\ModuleTabTrait;
use Fisharebest\Webtrees\Module\RelationshipsChartModule;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\ModuleService;
use Fisharebest\Webtrees\Services\SearchService;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Fisharebest\Webtrees\View;
use Fisharebest\Webtrees\Webtrees;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

use function redirect;
use function route;
use function view;

class Dna4WebtreesModule extends AbstractModule implements
    ModuleCustomInterface,
    ModuleChartInterface,
    ModuleTabInterface,
    ModuleListInterface,
    ModuleConfigInterface
{
    use ModuleCustomTrait;
    use ModuleChartTrait;
    use ModuleTabTrait;
    use ModuleListTrait;
    use ModuleConfigTrait;
    use ApiActions;

    public const VERSION = '0.23.1';

    private const PREFERENCE_WIKITREE = 'wikitree';

    // Providers offered in the form. Anything else can be typed in.
    public const PROVIDERS = ['AncestryDNA', '23andMe', 'MyHeritage', 'FamilyTreeDNA', 'Living DNA', 'YSEQ'];

    public const DIRECTION_ANCESTORS   = 'ancestors';
    public const DIRECTION_DESCENDANTS = 'descendants';

    public const DEFAULT_GENERATIONS = 8;
    public const MINIMUM_GENERATIONS = 1;
    public const MAXIMUM_GENERATIONS = 20;

    public function title(): string
    {
        /* I18N: Name of a module */
        return I18N::translate('DNA');
    }

    public function description(): string
    {
        /* I18N: Description of the module */
        return I18N::translate('Inheritance lines for Y-DNA, mitochondrial DNA and X-DNA, and DNA tests of individuals.');
    }

    public function customModuleAuthorName(): string
    {
        return 'Thomas Bugge';
    }

    public function customModuleVersion(): string
    {
        return self::VERSION;
    }

    public function customModuleLatestVersionUrl(): string
    {
        return 'https://raw.githubusercontent.com/thobgg/dna4webtrees/main/latest-version.txt';
    }

    public function customModuleSupportUrl(): string
    {
        return 'https://github.com/thobgg/dna4webtrees/issues';
    }

    /**
     * Privacy information for the privacy policy of hh_legal_notice; that module calls this method if it exists.
     *
     * @return array<string,mixed>
     */
    public function privacyNotices(): array
    {
        return PrivacyNotices::build(static fn (string $text): string => I18N::translate($text), $this->wikiTreeEnabled());
    }

    public function resourcesFolder(): string
    {
        return dirname(__DIR__) . '/resources/';
    }

    /**
     * @return array<string,string>
     */
    public function customTranslations(string $language): array
    {
        foreach ([$language, substr($language, 0, 2)] as $code) {
            $file = $this->resourcesFolder() . 'lang/' . $code . '.php';

            if (preg_match('/^[A-Za-z-]+$/', $code) === 1 && is_file($file)) {
                return require $file;
            }
        }

        return [];
    }

    public function boot(): void
    {
        View::registerNamespace($this->name(), $this->resourcesFolder() . 'views/');
    }

    public function chartMenu(Individual $individual): Menu
    {
        return new Menu(
            I18N::translate('DNA inheritance lines'),
            $this->chartUrl($individual),
            $this->chartMenuClass(),
            $this->chartUrlAttributes()
        );
    }

    public function chartMenuClass(): string
    {
        return 'menu-chart-ancestry';
    }

    public function chartBoxMenu(Individual $individual): Menu|null
    {
        return $this->chartMenu($individual);
    }

    public function chartTitle(Individual $individual): string
    {
        /* I18N: %s is an individual’s name */
        return I18N::translate('DNA inheritance lines of %s', $individual->fullName());
    }


    // ------------------------------------------------------------------
    // Tab on the page of an individual
    // ------------------------------------------------------------------

    public function tabTitle(): string
    {
        return I18N::translate('DNA');
    }

    public function defaultTabOrder(): int
    {
        return 90;
    }

    public function canLoadAjax(): bool
    {
        return true;
    }

    public function hasTabContent(Individual $individual): bool
    {
        $reader = new DnaReader($individual->tree());

        return $individual->canEdit()
            || $reader->entries($individual) !== []
            || (Auth::isMember($individual->tree()) && $reader->treeHasDna())
            || $this->wikiTreeId($individual) !== null;
    }

    public function isGrayedOut(Individual $individual): bool
    {
        return (new DnaReader($individual->tree()))->entries($individual) === [];
    }

    public function getTabContent(Individual $individual): string
    {
        $tree   = $individual->tree();
        $reader = new DnaReader($tree);

        $own = array_values(array_filter(
            $reader->entries($individual),
            static fn (DnaEntry $entry): bool => $entry->kind !== Classifier::MATCH
        ));

        $is_manager = Auth::isManager($tree);

        return view($this->name() . '::tab', [
            'can_edit'    => $individual->canEdit(),
            'chart_url'   => $this->chartUrl($individual),
            'add_url'     => $this->actionUrl('AddTest', $tree, ['xref' => $individual->xref()]),
            'guard_url'   => $this->actionUrl('Guard', $tree),
            'individual'  => $individual,
            'is_manager'  => $is_manager,
            'own'         => $own,
            'y_line'      => YTreeStore::line(),
            'mt_line'     => YTreeStore::mtLine(),
            'matches'     => $reader->matches($individual),
            'match_url'   => $this->actionUrl('AddMatch', $tree, ['xref' => $individual->xref()]),
            'import_url'  => $this->actionUrl('ImportMatches', $tree, ['xref' => $individual->xref()]),
            'coverage_url' => $this->actionUrl('Coverage', $tree, ['xref' => $individual->xref()]),
            'evidence_url' => $this->actionUrl('Evidence', $tree, ['xref' => $individual->xref()]),
            'clusters_url' => $this->actionUrl('Clusters', $tree, ['xref' => $individual->xref()]),
            'placement_url' => fn (string $name): string => $this->actionUrl('Placement', $tree, ['xref' => $individual->xref(), 'name' => $name]),
            'testers_url' => $this->actionUrl('Testers', $tree, ['xref' => $individual->xref()]),
            'map_url'     => Auth::isMember($tree) ? $this->actionUrl('Chromosomes', $tree, ['xref' => $individual->xref()]) : '',
            'relationship_url' => fn (Individual $other): string => $this->relationshipUrl($individual, $other),
            'same_y'      => $reader->entriesOnSameLine($individual, Lines::Y),
            'same_mt'     => $reader->entriesOnSameLine($individual, Lines::MT),
            'y_str'       => $reader->yStrComparisons($individual),
            'unprotected' => $is_manager ? count($reader->unprotectedEntries()) : 0,
            'ancient_url' => YTreeStore::ancient() !== null ? $this->actionUrl('Ancient', $tree, ['xref' => $individual->xref()]) : '',
            'wikitree_url' => $this->wikiTreeId($individual) !== null ? $this->actionUrl('WikiTree', $tree, ['xref' => $individual->xref()]) : '',
        ]);
    }

    // ------------------------------------------------------------------
    // List: all DNA entries of a tree
    // ------------------------------------------------------------------

    public function listTitle(): string
    {
        return I18N::translate('DNA');
    }

    public function listMenuClass(): string
    {
        return 'menu-list-indi';
    }

    public function listIsEmpty(Tree $tree): bool
    {
        return !(new DnaReader($tree))->treeHasDna();
    }

    public function getListAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $user = Validator::attributes($request)->user();

        Auth::checkComponentAccess($this, ModuleListInterface::class, $tree, $user);

        $reader   = new DnaReader($tree);
        $pedigree = new WebtreesPedigree($tree);

        $entries = array_values(array_filter(
            $reader->allEntries(),
            static fn (DnaEntry $entry): bool => $entry->kind !== Classifier::MATCH
        ));

        $lines = [];

        foreach ([Lines::Y, Lines::MT] as $line) {
            foreach ($reader->entriesByLine($line) as $xref => $group) {
                $lines[$line][] = [
                    'ancestor' => $xref === '' ? null : $pedigree->individual((string) $xref),
                    'entries'  => $group,
                ];
            }
        }

        $is_manager = Auth::isManager($tree, $user);

        return $this->viewResponse($this->name() . '::list', [
            'entries'          => $entries,
            'guard_url'        => $this->actionUrl('Guard', $tree),
            'is_manager'       => $is_manager,
            'lines'            => $lines,
            'y_line'           => YTreeStore::line(),
            'mt_line'          => YTreeStore::mtLine(),
            'matches'          => $reader->allMatches(),
            'relationship_url' => fn (Individual $first, Individual $second): string => $this->relationshipUrl($first, $second),
            'title'            => I18N::translate('DNA') . ': ' . e($tree->title()),
            'tree'             => $tree,
            'unprotected'      => $is_manager ? count($reader->unprotectedEntries()) : 0,
        ]);
    }

    // ------------------------------------------------------------------
    // Form: add a DNA test
    // ------------------------------------------------------------------

    public function getAddTestAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree       = Validator::attributes($request)->tree();
        $individual = $this->editableIndividual($request, $tree);

        return $this->viewResponse($this->name() . '::add-test', [
            'individual'   => $individual,
            'providers'    => self::PROVIDERS,
            'restriction'  => GedcomWriter::defaultRestriction($individual->isDead()),
            'restrictions' => $this->restrictions(),
            'test_types'   => $this->testTypes(),
            'title'        => I18N::translate('Add a DNA test') . ': ' . $individual->fullName(),
            'tree'         => $tree,
        ]);
    }

    public function postAddTestAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree       = Validator::attributes($request)->tree();
        $individual = $this->editableIndividual($request, $tree);
        $error      = $this->saveTest($individual, (array) $request->getParsedBody());

        if ($error !== null) {
            FlashMessages::addMessage($this->errorText($error), 'danger');

            return redirect($this->actionUrl('AddTest', $tree, ['xref' => $individual->xref()]));
        }

        FlashMessages::addMessage(I18N::translate('The DNA test has been added.'), 'success');

        return redirect($individual->url());
    }

    /**
     * Add a test, and a haplogroup for Y-DNA and mtDNA. Used by the form and by the JSON route.
     *
     * @param array<mixed> $input Fields test_type, provider, provider_other, date, haplogroup, mutations, str, note,
     *                            restriction
     *
     * @return string|null An error code, or null if the entries were added
     */
    private function saveTest(Individual $individual, array $input): string|null
    {
        $text = static fn (string $key): string => is_string($input[$key] ?? null) ? $input[$key] : '';

        $test_type = $text('test_type');

        if (!in_array($test_type, GedcomWriter::TEST_TYPES, true)) {
            return 'test-type-unknown';
        }

        // Without a valid choice the entry gets the restriction of the rules: managers for the living, members otherwise.
        $restriction = $text('restriction');

        if (!in_array($restriction, GedcomWriter::RESTRICTIONS, true)) {
            $restriction = GedcomWriter::defaultRestriction($individual->isDead());
        }

        $provider = in_array($text('provider'), self::PROVIDERS, true) ? $text('provider') : $text('provider_other');

        if ($provider === '') {
            $provider = $text('provider');
        }

        // A list of mtDNA mutations is checked before anything is written.
        $mutations = null;

        if (trim($text('mutations')) !== '') {
            $parsed = MtReference::parse($text('mutations'));

            if ($test_type !== GedcomWriter::TEST_MT) {
                return 'mutations-only-mtdna';
            }

            if ($parsed === null || $parsed['variants'] === []) {
                return 'mutations-unreadable';
            }

            $mutations = MtReference::normalised($parsed['variants']);
        }

        // Y-STR results likewise.
        $str = null;

        if (trim($text('str')) !== '') {
            if ($test_type !== GedcomWriter::TEST_Y) {
                return 'str-only-ydna';
            }

            $str = YStr::parse($text('str'));

            if ($str === null) {
                return 'str-unreadable';
            }
        }

        $individual->createFact(GedcomWriter::test($test_type, $text('date'), $provider, $text('note'), $restriction), true);

        $haplogroup = $text('haplogroup');

        if ($mutations !== null) {
            $individual->createFact(GedcomWriter::mtMutations($mutations, $text('date'), $provider), true);

            // The haplogroup says nothing about health; it gets the restriction chosen for the other entries.
            if (trim($haplogroup) === '') {
                $haplogroup = YTreeStore::mtLine()->calculated($mutations)?->clade ?? '';
            }
        }

        if ($str !== null) {
            $individual->createFact(GedcomWriter::yStr($str->normalised(), $text('date'), $provider, $restriction), true);
        }

        $fact = GedcomWriter::haplogroup($test_type, $haplogroup, $text('date'), $provider, $restriction);

        if ($fact !== '') {
            $individual->createFact($fact, true);
        }

        return null;
    }

    // ------------------------------------------------------------------
    // Form: add a DNA match
    // ------------------------------------------------------------------

    public function getAddMatchAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree       = Validator::attributes($request)->tree();
        $individual = $this->editableIndividual($request, $tree);

        return $this->viewResponse($this->name() . '::add-match', [
            'individual'   => $individual,
            'providers'    => [...self::PROVIDERS, 'GEDmatch'],
            'restrictions' => $this->restrictions(),
            'title'        => I18N::translate('Add a DNA match') . ': ' . $individual->fullName(),
            'tree'         => $tree,
        ]);
    }

    public function postAddMatchAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree       = Validator::attributes($request)->tree();
        $individual = $this->editableIndividual($request, $tree);
        $error      = $this->saveMatch($individual, (array) $request->getParsedBody());

        if ($error !== null) {
            FlashMessages::addMessage($this->errorText($error), 'danger');

            return redirect($this->actionUrl('AddMatch', $tree, ['xref' => $individual->xref()]));
        }

        FlashMessages::addMessage(I18N::translate('The DNA match has been added.'), 'success');

        return redirect($individual->url());
    }

    /**
     * Add a match. Used by the form and by the JSON route.
     *
     * @param array<mixed> $input Fields other (XREF), name, cm, segments, longest, provider, provider_other, date,
     *                            note, table, shared, restriction
     *
     * @return string|null An error code, or null if the entry was added
     */
    private function saveMatch(Individual $individual, array $input): string|null
    {
        $text = static fn (string $key): string => is_string($input[$key] ?? null) ? $input[$key] : '';

        $cm       = $this->number($text('cm'));
        $segments = $this->number($text('segments'));
        $longest  = $this->number($text('longest'));
        $table    = null;

        if (trim($text('table')) !== '') {
            $table = SegmentTable::parse($text('table'));

            if ($table === null || $table->rows === []) {
                return 'table-unreadable';
            }

            if ($table->matches > 1) {
                return 'table-several-matches';
            }

            // The figures of the table are used where the form is empty.
            $cm       ??= $table->total;
            $segments ??= (float) $table->segments;
            $longest  ??= $table->longest;
        }

        $other = $text('other') === '' ? null : Registry::individualFactory()->make($text('other'), $individual->tree());

        if ($other instanceof Individual && (!$other->canShow() || $other->xref() === $individual->xref())) {
            $other = null;
        }

        if ($cm === null || $cm <= 0.0 || ($other === null && trim($text('name')) === '')) {
            return 'match-incomplete';
        }

        $restriction = $text('restriction');

        if (!in_array($restriction, GedcomWriter::RESTRICTIONS, true)) {
            // A match concerns two people: for managers only unless both are in the tree and dead.
            $restriction = GedcomWriter::defaultRestriction($individual->isDead() && $other instanceof Individual && $other->isDead());
        }

        $providers = [...self::PROVIDERS, 'GEDmatch'];
        $provider  = in_array($text('provider'), $providers, true) ? $text('provider') : $text('provider_other');

        if ($provider === '') {
            $provider = $text('provider');
        }

        $individual->createFact(MatchData::toGedcom(
            $cm,
            $other?->xref(),
            $text('name'),
            $segments === null ? null : (int) $segments,
            $longest,
            $text('date'),
            $provider,
            $text('note'),
            $restriction,
            $table,
            $text('shared')
        ), true);

        return null;
    }

    private function errorText(string $code): string
    {
        return match ($code) {
            'table-unreadable'      => I18N::translate('The table of segments could not be read. It needs one line per segment with chromosome, start, end and cM.'),
            'table-several-matches' => I18N::translate('The table contains segments of several matches. Paste only the lines of one match.'),
            'match-incomplete'      => I18N::translate('A match needs the shared cM and either an individual from the tree or a name.'),
            'mutations-unreadable'  => I18N::translate('The list of mutations could not be read. It needs positions with the base, for example 263G 315.1C 16519C, or with the ancestral base, for example A769G.'),
            'mutations-only-mtdna'  => I18N::translate('A list of mutations belongs to an mtDNA test.'),
            'str-unreadable'        => I18N::translate('The Y-STR results could not be read. They need marker names with values, for example DYS393=13, DYS390=24, DYS385=11-14, or the CSV file of FamilyTreeDNA.'),
            'str-only-ydna'         => I18N::translate('Y-STR results belong to a Y-DNA test.'),
            default                 => I18N::translate('The entry could not be saved.'),
        };
    }

    private function number(string $text): float|null
    {
        $text = str_replace(',', '.', trim($text));

        return preg_match('/^\d{1,5}(?:\.\d+)?$/', $text) === 1 ? (float) $text : null;
    }

    // ------------------------------------------------------------------
    // Import a list of matches
    // ------------------------------------------------------------------

    public function getImportMatchesAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree       = Validator::attributes($request)->tree();
        $individual = $this->editableIndividual($request, $tree);

        return $this->viewResponse($this->name() . '::import', [
            'date'       => '',
            'individual' => $individual,
            'list'       => '',
            'provider'   => '',
            'providers'  => [...self::PROVIDERS, 'GEDmatch'],
            'rows'       => null,
            'title'      => I18N::translate('Import a list of matches') . ': ' . $individual->fullName(),
            'tree'       => $tree,
        ]);
    }

    /**
     * Two steps. First the list is read and shown, with a proposal for each line who in the tree it could be.
     * Nothing is written. Then the lines the user has chosen are added.
     */
    public function postImportMatchesAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree       = Validator::attributes($request)->tree();
        $individual = $this->editableIndividual($request, $tree);
        $input      = (array) $request->getParsedBody();
        $text       = static fn (string $key): string => is_string($input[$key] ?? null) ? $input[$key] : '';
        $back       = $this->actionUrl('ImportMatches', $tree, ['xref' => $individual->xref()]);

        $matches = MatchList::parse($text('list'));

        if ($matches === null) {
            FlashMessages::addMessage(I18N::translate('The list could not be read. It needs a header line, a column with the name of the match and a column with the shared cM.'), 'danger');

            return redirect($back);
        }

        $providers = [...self::PROVIDERS, 'GEDmatch'];
        $provider  = in_array($text('provider'), $providers, true) ? $text('provider') : $text('provider_other');

        if ($text('step') !== 'save') {
            return $this->viewResponse($this->name() . '::import', [
                'date'       => $text('date'),
                'individual' => $individual,
                'list'       => $text('list'),
                'provider'   => $provider,
                'providers'  => $providers,
                'rows'       => $this->importRows($individual, $matches),
                'title'      => I18N::translate('Import a list of matches') . ': ' . $individual->fullName(),
                'tree'       => $tree,
            ]);
        }

        $choices = is_array($input['choice'] ?? null) ? $input['choice'] : [];
        $xrefs   = is_array($input['xref'] ?? null) ? $input['xref'] : [];
        $labels  = is_array($input['label'] ?? null) ? $input['label'] : [];
        $added   = 0;

        foreach ($matches as $index => $match) {
            $choice = is_string($choices[$index] ?? null) ? $choices[$index] : 'skip';

            if ($choice === 'skip') {
                continue;
            }

            $other = null;
            $name  = '';

            if ($choice === 'name') {
                $name = is_string($labels[$index] ?? null) ? trim($labels[$index]) : '';
            } else {
                $xref  = $choice === 'xref' ? (is_string($xrefs[$index] ?? null) ? trim($xrefs[$index]) : '') : $choice;
                $other = preg_match('/^[A-Za-z0-9:_.-]{1,20}$/', $xref) === 1 ? Registry::individualFactory()->make($xref, $tree) : null;

                if (!$other instanceof Individual || !$other->canShow() || $other->xref() === $individual->xref()) {
                    continue;
                }
            }

            if ($other === null && $name === '') {
                continue;
            }

            // A match concerns two people: for managers only unless both are in the tree and dead.
            $restriction = GedcomWriter::defaultRestriction($individual->isDead() && $other instanceof Individual && $other->isDead());

            $individual->createFact(MatchData::toGedcom(
                $match['cm'],
                $other?->xref(),
                $name,
                $match['segments'],
                $match['longest'],
                $text('date'),
                $provider,
                '',
                $restriction,
                $match['table']
            ), true);

            $added++;
        }

        FlashMessages::addMessage(I18N::translate('Matches added: %s', I18N::number($added)), 'success');

        return redirect($individual->url());
    }

    /**
     * For each match of an imported list: who in the tree it could be, and whether it is recorded already.
     *
     * @param list<array{name:string,cm:float,segments:int|null,longest:float|null,table:SegmentTable|null}> $matches
     *
     * @return list<array{name:string,cm:float,segments:int|null,longest:float|null,segments_known:bool,candidates:list<Individual>,initials:string,exists:bool}>
     */
    private function importRows(Individual $individual, array $matches): array
    {
        $tree     = $individual->tree();
        $search   = Registry::container()->get(SearchService::class);
        $existing = (new DnaReader($tree))->matches($individual);
        $rows     = [];

        foreach ($matches as $index => $match) {
            $words = array_values(array_filter(
                preg_split('/[^\p{L}\p{N}]+/u', $match['name']) ?: [],
                static fn (string $word): bool => mb_strlen($word) >= 2
            ));

            $candidates = [];

            // Looking up names costs a query each, so only the first part of a long list gets proposals.
            if ($words !== [] && $index < 150) {
                foreach ($search->searchIndividualNames([$tree], $words, 0, 4) as $candidate) {
                    if ($candidate instanceof Individual && $candidate->canShow() && $candidate->xref() !== $individual->xref()) {
                        $candidates[$candidate->xref()] = $candidate;
                    }
                }
            }

            $exists = false;

            foreach ($existing as $recorded) {
                // A match outside the tree is stored under initials, so the amount is all there is to compare.
                $same_person = $recorded->data->name === $match['name']
                    || isset($candidates[$recorded->other?->xref() ?? ''])
                    || ($recorded->data->xref === null && $candidates === []);

                if ($same_person && $recorded->data->cm !== null && abs($recorded->data->cm - $match['cm']) < 0.06) {
                    $exists = true;
                }
            }

            $initials = implode(' ', array_map(static fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)) . '.', array_slice($words, 0, 4)));

            $rows[] = [
                'name'           => $match['name'],
                'cm'             => $match['cm'],
                'segments'       => $match['segments'],
                'longest'        => $match['longest'],
                'segments_known' => $match['table'] !== null,
                'candidates'     => array_values(array_slice($candidates, 0, 3)),
                'initials'       => $initials === '' ? $match['name'] : $initials,
                'exists'         => $exists,
            ];
        }

        return $rows;
    }

    // ------------------------------------------------------------------
    // Chromosome map: the shared segments of the matches of an individual
    // ------------------------------------------------------------------

    /**
     * Positions of shared segments are the most sensitive data in the module.
     * They are never shown to visitors, whatever the restriction of the entries says.
     */
    public function getChromosomesAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $user = Validator::attributes($request)->user();

        if (!Auth::isMember($tree, $user)) {
            throw new HttpNotFoundException();
        }

        Auth::checkComponentAccess($this, ModuleTabInterface::class, $tree, $user);

        $individual = Registry::individualFactory()->make(Validator::queryParams($request)->isXref()->string('xref'), $tree);
        $individual = Auth::checkIndividualAccess($individual);

        return $this->viewResponse($this->name() . '::chromosomes', $this->chromosomeData($individual) + [
            'individual' => $individual,
            'title'      => I18N::translate('Chromosome map') . ': ' . $individual->fullName(),
            'tree'       => $tree,
        ]);
    }

    /**
     * Everything the chromosome map shows for an individual.
     *
     * @return array<string,mixed>
     */
    private function chromosomeData(Individual $individual): array
    {
        $tree = $individual->tree();

        $segments = [];
        $groups   = [];
        $legend   = [];
        $lines    = [];
        $without  = 0;
        $reader   = new DnaReader($tree);
        $pedigree = $reader->pedigree();

        foreach ($reader->matches($individual) as $number => $match) {
            if ($match->data->positions === []) {
                $without++;
                continue;
            }

            $name = $match->other?->fullName() ?? ($match->data->xref === null ? e($match->data->name) : I18N::translate('Private'));
            $name = strip_tags($name);

            $lines[$number] = $match->kinship !== null && !$match->kinship->multiple ? $match->kinship->ancestors : null;
            $side           = $lines[$number] === null ? ChromosomeMap::UNKNOWN : $this->side($pedigree, $individual->xref(), $lines[$number]);

            // Matches with the same nearest common ancestors get the same colour.
            $group = null;

            if ($match->kinship !== null && !$match->kinship->multiple) {
                $ancestors = $match->kinship->ancestors;
                sort($ancestors);
                $key          = implode('+', $ancestors);
                $groups[$key] ??= count($groups);
                $group        = $groups[$key];

                $legend[$group] ??= ['colour' => ChromosomeMap::COLOURS[$group % count(ChromosomeMap::COLOURS)], 'ancestors' => $match->commonAncestors, 'matches' => []];
                $legend[$group]['matches'][] = $name;
                $legend[$group]['xrefs'][]   = $match->other?->xref();
            } else {
                $legend['none'] ??= ['colour' => ChromosomeMap::GREY, 'ancestors' => [], 'matches' => []];
                $legend['none']['matches'][] = $name;
                $legend['none']['xrefs'][]   = $match->other?->xref();
            }

            // A side recorded in the table (column Side, as in Gramps Web) wins over the side from the tree:
            // the + keeps the keys of the position.
            foreach ($match->data->positions as $position) {
                $segments[] = $position + [
                    'group' => $group,
                    'side'  => $side,
                    'match' => $number,
                    'label' => sprintf('%s · %s cM · %s: %s–%s Mb', $name, I18N::number($position['cm'], 1), $position['chromosome'], I18N::number($position['start'] / 1e6, 1), I18N::number($position['end'] / 1e6, 1)),
                    'name'  => $name,
                ];
            }
        }

        // Two matches from different lines of the tree share their segments with different copies of the
        // chromosome (one from the father, one from the mother, for example). Such overlaps say nothing.
        $overlaps = [];
        $left_out = 0;
        $same     = [];

        foreach (ChromosomeMap::overlaps(array_map(static fn (array $segment): array => ['label' => $segment['name']] + $segment, $segments)) as $overlap) {
            [$first, $second] = $overlap['matches'];

            // Many overlaps are between the same two matches.
            $pair          = min($first, $second) . ':' . max($first, $second);
            $same[$pair] ??= $this->onOneLine($pedigree, $lines[$first] ?? null, $lines[$second] ?? null);

            if ($same[$pair]) {
                $overlaps[] = $overlap;
            } else {
                $left_out++;
            }
        }

        return [
            'build'    => ChromosomeMap::BUILD,
            'coverage' => [
                'paternal' => ChromosomeMap::coverage(array_values(array_filter($segments, static fn (array $segment): bool => $segment['side'] === ChromosomeMap::PATERNAL))),
                'maternal' => ChromosomeMap::coverage(array_values(array_filter($segments, static fn (array $segment): bool => $segment['side'] === ChromosomeMap::MATERNAL))),
            ],
            'left_out' => $left_out,
            'legend'   => $legend,
            'overlaps' => $overlaps,
            'svg'      => $segments === [] ? '' : ChromosomeMap::svg($segments, WebtreesPedigree::sexOf($individual) === 'M'),
            'without'  => $without,
        ];
    }

    /**
     * On which copy of a chromosome is a segment that comes from these common ancestors:
     * the one from the father or the one from the mother? Unknown if the ancestors are not on exactly one side,
     * for example for a sibling or a child.
     *
     * @param list<string> $ancestors
     */
    private function side(WebtreesPedigree $pedigree, string $xref, array $ancestors): string
    {
        $parents = $pedigree->parents($xref);
        $sides   = [];

        foreach ([ChromosomeMap::PATERNAL => $parents->father, ChromosomeMap::MATERNAL => $parents->mother] as $side => $parent) {
            if ($parent === null) {
                continue;
            }

            foreach ($ancestors as $ancestor) {
                $kinship = $ancestor === $parent ? null : Kinship::between($pedigree, $parent, $ancestor);

                // The ancestor is the parent, or an ancestor of the parent.
                if ($ancestor === $parent || ($kinship !== null && $kinship->up2 === 0)) {
                    $sides[$side] = true;
                }
            }
        }

        return count($sides) === 1 ? (string) array_key_first($sides) : ChromosomeMap::UNKNOWN;
    }

    /**
     * Can two segments, inherited through these common ancestors, be on the same copy of a chromosome?
     * Yes if the ancestors are the same, or if those of one match are ancestors of those of the other.
     * If the tree shows no relationship for one of the matches (null), this cannot be told, and the answer is yes.
     *
     * @param list<string>|null $first
     * @param list<string>|null $second
     */
    private function onOneLine(WebtreesPedigree $pedigree, array|null $first, array|null $second): bool
    {
        if ($first === null || $second === null || array_intersect($first, $second) !== []) {
            return true;
        }

        foreach ($first as $a) {
            foreach ($second as $b) {
                $kinship = Kinship::between($pedigree, $a, $b);

                if ($kinship !== null && ($kinship->up1 === 0 || $kinship->up2 === 0)) {
                    return true;
                }
            }
        }

        return false;
    }

    // ------------------------------------------------------------------
    // Coverage of an ancestor by tested descendants
    // ------------------------------------------------------------------

    public const COVERAGE_GENERATIONS = 8;

    public function getCoverageAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $user = Validator::attributes($request)->user();

        Auth::checkComponentAccess($this, ModuleTabInterface::class, $tree, $user);

        $individual = Registry::individualFactory()->make(Validator::queryParams($request)->isXref()->string('xref'), $tree);
        $individual = Auth::checkIndividualAccess($individual);

        return $this->viewResponse($this->name() . '::coverage', (new DnaReader($tree))->coverage($individual, self::COVERAGE_GENERATIONS) + [
            'generations' => self::COVERAGE_GENERATIONS,
            'individual'  => $individual,
            'title'       => I18N::translate('DNA coverage') . ': ' . $individual->fullName(),
            'tree'        => $tree,
        ]);
    }

    // ------------------------------------------------------------------
    // Which links to the ancestors are supported by matches
    // ------------------------------------------------------------------

    public const EVIDENCE_GENERATIONS = 5;

    public function getEvidenceAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $user = Validator::attributes($request)->user();

        Auth::checkComponentAccess($this, ModuleTabInterface::class, $tree, $user);

        $individual = Registry::individualFactory()->make(Validator::queryParams($request)->isXref()->string('xref'), $tree);
        $individual = Auth::checkIndividualAccess($individual);

        return $this->viewResponse($this->name() . '::evidence', [
            'generations' => self::EVIDENCE_GENERATIONS,
            'individual'  => $individual,
            'rows'        => (new DnaReader($tree))->evidence($individual, self::EVIDENCE_GENERATIONS),
            'title'       => I18N::translate('Ancestors supported by DNA') . ': ' . $individual->fullName(),
            'tree'        => $tree,
        ]);
    }

    // ------------------------------------------------------------------
    // Groups of matches who also match each other, and segments shared by three
    // ------------------------------------------------------------------

    /**
     * Where somebody outside the tree could hang. ?xref= the individual the page was opened from, name=, below=
     */
    public function getPlacementAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $user = Validator::attributes($request)->user();

        Auth::checkComponentAccess($this, ModuleTabInterface::class, $tree, $user);

        $individual = Registry::individualFactory()->make(Validator::queryParams($request)->isXref()->string('xref'), $tree);
        $individual = Auth::checkIndividualAccess($individual);
        [$name, $below] = $this->placementParameters($request);

        $reader = new DnaReader($tree);

        return $this->viewResponse($this->name() . '::placement', $reader->placement($name, $below) + [
            'below'      => $below,
            'down'       => Dna\Placement::GENERATIONS_DOWN,
            'up'         => Dna\Placement::GENERATIONS_UP,
            'individual' => $individual,
            'name'       => $name,
            'pedigree'   => $reader->pedigree(),
            'title'      => I18N::translate('Place a match in the tree') . ': ' . e($name),
            'tree'       => $tree,
            'url'        => $this->actionUrl('Placement', $tree, ['xref' => $individual->xref(), 'name' => $name]),
        ]);
    }

    /**
     * The name of the match and the individual the search is limited to, from the query.
     *
     * @return array{0:string,1:string|null}
     */
    private function placementParameters(ServerRequestInterface $request): array
    {
        // A validator keeps its rules, so each parameter gets its own.
        $name  = mb_substr(trim(Validator::queryParams($request)->string('name', '')), 0, 120);
        $below = Validator::queryParams($request)->string('below', '');

        return [$name, preg_match('/^[A-Za-z0-9:_.-]{1,20}$/', $below) === 1 ? $below : null];
    }

    public function getClustersAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $user = Validator::attributes($request)->user();

        Auth::checkComponentAccess($this, ModuleTabInterface::class, $tree, $user);

        $individual = Registry::individualFactory()->make(Validator::queryParams($request)->isXref()->string('xref'), $tree);
        $individual = Auth::checkIndividualAccess($individual);

        $reader = new DnaReader($tree);

        return $this->viewResponse($this->name() . '::clusters', $reader->clusters($individual) + [
            'individual'     => $individual,
            'minimum'        => Clusters::MINIMUM,
            'maximum'        => Clusters::MAXIMUM,
            'minimum_cm'     => Triangulation::MINIMUM,
            'minimum_cm_x'   => Triangulation::MINIMUM_X,
            // Positions of segments are never shown to visitors, as on the chromosome map.
            'triangulations' => Auth::isMember($tree, $user) ? $reader->triangulations($individual) : null,
            'title'          => I18N::translate('Groups of shared matches') . ': ' . $individual->fullName(),
            'tree'           => $tree,
        ]);
    }

    // ------------------------------------------------------------------
    // Who could take a test for a line
    // ------------------------------------------------------------------

    public function getTestersAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();
        $user = Validator::attributes($request)->user();

        Auth::checkComponentAccess($this, ModuleTabInterface::class, $tree, $user);

        $individual = Registry::individualFactory()->make(Validator::queryParams($request)->isXref()->string('xref'), $tree);
        $individual = Auth::checkIndividualAccess($individual);

        $lines = (new DnaReader($tree))->testers($individual, self::MAXIMUM_GENERATIONS);

        return $this->viewResponse($this->name() . '::testers', [
            'individual' => $individual,
            'lines'      => $lines,
            'title'      => I18N::translate('Who could take a test?') . ' ' . $individual->fullName(),
            'tree'       => $tree,
        ]);
    }

    // ------------------------------------------------------------------
    // Guard: entries without a restriction notice
    // ------------------------------------------------------------------

    /**
     * Control panel: one line per tree. The name contains "Admin", so webtrees allows administrators only.
     */
    public function getAdminAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->layout = 'layouts/administration';

        $trees = [];

        foreach (Registry::container()->get(TreeService::class)->all() as $tree) {
            $trees[] = [
                'tree'        => $tree,
                'unprotected' => count((new DnaReader($tree))->unprotectedEntries()),
                'guard_url'   => $this->actionUrl('Guard', $tree),
            ];
        }

        $index    = YTreeStore::index();
        $mt_index = YTreeStore::mtIndex();

        return $this->viewResponse($this->name() . '::admin', [
            'title'         => $this->title(),
            'trees'         => $trees,
            'ytree_clades'  => $index?->count() ?? 0,
            'ytree_source'  => YTreeStore::SOURCE,
            'ytree_url'     => $this->moduleUrl('AdminYTree'),
            'ytree_version' => $index?->version() ?? '',
            'mtree_clades'  => $mt_index?->count() ?? 0,
            'mtree_source'  => YTreeStore::MT_SOURCE,
            'mtree_version' => $mt_index?->version() ?? '',
            'mtree_mutations' => $mt_index?->hasMutations() ?? false,
            'wikitree'      => $this->wikiTreeEnabled(),
            'ancient'       => YTreeStore::ancient(),
            'ancient_url'   => $this->moduleUrl('AdminAncient'),
            'ancient_source' => AncientSamples::SOURCE,
            'wikitree_url'  => $this->moduleUrl('AdminWikiTree'),
        ]);
    }

    /**
     * Fetch the ancient samples of the AADR. The name contains "Admin", so webtrees allows administrators only.
     */
    public function postAdminAncientAction(ServerRequestInterface $request): ResponseInterface
    {
        try {
            $result = YTreeStore::fetchAncient();

            FlashMessages::addMessage(I18N::translate('The ancient samples have been fetched: AADR %1$s, %2$s samples placed in the trees.', e($result['version']), I18N::number($result['samples'])), 'success');
        } catch (Throwable $exception) {
            FlashMessages::addMessage(I18N::translate('The ancient samples could not be fetched: %s', e($exception->getMessage())), 'danger');
        }

        return redirect($this->moduleUrl('Admin'));
    }

    /**
     * Ancient samples nearest to the paternal and the maternal line of an individual.
     */
    public function getAncientAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree       = Validator::attributes($request)->tree();
        $user       = Validator::attributes($request)->user();
        $xref       = Validator::queryParams($request)->isXref()->string('xref');
        $individual = Auth::checkIndividualAccess(Registry::individualFactory()->make($xref, $tree));

        Auth::checkComponentAccess($this, ModuleTabInterface::class, $tree, $user);

        return $this->viewResponse($this->name() . '::ancient', [
            'title'      => I18N::translate('Ancient DNA of the lines of %s', $individual->fullName()),
            'tree'       => $tree,
            'individual' => $individual,
            'lines'      => $this->ancientResult($individual),
            'version'    => YTreeStore::ancient()['version'] ?? '',
        ]);
    }

    /**
     * For the Y line and the mt line: the haplogroup that is used (the deepest of the individual and the others on
     * the line), who has it, whether it was calculated from a list, whether the line contradicts itself, and the
     * ancient samples nearest to it. "status" is "ok", "none" (no haplogroup on the line), "unplaced" (none could be
     * placed in the tree of YFull) or "far" (no sample near it); the other keys are there for "ok".
     *
     * @return array<string,array<string,mixed>>
     */
    private function ancientResult(Individual $individual): array
    {
        $samples = YTreeStore::ancient();
        $reader  = new DnaReader($individual->tree());
        $result  = [];

        foreach ([Lines::Y => [YTreeStore::index(), 'y'], Lines::MT => [YTreeStore::mtIndex(), 'mt']] as $line => [$index, $column]) {
            $check   = $line === Lines::Y ? YTreeStore::line() : YTreeStore::mtLine();
            $entries = [
                ...array_filter($reader->entries($individual), static fn (DnaEntry $entry): bool => $line === Lines::Y ? $entry->isOnYLine() : $entry->isOnMtLine()),
                ...$reader->entriesOnSameLine($individual, $line),
            ];

            if ($entries === []) {
                $result[$line] = ['status' => 'none'];
                continue;
            }

            if ($samples === null || $index === null) {
                $result[$line] = ['status' => 'unplaced'];
                continue;
            }

            $tree = new YClade($index);
            $best = null;

            foreach ($entries as $entry) {
                $calculated = $check->calculated($entry->value())?->clade;
                $node       = $tree->resolve($calculated ?? $entry->value());

                if ($node !== null && ($best === null || count($tree->lineage($node)) > count($tree->lineage($best['node'])))) {
                    $best = ['node' => $node, 'entry' => $entry, 'calculated' => $calculated !== null];
                }
            }

            if ($best === null) {
                $result[$line] = ['status' => 'unplaced'];
                continue;
            }

            $closest = AncientSamples::closest($samples['rows'], $column, $best['node'], $index->names(), $index->parents());

            if ($closest === null) {
                $result[$line] = ['status' => 'far'];
                continue;
            }

            $shared = $index->names()[$closest['shared']] ?? '';

            $result[$line] = [
                'status'        => 'ok',
                'haplogroup'    => $index->names()[$best['node']] ?? '',
                'from'          => $best['entry']->individual,
                'calculated'    => $best['calculated'],
                'contradiction' => $check->contradiction(array_map(static fn (DnaEntry $entry): string => $entry->value(), $entries)),
                'closest'       => $closest,
                'shared'        => $shared,
                'age'           => YTreeStore::age($shared, $line === Lines::MT),
            ];
        }

        return $result;
    }

    /**
     * Switch the look-up on WikiTree on or off. The name contains "Admin", so webtrees allows administrators only.
     */
    public function postAdminWikiTreeAction(ServerRequestInterface $request): ResponseInterface
    {
        $this->setPreference(self::PREFERENCE_WIKITREE, Validator::parsedBody($request)->boolean('wikitree', false) ? '1' : '0');

        FlashMessages::addMessage(I18N::translate('The preferences for the module “%s” have been updated.', $this->title()), 'success');

        return redirect($this->moduleUrl('Admin'));
    }

    public function wikiTreeEnabled(): bool
    {
        return $this->getPreference(self::PREFERENCE_WIKITREE, '0') === '1';
    }

    /**
     * The WikiTree ID of an individual, if the look-up is switched on and the current user may use it.
     */
    private function wikiTreeId(Individual $individual): string|null
    {
        if (!$this->wikiTreeEnabled() || !Auth::isMember($individual->tree())) {
            return null;
        }

        return WikiTreeId::find($individual->privatizeGedcom(Auth::accessLevel($individual->tree())));
    }

    /**
     * The DNA tests that WikiTree connects to an individual, on a click of a member. Nothing is stored.
     */
    public function getWikiTreeAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree       = Validator::attributes($request)->tree();
        $user       = Validator::attributes($request)->user();
        $xref       = Validator::queryParams($request)->isXref()->string('xref');
        $individual = Auth::checkIndividualAccess(Registry::individualFactory()->make($xref, $tree));

        Auth::checkComponentAccess($this, ModuleTabInterface::class, $tree, $user);

        $id = $this->wikiTreeId($individual);

        if ($id === null) {
            throw new HttpNotFoundException();
        }

        return $this->viewResponse($this->name() . '::wikitree', [
            'title'      => I18N::translate('DNA on WikiTree') . ' – ' . $individual->fullName(),
            'tree'       => $tree,
            'individual' => $individual,
            'result'     => $this->wikiTreeResult($individual, $id),
        ]);
    }

    /**
     * @return array{id:string,url:string,connections:DnaConnections,y_contradiction:array{by:string,names:list<string>}|null,mt_contradiction:array{by:string,names:list<string>}|null,compared_y:bool,compared_mt:bool}
     */
    private function wikiTreeResult(Individual $individual, string $id): array
    {
        $reader      = new DnaReader($individual->tree());
        $connections = DnaConnections::fetch($id);
        $own         = $reader->entries($individual);
        $values      = static fn (array $entries): array => array_map(static fn (DnaEntry $entry): string => $entry->value(), $entries);
        $y_tree      = $values([...array_filter($own, static fn (DnaEntry $entry): bool => $entry->isOnYLine()), ...$reader->entriesOnSameLine($individual, Lines::Y)]);
        $mt_tree     = $values([...array_filter($own, static fn (DnaEntry $entry): bool => $entry->isOnMtLine()), ...$reader->entriesOnSameLine($individual, Lines::MT)]);

        return [
            'id'               => $id,
            'url'              => WikiTreeId::url($id),
            'connections'      => $connections,
            'y_contradiction'  => $y_tree !== [] && $connections->y_haplogroups !== [] ? YTreeStore::line()->contradiction([...$y_tree, ...$connections->y_haplogroups]) : null,
            'mt_contradiction' => $mt_tree !== [] && $connections->mt_haplogroups !== [] ? YTreeStore::mtLine()->contradiction([...$mt_tree, ...$connections->mt_haplogroups]) : null,
            'compared_y'       => $y_tree !== [] && $connections->y_haplogroups !== [],
            'compared_mt'      => $mt_tree !== [] && $connections->mt_haplogroups !== [],
        ];
    }

    /**
     * Fetch the YFull tree. The name contains "Admin", so webtrees allows administrators only.
     */
    public function postAdminYTreeAction(ServerRequestInterface $request): ResponseInterface
    {
        try {
            $result = YTreeStore::fetch();

            FlashMessages::addMessage(I18N::translate('The YFull trees have been fetched: Y-DNA %1$s with %2$s clades, mtDNA %3$s with %4$s clades.', e($result['version']), I18N::number($result['clades']), e($result['mt_version']), I18N::number($result['mt_clades'])), 'success');
        } catch (Throwable $exception) {
            FlashMessages::addMessage(I18N::translate('The YFull trees could not be fetched: %s', e($exception->getMessage())), 'danger');
        }

        return redirect($this->moduleUrl('Admin'));
    }

    public function getGuardAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = $this->managedTree($request);

        $reader    = new DnaReader($tree);
        $proposals = [];

        foreach ($reader->unprotectedEntries() as $entry) {
            $proposals[] = [$entry, $this->proposedRestriction($reader, $entry)];
        }

        return $this->viewResponse($this->name() . '::guard', [
            'proposals'    => $proposals,
            'restrictions' => $this->restrictions(),
            'title'        => I18N::translate('DNA entries without a restriction'),
            'tree'         => $tree,
        ]);
    }

    public function postGuardAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree     = $this->managedTree($request);
        $selected = Validator::parsedBody($request)->array('entries');
        $count    = 0;

        $reader = new DnaReader($tree);

        foreach ($reader->unprotectedEntries() as $entry) {
            $key = $entry->individual->xref() . ':' . $entry->fact->id();

            if (in_array($key, $selected, true)) {
                $restriction = $this->proposedRestriction($reader, $entry);
                $entry->individual->updateFact($entry->fact->id(), GedcomWriter::addRestriction($entry->fact->gedcom(), $restriction), true);
                $count++;
            }
        }

        FlashMessages::addMessage(I18N::translate('Restrictions added: %s', I18N::number($count)), 'success');

        return redirect($this->actionUrl('Guard', $tree));
    }

    /**
     * Managers only for a living individual, members otherwise.
     * A match concerns two people: it is for managers only unless both are in the tree and dead.
     */
    private function proposedRestriction(DnaReader $reader, DnaEntry $entry): string
    {
        // A list of mtDNA mutations can show traits of health.
        if ($entry->kind === Classifier::MT_OTHER && MtReference::isList($entry->value())) {
            return GedcomWriter::RESN_CONFIDENTIAL;
        }

        $is_dead = $entry->individual->isDead();

        if ($entry->kind === Classifier::MATCH) {
            $partner = $reader->matchPartner($entry);
            $is_dead = $is_dead && $partner instanceof Individual && $partner->isDead();
        }

        return GedcomWriter::defaultRestriction($is_dead);
    }

    /**
     * The relationship chart of webtrees for two individuals, or an empty string if it is not available.
     */
    private function relationshipUrl(Individual $first, Individual $second): string
    {
        $chart = Registry::container()->get(ModuleService::class)
            ->findByComponent(ModuleChartInterface::class, $first->tree(), Auth::user())
            ->first(static fn (ModuleChartInterface $module): bool => $module instanceof RelationshipsChartModule);

        return $chart instanceof RelationshipsChartModule ? $chart->chartUrl($first, ['xref2' => $second->xref()]) : '';
    }

    /**
     * Auth::checkIndividualAccess() with $edit = true also accepts an individual that can only be viewed;
     * webtrees protects its own edit routes with a middleware. A module action has to check for itself.
     */
    private function editableIndividual(ServerRequestInterface $request, Tree $tree): Individual
    {
        $xref       = Validator::queryParams($request)->isXref()->string('xref');
        $individual = Registry::individualFactory()->make($xref, $tree);

        if (!$individual instanceof Individual || !$individual->canEdit()) {
            throw new HttpNotFoundException();
        }

        return Auth::checkIndividualAccess($individual, true);
    }

    private function managedTree(ServerRequestInterface $request): Tree
    {
        $tree = Validator::attributes($request)->tree();

        if (!Auth::isManager($tree, Validator::attributes($request)->user())) {
            throw new HttpNotFoundException();
        }

        return $tree;
    }

    /**
     * The URL of an action that does not belong to a tree.
     */
    private function moduleUrl(string $action): string
    {
        $route = version_compare(Webtrees::VERSION, '2.3', '>=') ? ModuleAction::class : 'module';

        return route($route, ['module' => $this->name(), 'action' => $action]);
    }

    /**
     * @param array<string,string> $parameters
     */
    private function actionUrl(string $action, Tree $tree, array $parameters = []): string
    {
        // The route for module actions is named "module" in webtrees 2.2 and after its handler in webtrees 2.3.
        $route = version_compare(Webtrees::VERSION, '2.3', '>=') ? ModuleAction::class : 'module';

        return route($route, ['module' => $this->name(), 'action' => $action, 'tree' => $tree->name()] + $parameters);
    }

    /**
     * @return array<string,string>
     */
    private function testTypes(): array
    {
        return [
            GedcomWriter::TEST_AUTOSOMAL => I18N::translate('Autosomal DNA'),
            GedcomWriter::TEST_Y         => I18N::translate('Y-DNA'),
            GedcomWriter::TEST_MT        => I18N::translate('mtDNA'),
        ];
    }

    /**
     * @return array<string,string>
     */
    private function restrictions(): array
    {
        return [
            GedcomWriter::RESN_CONFIDENTIAL => I18N::translate('Show to managers'),
            GedcomWriter::RESN_PRIVACY      => I18N::translate('Show to members'),
            GedcomWriter::RESN_NONE         => I18N::translate('Show to visitors'),
        ];
    }

    // ------------------------------------------------------------------
    // Chart
    // ------------------------------------------------------------------

    /**
     * The options form posts here. Redirect to a URL that can be bookmarked.
     */
    public function postChartAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = Validator::attributes($request)->tree();

        // A validator keeps its rules, so each parameter gets its own.
        $xref        = Validator::parsedBody($request)->isXref()->string('xref');
        $line        = Validator::parsedBody($request)->isInArrayKeys($this->lines())->string('line');
        $direction   = Validator::parsedBody($request)->isInArrayKeys($this->directions())->string('direction');
        $generations = Validator::parsedBody($request)->isBetween(self::MINIMUM_GENERATIONS, self::MAXIMUM_GENERATIONS)->integer('generations');

        $individual = Registry::individualFactory()->make($xref, $tree);
        $individual = Auth::checkIndividualAccess($individual, false, true);

        return redirect($this->chartUrl($individual, [
            'line'        => $line,
            'direction'   => $direction,
            'generations' => $generations,
        ]));
    }

    public function getChartAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree  = Validator::attributes($request)->tree();
        $user  = Validator::attributes($request)->user();

        Auth::checkComponentAccess($this, ModuleChartInterface::class, $tree, $user);

        $individual = Registry::individualFactory()->make(Validator::queryParams($request)->isXref()->string('xref'), $tree);
        $individual = Auth::checkIndividualAccess($individual, false, true);

        $line        = Validator::queryParams($request)->isInArrayKeys($this->lines())->string('line', Lines::X);
        $direction   = Validator::queryParams($request)->isInArrayKeys($this->directions())->string('direction', self::DIRECTION_ANCESTORS);
        $generations = Validator::queryParams($request)->isBetween(self::MINIMUM_GENERATIONS, self::MAXIMUM_GENERATIONS)->integer('generations', self::DEFAULT_GENERATIONS);

        $pedigree = new WebtreesPedigree($tree);
        $rules    = new Lines($pedigree);

        $data = [
            'direction'           => $direction,
            'directions'          => $this->directions(),
            'generations'         => $generations,
            'individual'          => $individual,
            'line'                => $line,
            'lines'               => $this->lines(),
            'maximum_generations' => self::MAXIMUM_GENERATIONS,
            'minimum_generations' => self::MINIMUM_GENERATIONS,
            'module'              => $this->name(),
            'pedigree'            => $pedigree,
            'sex'                 => WebtreesPedigree::sexOf($individual),
            'title'               => $this->chartTitle($individual),
            'tree'                => $tree,
            'ancestors'           => null,
            'descendants'         => null,
        ];

        if ($direction === self::DIRECTION_ANCESTORS) {
            $data['ancestors'] = $rules->ancestors($individual->xref(), $line, $generations);
        } else {
            $data['descendants'] = $rules->descendants($individual->xref(), $line, $generations);
        }

        return $this->viewResponse($this->name() . '::page', $data);
    }

    /**
     * @return array<string,string>
     */
    private function lines(): array
    {
        return [
            Lines::Y  => I18N::translate('Y-DNA (paternal line)'),
            Lines::MT => I18N::translate('mtDNA (maternal line)'),
            Lines::X  => I18N::translate('X-DNA'),
        ];
    }

    /**
     * @return array<string,string>
     */
    private function directions(): array
    {
        return [
            self::DIRECTION_ANCESTORS   => I18N::translate('Ancestors'),
            self::DIRECTION_DESCENDANTS => I18N::translate('Descendants'),
        ];
    }
}
