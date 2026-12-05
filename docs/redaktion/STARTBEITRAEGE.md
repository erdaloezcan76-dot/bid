# Startbeiträge: 30 je Kategorie

Stand 05.12.2026. Vorgabe des Inhabers: Jede Kategorie bekommt vor dem Start mindestens 20, Ziel 30 Beiträge. Jeder Beitrag stellt eine Produktart vor, die Leute wirklich suchen und kaufen, ist mit anderen Beiträgen verlinkt und zeigt darunter ein eigenes Amazon-Regal. Es gelten `TEXTREGELN.md` und `docs/amazon/REGELN.md`.

## Ablauf je Kategorie

1. **Recherche:** Welche Produktarten werden in der Kategorie häufig gesucht und gekauft (Amazon-Bestsellerlisten der passenden Amazon-Kategorie, Suchvorschläge, Wettbewerber, Saison)? Ergebnis: 30 verschiedene Produktarten oder Situationen. [ANNAHME] Aus der Cloud sind amazon.de und Analysedienste gesperrt; die Auswahl stützt sich auf Websuche und Fachwissen. Sobald die Amazon-API läuft, zeigt der Verkaufsrang der Regale, welche Themen tragen.
2. **Ein Suchziel je Beitrag:** Keine zwei Beiträge beantworten dieselbe Frage (sonst Konkurrenz bei Google). Bestehende Beiträge der Kategorie zählen mit.
3. **Schreiben** nach den Regeln unten, **verlinken**, **Amazon-Suchbegriffe** festlegen.
4. **Prüfen:** `python3 scripts/check-starter-posts.py` muss ohne Fehler laufen.

## Dateien

- Beiträge: `plugins/bid-core/data/posts/<welt>.json` → `{"posts": [ … ]}`. Die Datei wird automatisch an `starter-content.json` angehängt.
- Suchbegriffe: `plugins/bid-sources/data/post-keywords/<welt>.json` → `{"posts": {"<slug>": "<Suchbegriffe>"}}`.

Ein Beitrag:

```json
{
  "slug": "steppweste-uebergang",
  "type": "post",
  "world": "mode",
  "category": "Jacken & Mäntel",
  "format": "brauch-ich-doch",
  "tags": ["saison-herbst"],
  "motif": "a quilted vest hanging on a coat rack in soft morning light",
  "title": "Brauch ich doch! Die Steppweste für die Übergangszeit",
  "excerpt": "1–2 Sätze, worum es geht (max. ca. 200 Zeichen).",
  "kernsatz": "Ein Satz, frech und auf den Punkt, max. 120 Zeichen.",
  "related": ["slug-a", "slug-b", "slug-c"],
  "paragraphs": ["Einstieg …", "h2:Zwischenüberschrift", "Text mit [[slug-a|Link im Satz]] …"]
}
```

- `format`: einer der 12 Slugs aus `plugins/bid-catalog/data/formats.json`. Formate gemischt nutzen; „Neu entdeckt“ nur mit Datenbeleg, also nicht für Startbeiträge.
- `tags`: optional `saison-fruehling`, `saison-sommer`, `saison-herbst`, `saison-winter`.
- `motif`: kurze englische Bildbeschreibung (nur Pflichtfeld, Beiträge zeigen keine Bilder).
- `related`: 3–4 Slugs verwandter Beiträge (gleiche Kategorie oder Nachbarkategorie, auch andere Welten). Erscheinen im Kasten „Passt auch dazu“.
- Links im Text: `[[slug|Ankertext]]`, 1–3 je Beitrag, nur auf existierende Slugs. Unveröffentlichte Ziele werden automatisch zu reinem Text.
- `paragraphs`: Zeilen mit `h2:` werden Zwischenüberschriften. Kein HTML.

## Schreibregeln

- **Länge:** 300–450 Wörter. 4–6 Zwischenüberschriften. Letzte Überschrift im Stil „Brauch ich das?“ / „Brauch ich doch?“ mit ehrlicher Antwort: für wen ja, für wen nein.
- **Ton:** jung, locker, per „du“, kurze Sätze, ein Augenzwinkern. Sachlich genau und neutral bei Produktaussagen.
- **Nie:** Preise oder Preisspannen, Euro-Beträge, „getestet“, „Testsieger“, „Bestseller“, „meistverkauft“, „beliebteste“, „Nr. 1“, „garantiert“, „bewiesen“, „klinisch“, „100 %“, „Kaufberatung“, „Kaufempfehlung“, „wir empfehlen“, „jetzt kaufen“, erfundene Erfahrungen („bei uns“, „wir nutzen“), Markennamen als Empfehlung, Heilversprechen.
- **Vorsichtig:** „kann“, „oft“, „in der Regel“, „viele empfinden“. Gesundheit, Haut, Sicherheit: auf Fachleute verweisen.
- **Kein Massentext:** Jeder Beitrag hat eigene Gliederung, eigene Beispiele, eigene Situation. Keine Textbausteine, die sich wiederholen.
- **Amazon-Suchbegriffe:** 2–4 Wörter, wie man sie bei Amazon eintippt, ohne Preis-, Angebots- oder Bestseller-Wörter.
