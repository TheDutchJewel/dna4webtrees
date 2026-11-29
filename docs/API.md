# JSON routes

The module answers the same questions as its pages in JSON, for other programs. The apps wtWin and wtAnd use
these routes. Level 1 since version 0.9.0, level 2 since 0.10.0, level 3 since 0.11.0, level 4 since 0.13.0, level 5 since
0.14.0, level 6 since 0.15.0, level 7 since
0.16.0, level 8 since 0.17.0, level 9 since 0.18.0, level 10 since 0.19.0, level 11 since 0.20.0, level 12 since 0.21.0, level 13 since 0.22.0, level 14 since 0.23.0.

## Conventions

- Address: `/module/_dna4webtrees_/<Action>/<tree>`, or with `index.php?route=` in front if the site has no
  pretty URLs. `ApiInfo` needs no tree.
- The caller comes with the session cookie of a webtrees user. Everything is read with the rights of that user.
  An answer never contains more than the pages of the module show to the same user.
- Individuals are given by their XREF only. Names, dates and pictures are a matter of webtrees.
- Every answer has `ok` and `level`. An error is answered with HTTP 200, `"ok": false`, `error` (a code) and
  `status` (the HTTP status that is meant). Some web servers replace the body of a 4xx answer, so the status
  code itself is not used. Two cases are answered by webtrees before the module is asked: an unknown tree
  (HTTP 404) and a POST without a valid CSRF token (redirect).
- `level` rises when an answer gets new fields. Existing fields stay.
- Warnings are codes. The name of a relationship comes as a code and as text; the text is the one of webtrees.
  `?lang=de` asks for the language of the answer.
- Writing needs POST and the CSRF token of the session, as a field `_csrf` or a header `X-CSRF-TOKEN`.

Error codes: `individual-not-found`, `not-logged-in`, `not-member`, `not-editor`, `test-type-unknown`,
`match-incomplete`, `table-unreadable`, `table-several-matches`, `parameter-invalid`, `wikitree-off`, `no-wikitree-id`,
`server-error`.

## Reading

| Action | Parameters | Answer |
|-|-|-|
| `ApiInfo` | | `module`, `version`, `ytree` and `mtree` (versions of the YFull trees or null; `mtree` since level 2), `mtreeMutations` (since level 11), `wikitree` (since level 12: the look-up on WikiTree is on), `ancient` (since level 14: version of the ancient samples or null), `providers`, `testTypes`, `restrictions` |
| `ApiLines` | `xref`, `line` (`y`, `mt`, `x`), `direction` (`ancestors`, `descendants`), `generations` | the inheritance line as the chart shows it, see below. Since level 3. |
| `ApiPerson` | `xref` | what the tab "DNA" shows: `entries`, `lines`, `matches`, `canEdit`, `unprotected`; `wikiTreeId` (since level 12: set if the look-up on WikiTree is on and the user is a member); `yStr` (since level 13: the genetic distance of the Y-STR result to the other men with one, closest first: `xref`, `level` (largest panel both have, 0 if none), `distance` (at that panel, null if none), `limit` (of FamilyTreeDNA for that panel), `markers` (compared), `distanceAll` (over all markers both have), `sameLine` (one paternal line in the tree)) |
| `ApiTesters` | `xref` | per line `y` and `mt`: `earliestAncestor`, `onLine`, `living` (list of `xref`, `hasEntry`) |
| `ApiCoverage` | `xref` | `coverage` (0 to 1), `descendants`, `generations`, `tested` (XREFs of descendants), `candidates` (list of `xref`, `gain`): how much of the autosomal DNA of the individual tested descendants represent, and whose test would add most. `selfTested` (since level 8): a test or a match is recorded for the individual; then `coverage` is 1 and `candidates` is empty. Since level 4. |
| `ApiClusters` | `xref` | The matches of the individual in groups of people who also match each other (`method`: `leeds`, `minimumCm`, `maximumCm`). `matches`: `other` (XREF) or `name`, `private`, `cm`, `inRange`, `groups` (numbers of the groups, from 0). `groups`: `size` (members in range) and `added`. `overlaps`: pairs of group numbers where most of the first group is in the second. `pairs`: pairs of matches known to match each other. `unknownSharedNames`: names in a `Shared matches` line that are no match of the individual. `triangulation`: null unless the user is a member of the tree; else `minimumCm`, `minimumCmX`, `build`, `unchecked` and `groups` with `members` (three XREFs), `independent` and `regions` (`chromosome`, `start`, `end`, `cm` of the part common to all three). Since level 6. |
| `ApiPlacement` | `xref`, `name`, `below` | Where somebody outside the tree could hang, from all matches recorded under `name` (as at the match, e.g. `J. S.`). `used`, `dropped` (a parent has tested too), `siblings`, `without` (no number of segments), `groups`, best first: `ratio` (n in "1 : n" against the best), `places` (`anchor` XREF or null if not visible, `down` generations below it, `withPartner`, `partner` XREF of the other parent in the tree or null) and `relationships` per tested individual (`code`, `text`, `up`, `down`, `half`). `below` limits the places to an individual and their descendants. Since level 10. |
| `ApiEvidence` | `xref` | `generations`, `rule` (`wikitree-single-match`), `links`: for each link between `child` and `parent` among the ancestors, `generation`, `supported` and the `matches` that speak for it (`recordedAt`, `factId`, `other`, `cm`, `relationship` as a code). Supported is not proven, see the README. Since level 5. |
| `ApiOverview` | | what the list "DNA" shows: `lines`, `matches`, `entries`, `unprotected` |
| `ApiChromosomes` | `xref` | `svg`, `legend`, `coverage`, `overlaps`, `overlapsLeftOut`, `matchesWithoutSegments`, `build`. Members only. |
| `ApiAncient` | `xref` | The ancient samples nearest to the lines of the individual. `version`; `status` with `y` and `mt`: `ok`, `none` (no haplogroup on the line), `unplaced` (none placed in the YFull tree, or samples not fetched) or `far` (no sample near it); `lines` with `y` and `mt`, each null unless `ok`, else `haplogroup` (the deepest recorded on the line), `from` (XREF of who has it), `calculated` (worked out from a list of SNPs or mutations), `contradiction` (as in `ApiPerson`), `shared` (the deepest clade shared with the samples), `tmrca` (of `shared`, years before present, YFull), `count`, `below` (how many are in a clade below `haplogroup`) and `samples` (at most 10, oldest first: `id`, `haplogroup`, `date`, `dateBp`, `locality`, `country`, `latitude`, `longitude`, `publication`, `doi`). Data: AADR, CC0. Since level 14. |
| `ApiWikiTree` | `xref` | The DNA tests that WikiTree connects to the profile of the individual: `wikiTreeId`, `url`, `wikiTreeError` (null, `not-found`, `unreachable`, `unreadable`), `counts` (`au`, `y`, `mt`, `other`), `yHaplogroups`, `mtHaplogroups`, `yContradiction` and `mtContradiction` (as in `ApiPerson`, against the line in the tree), `comparedY`, `comparedMt`. Members only, and only if `ApiInfo` says `wikitree`. Asks WikiTree on every call and stores nothing (rules of WikiTree): call it when the user asks, not when a page opens. Since level 12. |

