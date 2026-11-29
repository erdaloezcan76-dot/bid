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

## Nachtrag 29.11.2026: nur nach Einwilligung
Nach der Abmahn-Checkliste gilt jede Besuchermessung, auch eine cookielose Klickzählung, erst nach aktiver Einwilligung. E hat am 29.11.2026 entschieden: Zählung nur nach Einwilligung per Banner (statt ganz abschalten).
- bid-affiliate meldet die Stufe „Statistik“ über den Filter `bid_consent_categories` an, solange die Zählung eingeschaltet ist. bid-core zeigt dann den Banner.
- Das Skript prüft vor jedem Senden `window.bidConsent.granted( 'statistics' )`. Ohne bid-core gibt es keine Einwilligung und damit keine Zählung.
- Die Auswahl liegt nur im Browser (localStorage `bid_consent`, mit Version). Ein Einwilligungsprotokoll auf dem Server gibt es bewusst nicht, weil die Zählung keine personenbezogenen Daten speichert. [OFFEN] mit der rechtlichen Prüfung der Datenschutzerklärung bestätigen.
- Folge: „Beliebt“, „Häufig geklickt“ und die Klickzahlen im Dashboard beruhen nur auf Besuchern, die zugestimmt haben. Die Mindestzahl an Klicks bleibt, damit kein Begriff ohne Beleg erscheint.
