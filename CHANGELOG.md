# Changelog

## 0.23.1 (2026-11-29)

- Dutch translation by TheDutchJewel (texts up to 0.20.1; the newer ones are still in English). Three lines that
  would have stopped the page are corrected, and the names of uncles and aunts follow the new order.
- A test checks every translation for the placeholders and markup of the English text.

## 0.23.0 (2026-11-29)

- Ancient DNA: the ancient individuals of the Allen Ancient DNA Resource (CC0) nearest to the paternal and the
  maternal line of an individual, with date, place, haplogroup and publication. The table is fetched once by an
  administrator. Harvard Dataverse is reported to hh_legal_notice as a service.
- JSON routes level 14: `ApiAncient`, `ancient` in `ApiInfo`.
- Relationship names in one order: uncle, aunt, nephew, niece (as in "uncles and aunts" elsewhere).
- README: pictures of the Y-STR comparison and of ancient DNA; what an administrator fetches after installing.

## 0.22.0 (released as part of 0.23.0)

- Y-STR: a Y-DNA test can have its STR results, as a list or the CSV file of FamilyTreeDNA. The tab compares them
  with the other men in the tree: genetic distance by the rules of FamilyTreeDNA at the largest common panel, the
  markers compared, and a warning if men of one paternal line in the tree are above the limit for a match.
- The age of a Y-DNA or mtDNA haplogroup as YFull estimates it, with the range. Fetch the trees again for the ranges.
- JSON routes level 13: kind `y-str` with `str`, `yStr` in `ApiPerson`, `str` in `ApiAddTest`, `age` at entries.

## 0.21.0 (released as part of 0.23.0)

- DNA on WikiTree: if an administrator switches it on, members can look up on the DNA tab which DNA tests WikiTree
  connects to the profile of an individual, with the Y-DNA and mtDNA haplogroups and a comparison with the line in
  the tree. Asked only on a click, nothing stored, test takers not shown, as the rules of WikiTree require. The
  WikiTree ID is read from `EXID` (GEDCOM 7), `WWW` or `REFN` with `TYPE wikitree.user_id`.
- JSON routes level 12: `ApiWikiTree`, `wikiTreeId` in `ApiPerson`, `wikitree` in `ApiInfo`.
- WikiTree is reported to hh_legal_notice as a service while the look-up is on.

## 0.20.1 (released as part of 0.23.0)

- `privacyNotices()` for the privacy policy of hh_legal_notice: GitHub as the external service for the YFull trees,
  and the measures the module takes to protect DNA entries.
- README: export with privacy settings when a file goes to Gramps or another program that may not keep `RESN`.

## 0.20.0 (2026-11-28, pre-release)

- mtDNA haplogroup from a list of mutations (differences from the rCRS or the RSRS), placed in the YFull MTree by
  the method of HaploGrep. The list is always stored for managers only. The trees must be fetched once more.
- JSON routes level 11: `calculated` for mtDNA lists with `match`, `mutations` in `ApiAddTest`, `mtreeMutations`.
- Placing a match: a relationship without a usual name is no longer called a direct line.
- README with screenshots.
- A match with an individual in the tree and a table of segments is written in the form of Gramps (`1 ASSO` with
  `2 RELA DNA`, the table first in the note), so that Gramps and Gramps Web see it as a match after a GEDCOM
  import. Provider and date are note lines `Provider:` and `Date:` there. Every other match keeps the form
  `1 FACT` with `TYPE DNA Match`, which Gramps imports only as an attribute.
- README: a restriction (`RESN`) does not survive a GEDCOM import into Gramps or Gramps Web.

## 0.19.0 (unreleased)

- Find a place in the tree for a match outside the tree: from all matches recorded under the same name, the
  places as a descendant of a tested individual or of an ancestor are ranked by how well all matches fit (as
  "What Are The Odds?" at DNA Painter, with the model of the estimate). JSON route `ApiPlacement`.
- With a table of segments with positions the estimate recognises parent and child and tells full siblings
  from other relatives of the second degree, by the share of the chromosomes that the segments cover.
  The limits come from a simulation in tools/coverage-simulation.py. JSON routes level 10: `coverage`, `firstDegree`.