### Lines

`generations` is 8 if not given and at most 30 for `y` and `mt`, 12 for `x`. Every individual is given as
`xref`, `private` (the user may not see who it is) and `sex` (`M`, `F`, `U`).

Ancestors: `root`, `line`, `direction`, `generations` and `generationsList`, a list of

```json
{"generation": 2, "possible": 2, "people": [{"xref": "I19", "private": false, "sex": "M", "sosa": [6], "carrier": true, "stop": null}]}
```

Generation 0 is the individual asked for. `possible` is the number of ancestors a complete tree has on this line
in this generation. `carrier` is false only for a woman at the start of a Y-DNA line; the line shown is that of
her father. `stop` is null, `non-biological` or `unknown-sex`.

Descendants: `root`, `line`, `direction`, `generations`, `count` and `tree`, a nested

```json
{"xref": "I21", "private": false, "sex": "M", "carrier": true, "passesOn": true, "stop": null, "children": []}
```

Whether a line continues through a private individual depends on the tree setting "Show private relationships",
as on the chart.

### Entries and matches

An entry (test, haplogroup, other DNA entry):

```json
{
  "xref": "I1",
  "factId": "7fb3c72c37dde5dcaf2b0eb9ac37a956",
  "kind": "y-other",
  "value": "M269+, U106+, Z381+, Z301-",
  "type": "Y-DNA",
  "provider": "",
  "date": "",
  "calculated": {"clade": "R-S263", "lineage": ["…", "R-U106", "R-S263"], "tree": "YFull 14.06.0", "tie": false, "unknown": []},
  "restriction": ""
}
```

`kind` is one of `test`, `y-haplogroup`, `mt-haplogroup`, `y-other`, `y-str` (since level 13), `mt-other`, `autosomal`,
`other`. An entry of kind `y-str` has `str`: `markers` (counted as FamilyTreeDNA does), `level` (largest complete panel,
0 if none) and `values` (marker => list of the values of its copies, a null value is 0).
`calculated` is null unless the value is a list of SNPs and the YFull tree has been fetched. Since level 11 also for
a list of mtDNA mutations (entries on the maternal line); `match` is then the agreement in percent (HaploGrep
method), and `unknown` lists the mutations the clade does not explain. `ApiInfo` has `mtreeMutations`: whether the
mtDNA tree was fetched with 0.20.0 or later, which is needed for this.
`restriction` (`confidential`, `privacy`, `none` or empty) is given only to users who can change the entry.
Since level 13 an entry on the Y or mt line has `age`: null, or `clade`, `version`, `formed`, `tmrca` and their ranges
`formed_low`, `formed_high`, `tmrca_low`, `tmrca_high` (years before present, YFull; the ranges are null if the trees
were fetched before 0.22.0).
Since level 2 an entry has `links`, a list of `site` and `url` with pages about the haplogroup on other websites.

