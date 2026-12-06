# ADR-0012: Automatischer Datenschutz-Scan und Cookie-Seite

- **Status:** angenommen
- **Datum:** 06.12.2026
- **Entscheider:** Claude (technische Leitung), Auftrag von E („sehr, sehr wichtig“: Banner prüfen, neue Cookies automatisch erkennen)

## Kontext

Der Einwilligungsbanner (`bid-core` `Privacy\Consent`) kennt nur die Stufen, die unsere Plugins anmelden. Installiert jemand später ein Plugin oder bettet ein Video ein, kann etwas ohne Einwilligung laden oder speichern, ohne dass es jemand merkt. Die Cookie-Liste in der Datenschutzerklärung wäre dann falsch. Fertige Cookie-Scanner (Cookiebot, Usercentrics, Borlabs) kosten Geld, laden teils selbst Fremdskripte und widersprechen „wenig Abhängigkeiten“.

## Entscheidung

1. **Eigener Scan in bid-core** (`Privacy\Scan\Scanner`): ruft täglich (einstellbar: wöchentlich, aus) und zwei Minuten nach jeder Plugin- oder Theme-Änderung bis zu 14 eigene Seiten wie ein Besucher ohne Einwilligung und ohne Cookies ab. Er wertet `Set-Cookie`, alle sofort ladenden Elemente (auch Preconnect, DNS-Prefetch, Preload, Prefetch, CSS-`url()` und `@import`) sowie eigene Skripte und Stile aus (`Privacy\Scan\Analyzer`).
2. **Liste statt Code-Wissen** (`Privacy\Scan\Inventory`): eingebaute Einträge für alles, was unsere Plugins und das Theme selbst setzen, erweiterbar per Filter `bid_privacy_inventory`. Funde, die dort nicht stehen, sind **unbekannt**: rote Admin-Warnung auf allen Admin-Seiten und einmalige E-Mail an die Admin-Adresse. E ordnet sie unter BrauchIchDoch → Datenschutz-Scan einer Stufe zu (Option `bid_privacy_known`). Fremde Server, die ohne Einwilligung laden, lassen sich nur als „Notwendig“ bestätigen; alles andere gehört entfernt oder hinter den Banner.
3. **Cookie-Seite** `/cookies/` mit Kurzcode `[bid_cookie_liste]`: zeigt eingebaute und bestätigte Einträge je Stufe sowie die Bildserver, die der letzte Scan hinter Platzhaltern fand. Unbestätigte Funde erscheinen nie öffentlich.
4. **Einbettungen hinter Einwilligung** (`ExternalMedia::gate_html`): fremde `<iframe>` in Inhalten, Embeds und HTML-Blöcken werden Platzhalter, die erst nach „Externe Medien“ oder Klick laden; fremde `<script src>` in Inhalten fallen weg. Die Stufe „Externe Medien“ nennt das jetzt, deshalb fragt der Banner alle einmal neu (`storage_version` „b3“).
5. **Testumgebung:** Der Scan schickt einen Einmal-Schlüssel (Kopfzeile `X-Bid-Privacy-Scan`, 10 Minuten, nur als Hash gespeichert). `bid-staging-gate` lässt ihn über den Filter `bid_staging_gate_pass` durch; die Antwort wird nie zwischengespeichert. [ANNAHME] Ein aktiver Hostinger-Wartungsmodus sperrt ihn trotzdem; dann zeigt die Admin-Seite die Seiten als „Gesperrt“ (Umleitung oder 503).
6. Kommentare, Pingbacks und Gravatar sind abgeschaltet (`Privacy\Hardening`), weil das Theme keine zeigt.

## Folgen

- Neue Plugins oder Einbettungen fallen spätestens nach einem Tag auf, meist nach zwei Minuten.
- Grenzen: Der Scan sieht nur, was beim Aufruf ohne Klick passiert, und nur auf den geprüften Seiten. Speichert ein Skript erst nach einem Klick oder unter einem nicht ablesbaren Namen, meldet er nur „Skript mit Speicherzugriff“. Cookies, die fremde Server nach Einwilligung setzen, sieht er nicht (die Cookie-Seite nennt das allgemein). Er ersetzt keine Rechtsprüfung.
- Der Scan lädt keine fremden Server: Er ruft nur eigene Adressen und eigene Dateien ab.
- Die Ergebnisse gehen als Fakten in den Rechtstexte-Generator (`bid_legal_facts`).
