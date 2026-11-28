# dna4webtrees

**English** · [Deutsch](README.de.md)

A custom module for [webtrees](https://webtrees.net/). It adds a chart that shows, for one individual, the
lines along which Y-DNA, mitochondrial DNA and X-DNA are inherited: the ancestors the individual can have it
from, and the descendants who can have it from the individual.

| | |
|-|-|
| Version | 0.1.0 |
| webtrees | 2.2.x, checked against the development branch (2.3.0-dev) |
| PHP | 8.3 or later |
| License | GPL-3.0-or-later |

The chart is derived from the relationships in the family tree. The module stores nothing and reads no DNA
test data.

## Installation

Copy the folder to `modules_v4/dna4webtrees`. The chart then appears in the Charts menu. The access level per
tree is set in the control panel under Modules > Charts, as for any other chart.

## Use

Charts > DNA inheritance lines. Choose the individual, the line (Y-DNA, mtDNA, X-DNA), the direction
(ancestors or descendants) and the number of generations.

- Ancestors are listed by generation with their Sosa-Stradonitz numbers. For X-DNA each generation shows how
  many of the possible X ancestors are in the tree.
- Descendants are shown as an indented list. This is the list of people who could take a test for the line.

## Rules

| Line | Ancestors | Descendants |
|-|-|-|
| Y-DNA | father, his father, and so on | sons, their sons, and so on |
| mtDNA | mother, her mother, and so on | all children of a woman, then the children of her daughters |
| X-DNA | a man: his mother. A woman: both parents. Then the same rule for each of them. | a man: his daughters. A woman: all her children. Then the same rule for each of them. |

In a complete tree the number of possible X ancestors per generation is 1, 2, 3, 5, 8 for a man and
2, 3, 5, 8, 13 for a woman, counted from the parents.

Details:

- Only biological parents are followed. A link to parents with `PEDI` adopted, foster, sealing or rada ends the
  line, and the chart says so. A link without `PEDI` counts as biological.
- If an individual has several families of biological parents, the first one is used, as in the webtrees charts.
- An individual without a recorded sex ends the Y line and the X line. The mtDNA line of ancestors does not
  depend on the sex.
- For the Y line of a woman the chart shows the line of her father and says that she does not carry it.
- An ancestor who is reached on several paths is listed once per generation with all Sosa-Stradonitz numbers.
- A possible X ancestor has not necessarily contributed X-DNA. The X chromosome of a mother is recombined, so
  the share of an ancestor can be zero.
- The chart cannot know about a parentage that is recorded wrongly.

## Privacy

The module shows only relationships that webtrees shows to the current user. It uses the same functions as the
webtrees charts, so living individuals are hidden according to the privacy settings of the tree.

Whether a line continues through a private individual depends on the tree setting "Show private relationships"
(control panel > Manage family trees > Privacy), which is on by default:

- On: the line continues. The private individual appears as an empty "private" box, as in the pedigree chart.
- Off: the line ends at the private individual without a note, because their family links are hidden. The count
  of possible X ancestors then covers only what the current user may see.

## Sources

- ISOGG Wiki, [Y chromosome DNA tests](https://isogg.org/wiki/Y_chromosome_DNA_tests) and
  [Mitochondrial DNA tests](https://isogg.org/wiki/Mitochondrial_DNA_tests)
- FamilyTreeDNA Help Center, [X Matches](https://help.familytreedna.com/hc/en-us/articles/9134064538895-X-Matches)
- WikiTree, [X-Chromosome DNA Tests](https://www.wikitree.com/wiki/Help:X-Chromosome_DNA_Tests)
- Debbie Parker Wayne, [Using X-DNA for Genealogy](https://www.ngsgenealogy.org/wp-content/uploads/2019/05/Debbie-Parker-Wayne-Using-X-DNA-for-Genealogy-National-Genealogical-Society-Magazine-40-July-September-2014-57-61.pdf),
  NGS Magazine 40 (2014), pages 57-61
- Blaine Bettinger, [Unlocking the Genealogical Secrets of the X Chromosome](https://thegeneticgenealogist.com/2008/12/21/unlocking-the-genealogical-secrets-of-the-x-chromosome/) (2008)

## Related

The [descendants chart by magicsunday](https://github.com/magicsunday/webtrees-descendants-chart) can limit its
chart to the paternal or maternal line of descendants.

## Development

```
composer install
composer test
```

The rules are in `src/Inheritance/` and do not depend on webtrees. The tests check them against a complete
pedigree, including the Fibonacci numbers for X ancestors.
