# dna4webtrees

[English](README.md) · **Deutsch**

Ein Zusatzmodul für [webtrees](https://webtrees.net/) mit zwei Funktionen:

- ein Diagramm, das für eine Person die Vererbungslinien von Y-DNA, mitochondrialer DNA und X-DNA zeigt: die
  Vorfahren, von denen die Person sie haben kann, und die Nachkommen, die sie von ihr haben können;
- ein Reiter "DNA" auf der Personenseite mit den DNA-Tests und Haplogruppen der Person und mit den Verwandten,
  die nach dem Baum auf derselben Y-DNA- oder mtDNA-Linie liegen.

| | |
|-|-|
| Version | 0.2.0 |
| webtrees | 2.2.x, geprüft gegen den Entwicklungszweig (2.3.0-dev) |
| PHP | 8.3 oder neuer |
| Lizenz | GPL-3.0-or-later |

Das Diagramm wird aus den Verwandtschaften im Stammbaum abgeleitet. DNA-Tests stehen als gewöhnliche Einträge
nach GEDCOM 5.5.1 im Baum. Das Modul hat keine eigenen Tabellen und verarbeitet keine Rohdaten, Marker oder Segmente.

## Installation

Den Ordner nach `modules_v4/dna4webtrees` kopieren. Das Diagramm erscheint dann im Menü Diagramme. Die
Zugriffsstufe je Baum wird in der Verwaltung unter Module > Diagramme eingestellt wie bei jedem anderen Diagramm.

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

Haplogruppen werden nicht geprüft und nicht berechnet. Y-DNA bitte in der Kurzform mit dem SNP schreiben, zum
Beispiel R-U106; die Langform (R1b1a...) ändert sich mit dem Baum. Die Namen von mtDNA-Haplogruppen hängen vom Baum
und seiner Fassung ab, deshalb das Datum des Ergebnisses angeben.

"Dieselbe Linie" nennt andere Personen mit einem Eintrag, die nach dem Baum dieselbe Y-DNA- oder mtDNA-Linie haben.
Beginnen Haplogruppen einer Linie mit verschiedenen Buchstaben, weist der Reiter darauf hin. Das kann an einer
falschen Verwandtschaft oder einem falschen Eintrag liegen oder an unterschiedlich genauen Ergebnissen.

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
- Ein DNA-Treffer, der über eine verbundene Person eingetragen ist (`ASSO` mit `RELA DNA`), wird gezählt, aber nicht
  geändert, weil GEDCOM 5.5.1 unter `ASSO` keine Beschränkung kennt.

Ob eine Haplogruppe oder die bloße Tatsache eines Tests "genetische Daten" nach Art. 9 DSGVO sind, hat keine
Behörde und kein Gericht entschieden, soweit wir es finden konnten. Die Veröffentlichung auf einer öffentlichen
Webseite fällt nicht unter die Haushaltsausnahme (EuGH, C-101/01 Lindqvist). Der Betreiber einer Seite bleibt für
das verantwortlich, was sie zeigt. Dieses Modul ist keine Rechtsberatung.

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
Schreibweisen von DNA-Einträgen, die das Modul erkennt.
