# dna4webtrees

**English** · [Deutsch](README.de.md)

A custom module for [webtrees](https://webtrees.net/) for DNA in family history:

- a chart that shows, for one individual, the lines along which Y-DNA, mitochondrial DNA and X-DNA are
  inherited: the ancestors the individual can have it from, and the descendants who can have it from them;
- a tab "DNA" on the page of an individual with their DNA tests and haplogroups, with the relatives who
  according to the tree are on the same Y-DNA or mtDNA line, and with their DNA matches set against the
  relationship in the tree;
- analyses of the matches: chromosome map, groups of shared matches, segments shared by three, estimate of the
  degree of relationship, placing a match who is not in the tree, coverage of an ancestor by tested descendants
  and ancestors supported by DNA;
- haplogroups: Y-DNA worked out from a list of SNPs and mtDNA from a list of mutations in the trees of YFull, the
  age of each haplogroup, and whether the haplogroups of one line fit together;
- Y-STR results compared between the men of the tree by the rules of FamilyTreeDNA;
- the ancient DNA samples nearest to the paternal and the maternal line (Allen Ancient DNA Resource), and the DNA
  tests that WikiTree connects to an ancestor;
- a list "DNA" for the whole tree, a guard for unprotected entries and JSON routes for other programs, such as
  the apps wtWin, wtTux and wtAnd.

| | |
|-|-|
| Version | 0.23.1 |
| Languages | English, German, Dutch (in part) |
| webtrees | 2.2.x, checked against the development branch (2.3.0-dev) |
| PHP | 8.3 or later |
| License | GPL-3.0-or-later |

The chart is derived from the relationships in the family tree. DNA tests and matches are stored in the tree as
ordinary GEDCOM 5.5.1 facts. The module has no database tables of its own and reads no raw data files of the
testing companies; it works with what is recorded in the tree, tables of segments included.

## Screenshots

All data in the pictures are made up: the test tree [Falkenrath](https://github.com/thobgg/falkenrath-demo-tree).

The tab "DNA" with tests, haplogroups (one worked out from a list of mtDNA mutations), relatives on the same line
and matches set against the tree, with the estimate of the degree of relationship:

![Tab DNA](docs/images/tab-en.png)

Y-STR results compared with the other men of the tree by the rules of FamilyTreeDNA, the age of each haplogroup
from YFull, and two warnings: haplogroups and STR results on one paternal line that do not fit together:

![Y-STR comparison](docs/images/ystr-en.png)

The ancient individuals nearest to the paternal and the maternal line (Allen Ancient DNA Resource):

![Ancient DNA](docs/images/ancient-en.png)

Chromosome map, coloured by the nearest common ancestors in the tree (members only):

![Chromosome map](docs/images/chromosomes-en.png)

Groups of shared matches (Leeds method) and segments shared by three:

![Groups of shared matches](docs/images/clusters-en.png)

Where could a match outside the tree hang?

![Place a match in the tree](docs/images/placement-en.png)

The chart of the inheritance lines, here X-DNA:

![Chart X-DNA](docs/images/chart-en.png)

## Status: early version, in testing

This is an early version. It is tested by automated tests and with a demo family tree that has examples for every
function, including deliberate errors that the module has to find. Experience with real test results from the
different companies is what it needs next.

DNA information needs more care than the rest of a family tree:

- The module has not been reviewed by a lawyer or a data protection authority. The section on protection below
  says what the sources say and what remains open. It is not legal advice.
- Whoever runs a webtrees site decides what is recorded and who sees it, and is responsible for it under the law
  that applies to them, in the EU the GDPR. Genetic data is specially protected there (Article 9).
- DNA information always concerns relatives too, including people who never took a test. Record the test or the
  match of a living person only with their consent.
- Recommended for now: use the module on a test copy first, keep DNA entries restricted to managers or members,
  and do not show them to visitors of a public site.

Reports from practice, of errors and of anything that is unclear, are welcome as issues.

## Installation

Download the ZIP file of the [latest version](https://github.com/thobgg/dna4webtrees/releases) and unpack it in the folder `modules_v4` of webtrees, so that
there is `modules_v4/dna4webtrees/module.php`. The chart appears in the Charts menu, the tab on the page of an
individual, the list in the Lists menu. The access levels per tree are set in the control panel under Modules, as
for any other module.

Some functions need data that is not part of the module. An administrator fetches it in the control panel
(Modules > DNA): the trees of YFull for haplogroups and their ages, then the ancient samples. The look-up on WikiTree
is switched off until it is switched on there. After an update from a version before 0.22.0, fetch the trees once
more.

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

Write a Y-DNA haplogroup in the short form with the SNP, for example R-U106; the long form (R1b1a...) changes with
the tree. Names of mtDNA haplogroups depend on the tree and its version, so give the date of the result.

### Haplogroup trees and links

An administrator can fetch the trees of YFull for Y-DNA and mtDNA in the control panel (Modules > DNA). With them
the module does two things:

- Some tests give a list of tested SNPs instead of a Y-DNA haplogroup, for example `M269+, U106+, Z381+, Z301-`
  (the form Gramps Web uses). The module works out the clade for such a list and shows it with the version of the
  tree.
- In the same way it works out the haplogroup for a list of mtDNA mutations: the differences from the rCRS as
  FamilyTreeDNA gives them (`73G 263G 315.1C 16519C`), or from the RSRS with the ancestral base (`A769G C152T!`).
  The method is that of HaploGrep, which YFull uses as well: the Kulczynski measure over weighted differences from
  the rCRS, the weights by the formula of HaploGrep from how often a change occurs in the YFull tree, unstable
  positions such as 309.1C, 315.1C and 16519C left out. Shown are the clade, the match in percent and the mutations
  the clade does not explain. The rCRS comes from NCBI (NC_012920.1, without restrictions).
  A list of mutations can show traits of health. The form "Add a DNA test" therefore always stores it for managers
  only, and the guard proposes the same for existing lists. The haplogroup worked out from it is stored as an entry
  of its own with the chosen visibility. After updating to 0.20.0, fetch the trees once more.
- Next to a Y-DNA or mtDNA haplogroup it shows its age as YFull estimates it: when the clade formed and when its
  most recent common ancestor lived, in years before present, with the range (R-U106: formed about 4,800 years ago,
  4,300–5,300, common ancestor about 4,600, 4,000–5,300). The ranges need the trees fetched with 0.22.0 or later.
- It places recorded haplogroups in the tree. Two entries of one paternal or maternal line contradict each other
  if neither clade is above the other, so R-U106 against R-L21 and H1a1 against H3 are recognised. Without the
  trees, and for names the trees do not know, only the first letter is compared.

About the trees:

- They are not part of the module. They are fetched from https://github.com/YFullTeam/YTree and
  https://github.com/YFullTeam/MTree and stored in the data folder of webtrees (about 15 MB). No data from the
  family trees is sent. YFull publishes them under CC BY 4.0 and updates them several times a year; fetch them
  again to update.
- The method for SNP lists is that of [yclade](https://github.com/DavidMStraub/yclade) by David Straub, which
  Gramps Web uses: the clade with the most positive and fewest negative SNPs on its way from the root. It is a
  calculation from the SNPs given, not a statement of the testing company.
- For a list of mtDNA mutations the method is that of HaploGrep (see above); without the tree the haplogroup is
  recorded as the company gives it.

Next to a haplogroup the tab links to its page at YFull and at FamilyTreeDNA Discover, and next to a match to the
tool for the Shared cM Project at DNA Painter. These are plain links: the other website learns the name of the
haplogroup or the number of centimorgans only when somebody follows the link. A page exists only if that website
knows the haplogroup under this name.

"Same line" lists other individuals with an entry who, according to the tree, share the Y-DNA or mtDNA line. If
haplogroups on one line begin with different letters the tab says so. That can point to a wrong relationship or a
wrong entry, or to results of different depth.

### Ancient DNA

The [Allen Ancient DNA Resource](https://doi.org/10.7910/DVN/FFIDCW) (AADR, Harvard, CC0; Mallick et al., Scientific
Data 11, 182, 2024, doi:10.1038/s41597-024-03031-7) lists ancient individuals with place, date and Y-DNA and mtDNA
haplogroups. An administrator fetches its table once (control panel > Modules > DNA, about 13 MB, after the trees of
YFull); only the web server contacts Harvard Dataverse, and nothing from the family trees is sent. The table comes
through the API of Harvard Dataverse; whoever fetches it accepts its
[API Terms of Use](https://support.dataverse.harvard.edu/harvard-dataverse-api-terms-use) (read on 29.11.2026: the
application must not hide its identity, use unreasonable bandwidth or sell the data) and its general terms of use.

"Ancient DNA" on the tab then shows, for the paternal and the maternal line of an individual, the ancient
individuals whose line parts latest from it: those who share the deepest clade with the haplogroup recorded for the
individual or for somebody on the same line, oldest first, with date, place, haplogroup and the original
publication, and the age of the shared clade from YFull. With R-U106 these are, for example, burials in Denmark,
Bohemia and England from about 2200 BCE.

Kept are individuals whose assessment in the AADR contains PASS, each once. The Y haplogroup called by hand is used
if it can be placed in the YFull tree, otherwise the one called automatically (terminal mutation notation, based on
YFull 12.03); the mtDNA haplogroup is cut at its first notation sign (`U5a1+@16192` gives `U5a1`). With AADR v66.p1
and the current trees 97.5 % of the Y and 99 % of the mtDNA haplogroups could be placed. The samples are placed again
whenever the trees are fetched.

This is a hint, not a statement about one's own ancestors: an individual of a related line lived where that line was
at the time, the haplogroups of ancient samples are often less deep than they could be, and a place of a find is not
a place of origin. Countries of present-day testers (as YFull and FamilyTreeDNA Discover show them) are not used,
because they are not published under a licence that allows passing them on.

### Y-STR

A Y-DNA test can have its STR results: in the form "Add a DNA test" as a list (`DYS393=13, DYS390=24,
DYS385=11-14`, also one marker per line) or as the CSV file of FamilyTreeDNA pasted in (a line of marker names and
a line of values; copies in columns such as `DYS385a`, `DYS385b` are joined). They are stored as

```
1 FACT DYS393=13, DYS390=24, DYS19=14, DYS385=11-14, …
2 TYPE Y-DNA STR
```

with the visibility of the test. A list of STR markers recorded under `TYPE Y-DNA` is recognised as well.

The tab compares the result with every other man in the tree who has one: the genetic distance at the largest
panel both have, the number of markers compared and whether the tree puts both on one paternal line. If it does and
the distance is above the limit of FamilyTreeDNA, the tab warns; a man of another paternal line within the limit
can point to a common ancestor the tree does not show.

The genetic distance follows FamilyTreeDNA (help pages "Understanding Y-DNA Genetic Distance", "Understanding Y-DNA
Multi-Copy Markers" and "Y-STR Results Guide", read on 29.11.2026): the difference of the values (step-wise), a
null value against a value counts 1, a multi-copy marker counts the differences of its copies regardless of order
and once 1 for a different number of copies; panels Y-12, Y-25, Y-37, Y-67 and Y-111 in the order of FamilyTreeDNA
with the limits 0, 2, 4, 7 and 10. Derived, because the pages do not say it: copies are paired so that the
difference is smallest (this reproduces both examples of FamilyTreeDNA); DYS413 has two copies and DYS456 is in
panel 3 once (the guide lists DYS413 once and DYS456 twice, but the counts of its panels only come out so).
Without a rule there: DYS389II is compared as reported (the sum with DYS389I), a part of a repeat (12.2) that
differs counts 1, a no-call (–) is not compared.

The number of generations to the common ancestor is not estimated. The method is published (Walsh 2001), but the
mutation rates of the single markers are under licences that do not allow passing them on freely (Ballantyne et
al. 2010 and YHRD: CC BY-NC-ND) or under none.

### DNA on WikiTree

[WikiTree](https://www.wikitree.com/) connects DNA tests to the profiles of its shared tree: a Y-DNA test to all men
of the paternal line of the test taker, an mtDNA test to all descendants of the earliest known woman of the maternal
line through her daughters, an autosomal test to all blood relatives up to the eighth degree
([Help:DNA Test Connections](https://www.wikitree.com/wiki/Help:DNA_Test_Connections)). So a profile on WikiTree
can show the haplogroup of a line that nobody in your own tree has tested.

If an administrator switches it on (control panel > Modules > DNA), members see "Look up on WikiTree" on the DNA tab
of an individual with a WikiTree ID. A click asks WikiTree (API action `getConnectedDNATestsByProfile`) and shows
how many autosomal, Y-DNA and mtDNA tests are connected, the Y-DNA and mtDNA haplogroups of those tests, and whether
they fit the haplogroups recorded on the same line in your tree. The haplogroups that autosomal tests list belong
to their test takers and are left out.

The WikiTree ID is read from the record of the individual:

```
1 EXID Whitten-1
2 TYPE https://www.wikitree.com/wiki/
```

This is the form of GEDCOM 7; the type is registered for WikiTree in the registry of FamilySearch. The module also
reads what the GEDCOM export of WikiTree writes: `1 WWW https://www.WikiTree.com/wiki/Whitten-1`, or the user ID in
`1 REFN 32` with `2 TYPE wikitree.user_id`. A link to WikiTree in a note or a source is not read, since it could be
the profile of somebody else.

This follows the rules of WikiTree for other websites
([Help:App Policies](https://www.wikitree.com/wiki/Help:App_Policies), read on 29.11.2026): the API instead of the
pages, an app ID with every request, the data only after a click, nothing kept beyond the session, no biographies.
The module stores nothing and shows neither who took a test nor kit numbers or GEDmatch IDs, since the
[terms](https://www.wikitree.com/about/terms.html) forbid collecting personal information. The web server sends the
WikiTree ID to WikiTree; visitors' browsers do not contact WikiTree. With hh_legal_notice installed, WikiTree is
listed as a service in the privacy policy while the look-up is on.

## DNA matches

A match is the amount of DNA two people share, as a testing company reports it. Editors enter one with
"Add a DNA match" on the tab.

A match with an individual in the tree and a table of segments is written in the form of Gramps, so that Gramps
and Gramps Web see it as a match after a GEDCOM import:

```
1 ASSO @I12@
2 RELA DNA
2 NOTE Chromosome,Start,End,cM
3 CONT 1,31096348,50093545,21.1
3 CONT 2,58299515,105875496,45.8
3 CONT Provider: FamilyTreeDNA
3 CONT Date: MAR 2024
2 RESN confidential
```

The table comes first, because Gramps takes the delimiter from the first line of the note. Provider and date
follow as note lines, since GEDCOM has no place for them under `ASSO`; Gramps skips these lines. The total is the
sum of the table. If a different total is entered, or a line after the table would contain three commas (Gramps
would read it as a segment), the match is written in the other form.

Every other match, without a table or with somebody outside the tree, is written as:

```
1 FACT 849.9
2 TYPE DNA Match
2 DATE 2024
2 AGNC AncestryDNA
2 _ASSO @I12@
3 RELA DNA
2 NOTE Segments: 25
3 CONT Longest segment: 46.9
2 RESN confidential
```

The value is the shared DNA in centimorgans. `_ASSO` links the other individual; webtrees then shows the entry at
both. A match with somebody who is not in the tree has no `_ASSO` and a note line `Match: J. S.` instead. The
number of segments and the longest segment are optional. Gramps and Gramps Web do not recognise this form as a
match: they import it as an attribute "DNA Match" and drop `_ASSO` and `AGNC`. Without a table Gramps Web could
not show the amount anyway, since it adds up the segments.

The module reads both forms, also matches that Gramps and Gramps Web wrote, an association `1 ASSO` with
`2 RELA DNA` and the table of shared segments in the note. It takes the total, the number of segments and the longest segment from the
table and tells whether a segment is on the X chromosome; it uses the positions for the chromosome map.

It also reads the form that the [webtrees handbook in the GenWiki](https://wiki.genealogy.net/Webtrees_Handbuch/Genealogischer_Prozess#Kl%C3%A4rung_von_verwandtschaftlichen_Beziehungen_durch_DNA-Tests) proposes (in German): `ASSO` with
`RELA DNA` and in the note a Markdown table of the segments (`|Chromosom |Anfangsposition |Endposition|Größe |SNPs |`,
size as `27.5 cM`) and a table with "Gemeinsame Segmente", "Gesamtgröße" and "Größtes Segment". The total counts
only if it is given in cM. The module does not write this form.

A whole list can be read at once with "Import a list of matches": paste the file that the testing company lets
you download, either a list with one line per match or a file with one line per shared segment. The module shows
the list first and proposes for each line who in the tree it could be. You choose per match: an individual in
the tree, somebody outside the tree (stored under initials) or leave out. Matches that are recorded already are
marked. The columns are found by words in the header line, because the companies name them differently.

For each match the tab shows:

- the relationship in the tree, worked out from the nearest common ancestors through biological parents, with
  the common ancestors and a link to the relationship chart of webtrees;
- the amount usually shared for this relationship, and a note if the recorded amount is outside that range;
- for a match without a relationship in the tree: the relationships for which this amount has been reported;
- whether the two can share X-DNA according to the tree, with the nearest common X ancestor, and a note if a
  segment on the X chromosome is recorded although the tree shows no common X ancestor.

If two people are related in more than one way of similar closeness the usual range is not shown. A second,
much more distant relationship is only noted.

The usual amounts are from the [Shared cM Project 4.0](https://thegeneticgenealogist.com/2020/03/27/version-4-0-march-2020-update-to-the-shared-cm-project/)
by Blaine T. Bettinger, published by the author under CC BY 4.0. They are reported by test-takers, do not allow
for pedigree collapse or endogamy, and are a hint, not proof.

"Who could take a test?" lists the living individuals on the Y-DNA and mtDNA line of an individual, as far as
the user may see them, and marks those who have an entry for the line.

### Estimate of the degree of relationship

If the number of segments is recorded for a match (or a table of segments), the card of the match shows how
likely each degree of relationship is. The module computes the model of recent ancestry of ERSA
(Huff et al., [Maximum-likelihood estimation of recent shared ancestry](https://pmc.ncbi.nlm.nih.gov/articles/PMC3083094/),
Genome Research 2011, equations 5 to 8): the number of segments is Poisson distributed, their length exponential,
both depending on the number of generations between the two. Gramps Web estimates with the same model. Ready-made
tables of probabilities (DNA Painter, AncestryDNA) are not used; they are not free to use.

Degrees: the second degree are half siblings, grandparents, uncles and aunts; the third first cousins; the fifth
second cousins; the seventh third cousins. If number and amount fit the relationship in the tree badly (less than
a hundredth of the likelihood of the best degree), the match carries a note with the ratio, as in Gramps Web,
for example "1 : 500" against the most likely degree.

Limits:

- It is a model, not a test result, and it tells degrees apart only.
- Every kind of relationship counts as equally likely beforehand.
- It recognises parent and child and full siblings only with a table of segments with positions, by the share of
  the chromosomes that the segments cover (as Gramps Web does): parent and child nearly all, full siblings about
  3/4, other relatives of the second degree about 1/2. The limits come from a simulation
  ([`tools/coverage-simulation.py`](tools/coverage-simulation.py)) that matches the values of Hill and Weir (2011)
  for half siblings and grandparents. Without positions there is no estimate above 2300 cM.
- It is not valid with endogamy, pedigree collapse or more than one relationship.
- The second half of ERSA, the DNA that unrelated people of one population share, is left out. Beyond the seventh
  degree the estimate is unreliable. Huff et al. report for the full method: within one degree for 97 % of
  relatives of the first to fifth degree and for 80 % of the sixth and seventh.
- The model assumes that segments are reported from 7 cM. The companies count differently.

### Placing a match outside the tree

For a match with somebody outside the tree, "Find a place in the tree" leads to a page that collects all matches
recorded under the same name in the tree and tries out where the person could hang: as a descendant of a tested
individual or of one of their ancestors (up to five generations up), up to six generations below, through a child with a
partner in the tree or with somebody outside it (then a half relationship along that line). For every place the tree gives the relationship to each tested
individual; the model of the estimate says how well the number of segments and the amount fit it. The values of
all matches are multiplied, as in "What Are The Odds?" at DNA Painter; the page shows the ten best groups with the
ratio to the best ("1 : n"). Places with the same relationship to every tested individual cannot be told apart by
DNA and are shown together. The search can be limited to the descendants of one ancestor.

Limits: only matches with the number of segments count. If a parent of a tested individual has tested as well,
only the parent counts. Siblings among the tested individuals make the result too sure; the page says so. Parents,
children and full siblings of the tested individuals are not considered. The person outside the tree is found by
the recorded name only. Nothing is written to the tree.

## Overview of a tree

Lists > DNA shows everything the user may see in one tree:

- the Y-DNA and mtDNA lines that have an entry, each with its earliest known ancestor and the individuals with an
  entry, and a note if haplogroups on one line begin with different letters or if Y-DNA is recorded for a woman;
- all matches with the relationship in the tree, and notes where the recorded amount is outside the usual range
  or a segment on the X chromosome is recorded without a common X ancestor;
- all tests and haplogroups; managers also see the restriction of each entry.

The menu entry appears as soon as the tree has DNA entries.

## DNA coverage

Nobody can test an ancestor who has died, but their descendants carry parts of their DNA. "DNA coverage" on the
tab estimates how much of the autosomal DNA of an individual is represented by descendants with a test, and lists
the living descendants whose test would add most.

The estimate follows Paul Woodbury,
[Covering your bases: introduction to autosomal DNA coverage](https://www.legacytree.com/blog/introduction-autosomal-dna-coverage)
(Legacy Tree Genealogists, 2018): a child has half of the DNA of a parent, two children together about 75 %, and
every generation halves the share. Counted are autosomal tests and both sides of every match that the user may
see. The figures are averages.

## Ancestors supported by DNA

"Ancestors supported by DNA" on the tab lists the links between child and parent among the ancestors of an
individual, five generations up, and names the matches that speak for each link. The rule is that of WikiTree for
a single autosomal match ([Help:DNA Confirmation](https://www.wikitree.com/wiki/Help:DNA_Confirmation)): the two
are third cousins or closer according to the tree, and then every link from each of them up to their nearest
common ancestors is supported. The module also asks that the shared amount lies within the range of the Shared cM
Project for that relationship. A half relationship counts one generation less, because it shares half as much.

Supported is not proven: the DNA fits the tree, and it could fit another tree as well. More distant cousins need
three people who share the same segment; that is not looked at. Matches between people who are related in more
than one way are left out. Nothing is written to the tree; the page is derived from the matches.

## Groups of shared matches

"Groups of shared matches" on the tab sorts the matches of an individual into groups of people who also match
each other. Such a group usually descends from the same ancestors and shows from which part of the family a match
comes. The procedure is the Leeds method of Dana Leeds
([DNA Color Clustering](https://www.danaleeds.com/dna-color-clustering-the-leeds-method-for-easily-visualizing-matches/)):

- Groups start from matches of 90 to 400 cM (second and third cousins). The highest starts the first group, and
  everybody who also matches that match joins it. The highest match without a group starts the next one. Somebody
  can be in several groups.
- Closer relatives (above 400 cM) and more distant ones (below 90 cM) start no group. They are shown in every
  group of the people they match.
- If most of the people in one group are in another as well, the page says so. Leeds joins such groups; the
  module joins nothing by itself.

Two matches count as matching each other if a match between them is recorded in the tree, or if one is named in
the field "Shared matches" of the other. The field writes a line of the note:

```
2 NOTE Match: J. S.
3 CONT Shared matches: I88; M. K.
```

An individual in the tree is named there by the ID, anybody else by the name as it is recorded at their own
match. The module tells people outside the tree apart by this name only: two different people with the same
initials count as one. A group is a hint, not proof. According to Leeds the method does not work where ancestors
are related to each other in many ways.

### Segments shared by three

The same page shows members of the tree where the individual and two of their matches all share the same region
(triangulation). All three pairs must share the region, the two matches with each other as well
(Blaine Bettinger, [A Triangulation Intervention](https://thegeneticgenealogist.com/2016/06/19/a-triangulation-intervention/)),
so it takes three tables of segments. What counts is the part common to all three, from 7 cM, on the X chromosome
from 15 cM (recommended in the [MyHeritage wiki](https://www.myheritage.com/wiki/Genetic_triangulation)). If two
of the three are parent and child, grandparent and grandchild or siblings, the page says so: they say the same
thing twice.

The cM of the common region cannot be worked out from the cM of the segments. The module reads them from the
genetic map of the HapMap project (phase II, GRCh37), thinned out by Amy Williams
([min_map](https://github.com/williamslab/min_map), GPL-3.0), with linear interpolation between the points, as
DNA Painter does. The companies use their own maps, so their figures can differ by a centimorgan or two. A shared
segment says that there is a common ancestor, not who it is. The page "Ancestors supported by DNA" does not use
these segments.

## Chromosome map

If matches have a table of shared segments with positions (the form of Gramps), the tab links to a chromosome map
of the individual. It draws the chromosomes 1 to 22 and X with the shared segments.

- Each chromosome has two tracks, one for the copy from the father and one for the copy from the mother. The side
  follows from the tree; if the table of segments gives it (column `Side` with `P` or `M`, as in Gramps Web), the
  table counts. The page also tells which share of the chromosomes the segments of each side cover.
- A segment has the colour of the nearest common ancestors of the two individuals in the tree. Without any work
  by hand this shows from which line a stretch of DNA comes, as far as the tree is right. Matches without a
  relationship in the tree are grey.
- Below the map: regions where segments of different matches overlap. Only matches from the same line of the tree
  are listed; according to the tree the others are on different copies of the chromosome. An overlap is a hint at
  a common ancestor, certain only if the two matches also match each other there.
- Segments get there with a match: "Add a DNA match" has a field for the lines of one match from the segment
  file of a testing company (FamilyTreeDNA, MyHeritage, GEDmatch). The module recognises the columns and stores the
  table in the form of Gramps. A file with several matches is refused; paste one match at a time.
- The map is never shown to visitors, whatever the restriction of the entries says; it needs a member of the tree.
  Within that, each match is shown only to users who may see its entry.
- Positions are taken as recorded, for the reference genome GRCh37, which the testing companies use. The image is
  made on the server; the module uses no JavaScript for it.

Not part of the module: comparison of raw data, clustering, triangulation across several kits.

### Protection of DNA entries

DNA information is sensitive and says something about relatives as well. The module protects it with the
restriction notice of GEDCOM (`RESN`) at each entry, because that is what webtrees applies everywhere: on the facts
tab, in exports with privacy, and for other modules. It keeps working if this module is removed.

- Every entry the form creates has a restriction: for a living individual `confidential` (managers of the tree),
  otherwise `privacy` (members). The editor can choose another level.
- Entries from an import or from the normal editing have no restriction. Managers see a notice on the tab, and
  the control panel (Modules > DNA) shows the number per tree. A page lists these entries and adds the restriction
  after confirmation. Nothing is changed without confirmation, and an existing restriction is never replaced.
- A match concerns two people. It is restricted to the managers unless both individuals are in the tree and
  dead; then to the members. The form asks not to enter the full name of a living person who is not in the tree.
- For a match in the form of Gramps the restriction is written below `ASSO`. Neither GEDCOM 5.5.1 nor GEDCOM 7.0
  defines `RESN` there, but webtrees 2.2 applies it and keeps it when the entry is edited.
- **A restriction does not survive the move to Gramps.** Gramps and Gramps Web drop `RESN` on a GEDCOM import,
  below `ASSO` as at any other place; `RESN` at an individual does not make it private either (checked with Gramps
  Web API 3.26.0). After moving a tree with DNA entries to Gramps or Gramps Web, mark them private there. Or
  export from webtrees with "Apply privacy settings" set to Member or Visitor (control panel > Manage family
  trees > Export): then restricted entries are not in the file at all. The same holds for any other program
  that may not keep `RESN`.

The module tells the privacy policy of [hh_legal_notice](https://github.com/hartenthaler/hh_legal_notice) which
external service it contacts (GitHub, for the YFull trees, only when an administrator fetches them) and how it
protects DNA entries, if that module is installed.

Whether a haplogroup or the mere fact of a test is "genetic data" under Article 9 GDPR has not been decided by any
authority or court we could find. Publishing on a public website is not covered by the household exemption (CJEU,
C-101/01 Lindqvist). The operator of a site remains responsible for what it shows. This module is not legal advice.

## For other programs

The module answers the same questions as its pages in JSON, for apps and other programs: the evaluation of an
individual, the test candidates, the overview of a tree, the chromosome map, and adding a test or a match. The
routes are described in [docs/API.md](docs/API.md). They follow the rights of the webtrees user who calls them.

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
the module recognises, `src/Dna/MatchData.php` the forms of a match.