`lines` has `y` and `mt`, each with the `entries` of other individuals on the same line and `contradiction`:
null, or `{"by": "tree", "names": ["R-S263", "I-DF29"]}`, or `{"by": "letter", "names": ["I", "R"]}`.

A match:

```json
{
  "recordedAt": "I1",
  "factId": "9ed14462bf60354d3f17794e8fd5f212",
  "other": "I12",
  "private": false,
  "name": null,
  "cm": 849.9,
  "segments": 25,
  "longest": 46.9,
  "segmentsOnX": 0,
  "hasSegmentTable": true,
  "provider": "",
  "date": "",
  "relationship": {"code": "1C", "text": "first cousin", "half": false, "multiple": false, "distant": false},
  "commonAncestors": ["I15", "I16"],
  "usual": {"average": 866, "minimum": 396, "maximum": 1397},
  "outsideRange": false,
  "candidates": [],
  "x": {"possible": false, "nearestCommonAncestor": null},
  "warnings": ["unrestricted"]
}
```

- `other` is null and `name` is set for a match with somebody who is not in the tree. `other` is null and
  `private` is true if the individual is in the tree but the user may not see who it is.
- `relationship.code`: `PC` parent or child, `GP` grandparent, `GGP` great-grandparent, `SIB` sibling,
  `AUNT`, `GAUNT`, `GGAUNT` aunt or uncle and their greats, `1C`, `1C1R`, `2C` and so on for cousins; a leading
  `H` means half. Null for a direct line beyond great-grandparents.
- `usual` is the range of the Shared cM Project 4.0 for this relationship, null if the two are related in more
  than one way of similar closeness or the relationship is not in the table.
- `candidates` lists, for a match without a relationship in the tree, the relationships for which this amount
  has been reported, as `code` and `text`.
- `segmentsOnX` is null if no table of segments is recorded.
- `provider` and `date` come from `AGNC` and `DATE`, for a match in the form of Gramps from the note lines
  `Provider:` and `Date:` (since 0.20.0).
- `sharedCmUrl` (since level 2) is the address of the Shared cM tool at DNA Painter with this amount, or null.
- `estimate` (since level 7) is null unless the number of segments is recorded and the model applies (not above
  2300 cM). Else: `model` (`ersa-recent-ancestry`, Huff et al. 2011), the figures used (`segments`, `cm`,
  `threshold`), `degrees` as a list of `degree`, `orMore` (true for the ninth degree, which stands for all more
  distant ones) and `probability`, `treeDegree` (the degree of the relationship in the tree, or null),
  `treeRatio` (since level 9: n in "1 : n", how many times more likely the most likely degree is than the
  relationship in the tree, or null; null as well when parent and child do not fit the coverage), `conflict` (the
  figures are unlikely for that relationship, n above 100), and since level 10 `coverage` (share of the chromosomes
  1 to 22 covered by the segments, null without positions) and `firstDegree` (`parent-child` or `full-siblings`:
  what degree 1 in `degrees` stands for, null if degree 1 is not listed). Degree 1 occurs only with a coverage.
  Degrees: 2 half siblings, grandparents, aunts;
  3 first cousins; 5 second cousins; 7 third cousins. See the README for the limits of the model.
- `warnings`: `unrestricted` (only for users who can change the entry), `outside-range`,
  `multiple-relationships`, `distant-second-relationship`, `x-segment-without-common-x-ancestor`,
  `unlikely-for-relationship` (since level 7).

## Writing

Both actions take `xref` in the address and the fields of the forms of the module. The user needs the right to
edit the individual. The entries are written as described in the README; the restriction follows the rules of
the module unless `restriction` is given.

| Action | Fields |
|-|-|
| `ApiAddTest` | `test_type` (`Autosomal`, `Y-DNA`, `mtDNA`), `provider`, `date`, `haplogroup`, `mutations` (since level 11, mtDNA only: stored for managers only; fills `haplogroup` if empty), `str` (since level 13, Y-DNA only: Y-STR results as a list or the CSV file of FamilyTreeDNA; errors `str-unreadable`, `str-only-ydna`), `note`, `restriction` |
| `ApiAddMatch` | `other` (XREF) or `name`, `cm`, `segments`, `longest`, `provider`, `date`, `note`, `table`, `shared`, `restriction` |

`table` takes the lines of one match from the segment file of a testing company. `shared` (since level 6) takes
the other matches of the individual who also match this match, separated by semicolons: an XREF for an individual
in the tree, otherwise the name as recorded at that match. A match has them as `sharedMatches`. Since 0.20.0 a
match with `other` and a `table` is written in the form of Gramps (see the README), unless `cm` differs from the
total of the table. Changing and deleting an entry
is done with the normal editing of webtrees.
