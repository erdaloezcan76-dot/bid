# Amazon-Regeln für BrauchIchDoch.de

Stand 29.11.2026. Grundlage: Programmrichtlinien (Stand 14.04.2026), Betriebsvereinbarung (Stand 15.10.2025), IP-Lizenz, Regeln für Preisvergleichsseiten (DE), Creators API Rates and Limits. Die vollständige Prüftabelle steht im Gesamtkonzept, Abschnitt 5.

| Regel | Fundstelle | Umsetzung |
|---|---|---|
| Inhalte nur, um Verkäufe zu Amazon zu leiten | IP-Lizenz Ziff. 1 | Amazon-Boxen als eigene Module, kein Partnerlink darin |
| API nur für Seiten, die in erster Linie Amazon dienen | IP-Lizenz 2(c)(i) | `[OFFEN]` schriftliche Rückfrage vor öffentlichem Start |
| Links direkt, keine zwischengeschaltete Seite | Richtlinien TV 2(b), Vergütungskatalog 2(e) | kein `/go/`, Klicksignal per `sendBeacon` |
| Daten höchstens 24 h, Bilder nie speichern | Lizenz 2(c)(viii) | Texte 23 h, Verfügbarkeit 1 h, Bilder per Link nach Einwilligung |
| Keine Analyse oder Umfunktionierung ohne Zustimmung | Lizenz 2(c)(v) | keine externe KI, nur feste Regeln |
| Reihenfolge nach eigenen Klicks (ADR-0015) | Lizenz 2(c)(v) | nur eigene Zählung je ASIN (gesehen, geklickt), keine Amazon-Daten in der Formel, Inhalte unverändert, Listen nach Verkaufsrang und Top-Listen bleiben; kein Wort wie „beliebt“; `[OFFEN]` mit der Lizenzklausel bestätigen |
| Keine irreführenden Aussagen | Richtlinien TV 2(b) | „Beliebt bei Amazon“ nur aus Verkaufsrang, keine „Deals“ |
| Bilder nur auf der eigenen Website, Seitenverhältnis erhalten | Lizenz 1(a) | nicht in Newsletter, Pinterest, Social |
| Pflichthinweis wörtlich | Vereinbarung §5 | „Als Amazon-Partner verdiene ich an qualifizierten Verkäufen“ |
| Textlinks im Fließtext (ADR-0017) | Sonderlinks, Vereinbarung §5 | Suchlink amazon.de/s?k=…&tag=… ohne API, Tag nur aus wp-config, Sternchen + Hinweis über dem Beitrag, rel="sponsored nofollow", höchstens 3 je Beitrag; Suchlinks als Sonderlinks zulässig, von E am 06.12.2026 in PartnerNet bestätigt |
| Ersatzkacheln bei Ausfall (ADR-0018) | Lizenz 2(c)(v), Richtlinien TV 2(b) | nur eigene Wörter und Symbole, nie Amazon-Texte oder -Bilder, kein Auslesen von Amazon-Seiten; Links /dp/ASIN oder /s?k=… mit Tag; Abzeichen „Symbolbild“, keine Ränge, keine Preise, keine strukturierten Daten |
| 1 Anfrage/s, 8.640/Tag zu Beginn; Zugang weg nach 30 Tagen ohne Verkauf | Creators API Rates (US-Seite) | 60 % Budget für Aktualisierung, nie beim Seitenaufruf, Laufsperre, 15 Anfragen je Lauf, Pausen je Fehlerart (ADR-0018), Ersatzkacheln ohne API |

`[OFFEN]` Die hinteren Teile der Programmrichtlinien ab TV 3(d) und das PDF zur Aktualisierungshäufigkeit werden vor dem Bau von bid-sources vollständig gelesen und hier ergänzt.

## Zugangsdaten

Die Anbindung liest drei Werte, und zwar nur aus `wp-config.php` oder aus Umgebungsvariablen:

```php
define( 'BID_AMAZON_CREDENTIAL_ID', '…' );
define( 'BID_AMAZON_CREDENTIAL_SECRET', '…' );
define( 'BID_AMAZON_PARTNER_TAG', '…-21' );
```

Ein Eingabefeld im Admin gibt es bewusst nicht. Fehlt ein Wert, ruft das Plugin Amazon nicht auf, und die Statusseite nennt nur den Namen des fehlenden Werts. Das Tageskontingent steht in der Option `bid_amazon_daily_limit` (Standard 8.640). Die Taktung auf eine Anfrage pro Sekunde übernimmt die Aktualisierung (nächster Schritt).

## Aktualisierung und Produktbox

- Stündlicher Lauf `bid_amazon_refresh`: leert zuerst abgelaufene Inhalte (nur die ASIN bleibt), lädt dann die fälligsten ASINs nach. Je Lauf höchstens ein Vierundzwanzigstel des Aktualisierungsbudgets (Option `bid_amazon_refresh_share`, Standard 0,6), höchstens 30 Anfragen, gut eine Sekunde Abstand. Ergebnis in `bid_amazon_refresh_log`.
- ASINs kommen in die Pflege, sobald ein Beitrag mit `[bid_amazon asin="…"]` gespeichert wird.
- Die Box trägt oben sichtbar „Anzeige“ und zeigt Titel, Marke, bis zu drei Merkmale und „Bei Amazon ansehen“, nie einen Preis. Ohne gültige Daten oder bei abgeschaltetem Amazon-Partner erscheint nichts. Bilder nur, wenn `bid_external_images_allowed` true liefert (nach Einwilligung). `[OFFEN]` Einwilligungsverwaltung.
