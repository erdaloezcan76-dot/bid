# Produkte finden und Regale füllen

> Stand 29.11.2026. Gehört zu bid-sources. Regeln: `docs/amazon/REGELN.md` (nie Preise, Links direkt zu Amazon, Amazon getrennt von anderen Partnern).

## Voraussetzungen (einmalig, E)

1. Amazon-Zugang in der `wp-config.php` (nie im Admin, nie im Repository):
   `BID_AMAZON_CREDENTIAL_ID`, `BID_AMAZON_CREDENTIAL_SECRET`, `BID_AMAZON_PARTNER_TAG`.
2. **BrauchIchDoch → Partner**: Amazon einschalten.
3. Amazon in den Produktwelten freischalten: unter **BrauchIchDoch → Partner** einmal „Amazon in allen Welten freischalten“, oder je Welt unter „Einstellungen der Produktwelt“ → „Partner in dieser Welt“.

Ohne diese drei Schritte zeigt die Website keine Amazon-Produkte. Die Seite „Produkte“ sagt, was fehlt, und angemeldete Administratoren sehen an Stelle eines leeren Regals auf der Website einen Hinweis mit den fehlenden Schritten.

Suchbegriffe sind ab Werk eingetragen (`plugins/bid-sources/data/shelf-keywords.json`, einmal in Kategorien ohne Suchbegriffe). Sobald der Zugang steht, füllt ein Hintergrundlauf die leeren Regale (12 Kategorien je Lauf, dann der nächste). Sonst nichts zu tun. Wer nicht warten will: **BrauchIchDoch → Produkte → „Leere Regale jetzt füllen“** (bis zu 12 Kategorien je Klick).

## Wenn nichts erscheint

Oben unter **BrauchIchDoch → Produkte** steht „Stand der Amazon-Anbindung“ mit ✅/❌ je Schritt und der letzten Antwort von Amazon. **Verbindung jetzt testen** meldet sich an, sucht ein Produkt und zeigt die Antwort von Amazon im Klartext (z. B. abgelehnte Anmeldung oder fehlende Freischaltung des Partnerkontos).

## Ein Produkt in einen Beitrag holen

1. **BrauchIchDoch → Produkte**, Suchbegriff eingeben (z. B. „Merinosocken Damen“), **Bei Amazon suchen**.
2. Beim passenden Treffer **Kopieren** klicken.
3. Im Beitrag einen Block **Shortcode** einfügen und `[bid_amazon asin="…"]` hineinkopieren.

## Regal „Passende Produkte“ je Kategorie

Jede Kategorie kann ein Regal haben. Es erscheint auf der Kategorieseite und unter jedem Beitrag der Kategorie (ohne eigenes Regal: das der Elternkategorie). Gezeigt werden bis zu acht Produkte.

- **Automatisch:** unter „Regale je Kategorie“ → **Regal bearbeiten** Suchbegriffe eintragen, **Speichern und jetzt suchen**. Die Suche läuft danach täglich neu (eine Anfrage je Kategorie und Tag).
- **Fest:** in den Suchtreffern Kategorie wählen und **Ins Regal**. Feste Produkte stehen vorn und bleiben, bis sie entfernt werden.
- **Entfernen:** Ein entfernter automatischer Treffer kommt bei der täglichen Suche nicht wieder.
- Shortcode für beliebige Stellen: `[bid_amazon_regal kategorie="slug"]`.

Das Regal heißt bewusst „Passende Produkte“, nicht „Bestseller“: Begriffe wie „Bestseller“ oder „beliebt“ nur mit Datenbeleg (CLAUDE.md).

**Bestseller:** Die Creators API hat keine fertige Bestsellerliste. `searchItems` sortiert nach Relevanz, „Featured“, Neuheiten oder Kundenbewertung, und je Produkt liefert sie den Amazon-Verkaufsrang in seiner Kategorie (`browseNodeInfo.websiteSalesRank`, wird schon abgefragt). [OFFEN] Ein Regal „Meistverkauft laut Amazon-Verkaufsrang“ ließe sich daraus bauen, mit Quelle und Stand im Regal; vorher prüfen, ob die Lizenzbedingungen diese Darstellung erlauben. Browse Nodes werden erst eingetragen, wenn ihre IDs nach der Freischaltung über die API geprüft sind.

## Technik

| Teil | Datei |
|---|---|
| Regal, tägliche Suche, Ausgabe | `plugins/bid-sources/src/Amazon/Shelf.php` |
| Admin-Seite | `plugins/bid-sources/src/Amazon/ProductsPage.php` |
| Template-Tag | `bid_sources_amazon_shelf( $term_id, $post_id )` |
| Theme | Pattern `brauchichdoch/product-shelf` in Beitrags- und Kategorievorlagen |

Term-Meta: `bid_amazon_shelf` (fest), `bid_amazon_shelf_auto` (Suche), `bid_amazon_shelf_hidden` (ausgeblendet), `bid_amazon_shelf_keywords`. Produktdaten liegen nur in `bid_amazon_items` und werden höchstens 24 Stunden gehalten; der stündliche Abgleich hält sie aktuell.

- [OFFEN] Partnerfeeds (Awin) bekommen ein eigenes, getrenntes Regal, sobald Feeds da sind.
