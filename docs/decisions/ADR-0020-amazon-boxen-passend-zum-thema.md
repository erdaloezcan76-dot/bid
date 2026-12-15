# ADR-0020: Amazon-Boxen passend zum Thema des Beitrags

- **Status:** vorgeschlagen (PR zur Freigabe durch E)
- **Datum:** 10.12.2026
- **Entscheider:** Claude (technisch), Anlass: Frage von E zur Seite „Der Kugelgrill mit Holzkohle“

## Kontext

Auf https://brauchichdoch.de/kugelgrill-holzkohle/ stand am 10.12.2026 nur die Box „Bei Amazon häufig gekauft“ mit sechs Kaminanzündern, kein einziger Grill. Zwei Ursachen:

1. **Das eigene Regal des Beitrags war noch leer.** Der Beitrag hat eigene Suchbegriffe („kugelgrill holzkohle“, `data/post-keywords/freizeit-reisen.json`). Gefüllt werden die Beitragsregale aber nur nach und nach im Hintergrund (ADR-0018, Tempo nach Pace). Solange das eigene Regal leer ist, zeigt der Beitrag das Regal seiner Kategorie („Grillen“, Suchbegriffe „grill holzkohle“). Ein Seitenaufruf merkte dabei nur die Kategorie-Box (`term:<id>`) als gesehen vor, nie den Beitrag (`post:<id>`). Aufgerufene Beiträge rückten deshalb in der Warteschlange nicht vor. Beiträge, deren Suche einmal ohne Treffer blieb, wurden nie wieder versucht, weil ihre Box nie als gesehen galt.
2. **Der Verkaufsrang bevorzugt Zubehör.** „Bei Amazon häufig gekauft“ ordnet die Suchtreffer nach dem Amazon-Verkaufsrang. Billiges Zubehör (Anzünder, Abdeckhauben, Bürsten) verkauft sich öfter als das eigentliche Produkt und verdrängt es ganz.

Eine Bestsellerliste liefert die Creators API nicht (siehe `docs/amazon/PRODUKTE.md`). „Bei Amazon häufig gekauft“ bleibt der belegte Ersatz, der Begriff „Bestseller“ wird weiter nicht benutzt.

## Entscheidung

- **Vormerken des Beitrags:** Zeigt ein Beitrag mit eigenen Suchbegriffen noch kein eigenes Regal, merkt der Seitenaufruf zusätzlich `post:<id>` als wartend vor (`Demand::seen`). Aufgerufene Beiträge kommen damit vor allen nie aufgerufenen dran. Suchen ohne Treffer werden für aufgerufene Beiträge nach 6 Stunden wiederholt. Keine zusätzliche Anfrage beim Seitenaufruf, Budget und Tempo (ADR-0018) bleiben unverändert.
- **Themenfilter `Amazon\Relevance`:** Nur der Anfang des Produkttitels zählt (bis „|“, „,“, „:“, „ - “, „(“ oder „für“). Ein Titelwort passt zu einem Suchwort, wenn es gleich ist, auf das Suchwort endet („Holzkohlegrill“ → „grill“), das Suchwort auf das Wort endet („Grill“ → „Kugelgrill“) oder beide dasselbe Grundwort mit mindestens fünf Buchstaben haben („Holzkohlegrill“ ↔ „Kugelgrill“). Im Deutschen steht das Grundwort am Ende, deshalb ist „Grillanzünder“ kein Grill und „Abdeckhaube für Kugelgrill“ kein Kugelgrill. Füllwörter (Damen, Herren, Set …) und Zahlen zählen nicht.
  - „Bei Amazon häufig gekauft“ (Regal und Top-Liste) nimmt nur passende Produkte, nach Rang. Bleiben weniger als drei, erscheint wie bisher „Passende Produkte“.
  - „Passende Produkte“ und das Produkt-Highlight im Text zeigen passende Produkte zuerst, die übrigen dahinter.
  - Ein Beitrag ordnet auch das Ersatzregal seiner Kategorie nach seinen eigenen Suchbegriffen.
  - „Neu bei Amazon“ und „gut bewertet“ bleiben in Amazons Reihenfolge, weil ihr Hinweistext diese Sortierung nennt.

## Folgen

- Die Rangliste kann kürzer werden (z. B. Top 4 statt Top 10), wenn Amazon zu einem Suchbegriff viel Zubehör liefert. Abhilfe: genauere Suchbegriffe in der Kategorie oder im Beitrag.
- Der Filter bewertet keine Produkte, er prüft nur, ob der Name zum Thema passt. Keine Amazon-Daten verlassen die Seite, keine Preise.
- Die Regel ist eine Heuristik für deutsche Produktnamen. Fehlgriffe lassen sich wie bisher mit festen oder ausgeblendeten Produkten im Regal korrigieren.

## Nachtrag 15.12.2026 (Search-Console-Auswertung)

Live-Prüfung der meistgesehenen Seiten: Der Deo-Durchblick zeigte Bodylotions, die Winterjacke Fleece-Pullover, die Bettwäsche-Stoffe Spannbettlaken, die Kategorie Bad Geschirrtücher. Ursachen und Änderungen:

- **Durchblicke und Kollektionen hatten keine eigenen Suchbegriffe** und zeigten deshalb immer das Regal ihrer Kategorie. Neu: `data/post-keywords/durchblicke-kollektionen.json` mit 51 Seiten, die Google schon zeigt. Weitere Seiten folgen bei Bedarf.
- **Das Ersatzregal ordnete nur um, statt zu filtern.** Hat ein Beitrag eigene Suchbegriffe, aber noch kein eigenes Regal, zeigt das Ersatzregal jetzt nur Produkte der Kategorie, die zum Beitrag passen. Freie Plätze werden Ersatzkacheln mit den Suchbegriffen des Beitrags (ADR-0018). Lieber Kacheln als falsche Produkte.
- **Material zählte als Treffer.** „Handtuch Baumwolle“ ließ jedes Baumwollprodukt durch. Material-, Farb- und Hauttyp-Wörter zählen nur noch, wenn die Suchbegriffe sonst nichts enthalten.
- **„Passende Produkte“ filtert jetzt auch** (`Relevance::narrow`), sobald mindestens drei passende Produkte da sind (`Shelf::MIN_RANKED`). Bei weniger bleibt es beim Umsortieren, damit die Box nicht leer wird. Steht darüber schon eine Top-Liste, entfällt der Rückfall (Live-Prüfung Bad: die passenden Handtücher standen alle in der Top-Liste, für „Passende Produkte“ blieben nur Geschirrtücher).
