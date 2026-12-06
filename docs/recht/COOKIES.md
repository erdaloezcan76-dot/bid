# Cookies, Browser-Speicher und fremde Server: technischer Nachweis

Stand 06.12.2026, main nach PR „Datenschutz-Scan“. Belegt die technischen Fragen aus der Liste des Rechtstexte-Generators. Was nur der Inhaber oder eine Rechtsprüfung klären kann, steht am Ende. **Keine Rechtsberatung.**

## Einwilligungsbanner (`bid-core` `Privacy\Consent`, `assets/consent.js`)

| Frage | Befund im Code |
|---|---|
| Ablehnen und Zustimmen gleichwertig? | „Alle akzeptieren“ und „Nur notwendige“ stehen nebeneinander auf der ersten Ebene, gleiche Klasse `bid-consent__button`, gleiche Größe und Farbe (`consent.css`, Raster 1fr 1fr). „Einstellungen“ darunter. |
| Optionale Funktionen standardmäßig aus? | Checkboxen ohne `checked` (Test `ConsentTest`). Ohne gespeicherte Auswahl liefert `bidConsent.granted()` nur für `necessary` true. Der Banner schließt nicht per Escape, solange nichts gewählt ist. |
| Nachweis (Art. 7 Abs. 1 DSGVO) | Nur im Browser: `bid_consent` = `{v: Version, c: Stufen, t: Zeitpunkt}`. Der Server speichert **keinen** Nachweis. Das ist bewusst datensparsam; ob das reicht, ist eine Rechtsfrage [OFFEN]. |
| Widerruf zuverlässig? | „Cookie-Einstellungen“ im Fuß, `[bid_einwilligung]` auf Datenschutz- und Cookie-Seite, jeder Knopf mit `data-bid-consent-open`. Wird eine Stufe entzogen, lädt die Seite neu, bereits geladene Bilder und Einbettungen verschwinden. Klickzählung prüft vor jedem Senden neu. |
| Neue Stufe oder neuer Text | `storage_version` ändert sich, alle Besucher werden neu gefragt (zuletzt „b3“ am 06.12.2026, weil „Externe Medien“ jetzt auch Einbettungen umfasst). |

## Externe Medien (`ExternalMedia`, `assets/external-media.js`)

- Produktbilder von Amazon und Partnern stehen nur als `data-bid-ext-src` im HTML. Der Browser lädt sie erst nach Einwilligung „Externe Medien“ oder nach Klick auf „Bild laden“ (Hinweis daneben: „Beim Laden geht deine IP-Adresse an Amazon“).
- **Kein Preconnect, Prefetch oder DNS-Prefetch:** Im Code gibt es keine `wp_resource_hints` und keine `<link rel=preconnect|dns-prefetch>`. Der Scan prüft das bei jedem Lauf (`Analyzer::LOADING_RELS`) und meldet jeden fremden Host.
- Einbettungen (YouTube, Karten, Social Media, eigenes HTML mit `<iframe>`) werden seit 06.12.2026 automatisch Platzhalter; fremde `<script src>` in Inhalten fallen weg.
- Der alte Merker `bid_external_media` gilt nicht mehr als Einwilligung und wird beim Besuch gelöscht.
- Tatsächliche Bildserver: listet die Cookie-Seite aus dem letzten Scan (`consent-host`). Erwartet: `m.media-amazon.com`. Betreiber, Anschrift und Drittlandübermittlung von Amazon trägt der Inhaber ein [OFFEN].

## Browser-Speicher (localStorage), keine Cookies für Besucher

| Schlüssel | Inhalt | Wann | Löschen |
|---|---|---|---|
| `bid_consent` | Version, gewählte Stufen, Zeitstempel | nach Klick im Banner | Browser; neue Version ersetzt |
| `bid_color_scheme` | `light` oder `dark` | nur wenn Besucher umstellt; „Automatisch“ löscht ihn | Browser oder „Automatisch“ |
| `bid_interests` | Liste von Welt-Schlüsseln | nur wenn Besucher Lieblingswelten wählt; leere Auswahl löscht ihn | Browser oder Auswahl leeren |
| `bid_external_media` | alt, `1` | wird nicht mehr gesetzt | beim nächsten Besuch automatisch |

Keiner der Werte geht an den Server. Kein Ablaufdatum (localStorage kennt keins). Ob Lieblingswelten unter § 25 Abs. 2 Nr. 2 TDDDG fallen (vom Nutzer ausdrücklich gewünschter Dienst), ist eine Rechtsfrage; technisch wird nur nach eigener Auswahl gespeichert [OFFEN].

## Klickstatistik (`bid-affiliate` `Clicks`)