## 0.18.0 (unreleased)

- A column "Side" (P or M) in a table of segments, as Gramps Web writes it, puts the segment on the paternal or
  maternal track of the chromosome map.
- A relationship in the tree that the segments speak against is shown as "1 : n", as in Gramps Web; JSON routes
  level 9: `treeRatio`.

## 0.17.0 (2026-11-28, first published version)

- Matches in the form of the webtrees handbook in the GenWiki are read: Markdown tables of segments and figures.
- DNA coverage says when the individual has tested; JSON routes level 8: `selfTested` in `ApiCoverage`.

## 0.16.0 (not published separately)

- Estimate at a match: how likely each degree of relationship is for the number of segments and their total
  length, and a note if they are unlikely for the relationship in the tree.
- JSON routes level 7: `estimate` and the warning `unlikely-for-relationship` at matches.

## 0.15.0 (not published separately)

- Groups of shared matches: the matches of an individual sorted by who also matches whom (Leeds method).
- Field "Shared matches" when a match is added.
- Segments shared by three (triangulation), with the cM of the common region from a genetic map.
- JSON routes level 6: `ApiClusters`, `shared` in `ApiAddMatch`, `sharedMatches` at matches.
- JSON routes: a language tag that webtrees does not have (`de-DE`) is no longer an error.

## 0.14.0 (not published separately)

- Ancestors supported by DNA: which links between child and parent the recorded matches speak for.
- JSON routes level 5: `ApiEvidence`.

## 0.13.0 (not published separately)

- DNA coverage: how much of the DNA of an ancestor tested descendants represent, and whose test would add most.
- JSON routes level 4: `ApiCoverage`.

## 0.12.0 (not published separately)

- Import a whole list of matches from the file of a testing company, with a preview and a proposal for each match.

## 0.11.0 (not published separately)

- JSON routes level 3: `ApiLines` gives the inheritance lines of an individual.

## 0.10.0 (not published separately)

- The tree of mitochondrial DNA of YFull is fetched as well; mtDNA haplogroups of one line are checked against it.
- Links from a haplogroup to YFull and FamilyTreeDNA Discover, and from a match to the Shared cM tool.
- JSON routes level 2: `links` at entries, `sharedCmUrl` at matches, `mtree` in `ApiInfo`.

## 0.9.0 (not published separately)

- JSON routes for other programs, see docs/API.md.
- Faster with many matches in large trees.

## 0.8.0 (not published separately)

- Chromosome map with a paternal and a maternal track per chromosome and the share covered on each side.
- Matches on the tab as cards; relationships named as webtrees names them.

## 0.7.0 (not published separately)

- A table of segments from the file of a testing company can be pasted when a match is added.

## 0.6.0 (not published separately)

- Chromosome map of the shared segments of an individual, coloured by the nearest common ancestors in the tree,
  with the overlaps between matches of the same line. Never shown to visitors.

## 0.5.0 (not published separately)

- Y-DNA haplogroup from a list of tested SNPs, with the YTree of YFull fetched on request in the control panel.
- Entries of one paternal line are checked against that tree.

## 0.4.0 (not published separately)

- List "DNA" for a tree: lines with an entry, all matches, all tests and haplogroups, with notes on contradictions.

## 0.3.0 (not published separately)

- DNA matches on the tab: shared cM, segments and longest segment, set against the relationship in the tree,
  the usual range from the Shared cM Project, and whether X-DNA can be shared according to the tree.
- Form to add a match with an individual in the tree or with somebody who is not in the tree.
- Matches in the form of Gramps (association with a table of segments) are read.
- Page "Who could take a test?" with the living individuals on a Y-DNA or mtDNA line.
- The guard now also covers matches.

## 0.2.0 (not published separately)

- Tab "DNA" on the page of an individual: DNA tests and haplogroups, and relatives on the same Y-DNA or mtDNA line.
- Form to add a DNA test. New entries get a restriction notice (`RESN`).
- Page for managers that lists DNA entries without a restriction and adds it after confirmation.

## 0.1.0 (not published separately)

- Chart "DNA inheritance lines": ancestors and descendants on the Y-DNA, mtDNA and X-DNA line of an individual.
- English and German.
