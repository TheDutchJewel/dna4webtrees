<?php

declare(strict_types=1);

namespace Dna4Webtrees;

use BackedEnum;
use Dna4Webtrees\Inheritance\Parents;
use Dna4Webtrees\Inheritance\Pedigree;
use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Enums\AccessLevel;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;

/**
 * Reads the pedigree from a webtrees tree.
 *
 * Relatives come from Individual::childFamilies(), Individual::spouseFamilies(), Family::husband(),
 * Family::wife() and Family::children(). These apply the privacy rules for the current user,
 * so the lines never show anybody whom webtrees itself would hide.
 */
final class WebtreesPedigree implements Pedigree
{
    // INDI:FAMC:PEDI values that mean a biological child. An empty value is the usual case.
    private const BIOLOGICAL = ['', 'birth'];

    // The same individuals are asked for again and again while lines and relationships are worked out.
    /** @var array<string,Parents> */
    private array $parents = [];

    /** @var array<string,string> */
    private array $sexes = [];

    /** @var array<string,list<string>> */
    private array $children = [];

    public function __construct(private readonly Tree $tree)
    {
    }

    public function individual(string $id): Individual|null
    {
        return Registry::individualFactory()->make($id, $this->tree);
    }

    public function sex(string $id): string
    {
        if (!isset($this->sexes[$id])) {
            $individual       = $this->individual($id);
            $this->sexes[$id] = $individual instanceof Individual ? self::sexOf($individual) : Pedigree::UNKNOWN;
        }

        return $this->sexes[$id];
    }

    public function parents(string $id): Parents
    {
        return $this->parents[$id] ??= $this->findParents($id);
    }

    public function children(string $id): array
    {
        return $this->children[$id] ??= $this->findChildren($id);
    }

    private function findParents(string $id): Parents
    {
        $individual = $this->individual($id);

        if (!$individual instanceof Individual) {
            return new Parents();
        }

        $families = $individual->childFamilies();

        if ($families->isEmpty()) {
            return new Parents();
        }

        $linkage = $this->pedigreeLinkage($individual);

        // Like the charts in webtrees, take the first family. Here: the first one with biological parents.
        foreach ($families as $family) {
            if (in_array($linkage[$family->xref()] ?? '', self::BIOLOGICAL, true)) {
                return new Parents(
                    $this->parentOfSex($family, Pedigree::MALE),
                    $this->parentOfSex($family, Pedigree::FEMALE),
                );
            }
        }

        return new Parents(null, null, true);
    }

    /**
     * @return list<string>
     */
    private function findChildren(string $id): array
    {
        $individual = $this->individual($id);

        if (!$individual instanceof Individual) {
            return [];
        }

        $children = [];

        foreach ($individual->spouseFamilies() as $family) {
            foreach ($family->children() as $child) {
                $linkage = $this->pedigreeLinkage($child)[$family->xref()] ?? '';

                if (in_array($linkage, self::BIOLOGICAL, true)) {
                    $children[$child->xref()] = $child->xref();
                }
            }
        }

        return array_values($children);
    }

    /**
     * webtrees 2.2 returns the sex as a string, webtrees 2.3 as an enum.
     */
    public static function sexOf(Individual $individual): string
    {
        $sex = $individual->sex();

        if ($sex instanceof BackedEnum) {
            $sex = $sex->value;
        }

        return $sex === Pedigree::MALE || $sex === Pedigree::FEMALE ? $sex : Pedigree::UNKNOWN;
    }

    /**
     * The value of PEDI for each family in which this individual is a child.
     * The family links themselves are already known at this point; this only reads how they are qualified.
     *
     * @return array<string,string> Family XREF => PEDI value
     */
    private function pedigreeLinkage(Individual $individual): array
    {
        $linkage = [];

        // webtrees 2.3 has an enum for the access levels, webtrees 2.2 has constants.
        $hidden = class_exists(AccessLevel::class) ? AccessLevel::Hidden : Auth::PRIV_HIDE;

        foreach ($individual->facts(['FAMC'], false, $hidden) as $fact) {
            $linkage[trim($fact->value(), '@')] = strtolower(trim($fact->attribute('PEDI')));
        }

        return $linkage;
    }

    /**
     * Family::husband() may be a woman and Family::wife() a man, so the sex decides.
     */
    private function parentOfSex(Family $family, string $sex): string|null
    {
        foreach ([$family->husband(), $family->wife()] as $parent) {
            if ($parent instanceof Individual && self::sexOf($parent) === $sex) {
                return $parent->xref();
            }
        }

        return null;
    }
}
