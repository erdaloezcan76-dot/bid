# ADR-0007: Anonymes Klicksignal

| Feld | Inhalt |
|---|---|
| Status | Angenommen, [OFFEN] rechtliche Prüfung vor dem öffentlichen Start |
| Datum | 2026-11-29 |
| Entscheider | technische Leitung |

## Kontext
Die Entdeckungsbereiche „Beliebt“ und „Häufig geklickt“ dürfen nur mit Datenbeleg erscheinen. Besucher haben keine Konten, Personalisierung bleibt im Browser.

## Optionen
1. Analysedienst eines Drittanbieters. Mehr Auswertung, aber Einwilligung, externe Übertragung, teils Kosten.
2. Eigener anonymer Zähler: beim Klick auf einen Partnerlink meldet der Browser per `sendBeacon` nur Inhalts-ID und Partner.

## Entscheidung
Option 2 in bid-affiliate.
- Tabelle `{prefix}bid_clicks`: Tag, Inhalts-ID, Partner, Anzahl. Keine IP-Adresse, kein Cookie, kein lokaler Speicher, keine Gerätedaten, keine Kennung.
- Der Browser-Kennungstext wird nur geprüft, um Programme auszufiltern, und nie gespeichert. Angemeldete Nutzer zählen nicht.
- Schutz vor Aufblähen: Obergrenze je Tag, Inhalt und Partner (Standard 200). Nur veröffentlichte Inhalte und aktive Partner.
- Aufbewahrung: 400 Tage, danach täglich gelöscht.
- Entdecken: „Beliebt“ und „Häufig geklickt“ zeigen Inhalte erst ab einer Mindestzahl an Klicks in 30 Tagen (Standard 5).
- Einstellungen und Auswertung unter BrauchIchDoch → Klicks. Die Zählung ist dort abschaltbar.

## Begründung
Kein zusätzlicher Dienst, keine Kosten. Es werden keine personenbezogenen Daten gespeichert. Klicks sind ein Signal, keine Einnahmen. Amazon-Einnahmen werden nicht einzelnen Artikeln zugeschrieben.

## Folgen
- [OFFEN] Rechtliche Prüfung zusammen mit der Datenschutzerklärung vor dem öffentlichen Start. Der Entwurf der Datenschutzseite nennt die Zählung.
- Netzwerkberichte (bestätigte und offene Provisionen) folgen getrennt davon.