- Nur mit Stufe „Statistik“, und nur wenn die Zählung im Admin an ist (sonst erscheint die Stufe gar nicht).
- Tabelle `bid_clicks`: `day` (Datum ohne Uhrzeit), `post_id`, `partner`, `clicks`. Keine IP, keine Kennung, keine Uhrzeit, kein Cookie, kein Speicher.
- Löschung: täglicher Cron `bid_clicks_purge` entfernt alles älter als 400 Tage (`Clicks::RETAIN_DAYS`).
- Vor jedem `sendBeacon` prüft `clicks.js` die Einwilligung neu. Nach Widerruf geht nichts mehr raus.
- Der Aufruf von `/wp-json/bid/v1/…` steht wie jeder Aufruf im Server-Protokoll des Hosters. Eine Verknüpfung passiert in WordPress nicht.

## Eigene Statistik (`bid-affiliate` `Stats`, ADR-0015)

- Gleiche Stufe „Statistik“ wie die Klickzählung; die Stufe erscheint, solange Statistik oder Klickzählung im Admin an ist. Seit 06.12.2026 Banner-Version „b4“ (alle werden einmal neu gefragt).
- `stats.js` (alle öffentlichen Seiten, nicht für Angemeldete) schickt per `sendBeacon` an `/wp-json/bid/v1/stats`: Seitenschlüssel (vom Server), Hostname der vorherigen Seite (ohne Pfad), `utm_source`/`utm_medium`/`utm_campaign`, Fenster- und Bildschirmbreite als Zahl. Der Server speichert daraus nur Klassen.
- Danach: Bereiche (`data-bid-box`) und Einträge (`data-bid-item`), die zur Hälfte sichtbar waren, und Klicks auf Links darin.
- Tabellen `bid_stats_pages` (Tag, Seite, Herkunftsart, Geräteklasse, Anzahl), `bid_stats_dims` (Tag, Merkmal, Wert, Anzahl), `bid_stats_items` (Tag, Bereich, Eintrag, gesehen, geklickt). Keine IP, keine Uhrzeit, keine Kennung, kein Cookie, kein localStorage, keine Verknüpfung von Aufrufen.
- Vor jedem Senden prüft das Skript die Einwilligung neu. Löschung: Cron `bid_stats_purge`, 400 Tage.
- Datenschutz-Vorlage Abschnitt 4 „Eigene Statistik nach Einwilligung“; der Knopf „Angaben einsetzen“ tauscht den alten Abschnitt 4 auch in veröffentlichten Seiten.

## Weitere WordPress-Verbindungen

- Referrer-Policy `strict-origin-when-cross-origin` als Kopfzeile und Meta-Tag (`ReferrerPolicy`). Platzhalter-Iframes setzen sie zusätzlich.
- Emojis von s.w.org abgeschaltet (`Hardening`).
- Kommentarfunktion, Pingbacks und Avatare (Gravatar) vollständig abgeschaltet (`Discussion`, ADR-0016).
- Keine Webfonts: nur Systemschriften (San Francisco, Roboto, Segoe UI …), keine Schriftdateien, auch nicht selbst gehostet. Schriftbibliothek und Schriftdienste gesperrt (`Webfonts`, ADR-0016). Die TTF-Dateien in `bid-catalog/assets/fonts` nutzt nur der Server zum Zeichnen der Vorschaubilder, sie gehen nie an Browser.
- Autorenname öffentlich „Brauch ich doch! Redaktion“, Anmeldenamen nirgends sichtbar (`UserPrivacy`, ADR-0016).
- OpenAI: Bilder werden im Admin erzeugt und in die Mediathek geladen. Besucher-Browser sprechen OpenAI nie an, es gehen keine Besucherdaten dorthin.
- LiteSpeed Cache: setzt `_lscache_vary` nur für angemeldete Nutzer. QUIC.cloud ist aus (ADR-0009).

## Automatischer Scan

Siehe ADR-0013. Admin: BrauchIchDoch → Datenschutz-Scan. Unbekanntes erscheint als rote Warnung und per E-Mail. Grenzen stehen im ADR.

## Bleibt beim Inhaber oder bei der Rechtsprüfung

Hoster, Speicherfristen und Aufsichtsbehörde stehen seit PR 78 im Datenschutz-Entwurf. Offen bleibt: ob ein Nachweis der Einwilligung nur im Browser genügt, ob Lieblingswelten ohne Einwilligung gespeichert werden dürfen, Anschrift und Drittlandübermittlung bei Amazon-Bildservern, ob Awin schon genutzt wird, Pflicht zum Datenschutzbeauftragten. Abschließend: Prüfung durch eine Fachperson.
