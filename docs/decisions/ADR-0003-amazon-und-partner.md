# ADR-0003: Amazon und Partner strikt getrennt

| Feld | Inhalt |
|---|---|
| Status | Angenommen |
| Datum | 2026-11-29 |
| Entscheider | Inhaber (Preise, Partner), technische Leitung (Umsetzung) |

## Kontext
Amazon-Lizenz und Programmrichtlinien begrenzen Speicherung, Darstellung und Weiterverwendung der Amazon-Inhalte. Gleichzeitig arbeitet die Plattform mit weiteren Netzwerken (zuerst Awin). Details und Quellen: `docs/amazon/REGELN.md`.

## Entscheidung
1. Amazon-Preise nie, auch keine Spannen oder Preisfilter aus Amazon-Daten.
2. Getrennte Tabellen, Caches, Ablaufzeiten und Vorlagen je Quelle. Keine Abfrage führt Amazon- und Partnerprodukte in einer Liste zusammen.
3. Amazon-Links direkt zu Amazon mit `rel="sponsored nofollow noopener"`. Keine eigene Weiterleitung (`/go/`). Partner-Tracking-Links werden unverändert ausgegeben. Klicks zählt ein Signal beim Klick.
4. Amazon-Daten gehen nie an externe KI und nie in Newsletter, Exporte, Sitemaps oder strukturierte Daten.
5. Jeder Partner ist global, je Produktwelt und je Seite schaltbar. Standard für neue Partner: aus.
6. Partnerpreise technisch möglich, je Partner schaltbar, Standard aus.
7. Fehlen gültige Daten, zeigt eine Box eine Ersatzdarstellung (Textlink) oder wird ausgeblendet.
8. Amazon-API-Budget: höchstens 60 % des Tageskontingents für die regelmäßige Aktualisierung, Rest als Reserve. Der Wert ist eine Einstellung und gilt kontoweit.

## Folgen
Regeltests in der CI prüfen 1 bis 4. Die öffentliche Aktivierung jeder Integration setzt eine rechtliche und vertragliche Prüfung voraus. `[OFFEN]` Schriftliche Rückfrage bei Amazon zur Klausel über den Hauptzweck der Website.
