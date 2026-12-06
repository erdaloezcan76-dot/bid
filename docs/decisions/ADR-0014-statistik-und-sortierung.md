# ADR-0014: Eigene Statistik und Sortierung nach Beliebtheit

- **Status:** angenommen, [OFFEN] rechtliche Prüfung zusammen mit der Datenschutzerklärung (wie ADR-0007)
- **Datum:** 06.12.2026
- **Entscheider:** Claude (technische Leitung), Auftrag von E vor dem Livegang („woher das kommt, was für Geräte … und die Startseite soll sich nach Klicks selbst sortieren“)

## Kontext

Bisher gab es nur das Klicksignal (ADR-0007): Klicks auf Partnerlinks je Tag, Inhalt und Partner. E will vor dem Start mehr Durchblick: Herkunft der Besucher, Geräte, Seiten, Klickwege auf Boxen und Produkte, Klickrate je Box. Dazu sollen sich Startseite, Entdecken-Bereiche und Regale selbst nach Klicks ordnen, ohne dass Neues nie eine Chance bekommt.

Vorgaben: keine Fremd-Tools, keine personenbezogenen Daten, kein Fingerprinting, nur aggregiert, nur nach Einwilligung, dokumentiert, im Admin einstellbar und abschaltbar. Amazon-Regeln (ADR-0003) gelten weiter: nie „Bestseller“, keine Amazon-Preise, keine Auswertung von Amazon-Daten über die eigenen Klicks hinaus.

## Optionen

1. Matomo (selbst gehostet) oder ein Analysedienst. Viel Funktion, aber zusätzliche Software, eigene Cookies/Kennungen, Wartung, teils Kosten. Ein Fremddienst wäre ein weiterer Empfänger.
2. Server-Logs auswerten. Keine Einwilligung im Browser nötig, aber die Logs liegen beim Hoster, enthalten IP-Adressen und sehen keine Boxen oder Sichtungen.
3. **Eigene, schmale Zählung in bid-affiliate**, nur Tagessummen, gleiche Einwilligungsstufe „Statistik“ wie das Klicksignal.

## Entscheidung

Option 3, als `bid-affiliate` `Stats` (Stats, Popularity, Tracker, Board).

### Was gezählt wird
- **Seitenaufrufe** (`{prefix}bid_stats_pages`): Tag, Seitenschlüssel (`front`, `search`, `p123` Inhalt, `t45` Begriff, `a-bid_guide` Übersicht, `other`), Herkunftsart, Geräteklasse, Anzahl.
- **Merkmale** (`{prefix}bid_stats_dims`), getrennt von den Seiten, damit keine feinen Kombinationen entstehen: Suchmaschine, KI-Assistent, soziales Netzwerk, verweisende Domain, `utm_source`, `utm_campaign` (+ Medium), Bildschirmstufe. Je Tag und Merkmal höchstens 300 offene Werte (Domains, Kampagnen), danach „(weitere)“.
- **Bereiche und Einträge** (`{prefix}bid_stats_items`): Tag, Bereich (`Seitenart/Box`, z. B. `front/latest`, `term/shelf`), Eintrag (`p123` oder `a` + ASIN, leer = ganzer Bereich), gesehen, geklickt. „Gesehen“ = mindestens zur Hälfte im Bild (IntersectionObserver), einmal je Aufruf.
- Herkunftsarten: direkt, Suchmaschine, KI-Assistent, soziales Netzwerk/Messenger, andere Website, Kampagne (utm), intern. Der Browser schickt vom Referrer nur den Hostnamen, nie Pfad oder Suchbegriff.
- Geräteklasse aus der Fensterbreite (Handy unter 600 px, Tablet bis 1023 px, Computer), Bildschirmstufe aus der Bildschirmbreite (5 Stufen). Kein User-Agent, keine Auflösung, keine Sprache, keine Zeitzone: also kein Fingerabdruck.

### Was nie gespeichert wird
IP-Adresse, Uhrzeit, Kennung, Cookie, localStorage, Browserkennung, Verknüpfung von Aufrufen. Deshalb gibt es keine „Besucher“, „Sitzungen“ oder Pfade über mehrere Seiten. Klickwege sind als Schritt „Box → Eintrag“ abgebildet (welche Box, welcher Eintrag, gesehen/geklickt). Angemeldete Nutzer und erkennbare Programme zählen nicht.

### Einwilligung
- Stufe „Statistik“ wie ADR-0007, Text erweitert. Das Skript (`assets/stats.js`) prüft vor jedem Senden `bidConsent.granted( 'statistics' )` und startet auch, wenn die Einwilligung während des Besuchs kommt (`bid:consent`). Widerruf lädt die Seite neu.
- Weil sich der Umfang ändert, fragt der Banner alle einmal neu (`Consent::storage_version` „b4“).
- Cookie-Seite (`CookieList`), Scan-Fakten für den Rechtstexte-Generator und Abschnitt 4 der Datenschutz-Vorlage nennen alles. Der Knopf „Angaben in Impressum und Datenschutz einsetzen“ tauscht den alten Abschnitt 4 auch in veröffentlichten Seiten (`Contact::PRIVACY_STATS`).

