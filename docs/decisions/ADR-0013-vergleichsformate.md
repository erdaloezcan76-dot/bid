# ADR-0013: Vergleichsformate mit Amazon-Daten

| Feld | Inhalt |
|---|---|
| Status | Angenommen |
| Datum | 2026-12-06 |
| Entscheider | Inhaber (Freigabe der vier Ideen am 06.12.2026), technische Leitung (Umsetzung) |

## Kontext
E wollte wissen, ob die Amazon Creators API Vergleichsfunktionen hat, mit denen sich markentypische Formate („Brauch ich dies oder das?“) bauen lassen. Ergebnis der Prüfung (Suchauszüge der Amazon-Doku und SDK-Dokumentationen; die Amazon-Seiten selbst sind aus der Cloud gesperrt):

- Es gibt **keine Vergleichsfunktion**. Die API kennt `searchItems`, `getItems`, `getVariations` und `getBrowseNodes`. Amazons Tabelle „Vergleich mit ähnlichen Artikeln“ gibt es über die API nicht.
- Ohne zusätzliche Anfragen lieferbar: `itemInfo.productInfo` (Farbe, Größe, Maße, Gewicht, Stückzahl), `itemInfo.manufactureInfo` (Modell, Garantie), `itemInfo.technicalInfo` (Energieeffizienzklasse). Material steht meist nur im Freitext der Merkmale.
- `getVariations` liefert die Varianten eines Elternprodukts (Farben, Größen), zehn je Seite.
- Nicht nutzbar: Preise (ADR-0003), Sterne und Bewertungstexte (nie angezeigt), ein aus Amazon-Daten errechneter „Sieger“ (Lizenz 2(c)(v): keine Analyse oder Umfunktionierung), Amazon und andere Partner in einer Tabelle (ADR-0003).

## Optionen
1. Eigene Vergleichs- oder Punkte-Logik auf Amazon-Daten – verworfen: Lizenz 2(c)(v), Eindruck eines Tests (TEXTREGELN).
2. Redaktionelle Gegenüberstellung von Produkttypen, Amazon nur als Regal je Seite – angenommen.
3. Reine Darstellung der Amazon-Felder nebeneinander, ohne Wertung – angenommen, mit Wegfall leerer Felder.

## Entscheidung
Vier Formate, jedes einzeln abschaltbar (BrauchIchDoch → Produkte → „4. Vergleiche“, Option `bid_amazon_formats`):

1. **„Dies oder das?“** (neues Format `dies-oder-das`, bid-catalog `Seeder::FORMATS_VERSION` 2). Der Beitrag stellt zwei Produkttypen gegenüber („Nimm A, wenn …“, Tabelle aus eigenem Wissen). bid-sources `Amazon\Duel` setzt vor „Häufige Fragen“ je Seite ein Regal mit drei Produkten (Anker `#bid-duel-a`, `#bid-duel-b`). Pflege im Editor-Kasten „Regale je Seite“, Startwerte aus `bid-sources/data/duel-keywords.json` (auch für acht vorhandene A-oder-B-Beiträge). Suche stündlich für höchstens drei Beiträge, jeder höchstens alle sieben Tage, über die Drossel.
2. **Schnellcheck „Brauch ich das?“** (bid-advisor `QuickCheck`, Inhaltstyp `bid_check`, nicht öffentlich). Zwei bis sieben Ja/Nein-Fragen, Ergebnis „Ja“ ab einer Mindestzahl, sonst „Nein“, je mit Text und Link (z. B. auf das Regal einer Seite). Auswertung nur im Browser, nichts wird gespeichert oder gesendet. Ohne JavaScript stehen beide Ergebnisse mit ihrer Regel da. Erscheint in den Beiträgen, deren Slugs der Check nennt, oder per `[bid_schnellcheck slug="…"]`. Startchecks aus `bid-advisor/data/checks.json`.
3. **Steckbrief-Vergleich** `[bid_amazon_vergleich asins="…" titel="…"]` (bid-sources `Amazon\Compare`): zwei bis drei Produkte nebeneinander, nur Felder, die Amazon liefert. Eine Zeile erscheint nur, wenn mindestens ein Produkt einen Wert hat; einzelne leere Zellen zeigen „–“ („keine Angabe“). Unter zwei gültigen Produkten erscheint nichts.
4. **„Gibt’s auch in …“** (bid-sources `Amazon\Variants`): Anzahl der Farben, Größen, Ausführungen am Produkt-Highlight und im Steckbrief. Abruf per `getVariations` nur für angezeigte Produkte (Warteschlange, stündlich höchstens vier, über die Drossel), Zwischenspeicher 23 Stunden. Ohne Daten erscheint nichts.

## Begründung
Die Entscheidung „dies oder das“ kommt aus redaktionellem Wissen, nicht aus Amazon-Daten. Das hält die Lizenz ein, vermeidet Test-Eindruck und ist genau das, was automatisch erzeugte Vergleichsseiten nicht können. Amazon liefert nur, was es wirklich hat, und leere Felder fallen sauber weg, damit nichts kaputt aussieht, solange der Zugang noch nicht voll läuft.

## Folgen
- Schema bid-sources 4: Spalten `parent_asin` und `specs` in `bid_amazon_items` (werden mit den übrigen Inhalten nach 24 Stunden geleert).
- Etwas größere Antworten von Amazon (drei zusätzliche Ressourcen), keine zusätzlichen Anfragen. Neu sind höchstens ~6 Anfragen je Stunde für Regale je Seite und ~4 für Varianten, alles innerhalb der Drossel (20 je 10 Minuten).
- `[ANNAHME]` Feldnamen von `getVariations` (`asin`, `variationCount`, `variationsResult.variationSummary.variationDimensions`) wie PA-API 5 in camelCase. Mit freigeschaltetem Zugang prüfen; bei Abweichung bleibt die Anzeige leer, es geht nichts kaputt.
- `[ANNAHME]` Die Darstellung von Amazon-Angaben nebeneinander ohne Wertung ist keine „Analyse“ im Sinne der Lizenz 2(c)(v). Vor dem öffentlichen Start mit der schriftlichen Rückfrage an Amazon (REGELN.md, `[OFFEN]`) klären.
- `[OFFEN]` Partner-Vergleiche (Awin u. a.) bekommen eigene, getrennte Tabellen, sobald Feeds da sind.
