# Partner-Feeds (zuerst Awin)

Stand: 29.11.2026. Grundlage: ADR-0003 (Amazon und Partner strikt getrennt).

## Was der Import macht
- Lädt den Produkt-Feed eines Partners (CSV oder XML, auch gzip) und liest ihn in Abschnitten zu 2.000 Artikeln im Hintergrund ein. Große Feeds blockieren so keine Seite.
- Speichert nur in `{prefix}bid_feed_items`, nie zusammen mit Amazon-Daten.
- Übernimmt je Artikel: Artikelnummer, Titel, Marke, Kategorie, EAN, Bildadresse, Tracking-Link, Preis, Versand, Währung, Verfügbarkeit.
- Prüft jeden Artikel: Titel und Nummer vorhanden, Link per HTTPS und auf einer Domain des Netzwerks (Awin: `awin1.com`, `awin.com`). Der direkte Shop-Link (`merchant_deep_link`) wird nie genutzt, weil er kein Tracking hat.
- Der Tracking-Link wird unverändert gespeichert und ausgegeben (kein `/go/`).
- Alte Artikel werden erst entfernt, wenn ein Lauf vollständig war und mindestens einen brauchbaren Artikel geliefert hat. Ein leerer oder kaputter Feed leert die Seite also nicht.
- Jeder Artikel läuft nach dem doppelten Importabstand ab (Standard 24 h, also 48 h). Abgelaufene Artikel werden nicht gezeigt und stündlich entfernt.

## Einrichten (pro Partnerprogramm bei Awin)
1. Bei Awin im Bereich „Toolbox → Create-a-Feed“ einen Feed für das Programm erstellen, Format CSV, Komprimierung gzip. Pflichtspalten: `aw_product_id`, `product_name`, `aw_deep_link`. Empfohlen: `merchant_image_url`, `search_price`, `currency`, `delivery_cost`, `brand_name`, `merchant_category`, `ean`, `in_stock`.
2. Die angezeigte Download-Adresse enthält den persönlichen API-Schlüssel. Sie gehört **nur** in `wp-config.php`:
   ```php
   define( 'BID_FEED_URL_AWIN_BEISPIELSHOP', 'https://productdata.awin.com/…' );
   ```
   Der Name ergibt sich aus dem Partnerschlüssel: `awin-beispielshop` → `BID_FEED_URL_AWIN_BEISPIELSHOP`. Alternativ als Umgebungsvariable gleichen Namens.
3. Unter BrauchIchDoch → Partner einen Partner mit Schlüssel `awin-beispielshop`, Netzwerk „awin“ und dem Shopnamen anlegen. Der Shopname erscheint auf dem Knopf („Bei Beispielshop ansehen“, darüber „Anzeige“).
4. Partner einschalten. Unter BrauchIchDoch → Feeds „Jetzt importieren“ wählen oder auf den stündlichen Lauf warten.

## Darstellung
Shortcode `[bid_partner partner="awin-beispielshop" id="<aw_product_id>"]`.
- Eigene Vorlage `.bid-partner-box`, nie in einer Liste mit Amazon.
- Preis nur, wenn beim Partner „Preise anzeigen“ eingeschaltet ist (Standard aus), dann mit „inkl. MwSt., ggf. zzgl. Versand“ und Datum des Preisstands.
- Bild nur nach Einwilligung (`bid_external_images_allowed`).
- Partner aus, Artikel fehlt, abgelaufen oder nicht lieferbar: keine Ausgabe.

## Einstellungen
| Option | Bedeutung | Standard |
|---|---|---|
| `bid_feed_interval_hours` | Abstand zwischen zwei Importen (1 bis 168 h), im Admin unter Feeds | 24 |
| Filter `bid_feed_hosts` | Erlaubte Link-Domains je Partner, z. B. für direkte Partnerprogramme | Netzwerk-Domains |

## Offen
- `[OFFEN]` Schalter je Welt und je Seite werden in der Box noch nicht ausgewertet, nur der globale Partnerschalter. Kommt mit den Entdeckungsbereichen.
- `[OFFEN]` Zuordnung der Feed-Kategorien zu Produktwelten (Admin-Regeln) und automatische Befüllung der Entdeckungsbereiche.
- `[OFFEN]` Partnerbedingungen (z. B. Bildnutzung, Preisaktualität) je Programm vor der öffentlichen Aktivierung prüfen.