### Schutz vor Missbrauch
Öffentlicher REST-Endpunkt `POST bid/v1/stats` ohne Nonce (Seiten-Cache), Antwort immer 204. Body höchstens 8 KB, höchstens 80 Ereignisse, nur geprüfte Schlüssel (Regex), Inhalte nur veröffentlicht, Höchstwert je Zeile und Tag (Standard 50.000), höchstens 20.000 Box-Zeilen je Tag. Ein Klick zählt je Meldung und Eintrag einmal.

### Sortierung nach Beliebtheit
Filter `bid_popularity_order( string[] $keys, string $context )`: bid-affiliate ordnet Schlüssel, alle anderen Komponenten rufen nur den Filter auf (ADR-0002). Ohne bid-affiliate bleibt alles unverändert.

Formel je Eintrag, über alle Bereiche:
- Tage mit Zeitverfall gewichten: Gewicht = 0,5^(Alter / Halbwertszeit). Standard: Halbwertszeit 7 Tage, Zeitraum 60 Tage.
- Geglättete Klickrate = (Klicks + Startvertrauen × Durchschnitt) / (gesehen + Startvertrauen). Standard: Startvertrauen 30 Sichtungen. Neues ohne Daten steht damit beim Durchschnitt, ein Zufallsklick hebt nichts nach vorn.
- **Mindestdatenmenge:** Hat die ganze Liste weniger als 300 gewichtete Sichtungen, bleibt die redaktionelle Reihenfolge.
- **Plätze für Neues:** jeder 4. Platz geht an einen Eintrag mit unter 30 Sichtungen (redaktionelle Reihenfolge). 0 = aus.
- Gleichstand: redaktionelle Reihenfolge.

Klickrate statt reiner Klickzahl, weil Einträge oben mehr gesehen werden und sonst nur noch das gewinnt, was schon oben steht.

Stellen (einzeln abschaltbar unter BrauchIchDoch → Statistik):
| Stelle | Was sich ordnet | Was bleibt |
|---|---|---|
| `hero` | Aufmacher = beliebtester der 12 neuesten Inhalte | „Neu bei uns – frisch erschienen“ bleibt nach Datum, ohne den Aufmacher |
| `worlds` | Reihenfolge der Produktwelten | Lieblingswelten sortiert `interests.js` im Browser zusätzlich nach vorn |
| `discover` | Beiträge in Entdecken-Bereichen | Bereiche mit Kriterium „Neu“ (Datum) und „Häufig geklickt“ (Partnerklicks) |
| `products` | Produktkarten auf Startseite und in Entdecken | Auswahl der Listen und tägliche Rotation |
| `shelves` | Regale ohne Rangnummern („Passende Produkte“, „Neu bei Amazon“ …) | Regale nach Amazon-Verkaufsrang und Top-Listen mit Nummern |

Es erscheint nie ein Wort wie „beliebt“, „Bestseller“ oder „meistgeklickt“ an einer sortierten Liste. Es ändert sich nur die Reihenfolge.

### Amazon
- Grundlage sind nur eigene Zählungen je ASIN (gesehen, geklickt). Keine Amazon-Daten (Rang, Bewertung, Preis) fließen in die Formel, Amazon-Inhalte werden nicht verändert. Zusätzliche Amazon-Abrufe gibt es nicht (alle Abrufe weiter nur über `Amazon\Throttle`).
- [ANNAHME] Das Speichern von ASINs ist nach den Amazon-Bedingungen erlaubt (ASINs dürfen dauerhaft gespeichert werden, Produktdaten nicht). Die Statistik speichert nur die ASIN, keinen Titel und kein Bild. [OFFEN] mit der Amazon-Lizenzklausel prüfen.
- Die Statistik zeigt Amazon-Produkte im Admin nur als „Amazon-Produkt ASIN“.

## Folgen
- Neue Admin-Seite BrauchIchDoch → Statistik: Kennzahlen, Aufrufe je Tag, Herkunft, Geräte, Suchmaschinen, KI, Netzwerke, Domains, Kampagnen, Bildschirm, Seiten (mit Suchmaschinen- und Handy-Anteil), Bereiche mit Klickrate, Einträge mit Sortierwert; Einstellungen für Statistik und Sortierung.
- Alle Zahlen beruhen nur auf Besuchern mit Einwilligung. Das ist eine Stichprobe, keine Vollzählung.
- Löschung nach 400 Tagen, täglicher Cron `bid_stats_purge`.
- Seiten-Cache: Die Sortierung wirkt, sobald der Cache einer Seite neu entsteht (LiteSpeed-Etikett `bid_amazon` 6 h, sonst Standard-Laufzeit). Die Werte selbst sind 15 Minuten zwischengespeichert.
- Grenzen: keine eindeutigen Besucher, keine Absprungrate, keine Verweildauer, keine Pfade über mehrere Seiten, keine Suchbegriffe (die liefert die Google Search Console).
