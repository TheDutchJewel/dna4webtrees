# dna4webtrees

[English](README.md) · **Deutsch**

Ein Zusatzmodul für [webtrees](https://webtrees.net/) für DNA in der Familienforschung:

- ein Diagramm, das für eine Person die Vererbungslinien von Y-DNA, mitochondrialer DNA und X-DNA zeigt: die
  Vorfahren, von denen die Person sie haben kann, und die Nachkommen, die sie von ihr haben können;
- ein Reiter "DNA" auf der Personenseite mit den DNA-Tests und Haplogruppen der Person, mit den Verwandten, die
  nach dem Baum auf derselben Y-DNA- oder mtDNA-Linie liegen, und mit ihren DNA-Treffern neben der Verwandtschaft
  aus dem Baum;
- Auswertungen der Treffer: Chromosomen-Karte, Gruppen gemeinsamer Treffer, von dreien geteilte Segmente,
  Einschätzung des Verwandtschaftsgrads, Einordnen eines Treffers, der nicht im Baum steht, Abdeckung eines
  Vorfahren durch getestete Nachkommen und durch DNA gestützte Vorfahren;
- Haplogruppen: Y-DNA aus einer SNP-Liste und mtDNA aus einer Mutationsliste in den Bäumen von YFull berechnet, das
  Alter jeder Haplogruppe, und ob die Haplogruppen einer Linie zusammenpassen;
- Y-STR-Ergebnisse, nach den Regeln von FamilyTreeDNA zwischen den Männern des Baums verglichen;
- die alten DNA-Proben, die der Vater- und der Mutterlinie am nächsten sind (Allen Ancient DNA Resource), und die
  DNA-Tests, die WikiTree mit einem Vorfahren verbindet;
- eine Liste "DNA" für den ganzen Baum, einen Wächter für ungeschützte Einträge und JSON-Routen für andere
  Programme, etwa die Apps wtWin, wtTux und wtAnd.

| | |
|-|-|
| Version | 0.23.1 |
| Sprachen | Englisch, Deutsch, Niederländisch (teilweise) |
| webtrees | 2.2.x, geprüft gegen den Entwicklungszweig (2.3.0-dev) |
| PHP | 8.3 oder neuer |
| Lizenz | GPL-3.0-or-later |

Das Diagramm wird aus den Verwandtschaften im Stammbaum abgeleitet. DNA-Tests und Treffer stehen als gewöhnliche
Einträge nach GEDCOM 5.5.1 im Baum. Das Modul hat keine eigenen Tabellen in der Datenbank und liest keine
Rohdaten-Dateien der Testanbieter; es arbeitet mit dem, was im Baum eingetragen ist, auch mit Segmenttabellen.

## Bilder

Alle Daten in den Bildern sind ausgedacht: der Testbaum [Falkenrath](https://github.com/thobgg/falkenrath-demo-tree).

Der Reiter "DNA" mit Tests, Haplogruppen (eine aus einer mtDNA-Mutationsliste berechnet), Verwandten auf derselben
Linie und Treffern neben der Verwandtschaft im Baum, mit der Einschätzung des Verwandtschaftsgrads:

![Reiter DNA](docs/images/tab-de.png)

Y-STR-Ergebnisse, nach den Regeln von FamilyTreeDNA mit den anderen Männern im Baum verglichen, das Alter jeder
Haplogruppe nach YFull und zwei Warnungen: Haplogruppen und STR-Ergebnisse einer Vaterlinie, die nicht zusammenpassen:

![Y-STR-Vergleich](docs/images/ystr-de.png)

Die alten Individuen, die der Vater- und der Mutterlinie am nächsten sind (Allen Ancient DNA Resource):

![Alte DNA](docs/images/ancient-de.png)

Chromosomen-Karte, gefärbt nach den nächsten gemeinsamen Vorfahren im Baum (nur für Mitglieder):

![Chromosomen-Karte](docs/images/chromosomes-de.png)

Gruppen gemeinsamer Treffer (Leeds-Methode) und von dreien geteilte Segmente:

![Gruppen gemeinsamer Treffer](docs/images/clusters-de.png)

Wo könnte ein Treffer außerhalb des Baums hängen?

![Im Baum einordnen](docs/images/placement-de.png)

Das Diagramm der Vererbungslinien, hier X-DNA:

![Diagramm X-DNA](docs/images/chart-de.png)

## Stand: frühe Fassung, in der Erprobung

Dies ist eine frühe Fassung. Sie ist mit automatischen Tests geprüft und mit einem Demo-Stammbaum, der für jede
Funktion Beispiele enthält, auch bewusst eingebaute Fehler, die das Modul finden muss. Was ihr als Nächstes fehlt,
ist die Erfahrung mit echten Testergebnissen der verschiedenen Anbieter.

DNA-Angaben brauchen mehr Sorgfalt als der übrige Stammbaum:

- Das Modul ist nicht von einem Juristen oder einer Datenschutzbehörde geprüft. Der Abschnitt zum Schutz weiter
  unten nennt, was die Quellen sagen und was offen ist. Er ist keine Rechtsberatung.
- Wer eine webtrees-Seite betreibt, entscheidet, was eingetragen wird und wer es sieht, und ist dafür nach dem für
  ihn geltenden Recht verantwortlich, in der EU nach der DSGVO. Genetische Daten sind dort besonders geschützt
  (Artikel 9).
- DNA-Angaben betreffen immer auch Verwandte, auch solche, die nie einen Test gemacht haben. Tragen Sie den Test
  oder den Treffer einer lebenden Person nur mit deren Zustimmung ein.
- Vorerst empfohlen: das Modul zuerst an einer Testkopie ausprobieren, DNA-Einträge auf Verwalter oder Mitglieder
  beschränkt lassen und Besuchern einer öffentlichen Seite nicht zeigen.

Rückmeldungen aus der Praxis, Fehlermeldungen und Hinweise auf Unklares sind als Issue willkommen.

## Installation

Die ZIP-Datei der [neuesten Fassung](https://github.com/thobgg/dna4webtrees/releases) herunterladen und im Ordner `modules_v4` von webtrees entpacken.
Danach liegt dort `modules_v4/dna4webtrees/module.php`. Das Diagramm erscheint im Menü Diagramme, der Reiter auf der
Personenseite, die Liste im Menü Listen. Die Zugriffsstufen je Baum werden in der Verwaltung unter Module
eingestellt wie bei jedem anderen Modul.

Einige Funktionen brauchen Daten, die nicht zum Modul gehören. Ein Administrator lädt sie in der Verwaltung
(Module > DNA): die Bäume von YFull für die Haplogruppen und ihr Alter, danach die alten Proben. Die Abfrage bei
WikiTree bleibt ausgeschaltet, bis sie dort eingeschaltet wird. Nach einem Update von einer Fassung vor 0.22.0 die
Bäume einmal neu laden.

## Bedienung

Diagramme > DNA-Vererbungslinien. Person, Linie (Y-DNA, mtDNA, X-DNA), Richtung (Vorfahren oder Nachkommen)
und Zahl der Generationen wählen.

- Vorfahren stehen nach Generation geordnet mit ihren Sosa-Stradonitz-Nummern. Bei X-DNA nennt jede Generation,
  wie viele der möglichen X-Vorfahren im Baum stehen.
- Nachkommen stehen in einer eingerückten Liste. Das ist die Liste der Personen, die für die Linie einen Test
  machen könnten.

## Regeln

| Linie | Vorfahren | Nachkommen |
|-|-|-|
| Y-DNA | Vater, dessen Vater und so weiter | Söhne, deren Söhne und so weiter |
| mtDNA | Mutter, deren Mutter und so weiter | alle Kinder einer Frau, dann die Kinder ihrer Töchter |
| X-DNA | Mann: seine Mutter. Frau: beide Eltern. Dann dieselbe Regel für jeden von ihnen. | Mann: seine Töchter. Frau: alle Kinder. Dann dieselbe Regel für jeden von ihnen. |

In einem lückenlosen Baum ist die Zahl möglicher X-Vorfahren je Generation 1, 2, 3, 5, 8 bei einem Mann und
2, 3, 5, 8, 13 bei einer Frau, gezählt ab den Eltern.

Einzelheiten:

- Es zählen nur leibliche Eltern. Eine Verbindung zu Eltern mit `PEDI` adopted, foster, sealing oder rada beendet
  die Linie, und das Diagramm vermerkt es. Eine Verbindung ohne `PEDI` gilt als leiblich.
- Hat eine Person mehrere Familien leiblicher Eltern, zählt die erste, wie in den Diagrammen von webtrees.
- Eine Person ohne eingetragenes Geschlecht beendet die Y-Linie und die X-Linie. Die mtDNA-Linie der Vorfahren
  hängt vom Geschlecht nicht ab.
- Bei der Y-Linie einer Frau zeigt das Diagramm die Linie ihres Vaters und sagt dazu, dass sie sie nicht trägt.
- Ein Vorfahr, der auf mehreren Wegen erreicht wird, steht je Generation einmal mit allen Sosa-Stradonitz-Nummern.
- Ein möglicher X-Vorfahr hat nicht unbedingt X-DNA beigetragen. Das X-Chromosom einer Mutter wird rekombiniert,
  der Anteil eines Vorfahren kann null sein.
- Eine falsch eingetragene Abstammung kann das Diagramm nicht erkennen.

## DNA-Tests

Der Reiter "DNA" zeigt, was für die Person eingetragen ist. Bearbeiter finden dort die Schaltfläche "DNA-Test
eintragen". Das Formular schreibt:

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

Der Wert von `EVEN` ist die Testart (Autosomal, Y-DNA, mtDNA), `AGNC` der Anbieter. Eine Haplogruppe wird nur für
Y-DNA und mtDNA geschrieben, mit `TYPE Y-DNA Haplogroup` oder `TYPE mtDNA Haplogroup`. Ändern und Löschen geht über
die normale Bearbeitung von webtrees; die Einträge stehen auch im Reiter der Tatsachen.

GEDCOM kennt keine Struktur für DNA. Das Modul liest auch die Schreibweisen, die schon in Gebrauch sind, und zeigt
sie unverändert: `FACT` mit `TYPE` Y-DNA, mtDNA, Mitochondrial oder Autosomal, Einträge, deren Typ oder Wert DNA
nennt, und `_DNA`.

Eine Y-DNA-Haplogruppe bitte in der Kurzform mit dem SNP schreiben, zum Beispiel R-U106; die Langform (R1b1a...)
ändert sich mit dem Baum. Die Namen von mtDNA-Haplogruppen hängen vom Baum und seiner Fassung ab, deshalb das Datum
des Ergebnisses angeben.

### Haplogruppen-Bäume und Verweise

Ein Administrator kann in der Verwaltung (Module > DNA) die Bäume von YFull für Y-DNA und mtDNA laden. Damit kann
das Modul zweierlei:

- Manche Tests liefern statt einer Y-DNA-Haplogruppe eine Liste getesteter SNPs, zum Beispiel
  `M269+, U106+, Z381+, Z301-` (die Schreibweise von Gramps Web). Das Modul bestimmt zu einer solchen Liste den Zweig
  und zeigt ihn mit der Fassung des Baums.
- Ebenso bestimmt es zu einer Liste von mtDNA-Mutationen die Haplogruppe: den Unterschieden zur rCRS, wie
  FamilyTreeDNA sie angibt (`73G 263G 315.1C 16519C`), oder zur RSRS mit der ursprünglichen Base (`A769G C152T!`).
  Das Verfahren ist das von HaploGrep, das auch YFull verwendet: Kulczynski-Maß über gewichtete Unterschiede zur
  rCRS, die Gewichte nach der Formel von HaploGrep aus der Häufigkeit im Baum von YFull, unsichere Stellen wie
  309.1C, 315.1C und 16519C ausgelassen. Angezeigt werden der Zweig, die Übereinstimmung in Prozent und die
  Mutationen, die der Zweig nicht erklärt. Die rCRS stammt von NCBI (NC_012920.1, ohne Einschränkungen).
  Eine Mutationsliste kann Hinweise auf Erbkrankheiten enthalten. Das Formular "DNA-Test eintragen" speichert sie
  deshalb immer nur für Verwalter sichtbar; der Wächter schlägt für vorhandene Listen dasselbe vor. Die daraus
  berechnete Haplogruppe wird als eigener Eintrag mit der gewählten Sichtbarkeit gespeichert. Nach dem Aktualisieren
  auf 0.20.0 die Bäume einmal neu laden.
- Neben einer Y-DNA- oder mtDNA-Haplogruppe zeigt es ihr Alter, wie YFull es schätzt: wann die Gruppe entstand und
  wann ihr letzter gemeinsamer Vorfahre lebte, in Jahren vor heute, mit Spanne (R-U106: entstanden vor etwa 4.800
  Jahren, 4.300–5.300, gemeinsamer Vorfahre vor etwa 4.600, 4.000–5.300). Die Spannen brauchen die Bäume, geladen
  mit 0.22.0 oder später.
- Es ordnet eingetragene Haplogruppen in den Baum ein. Zwei Einträge einer väterlichen oder mütterlichen Linie
  widersprechen sich, wenn keiner der beiden Zweige über dem anderen liegt. So werden R-U106 gegen R-L21 und H1a1
  gegen H3 erkannt. Ohne die Bäume und bei Namen, die die Bäume nicht kennen, wird nur der Anfangsbuchstabe
  verglichen.

Zu den Bäumen:

- Sie gehören nicht zum Modul. Sie werden von https://github.com/YFullTeam/YTree und
  https://github.com/YFullTeam/MTree geladen und im Datenordner von webtrees abgelegt (rund 15 MB). Daten aus den
  Stammbäumen werden dabei nicht übertragen. YFull veröffentlicht sie unter CC BY 4.0 und aktualisiert sie mehrmals
  im Jahr; zum Aktualisieren erneut laden.
- Das Verfahren für SNP-Listen ist das von [yclade](https://github.com/DavidMStraub/yclade) von David Straub, das
  Gramps Web nutzt: der Zweig mit den meisten positiven und wenigsten negativen SNPs auf dem Weg von der Wurzel. Es
  ist eine Berechnung aus den angegebenen SNPs und keine Aussage des Testanbieters.
- Für eine Liste von mtDNA-Mutationen gilt das Verfahren von HaploGrep (siehe oben); ohne den Baum wird die
  Haplogruppe so eingetragen, wie der Anbieter sie nennt.

Neben einer Haplogruppe verweist der Reiter auf ihre Seite bei YFull und bei FamilyTreeDNA Discover, neben einem
Treffer auf das Werkzeug zum Shared cM Project bei DNA Painter. Das sind gewöhnliche Verweise: Die andere Website
erfährt den Namen der Haplogruppe oder die Zahl der Centimorgan erst, wenn jemand dem Verweis folgt. Eine Seite gibt
es dort nur, wenn die Website die Haplogruppe unter diesem Namen kennt.

"Dieselbe Linie" nennt andere Personen mit einem Eintrag, die nach dem Baum dieselbe Y-DNA- oder mtDNA-Linie haben.
Beginnen Haplogruppen einer Linie mit verschiedenen Buchstaben, weist der Reiter darauf hin. Das kann an einer
falschen Verwandtschaft oder einem falschen Eintrag liegen oder an unterschiedlich genauen Ergebnissen.

### Alte DNA

Die [Allen Ancient DNA Resource](https://doi.org/10.7910/DVN/FFIDCW) (AADR, Harvard, CC0; Mallick et al., Scientific
Data 11, 182, 2024, doi:10.1038/s41597-024-03031-7) verzeichnet alte Individuen mit Fundort, Datierung und Y-DNA-
und mtDNA-Haplogruppe. Ein Administrator lädt ihre Tabelle einmal (Verwaltung > Module > DNA, etwa 13 MB, nach den
Bäumen von YFull); nur der Webserver nimmt Verbindung zu Harvard Dataverse auf, aus den Stammbäumen wird nichts
gesendet. Die Tabelle kommt über die API von Harvard Dataverse; wer sie lädt, nimmt deren
[API-Nutzungsbedingungen](https://support.dataverse.harvard.edu/harvard-dataverse-api-terms-use) an (gelesen am
29.11.2026: die Anwendung darf ihre Identität nicht verbergen, keine unangemessene Bandbreite nutzen und die Daten
nicht verkaufen) und deren allgemeine Nutzungsbedingungen.

„Alte DNA“ im Reiter zeigt dann für die Vater- und die Mutterlinie einer Person die alten Individuen, deren Linie sich
am spätesten von ihr trennt: die mit der tiefsten gemeinsamen Gruppe mit der Haplogruppe, die bei der Person oder
bei jemandem auf derselben Linie eingetragen ist, die ältesten zuerst, mit Datierung, Fundort, Haplogruppe und
ursprünglicher Veröffentlichung, dazu das Alter der gemeinsamen Gruppe nach YFull. Bei R-U106 sind das zum Beispiel
Gräber in Dänemark, Böhmen und England aus der Zeit um 2200 v. Chr.

Berücksichtigt werden Individuen, deren Bewertung in der AADR PASS enthält, jedes einmal. Die von Hand bestimmte
Y-Haplogruppe wird genommen, wenn sie sich im YFull-Baum einordnen lässt, sonst die automatisch bestimmte
(Kurzform mit der letzten Mutation, auf Grundlage von YFull 12.03); die mtDNA-Haplogruppe wird am ersten
Schreibzeichen abgeschnitten (`U5a1+@16192` ergibt `U5a1`). Mit AADR v66.p1 und den aktuellen Bäumen ließen sich
97,5 % der Y- und 99 % der mtDNA-Haplogruppen einordnen. Werden die Bäume neu geladen, werden die Proben neu
eingeordnet.

Das ist ein Hinweis, keine Aussage über die eigenen Vorfahren: Ein Individuum einer verwandten Linie lebte dort, wo
diese Linie damals war, die Haplogruppen alter Proben sind oft weniger tief bestimmt, als sie sein könnten, und ein
Fundort ist kein Herkunftsort. Die Herkunftsländer heutiger Tester (wie YFull und FamilyTreeDNA Discover sie zeigen)
werden nicht verwendet, weil sie nicht unter einer Lizenz veröffentlicht sind, die die Weitergabe erlaubt.

### Y-STR

Ein Y-DNA-Test kann seine STR-Ergebnisse bekommen: im Formular „DNA-Test hinzufügen“ als Liste (`DYS393=13,
DYS390=24, DYS385=11-14`, auch ein Marker je Zeile) oder als eingefügte CSV-Datei von FamilyTreeDNA (eine Zeile mit
den Namen der Marker und eine mit den Werten; Kopien in eigenen Spalten wie `DYS385a`, `DYS385b` werden
zusammengeführt). Gespeichert wird

```
1 FACT DYS393=13, DYS390=24, DYS19=14, DYS385=11-14, …
2 TYPE Y-DNA STR
```

mit der Sichtbarkeit des Tests. Eine Liste von STR-Markern unter `TYPE Y-DNA` wird ebenfalls erkannt.

Der Reiter vergleicht das Ergebnis mit jedem anderen Mann im Stammbaum, der eines hat: die genetische Distanz beim
größten Paket, das beide haben, die Zahl der verglichenen Marker und ob der Stammbaum beide auf eine Vaterlinie
stellt. Ist das so und liegt die Distanz über der Grenze von FamilyTreeDNA, warnt der Reiter; ein Mann einer
anderen Vaterlinie innerhalb der Grenze kann auf einen gemeinsamen Vorfahren hinweisen, den der Stammbaum nicht
zeigt.

Die genetische Distanz folgt FamilyTreeDNA (Hilfeseiten „Understanding Y-DNA Genetic Distance“, „Understanding
Y-DNA Multi-Copy Markers“ und „Y-STR Results Guide“, gelesen am 29.11.2026): die Differenz der Werte (schrittweise),
ein Nullwert gegen einen Wert zählt 1, ein Marker mit mehreren Kopien zählt die Unterschiede seiner Kopien ohne
Rücksicht auf die Reihenfolge und einmal 1 für eine andere Zahl von Kopien; Pakete Y-12, Y-25, Y-37, Y-67 und Y-111
in der Reihenfolge von FamilyTreeDNA mit den Grenzen 0, 2, 4, 7 und 10. Abgeleitet, weil die Seiten es nicht sagen:
Die Kopien werden so gepaart, dass der Unterschied am kleinsten ist (so ergeben sich beide Beispiele von
FamilyTreeDNA); DYS413 hat zwei Kopien und DYS456 steht in Paket 3 einmal (der Leitfaden nennt DYS413 einmal und
DYS456 zweimal, die Zahlen seiner Pakete gehen aber nur so auf). Ohne Regel dort: DYS389II wird verglichen, wie es
angegeben ist (die Summe mit DYS389I), ein Teil einer Wiederholung (12.2), der abweicht, zählt 1, ein Wert ohne
Ergebnis (–) wird nicht verglichen.

Die Zahl der Generationen bis zum gemeinsamen Vorfahren wird nicht geschätzt. Das Verfahren ist veröffentlicht
(Walsh 2001), die Mutationsraten der einzelnen Marker stehen aber unter Lizenzen, die eine freie Weitergabe nicht
erlauben (Ballantyne et al. 2010 und YHRD: CC BY-NC-ND), oder unter keiner.

### DNA auf WikiTree

[WikiTree](https://www.wikitree.com/) verbindet DNA-Tests mit den Profilen seines gemeinsamen Stammbaums: einen
Y-DNA-Test mit allen Männern der Vaterlinie des Getesteten, einen mtDNA-Test mit allen Nachkommen der frühesten
bekannten Frau der Mutterlinie über ihre Töchter, einen autosomalen Test mit allen Blutsverwandten bis zum achten
Grad ([Help:DNA Test Connections](https://www.wikitree.com/wiki/Help:DNA_Test_Connections)). Ein Profil auf WikiTree
kann also die Haplogruppe einer Linie zeigen, auf der im eigenen Stammbaum niemand getestet ist.

Schaltet ein Administrator es ein (Verwaltung > Module > DNA), sehen Mitglieder im DNA-Reiter einer Person mit
WikiTree-ID „Auf WikiTree nachsehen“. Ein Klick fragt WikiTree (API-Aktion `getConnectedDNATestsByProfile`) und
zeigt, wie viele autosomale, Y-DNA- und mtDNA-Tests verbunden sind, die Y-DNA- und mtDNA-Haplogruppen dieser Tests
und ob sie zu den Haplogruppen auf derselben Linie im eigenen Stammbaum passen. Die Haplogruppen, die autosomale
Tests nennen, gehören zu den Getesteten selbst und bleiben weg.

Die WikiTree-ID wird aus dem Datensatz der Person gelesen:

```
1 EXID Whitten-1
2 TYPE https://www.wikitree.com/wiki/
```

Das ist die Form von GEDCOM 7; der Typ ist für WikiTree im Verzeichnis von FamilySearch eingetragen. Das Modul liest
auch, was der GEDCOM-Export von WikiTree schreibt: `1 WWW https://www.WikiTree.com/wiki/Whitten-1` oder die
Nutzer-ID in `1 REFN 32` mit `2 TYPE wikitree.user_id`. Ein Link zu WikiTree in einer Notiz oder Quelle wird nicht
gelesen, er könnte zum Profil einer anderen Person führen.

Das folgt den Regeln von WikiTree für andere Websites
([Help:App Policies](https://www.wikitree.com/wiki/Help:App_Policies), gelesen am 29.11.2026): die API statt der
Seiten, eine App-Kennung bei jeder Anfrage, Daten erst nach einem Klick, nichts über die Sitzung hinaus aufbewahren,
keine Biografien. Das Modul speichert nichts und zeigt weder, wer getestet hat, noch Kit-Nummern oder GEDmatch-IDs,
denn die [Nutzungsbedingungen](https://www.wikitree.com/about/terms.html) verbieten das Sammeln personenbezogener
Daten. Der Webserver sendet die WikiTree-ID an WikiTree; die Browser der Besucher nehmen keine Verbindung zu WikiTree
auf. Ist hh_legal_notice installiert, steht WikiTree als Dienst in der Datenschutzerklärung, solange die Abfrage
eingeschaltet ist.

## DNA-Treffer

Ein Treffer ist die Menge an DNA, die zwei Personen teilen, so wie ein Testanbieter sie meldet. Bearbeiter tragen
ihn im Reiter über "DNA-Treffer eintragen" ein.

Ein Treffer mit einer Person im Baum und einer Tabelle der Segmente wird in der Schreibweise von Gramps
geschrieben, damit Gramps und Gramps Web ihn nach einem GEDCOM-Import als Treffer erkennen:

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

Die Tabelle steht zuerst, weil Gramps das Trennzeichen aus der ersten Zeile der Notiz bestimmt. Anbieter und
Datum folgen als Notizzeilen, weil GEDCOM unter `ASSO` keinen Platz dafür hat; Gramps überspringt diese Zeilen.
Die Summe ist die der Tabelle. Wird eine andere Summe eingetragen oder hätte eine Zeile nach der Tabelle drei
Kommas (Gramps läse sie als Segment), wird der Treffer in der anderen Form geschrieben.

Jeder andere Treffer, ohne Tabelle oder mit jemandem außerhalb des Baums, wird so geschrieben:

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

Der Wert ist die gemeinsame DNA in Centimorgan. `_ASSO` verweist auf die andere Person; webtrees zeigt den Eintrag
dann bei beiden. Ein Treffer mit jemandem, der nicht im Baum steht, hat kein `_ASSO` und stattdessen die
Notizzeile `Match: J. S.`. Segmentzahl und längstes Segment sind freiwillig. Gramps und Gramps Web erkennen
diese Form nicht als Treffer: Sie übernehmen sie als Eigenschaft "DNA Match" und verwerfen `_ASSO` und `AGNC`.
Ohne Tabelle könnte Gramps Web die Menge ohnehin nicht zeigen, weil es die Segmente zusammenzählt.

Das Modul liest beide Formen, auch Treffer, die Gramps und Gramps Web geschrieben haben, eine Verbindung `1 ASSO`
mit `2 RELA DNA` und der Tabelle der gemeinsamen Segmente in der Notiz. Es nimmt Summe, Segmentzahl und längstes Segment aus der Tabelle
und stellt fest, ob ein Segment auf dem X-Chromosom liegt; die Positionen nutzt es für die Chromosomen-Karte.

Ebenso liest es die Schreibweise, die das [webtrees-Handbuch im GenWiki](https://wiki.genealogy.net/Webtrees_Handbuch/Genealogischer_Prozess#Kl%C3%A4rung_von_verwandtschaftlichen_Beziehungen_durch_DNA-Tests) vorschlägt: `ASSO` mit `RELA DNA`
und in der Notiz eine Markdown-Tabelle der Segmente (`|Chromosom |Anfangsposition |Endposition|Größe |SNPs |`,
Größe als `27.5 cM`) sowie eine Tabelle mit "Gemeinsame Segmente", "Gesamtgröße" und "Größtes Segment". Die
Gesamtgröße zählt nur, wenn sie in cM angegeben ist. Diese Form schreibt das Modul nicht.

Eine ganze Liste lässt sich auf einmal einlesen ("Trefferliste einlesen"): die Datei einfügen, die der
Testanbieter zum Herunterladen anbietet, entweder eine Liste mit einer Zeile je Treffer oder eine Datei mit einer
Zeile je gemeinsamem Segment. Das Modul zeigt die Liste zuerst und schlägt zu jeder Zeile vor, wer im Baum gemeint
sein könnte. Sie wählen je Treffer: eine Person im Baum, jemand außerhalb des Baums (gespeichert unter Initialen)
oder weglassen. Schon eingetragene Treffer sind gekennzeichnet. Die Spalten werden an Wörtern in der Kopfzeile
erkannt, weil die Anbieter sie unterschiedlich benennen.

Zu jedem Treffer zeigt der Reiter:

- die Verwandtschaft im Baum, ermittelt aus den nächsten gemeinsamen Vorfahren über leibliche Eltern, mit den
  gemeinsamen Vorfahren und einem Verweis auf das Verwandtschaftsdiagramm von webtrees;
- die für diese Verwandtschaft übliche Menge und einen Hinweis, wenn der eingetragene Wert außerhalb liegt;
- bei einem Treffer ohne Verwandtschaft im Baum: die Verwandtschaften, für die dieser Wert gemeldet wurde;
- ob die beiden nach dem Baum X-DNA teilen können, mit dem nächsten gemeinsamen X-Vorfahren, und einen Hinweis,
  wenn ein Segment auf dem X-Chromosom eingetragen ist, der Baum aber keinen gemeinsamen X-Vorfahren zeigt.

Sind zwei Personen auf mehreren Wegen ähnlich nah verwandt, entfällt der übliche Bereich. Eine zweite, viel
entferntere Verwandtschaft wird nur vermerkt.

Die üblichen Werte stammen aus dem [Shared cM Project 4.0](https://thegeneticgenealogist.com/2020/03/27/version-4-0-march-2020-update-to-the-shared-cm-project/)
von Blaine T. Bettinger, vom Autor unter CC BY 4.0 veröffentlicht. Sie sind von Getesteten gemeldet,
berücksichtigen weder Ahnenschwund noch Endogamie und sind ein Hinweis, kein Beweis.

"Wer könnte testen?" nennt die lebenden Personen auf der Y-DNA- und der mtDNA-Linie einer Person, soweit der
Benutzer sie sehen darf, und kennzeichnet, wer schon einen Eintrag für die Linie hat.

### Einschätzung des Verwandtschaftsgrads

Ist bei einem Treffer die Segmentzahl eingetragen (oder eine Segmenttabelle), zeigt die Karte des Treffers, wie
wahrscheinlich jeder Verwandtschaftsgrad ist. Das Modul rechnet dafür das Modell naher Abstammung aus ERSA
(Huff et al., [Maximum-likelihood estimation of recent shared ancestry](https://pmc.ncbi.nlm.nih.gov/articles/PMC3083094/),
Genome Research 2011, Gleichungen 5 bis 8): Die Zahl der Segmente ist Poisson-verteilt, ihre Länge exponentiell,
beides abhängig von der Zahl der Generationen zwischen den beiden. Gramps Web schätzt mit demselben Modell. Fertige
Tabellen mit Wahrscheinlichkeiten (DNA Painter, AncestryDNA) nutzt das Modul nicht; sie sind nicht frei verwendbar.

Grade: zweiter Grad sind Halbgeschwister, Großeltern, Onkel und Tanten; dritter Cousins ersten Grades; fünfter
Cousins zweiten Grades; siebter Cousins dritten Grades. Passen Segmentzahl und Menge schlecht zur Verwandtschaft im
Baum (weniger als ein Hundertstel der Wahrscheinlichkeit des besten Grades), steht ein Hinweis am Treffer, mit dem
Verhältnis wie in Gramps Web, etwa "1 : 500" gegenüber dem wahrscheinlichsten Grad.

Grenzen:

- Es ist ein Modell, kein Testergebnis, und es unterscheidet nur Grade.
- Jede Art von Verwandtschaft gilt vorab als gleich wahrscheinlich.
- Eltern und Kind sowie Vollgeschwister erkennt es nur mit einer Segmenttabelle mit Positionen, am Anteil der
  Chromosomen, den die Segmente bedecken (wie Gramps Web): Eltern und Kind fast alles, Vollgeschwister etwa 3/4,
  andere Verwandte zweiten Grades etwa 1/2. Die Grenzen stammen aus einer Simulation
  ([`tools/coverage-simulation.py`](tools/coverage-simulation.py)), die für Halbgeschwister und Großeltern die
  Werte von Hill und Weir (2011) trifft. Ohne Positionen gibt es über 2300 cM keine Einschätzung.
- Bei Endogamie, Ahnenschwund und Mehrfachverwandtschaft gilt es nicht.
- Der zweite Teil von ERSA, die DNA, die Unverwandte einer Bevölkerung teilen, fehlt. Jenseits des siebten Grades
  ist die Einschätzung unzuverlässig. Huff et al. nennen für das volle Verfahren: auf einen Grad genau bei 97 % der
  Verwandten ersten bis fünften Grades und bei 80 % im sechsten und siebten.
- Das Modell nimmt an, dass Segmente ab 7 cM gemeldet werden. Die Anbieter zählen verschieden.

### Treffer außerhalb des Baums einordnen

Bei einem Treffer mit jemandem außerhalb des Baums führt "Im Baum einordnen" auf eine Seite, die alle Treffer unter
demselben Namen im Baum sammelt und ausprobiert, wo die Person hängen könnte: als Nachkomme einer getesteten Person
oder eines ihrer Vorfahren (bis fünf Generationen hinauf), bis zu sechs Generationen darunter, über ein Kind mit einem
Partner aus dem Baum oder mit jemandem außerhalb des Baums (dann halbe Verwandtschaft über diese Linie). Für jede Stelle ergibt sich aus dem Baum die Verwandtschaft zu jeder
getesteten Person; das Modell der Einschätzung sagt, wie gut Segmentzahl und Menge dazu passen. Die Werte aller
Treffer werden multipliziert, wie bei "What Are The Odds?" von DNA Painter; die Seite zeigt die zehn besten
Gruppen mit dem Verhältnis zur besten ("1 : n"). Stellen mit derselben Verwandtschaft zu allen getesteten Personen
kann DNA nicht unterscheiden; sie stehen zusammen. Die Suche lässt sich auf die Nachkommen eines Vorfahren begrenzen.

Grenzen: Es zählen nur Treffer mit Segmentzahl. Hat neben einer Person auch ein Elternteil getestet, zählt nur der
Elternteil. Geschwister unter den getesteten Personen machen das Ergebnis zu sicher; die Seite weist darauf hin.
Eltern, Kinder und Vollgeschwister der getesteten Personen werden nicht betrachtet. Die Person außerhalb des Baums
wird nur am eingetragenen Namen erkannt. In den Baum wird nichts geschrieben.

## Übersicht eines Baums

Listen > DNA zeigt alles, was der Benutzer in einem Baum sehen darf:

- die Y-DNA- und mtDNA-Linien mit Eintrag, jeweils mit ihrem frühesten bekannten Vorfahren und den Personen mit
  Eintrag, und einen Hinweis, wenn Haplogruppen einer Linie mit verschiedenen Buchstaben beginnen oder Y-DNA bei
  einer Frau eingetragen ist;
- alle Treffer mit der Verwandtschaft im Baum und Hinweisen, wo der eingetragene Wert außerhalb des üblichen
  Bereichs liegt oder ein Segment auf dem X-Chromosom ohne gemeinsamen X-Vorfahren eingetragen ist;
- alle Tests und Haplogruppen; Verwalter sehen zusätzlich die Beschränkung jedes Eintrags.

Der Menüeintrag erscheint, sobald der Baum DNA-Einträge hat.

## DNA-Abdeckung

Einen verstorbenen Vorfahren kann niemand testen, aber seine Nachkommen tragen Teile seiner DNA. "DNA-Abdeckung" im
Reiter schätzt, wie viel der autosomalen DNA einer Person durch Nachkommen mit Test vertreten ist, und nennt die
lebenden Nachkommen, deren Test am meisten hinzufügen würde.

Die Schätzung folgt Paul Woodbury,
[Covering your bases: introduction to autosomal DNA coverage](https://www.legacytree.com/blog/introduction-autosomal-dna-coverage)
(Legacy Tree Genealogists, 2018): Ein Kind hat die Hälfte der DNA eines Elternteils, zwei Kinder zusammen etwa 75 %,
und jede Generation halbiert den Anteil. Gezählt werden autosomale Tests und beide Seiten jedes Treffers, soweit der
Benutzer sie sehen darf. Die Werte sind Durchschnittswerte.

## Durch DNA gestützte Vorfahren

"Durch DNA gestützte Vorfahren" im Reiter führt die Verbindungen zwischen Kind und Elternteil unter den Vorfahren
einer Person auf, fünf Generationen hinauf, und nennt die Treffer, die für jede Verbindung sprechen. Die Regel ist
die von WikiTree für einen einzelnen autosomalen Treffer
([Help:DNA Confirmation](https://www.wikitree.com/wiki/Help:DNA_Confirmation)): Die beiden sind laut Baum Cousins
dritten Grades oder näher, dann ist jede Verbindung von beiden hinauf zu ihren nächsten gemeinsamen Vorfahren
gestützt. Das Modul verlangt zusätzlich, dass die geteilte Menge im Bereich des Shared cM Project für diese
Verwandtschaft liegt. Eine Halbverwandtschaft zählt eine Generation weniger, weil sie halb so viel teilt.

Gestützt heißt nicht bewiesen: Die DNA passt zum Baum und könnte auch zu einem anderen Baum passen. Entferntere
Cousins brauchen drei Personen, die dasselbe Segment teilen; das wird nicht betrachtet. Treffer zwischen Personen,
die auf mehr als eine Weise verwandt sind, bleiben außen vor. In den Baum wird nichts geschrieben; die Seite ist
aus den Treffern abgeleitet.

## Gruppen gemeinsamer Treffer

"Gruppen gemeinsamer Treffer" im Reiter ordnet die Treffer einer Person in Gruppen von Menschen, die auch
untereinander Treffer sind. Eine solche Gruppe stammt meist von denselben Vorfahren ab und zeigt, aus welchem Teil
der Familie ein Treffer kommt. Das Verfahren ist die Leeds-Methode von Dana Leeds
([DNA Color Clustering](https://www.danaleeds.com/dna-color-clustering-the-leeds-method-for-easily-visualizing-matches/)):

- Gruppen beginnen bei Treffern von 90 bis 400 cM (Cousins zweiten und dritten Grades). Der höchste beginnt die
  erste Gruppe, wer auch mit ihm übereinstimmt, kommt dazu. Der höchste Treffer ohne Gruppe beginnt die nächste.
  Jemand kann in mehreren Gruppen stehen.
- Nähere Verwandte (über 400 cM) und entferntere (unter 90 cM) beginnen keine Gruppe. Sie stehen in jeder Gruppe
  der Menschen, mit denen sie übereinstimmen.
- Stehen die meisten einer Gruppe auch in einer anderen, weist die Seite darauf hin. Leeds legt solche Gruppen
  zusammen; das Modul legt nichts von selbst zusammen.

Zwei Treffer gelten als übereinstimmend, wenn zwischen ihnen ein Treffer im Baum eingetragen ist oder wenn einer
im Feld "Gemeinsame Treffer" des anderen steht. Das Feld schreibt eine Notizzeile:

```
2 NOTE Match: J. S.
3 CONT Shared matches: I88; M. K.
```

Eine Person im Baum wird dort mit ihrer Kennung genannt, alle anderen mit dem Namen, wie er bei ihrem eigenen
Treffer steht. Menschen außerhalb des Baums unterscheidet das Modul nur an diesem Namen: Zwei verschiedene Menschen
mit denselben Initialen zählen als einer. Eine Gruppe ist ein Hinweis, kein Beweis. Laut Leeds taugt die Methode
nicht, wo die Vorfahren vielfach untereinander verwandt sind.

### Von dreien geteilte Segmente

Dieselbe Seite zeigt Mitgliedern des Baums, wo die Person und zwei ihrer Treffer alle drei dieselbe Region teilen
(Triangulation). Dafür müssen alle drei Paare die Region teilen, auch die beiden Treffer untereinander
(Blaine Bettinger, [A Triangulation Intervention](https://thegeneticgenealogist.com/2016/06/19/a-triangulation-intervention/));
es braucht also drei Segmenttabellen. Gezählt wird der Teil, der allen dreien gemeinsam ist, ab 7 cM, auf dem
X-Chromosom ab 15 cM (Empfehlung im
[MyHeritage-Wiki](https://www.myheritage.com/wiki/Genetic_triangulation)). Sind zwei der drei Elternteil und Kind,
Großelternteil und Enkel oder Geschwister, steht das dabei: Sie sagen dasselbe zweimal.

Die cM der gemeinsamen Region lassen sich nicht aus den cM der Segmente errechnen. Das Modul liest sie aus der
Genkarte des HapMap-Projekts (Phase II, GRCh37), in der ausgedünnten Fassung von Amy Williams
([min_map](https://github.com/williamslab/min_map), GPL-3.0), mit linearer Interpolation zwischen den Punkten. So
rechnet auch DNA Painter. Die Anbieter nutzen eigene Karten; ihre Zahlen können um ein bis zwei cM abweichen.
Ein gemeinsames Segment sagt, dass es einen gemeinsamen Vorfahren gibt, nicht, wer es ist. Die Seite "Durch DNA
gestützte Vorfahren" wertet diese Segmente nicht aus.

## Chromosomen-Karte

Haben Treffer eine Tabelle gemeinsamer Segmente mit Positionen (die Schreibweise von Gramps), verweist der Reiter
auf eine Chromosomen-Karte der Person. Sie zeichnet die Chromosomen 1 bis 22 und X mit den gemeinsamen Segmenten.

- Jedes Chromosom hat zwei Spuren, eine für die Kopie vom Vater und eine für die Kopie von der Mutter. Die Seite
  ergibt sich aus dem Baum; steht sie in der Segmenttabelle (Spalte `Side` mit `P` oder `M` wie in Gramps Web), gilt
  die Angabe der Tabelle. Die Seite nennt auch, welchen Anteil der Chromosomen die Segmente jeder Seite abdecken.
- Ein Segment hat die Farbe der nächsten gemeinsamen Vorfahren der beiden Personen im Baum. Ohne Handarbeit zeigt
  das, aus welcher Linie ein Stück DNA stammt, soweit der Baum stimmt. Treffer ohne Verwandtschaft im Baum sind grau.
- Unter der Karte: Bereiche, in denen sich Segmente verschiedener Treffer überlappen. Aufgeführt werden nur Treffer
  aus derselben Linie des Baums; die übrigen liegen nach dem Baum auf verschiedenen Kopien des Chromosoms. Eine
  Überlappung ist ein Hinweis auf einen gemeinsamen Vorfahren, sicher erst, wenn die beiden Treffer dort auch
  untereinander übereinstimmen.
- Segmente kommen mit einem Treffer hinein: "DNA-Treffer eintragen" hat ein Feld für die Zeilen eines Treffers aus
  der Segmentdatei eines Testanbieters (FamilyTreeDNA, MyHeritage, GEDmatch). Das Modul erkennt die Spalten und legt
  die Tabelle in der Schreibweise von Gramps ab. Eine Datei mit mehreren Treffern wird abgelehnt; bitte je Treffer
  einzeln einfügen.
- Die Karte wird Besuchern nie gezeigt, gleich was die Beschränkung der Einträge sagt; nötig ist ein Mitglied des
  Baums. Innerhalb davon sieht jeder nur die Treffer, deren Eintrag er sehen darf.
- Die Positionen werden so übernommen, wie sie eingetragen sind, für das Referenzgenom GRCh37, das die Testanbieter
  verwenden. Das Bild entsteht auf dem Server; das Modul braucht dafür kein JavaScript.

Nicht Teil des Moduls: Vergleich von Rohdaten, Clustering, Triangulation über mehrere Kits.

### Schutz der DNA-Einträge

DNA-Angaben sind sensibel und sagen auch etwas über Verwandte aus. Das Modul schützt sie mit dem
Beschränkungsvermerk von GEDCOM (`RESN`) an jedem Eintrag, weil webtrees ihn überall anwendet: im Reiter der
Tatsachen, im Export mit Datenschutz und für andere Module. Er wirkt weiter, wenn dieses Modul entfernt wird.

- Jeder Eintrag aus dem Formular hat eine Beschränkung: bei einer lebenden Person `confidential` (Verwalter des
  Baums), sonst `privacy` (Mitglieder). Der Bearbeiter kann eine andere Stufe wählen.
- Einträge aus einem Import oder aus der normalen Bearbeitung haben keine Beschränkung. Verwalter sehen dazu einen
  Hinweis im Reiter, und die Verwaltung (Module > DNA) nennt die Zahl je Baum. Eine Seite listet diese Einträge und
  setzt die Beschränkung nach Bestätigung. Ohne Bestätigung wird nichts geändert, und eine vorhandene Beschränkung
  wird nie ersetzt.
- Ein Treffer betrifft zwei Personen. Er ist auf die Verwalter beschränkt, außer beide Personen stehen im Baum und
  sind verstorben; dann auf die Mitglieder. Das Formular bittet darum, bei einer lebenden Person außerhalb des
  Baums nicht den vollen Namen einzutragen.
- Bei einem Treffer in der Schreibweise von Gramps wird die Beschränkung unter `ASSO` geschrieben. Weder GEDCOM
  5.5.1 noch GEDCOM 7.0 sehen `RESN` dort vor, webtrees 2.2 wendet sie aber an und erhält sie beim Bearbeiten.
- **Die Beschränkung übersteht den Wechsel zu Gramps nicht.** Gramps und Gramps Web verwerfen `RESN` beim
  GEDCOM-Import, unter `ASSO` wie an jeder anderen Stelle; auch `RESN` an einer Person macht sie dort nicht privat
  (geprüft mit Gramps Web API 3.26.0). Nach dem Umzug eines Baums mit DNA-Einträgen zu Gramps oder Gramps Web
  sind diese dort von Hand als privat zu kennzeichnen. Oder aus webtrees mit „Datenschutzeinstellungen verwenden“
  auf Mitglied oder Besucher exportieren (Verwaltung > Stammbäume verwalten > Export): Dann stehen
  beschränkte Einträge gar nicht erst in der Datei. Das gilt ebenso für jedes andere Programm, das `RESN`
  vielleicht nicht übernimmt.

Ist [hh_legal_notice](https://github.com/hartenthaler/hh_legal_notice) installiert, meldet das Modul dessen
Datenschutzerklärung, welchen externen Dienst es anspricht (GitHub für die YFull-Bäume, nur wenn ein Administrator
sie lädt) und wie es DNA-Einträge schützt.

Ob eine Haplogruppe oder die bloße Tatsache eines Tests "genetische Daten" nach Art. 9 DSGVO sind, hat keine
Behörde und kein Gericht entschieden, soweit wir es finden konnten. Die Veröffentlichung auf einer öffentlichen
Webseite fällt nicht unter die Haushaltsausnahme (EuGH, C-101/01 Lindqvist). Der Betreiber einer Seite bleibt für
das verantwortlich, was sie zeigt. Dieses Modul ist keine Rechtsberatung.

## Für andere Programme

Das Modul beantwortet dieselben Fragen wie seine Seiten auch als JSON, für Apps und andere Programme: die Auswertung
einer Person, die Testkandidaten, die Übersicht eines Baums, die Chromosomen-Karte und das Eintragen eines Tests
oder Treffers. Die Routen sind in [docs/API.md](docs/API.md) beschrieben (englisch). Sie folgen den Rechten des
webtrees-Benutzers, der sie aufruft.

## Datenschutz

Das Diagramm zeigt nur Verwandtschaften, die webtrees dem jeweiligen Benutzer zeigt. Es nutzt dieselben Funktionen
wie die Diagramme von webtrees. Lebende Personen bleiben nach den Datenschutz-Einstellungen des Baums verborgen.

Ob eine Linie durch eine private Person weiterläuft, hängt an der Baum-Einstellung "Vertrauliche Beziehungen
zeigen" (Verwaltung > Stammbäume verwalten > Datenschutz), die in der Voreinstellung eingeschaltet ist:

- Ein: Die Linie läuft weiter. Die private Person erscheint als leerer Kasten "Vertraulich", wie im Ahnen-Diagramm.
- Aus: Die Linie endet an der privaten Person ohne Vermerk, weil ihre Familienverbindungen verborgen sind. Die
  Zählung möglicher X-Vorfahren umfasst dann nur, was der jeweilige Benutzer sehen darf.

## Quellen

- ISOGG Wiki, [Y chromosome DNA tests](https://isogg.org/wiki/Y_chromosome_DNA_tests) und
  [Mitochondrial DNA tests](https://isogg.org/wiki/Mitochondrial_DNA_tests)
- FamilyTreeDNA Help Center, [X Matches](https://help.familytreedna.com/hc/en-us/articles/9134064538895-X-Matches)
- WikiTree, [X-Chromosome DNA Tests](https://www.wikitree.com/wiki/Help:X-Chromosome_DNA_Tests)
- Debbie Parker Wayne, [Using X-DNA for Genealogy](https://www.ngsgenealogy.org/wp-content/uploads/2019/05/Debbie-Parker-Wayne-Using-X-DNA-for-Genealogy-National-Genealogical-Society-Magazine-40-July-September-2014-57-61.pdf),
  NGS Magazine 40 (2014), Seiten 57-61
- Blaine Bettinger, [Unlocking the Genealogical Secrets of the X Chromosome](https://thegeneticgenealogist.com/2008/12/21/unlocking-the-genealogical-secrets-of-the-x-chromosome/) (2008)

## Verwandtes

Das [Nachkommen-Diagramm von magicsunday](https://github.com/magicsunday/webtrees-descendants-chart) kann seine
Darstellung auf die väterliche oder mütterliche Linie der Nachkommen beschränken.

## Entwicklung

```
composer install
composer test
```

Die Regeln liegen in `src/Inheritance/` und hängen nicht von webtrees ab. Die Tests prüfen sie an einem
lückenlosen Stammbaum, auch die Fibonacci-Zahlen der X-Vorfahren. `src/Dna/Classifier.php` nennt die
Schreibweisen von DNA-Einträgen, die das Modul erkennt, `src/Dna/MatchData.php` die eines Treffers.
