# ADR-0002: Architektur mit fünf Plugins und eigenem Theme

| Feld | Inhalt |
|---|---|
| Status | Angenommen |
| Datum | 2026-11-29 |
| Entscheider | Inhaber (Rahmen), technische Leitung (Details) |

## Kontext
Die Plattform soll ohne neue Programmierung um Produktwelten, Partner und Formate wachsen. Tierstartklar zeigt, dass eine Trennung von Darstellung und Funktion trägt.

## Entscheidung
| Komponente | Aufgabe |
|---|---|
| `bid-core` | Admin-Zentrale, Rechte, Einstellungen, Umgebung und Indexierung, Systemstatus |
| `bid-catalog` | Produktwelten, Kategorien, Formate, Inhaltstypen, Veröffentlichungsprüfung |
| `bid-sources` | Amazon Creators API und Partner-Feeds, strikt getrennt gespeichert |
| `bid-affiliate` | Partnerverzeichnis, Schalter, Linkregeln, Klickzählung, Vergütung, Dashboard, Chancenmonitor |
| `bid-advisor` | Brauch-ich-das-Check, Personalisierung, Empfehlungen, Entdeckungsbereiche |
| `brauchichdoch` (Theme) | Block-Theme, Darstellung, keine Geschäftslogik |

- Präfixe: `bid-` (Slugs), `bid_` (Funktionen, Hooks, Optionen), Namespace `BrauchIchDoch\<Plugin>`, REST `bid/v1`, Tabellen `{$wpdb->prefix}bid_…`.
- PHP ≥ 8.3, WordPress ≥ 7.0, PSR-4.
- Produktwelten sind Datensätze (eigener Inhaltstyp `bid_world`) mit Meta-Feldern, damit sie im Admin ohne Code angelegt, sortiert, veröffentlicht und an Partner gebunden werden.
- Formate sind Begriffe der Taxonomie `bid_format`, die sich umbenennen, ergänzen und abschalten lassen.
- Eigene Tabellen nur für Massendaten (Produkte je Quelle, Klicks, Netzwerkberichte).
- Hintergrundjobs über Action Scheduler mit Server-Cron `[ANNAHME: wie Tierstartklar]`.

## Begründung
WordPress-Inhaltstypen und Taxonomien liefern Admin-Oberfläche, Rechte, Revisionen und REST ohne Zusatzaufwand. Massendaten in eigenen Tabellen halten die Beitragstabelle klein.

## Folgen
Das Theme liest Welten nur über Template-Tags oder Blöcke aus `bid-catalog` und degradiert ohne das Plugin.
