# BrauchIchDoch.de

Freche, ehrliche Shopping-Marke mit zwei gleichwertigen Bereichen: **Entdecken** und **Kaufberatung**.
Sechs gleichberechtigte Produktwelten, Amazon und weitere Partner streng getrennt, Amazon-Preise nie.

## Aufbau

| Ordner | Inhalt |
|---|---|
| `plugins/bid-core` | Grundlagen: Admin-Zentrale, Rechte, Umgebung und Indexierung, Systemstatus |
| `plugins/bid-catalog` | Produktwelten, Formate, Inhaltstypen, Veröffentlichungsprüfung |
| `plugins/bid-sources` | Datenquellen: Amazon Creators API und Partner-Feeds, getrennt gespeichert |
| `plugins/bid-affiliate` | Partner, Linkregeln, Klickzählung, Vergütungssätze, Business Dashboard |
| `plugins/bid-advisor` | Brauch-ich-das-Check, Personalisierung, Empfehlungen |
| `theme/brauchichdoch` | Block-Theme in Richtung A (Schwarz, Weiß, Gelb), mobil zuerst |
| `docs/` | Entscheidungen (ADR), Amazon-Regeln |

## Entwicklung

```bash
composer install
composer check   # PHPCS, PHPStan, PHPUnit
```

Regeln für die Zusammenarbeit stehen in [CLAUDE.md](CLAUDE.md), der Fahrplan in [ROADMAP.md](ROADMAP.md).
