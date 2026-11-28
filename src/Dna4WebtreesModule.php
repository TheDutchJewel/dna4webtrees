<?php

declare(strict_types=1);

namespace Dna4Webtrees;

use Dna4Webtrees\Dna\Classifier;
use Dna4Webtrees\Dna\DnaEntry;
use Dna4Webtrees\Dna\DnaReader;
use Dna4Webtrees\Dna\GedcomWriter;
use Dna4Webtrees\Inheritance\Lines;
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
use Fisharebest\Webtrees\Module\ModuleTabInterface;
use Fisharebest\Webtrees\Module\ModuleTabTrait;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Services\TreeService;
use Fisharebest\Webtrees\Tree;
use Fisharebest\Webtrees\Validator;
use Fisharebest\Webtrees\View;
use Fisharebest\Webtrees\Webtrees;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function redirect;
use function route;
use function view;

class Dna4WebtreesModule extends AbstractModule implements
    ModuleCustomInterface,
    ModuleChartInterface,
    ModuleTabInterface,
    ModuleConfigInterface
{
    use ModuleCustomTrait;
    use ModuleChartTrait;
    use ModuleTabTrait;
    use ModuleConfigTrait;

    public const VERSION = '0.2.0';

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
            || (Auth::isMember($individual->tree()) && $reader->treeHasDna());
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
            'same_y'      => $reader->entriesOnSameLine($individual, Lines::Y),
            'same_mt'     => $reader->entriesOnSameLine($individual, Lines::MT),
            'unprotected' => $is_manager ? count($this->fixable($reader->unprotectedEntries())) : 0,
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
            'title'        => I18N::translate('Add a DNA test') . ' — ' . $individual->fullName(),
            'tree'         => $tree,
        ]);
    }

    public function postAddTestAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree       = Validator::attributes($request)->tree();
        $individual = $this->editableIndividual($request, $tree);

        $test_type   = Validator::parsedBody($request)->isInArray(GedcomWriter::TEST_TYPES)->string('test_type');
        $restriction = Validator::parsedBody($request)->isInArray(GedcomWriter::RESTRICTIONS)->string('restriction');
        $provider    = Validator::parsedBody($request)->string('provider', '');
        $other       = Validator::parsedBody($request)->string('provider_other', '');
        $date        = Validator::parsedBody($request)->string('date', '');
        $haplogroup  = Validator::parsedBody($request)->string('haplogroup', '');
        $note        = Validator::parsedBody($request)->string('note', '');

        if (!in_array($provider, self::PROVIDERS, true)) {
            $provider = $other;
        }

        $individual->createFact(GedcomWriter::test($test_type, $date, $provider, $note, $restriction), true);

        $fact = GedcomWriter::haplogroup($test_type, $haplogroup, $date, $provider, $restriction);

        if ($fact !== '') {
            $individual->createFact($fact, true);
        }

        FlashMessages::addMessage(I18N::translate('The DNA test has been added.'), 'success');

        return redirect($individual->url());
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
            $entries = (new DnaReader($tree))->unprotectedEntries();

            $trees[] = [
                'tree'      => $tree,
                'fixable'   => count($this->fixable($entries)),
                'matches'   => count($entries) - count($this->fixable($entries)),
                'guard_url' => $this->actionUrl('Guard', $tree),
            ];
        }

        return $this->viewResponse($this->name() . '::admin', [
            'title' => $this->title(),
            'trees' => $trees,
        ]);
    }

    public function getGuardAction(ServerRequestInterface $request): ResponseInterface
    {
        $tree = $this->managedTree($request);

        $entries = (new DnaReader($tree))->unprotectedEntries();

        return $this->viewResponse($this->name() . '::guard', [
            'entries'      => $this->fixable($entries),
            'matches'      => count($entries) - count($this->fixable($entries)),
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

        foreach ($this->fixable((new DnaReader($tree))->unprotectedEntries()) as $entry) {
            $key = $entry->individual->xref() . ':' . $entry->fact->id();

            if (in_array($key, $selected, true)) {
                $restriction = GedcomWriter::defaultRestriction($entry->individual->isDead());
                $entry->individual->updateFact($entry->fact->id(), GedcomWriter::addRestriction($entry->fact->gedcom(), $restriction), true);
                $count++;
            }
        }

        FlashMessages::addMessage(I18N::translate('Restrictions added: %s', I18N::number($count)), 'success');

        return redirect($this->actionUrl('Guard', $tree));
    }

    /**
     * Matches are written as ASSO, and GEDCOM 5.5.1 has no RESN below ASSO. They are counted, not changed.
     *
     * @param list<DnaEntry> $entries
     *
     * @return list<DnaEntry>
     */
    private function fixable(array $entries): array
    {
        return array_values(array_filter($entries, static fn (DnaEntry $entry): bool => $entry->kind !== Classifier::MATCH));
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
