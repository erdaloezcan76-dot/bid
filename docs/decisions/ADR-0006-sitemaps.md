# ADR-0006: Sitemaps und noindex je Inhalt

| Feld | Inhalt |
|---|---|
| Status | Angenommen |
| Datum | 2026-11-29 |
| Entscheider | technische Leitung |

## Kontext
Phase 1 braucht Sitemaps ohne Seitenbegrenzung. Amazon-Daten dürfen nie in Sitemaps stehen (ADR-0003). Dünne Seiten sollen noindex tragen, aber nicht per robots.txt gesperrt sein (ADR-0004).

## Optionen
1. SEO-Plugin eines Drittanbieters. Mehr Funktionen, aber Abhängigkeit, eigene Datenhaltung und teils kostenpflichtige Teile.
2. WordPress-eigene Sitemaps (`/wp-sitemap.xml`) mit Filtern in bid-catalog.

## Entscheidung
Option 2.
- Enthalten: Seiten, Produktwelten, Beiträge, Durchblick-Seiten (früher Kaufberatungen), Kollektionen, Weltkategorien, aktive Formate. Nur veröffentlichte Inhalte (WordPress-Standard), also nie unfertige Welten.
- Nicht enthalten: Autorenseiten, Schlagwörter, Anhänge, Inhalte mit noindex, dünne Seiten, abgeschaltete Formate.
- noindex je Inhalt: von Hand im Kasten „Suchmaschinen“ oder automatisch, wenn der Text unter der Mindestlänge der Veröffentlichungsprüfung liegt (Merkmal `bid_thin`, beim Speichern berechnet).
- Außerhalb der Produktion sind Sitemaps abgeschaltet (bid-core).
- Erweiterbar über `bid_sitemap_post_types` und `bid_sitemap_taxonomies`.

## Begründung
Kein zusätzlicher Dienst, keine Kosten. In der Sitemap stehen nur WordPress-Adressen, Produktdaten von Amazon oder Partnern kommen technisch nicht hinein.

## Folgen
- Mindestlängen unter BrauchIchDoch → Prüfung steuern auch das automatische noindex. Bestehende Inhalte bekommen das Merkmal beim nächsten Speichern.
- Strukturierte Daten, Titel/Beschreibung je Seite, Open Graph und Änderungsdatum in der Sitemap: siehe ADR-0011 (ebenfalls ohne Amazon-Daten).
