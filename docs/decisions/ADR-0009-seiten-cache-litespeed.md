# ADR-0009: Seiten-Cache mit LiteSpeed Cache

| Feld | Inhalt |
|---|---|
| Status | Angenommen |
| Datum | 2026-12-05 |
| Entscheider | Inhaber (Wunsch „LiteSpeed einbauen und perfekt einstellen“), technische Leitung (Einstellungen) |

## Kontext
brauchichdoch.de läuft bei Hostinger auf LiteSpeed-Servern. Das kostenlose Plugin LiteSpeed Cache (LSCWP) nutzt den Cache des Webservers: fertige Seiten kommen ohne PHP und Datenbank, das senkt die Antwortzeit (TTFB) deutlich. Bisher lief kein Seiten-Cache.

Randbedingungen:
- Testumgebung: Hostinger-Wartungsmodus plus mu-plugin `bid-staging-gate` (ADR-0004). Der Cache darf den Zugangsschutz nie aushebeln.
- Einwilligung, Farbschema und Bildfreigabe liegen nur im Browser (`localStorage`, ADR-0008, `Privacy\Consent`, `Privacy\ExternalMedia`). Der Server rendert für alle Besucher gleich, die Seiten sind ohne Vary-Cookie zwischenspeicherbar.
- Amazon-Daten dürfen höchstens 24 Stunden gespeichert werden (`docs/amazon/REGELN.md`), der Refresher läuft stündlich.
- Keine externen Dienste ohne Zustimmung des Inhabers (Datenschutz). LSCWP bietet mehrere Funktionen, die über QUIC.cloud laufen.
- Einstellungen sollen reproduzierbar sein, nicht nur Klicks im Admin.

## Optionen
1. Plugin installieren und alles im LiteSpeed-Menü von Hand einstellen. Schnell, aber nicht nachvollziehbar, und ein Klick kann QUIC.cloud einschalten.
2. Plugin installieren, Einstellungen über die offiziellen LSCWP-Hooks aus bid-core setzen (gewählt).
3. Eigener Cache (z. B. statische HTML-Dateien). Mehr Code, schlechter als der Server-Cache.

## Entscheidung
Option 2. Modul `BrauchIchDoch\Core\Performance\LiteSpeed`, nur über Hooks der LSCWP-API (keine Plugin-Klassen). Ohne LSCWP wirkungslos. Ganz abschaltbar mit `define( 'BID_LITESPEED', false );`.

**Immer erzwungen** (`litespeed_conf_force` bei `litespeed_init`, im Menü nicht änderbar):
- Kein Cache für Angemeldete (`cache-priv`), Kommentierende, REST, Anmeldeseite. Kein ESI, kein Crawler, kein Instant Click.
- Aus, solange nicht `define( 'BID_LITESPEED_EXTERNAL', true );` gesetzt ist (nur nach Zustimmung von E): QUIC.cloud-CDN, CDN, Gastmodus und Gast-Optimierung, UCSS, kritisches CSS, Lokalisieren fremder Dateien, LQIP-Platzhalter, Viewport-Bilder, Bildoptimierung und WebP-Ersatz, Neuigkeiten-Abruf.

**Grundeinstellung** (einmal je Profilversion über `litespeed_save_conf` gespeichert, schreibt auch die `.htaccess`-Regeln, danach im Menü änderbar):

| Bereich | Einstellung | Grund |
|---|---|---|
| Cache | an, öffentlich 7 Tage, Startseite 7 Tage, Feeds 1 Tag | Inhalte ändern sich über Speichern, das leert gezielt |
| Mobil | eine Fassung für alle Geräte | Theme ist responsiv |
| Browser-Cache | an (statische Dateien 1 Jahr) | Dateien tragen `?ver=` |
| Ausnahme | Abfrage `kontakt` | Rückmeldung des Kontaktformulars |
| Leeren | bei Updates von Plugins/Theme | neue Dateien sofort |
| CSS | verkleinern, nicht zusammenfassen | geringer Gewinn, kein Risiko |
| JavaScript | nicht verkleinern, zusammenfassen oder verzögern | Farbschema-Skript im Kopf, Einwilligung und Klicksignal müssen sofort laufen; WordPress lädt unsere Skripte schon mit `defer` |
| HTML | nicht verkleinern | nach gzip/Brotli kaum Gewinn |
| Emoji | entfernen | ohnehin aus (`Privacy\Hardening`) |
| Lazy Load | aus, fehlende Bildgrößen ergänzen an | WordPress setzt `loading="lazy"` selbst; Breite/Höhe gegen Verschieben (CLS) |
| Objekt-Cache | aus | Verfügbarkeit hängt vom Hosting-Paket ab, später prüfen |

**Regeln je Aufruf und Leeren:**
- Amazon-Regale und -Boxen melden `bid_amazon_rendered`. Die Seite bekommt das Etikett `bid_amazon` und höchstens 6 Stunden Laufzeit.
- Ändern sich Regale oder Produktdaten (`bid_amazon_data_changed` aus Store, Shelf, Extras), wird das Etikett `bid_amazon` geleert, höchstens einmal je Aufruf. So zeigt keine Seite Amazon-Inhalte, die die Datenbank schon gelöscht hat.
- `bid_ai_image_set` (KI-Bild zugeordnet) und gespeicherte `bid_*`-Optionen im Admin (ohne Cron, AJAX, Zähler, Sperren, Protokolle; Filter `bid_litespeed_purge_option`) leeren alles.
- Beiträge, Seiten, Kategorien, Menüs, Theme-Wechsel: leert LSCWP selbst.
- Suche wird von LSCWP nie zwischengespeichert. `?kontakt=` setzt `no-cache`.
- Zugangsschutz: Weiterleitungen leitet LSCWP bei anderer Zieladresse sonst als cachebar weiter; `bid-staging-gate` setzt deshalb ausdrücklich `litespeed_control_set_nocache`. Angemeldete umgehen den Cache ohnehin.

## Begründung
Der Server-Cache bringt den größten Gewinn (TTFB) ohne Eingriff in Theme oder Skripte. Alle Optimierungen, die Seiten umschreiben, bleiben zurückhaltend, weil der Nutzen bei einem schlanken Block-Theme klein und das Risiko für Einwilligung und Farbschema groß ist. Personenbezogene Daten verlassen den Server nicht.

## Folgen
- Während der Testphase cacht LSCWP praktisch nichts (Gäste werden umgeleitet, Angemeldete nie zwischengespeichert). Die Wirkung beginnt mit dem Start. `docs/LIVEGANG.md`: nach dem Abschalten des Wartungsmodus „Alles leeren“.
- Neue Einstellungen: `PROFILE_VERSION` erhöhen, dann wird das Profil beim nächsten Admin-Aufruf neu gespeichert (überschreibt Handänderungen an diesen Schlüsseln).
- Neue Bausteine mit Amazon-Daten müssen `bid_amazon_rendered` auslösen.
- [OFFEN] Objekt-Cache (Memcached/Redis) je nach Hostinger-Paket; QUIC.cloud nur nach Zustimmung von E.
