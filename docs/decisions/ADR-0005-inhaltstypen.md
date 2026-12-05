# ADR-0005: Inhaltstypen Kaufberatung und Kollektion

| Feld | Inhalt |
|---|---|
| Status | Angenommen |
| Datum | 2026-11-29 |
| Entscheider | technische Leitung |

## Kontext
Entdecken und Kaufberatung sind laut Gesamtkonzept gleichwertige Bereiche. Kollektionen sind ein eigener Entdeckungsbereich, und die Startbedingungen einer Welt zählen Kaufberatungen und Kollektionen getrennt.

## Optionen
1. Alles als Beitrag mit Format unterscheiden. Einfach, aber keine eigenen Archive, Pfade und Rechte, und Formate sind abschaltbar.
2. Eigene Inhaltstypen `bid_guide` (Kaufberatung) und `bid_collection` (Kollektion) in bid-catalog.

## Entscheidung
Option 2. Beide Typen sind öffentlich, im Block-Editor bearbeitbar und nutzen dieselben Taxonomien wie Beiträge (`bid_category` für die Welt, `bid_format`, Schlagwörter für die Saison). Pfade: `/kaufberatung/<name>/` mit Archiv `/kaufberatung/`, `/kollektion/<name>/` mit Archiv `/kollektionen/` (Filter `bid_content_type_paths`).

## Begründung
Eigene Archive und Navigationspunkte, ohne dass das Abschalten eines Formats einen ganzen Bereich entfernt. Die Weltzuordnung bleibt einheitlich über die Kategorien.

## Folgen
- `bid_catalog_content_types()` liefert die redaktionellen Typen. Entdecken, Weltseiten und Suche nutzen sie.
- Der Entdeckungsbereich „Kollektionen“ nutzt das neue Kriterium „Inhaltstypen“.
- Navigationspunkte „Kaufberatung“ und „Kollektionen“ erscheinen erst, wenn dort etwas veröffentlicht ist.
- Theme nutzt die allgemeinen Vorlagen `single.html` und `archive.html`.

## Nachtrag 05.12.2026: „Kaufberatung“ heißt jetzt „Durchblick“
Entscheidung des Inhabers (05.12.2026): Der Begriff „Kaufberatung“ klingt nach Verkauf und nach persönlicher Beratung. Der Bereich heißt öffentlich und im Admin **Durchblick**, Pfade `/durchblick/<name>/` und Archiv `/durchblick/`. Der interne Schlüssel `bid_guide` bleibt, damit keine Daten umgezogen werden müssen. Alte Adressen unter `/kaufberatung/` leiten per 301 weiter (`Seo\LegacyPaths`, Filter `bid_legacy_paths`). Die Permalinks werden einmalig neu geschrieben (`REWRITE_VERSION` 3). Schreibregel: `docs/redaktion/TEXTREGELN.md`, Abschnitt „Zeigen statt verkaufen“.
