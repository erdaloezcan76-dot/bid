# Testumgebung brauchichdoch.de

Stand 29.11.2026. Eingerichtet im vorhandenen Hostinger-Business-Paket des Inhabers (Freigabe im Projekt-Thread am 29.11.2026: „brauchichdoch.de mit Passwortschutz“). Bis zur Freigabe des Starts ist die Hauptdomain die geschützte Testumgebung.

| Punkt | Stand |
|---|---|
| Adresse | brauchichdoch.de (eigene WordPress-Installation) |
| Admin-Konto | `brauchichdoch-admin`; das Passwort setzt der Inhaber selbst, Anmeldung über hPanel |
| Sichtbarkeit | Hostinger-Wartungsmodus an (seit 29.11.2026, Entscheidung von E statt Verzeichnis-Passwort), nur für angemeldete Nutzer, `noindex, nofollow`, robots.txt `Disallow: /` |
| Kosten | keine zusätzlichen (Website im bestehenden Paket) |

## Schutz (ADR-0004)

`mu-plugins/bid-staging-gate.php` liegt in `wp-content/mu-plugins/`:
- leitet alle nicht angemeldeten Aufrufe zur Anmeldung um, REST nur angemeldet,
- sendet `X-Robots-Tag: noindex, nofollow` und setzt `wp_robots` auf noindex,
- robots.txt bleibt erreichbar und sperrt alles.

Zusätzlich ist der Hostinger-Wartungsmodus eingeschaltet (hPanel oder API `wordpress_maintenance_toggle`). Beim Start werden beide nur nach Freigabe des Inhabers entfernt.

## Einspielen

Die Cloud-Sitzung erreicht den Hostinger-Dateiserver nicht. Hochgeladen wird deshalb vom Rechner des Inhabers aus per TUS (Upload-Adresse aus `hosting_files_generate-upload-url`, etwa 6 Stunden gültig):

1. zuerst `bid-staging-gate.php`,
2. Plugins nach `wp-content/plugins/<slug>/`, Theme nach `wp-content/themes/brauchichdoch/` (ohne `tests/`),
3. `bid-setup.php` aktiviert beim nächsten Seitenaufruf einmalig Plugins und Theme und setzt Grundeinstellungen (Ergebnis in der Option `bid_setup_log`). Danach entfernen.

Zugangsdaten (Amazon usw.) gehören nur in `wp-config.php` auf dem Server, nie hierher.
