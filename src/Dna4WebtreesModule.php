<?php

declare(strict_types=1);

namespace Dna4Webtrees;

use Dna4Webtrees\Inheritance\Lines;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Menu;
use Fisharebest\Webtrees\Module\AbstractModule;
use Fisharebest\Webtrees\Module\ModuleChartInterface;
use Fisharebest\Webtrees\Module\ModuleChartTrait;
use Fisharebest\Webtrees\Module\ModuleCustomInterface;
use Fisharebest\Webtrees\Module\ModuleCustomTrait;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Validator;
use Fisharebest\Webtrees\View;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

use function redirect;

class Dna4WebtreesModule extends AbstractModule implements ModuleCustomInterface, ModuleChartInterface
{
    use ModuleCustomTrait;
    use ModuleChartTrait;

    public const VERSION = '0.1.0';

    public const DIRECTION_ANCESTORS   = 'ancestors';
    public const DIRECTION_DESCENDANTS = 'descendants';

    public const DEFAULT_GENERATIONS = 8;
    public const MINIMUM_GENERATIONS = 1;
    public const MAXIMUM_GENERATIONS = 20;

    public function title(): string
    {
        /* I18N: Name of a module/chart */
        return I18N::translate('DNA inheritance lines');
    }

    public function description(): string
    {
        /* I18N: Description of the module */
        return I18N::translate('Shows from which ancestors an individual can have Y-DNA, mitochondrial DNA and X-DNA, and which descendants can have it from them.');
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
