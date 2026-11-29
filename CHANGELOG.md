# Changelog

Alle nutzerrelevanten Änderungen, je Komponente nach SemVer.

## [Unreleased]

### Hinzugefügt
- Projektgrundlage: CLAUDE.md, Entscheidungsprotokolle ADR-0001 bis ADR-0004, Amazon-Regeln, CI.
- bid-core 0.1.0: Admin-Zentrale „BrauchIchDoch“, eigene Rechte, Schutz der Testumgebung (noindex, robots.txt-Regeln), Systemstatus.
- bid-catalog 0.1.0: Produktwelten als Datensätze mit Status, Partnerfreigabe und einstellbaren Startbedingungen; zwölf redaktionelle Formate, im Admin änderbar; sechs Welten und vorbereitete Welten als Entwürfe beim Aktivieren.
- bid-affiliate 0.1.0: Partnerverzeichnis mit Schaltern je Partner, Welt und Seite; Linkregeln (Amazon direkt, Partner-Tracking unverändert); Vergütungssätze mit Quelle und Prüfdatum.
- bid-sources 0.1.0: getrennte Tabellen für Amazon und Feeds, Anfrage-Budget; Amazon-Anbindung (Creators API) ohne Preise, Zugangsdaten nur aus wp-config.php oder Umgebungsvariablen, Tageszähler mit Kontingent, Pause bei Drosselung.
- bid-sources: stündliche Aktualisierung der Amazon-Daten (Texte 23 h, Verfügbarkeit 1 h, abgelaufene Inhalte werden geleert), Produktbox `[bid_amazon asin="…"]` ohne Preis; ohne gültige Daten oder bei abgeschaltetem Partner wird nichts gezeigt, Bilder erst nach Einwilligung.
- bid-catalog: Kategorien der Welten (hierarchisch, je Kategorie eine Welt, Unterkategorien erben); je Welt pflegbar: Feed-Regeln für die automatische Zuordnung von Partnerartikeln, Ausschlussliste, Amazon-Suchbegriffe und Browse Nodes; Startkategorien und Regeln für die sechs Welten werden einmalig angelegt.
- bid-advisor 0.1.0: Grundgerüst.
- Theme brauchichdoch 0.1.0: Block-Theme Richtung A mit Startseite und lokaler Interessenauswahl.
- Theme: Logo „Brauch ich ~~nicht~~ doch!“ als SVG im Seitenkopf, Favicon und App-Icons („d!“ auf Gelb).
