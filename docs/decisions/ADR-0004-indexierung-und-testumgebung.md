# ADR-0004: Indexierung und geschützte Testumgebung

| Feld | Inhalt |
|---|---|
| Status | Angenommen |
| Datum | 2026-11-29 |
| Entscheider | Inhaber (Schutz), technische Leitung (Umsetzung) |

## Kontext
robots.txt verhindert das Crawlen, aber nicht die Indexierung bereits bekannter Adressen. noindex wirkt nur, wenn die Seite gecrawlt werden darf.

## Entscheidung
| Fall | Mittel |
|---|---|
| Soll nie gecrawlt werden (Filterparameter, interne Suche) | robots.txt `Disallow` |
| Erreichbar, aber nicht im Index (Entwürfe, unveröffentlichte Welten, dünne Seiten) | `noindex`, **nicht** per robots.txt sperren |
| Schon im Index und soll raus | erst `noindex`, nach Entfernung optional sperren |
| Testumgebung | Passwortschutz auf Serverebene (HTTP-Authentifizierung) plus `noindex` auf allen Seiten |

- bid-core erkennt die Umgebung über `wp_get_environment_type()`. Außer in `production` setzt es auf allen Seiten `noindex, nofollow` und blockiert in robots.txt alles.
- Der Passwortschutz liegt beim Hosting (Hostinger), nicht im Code. Die Zugangsdaten stehen nie im Repository.

## Folgen
Vor dem öffentlichen Start muss `WP_ENVIRONMENT_TYPE` auf `production` stehen, sonst bleibt die Seite unsichtbar. Der Systemstatus zeigt die aktive Umgebung deutlich an.
