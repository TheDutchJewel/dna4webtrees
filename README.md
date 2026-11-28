# dna4webtrees

**English** · [Deutsch](README.de.md)

A custom module for [webtrees](https://webtrees.net/) with two functions:

- a chart that shows, for one individual, the lines along which Y-DNA, mitochondrial DNA and X-DNA are
  inherited: the ancestors the individual can have it from, and the descendants who can have it from them;
- a tab "DNA" on the page of an individual with their DNA tests and haplogroups, and with the relatives who
  according to the tree are on the same Y-DNA or mtDNA line.

| | |
|-|-|
| Version | 0.2.0 |
| webtrees | 2.2.x, checked against the development branch (2.3.0-dev) |
| PHP | 8.3 or later |
| License | GPL-3.0-or-later |

The chart is derived from the relationships in the family tree. DNA tests are stored in the tree as ordinary
GEDCOM 5.5.1 facts. The module has no tables of its own and handles no raw data, markers or segments.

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

## DNA tests

The tab "DNA" shows what is recorded for the individual. Editors find a button "Add a DNA test" there. The form
writes:

```
1 EVEN Y-DNA
2 TYPE DNA Test
2 DATE MAR 2022
2 AGNC FamilyTreeDNA
2 NOTE Big Y-700
2 RESN confidential
1 FACT R-U106
2 TYPE Y-DNA Haplogroup
2 DATE MAR 2022
2 AGNC FamilyTreeDNA
2 RESN confidential
```

The value of `EVEN` is the kind of test (Autosomal, Y-DNA, mtDNA), `AGNC` the provider. A haplogroup is written
for Y-DNA and mtDNA only, with `TYPE Y-DNA Haplogroup` or `TYPE mtDNA Haplogroup`. Entries are changed and deleted
with the normal editing of webtrees; they also appear on the facts tab.

GEDCOM has no structure for DNA. The module also reads the forms that are in use already and shows them unchanged:
`FACT` with `TYPE` Y-DNA, mtDNA, Mitochondrial or Autosomal, facts whose type or value names DNA, and `_DNA`.

Haplogroups are not checked and not computed. Write Y-DNA in the short form with the SNP, for example R-U106;
the long form (R1b1a...) changes with the tree. Names of mtDNA haplogroups depend on the tree and its version,
so give the date of the result.

"Same line" lists other individuals with an entry who, according to the tree, share the Y-DNA or mtDNA line. If
haplogroups on one line begin with different letters the tab says so. That can point to a wrong relationship or a
wrong entry, or to results of different depth.

### Protection of DNA entries

DNA information is sensitive and says something about relatives as well. The module protects it with the
restriction notice of GEDCOM (`RESN`) at each entry, because that is what webtrees applies everywhere: on the facts
tab, in exports with privacy, and for other modules. It keeps working if this module is removed.

- Every entry the form creates has a restriction: for a living individual `confidential` (managers of the tree),
  otherwise `privacy` (members). The editor can choose another level.
- Entries from an import or from the normal editing have no restriction. Managers see a notice on the tab, and
  the control panel (Modules > DNA) shows the number per tree. A page lists these entries and adds the restriction
  after confirmation. Nothing is changed without confirmation, and an existing restriction is never replaced.
- A DNA match recorded as an association (`ASSO` with `RELA DNA`) is counted but not changed, because GEDCOM 5.5.1
  has no restriction below `ASSO`.

Whether a haplogroup or the mere fact of a test is "genetic data" under Article 9 GDPR has not been decided by any
authority or court we could find. Publishing on a public website is not covered by the household exemption (CJEU,
C-101/01 Lindqvist). The operator of a site remains responsible for what it shows. This module is not legal advice.

## Privacy

The chart shows only relationships that webtrees shows to the current user. It uses the same functions as the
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
pedigree, including the Fibonacci numbers for X ancestors. `src/Dna/Classifier.php` lists the forms of DNA entries
the module recognises.
