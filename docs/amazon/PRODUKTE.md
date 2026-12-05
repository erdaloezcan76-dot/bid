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

**Überschrift „Bei Amazon häufig gekauft“ (Stand 05.12.2026).** Die Creators API hat keine fertige Bestsellerliste wie die Seite „Amazon Bestseller“. Sie liefert aber je Produkt den **Amazon-Verkaufsrang** in seiner Hauptkategorie (`browseNodeInfo.websiteSalesRank`). Tierstartklar baut seine „Bestseller“-Boxen genauso: Suche in einer Amazon-Suchkategorie mit Sortierung „Featured“, danach nach Verkaufsrang geordnet, Überschrift seit 29.11. „Bei Amazon häufig gekauft“. BrauchIchDoch übernimmt das:

- Jede Kategorie hat eine **Amazon-Suchkategorie** (`bid_amazon_shelf_index`, Standard aus `data/shelf-keywords.json` → `search_index`, im Regal änderbar). Nur mit Suchkategorie sortiert Amazon; scheitert sie, sucht das Regal in „All“.
- **Reihenfolge** je Kategorie (`bid_amazon_shelf_order`): „Nach Amazon-Verkaufsrang“ (Standard) oder „Wie die Suche“.
- Die Überschrift „Bei Amazon häufig gekauft“ erscheint nur mit Datenbeleg: **keine festen Produkte im Regal** und **mindestens drei Produkte mit Verkaufsrang**. Gezeigt werden dann nur Produkte mit Rang, kleinster Rang zuerst, mit dem Hinweis „geordnet nach dem Amazon-Verkaufsrang. Kein Test, keine Empfehlung“. Sonst bleibt es bei „Passende Produkte“.
- Bewusst **nicht** „Bestseller“: Das Regal zeigt die bestplatzierten Treffer *unserer Suche*, nicht die Spitze der ganzen Amazon-Kategorie. „Bestseller“ würde mehr versprechen, als die Daten belegen (TEXTREGELN, ADR-0003). Ränge gelten höchstens 24 Stunden, der stündliche Abgleich hält sie aktuell.
- [OFFEN] Ob Amazon für eine Suchkategorie die Sortierung „Featured“ annimmt, zeigt sich erst mit freigeschaltetem Zugang. Die Rückfalllösung „All“ sorgt dafür, dass Regale trotzdem gefüllt werden.

## Weitere Regale unter dem Hauptregal (Stand 05.12.2026)

Wunsch von E: alles nutzen, was die Creators API hergibt. Die API liefert keine fertigen Listen (keine Bestseller-, Neuheiten- oder Angebotsliste), sondern Suchen mit Sortierung und Filtern. Daraus entstehen auf Kategorie- und Weltseiten unter „Passende Produkte“ bis zu drei weitere Regale mit je 4 Produkten (Klasse `Amazon\Extras`):

| Regal | Anfrage | Bedingung für die Anzeige |
|---|---|---|
| Bei Amazon häufig gekauft | `sortBy: Featured`, geordnet nach `websiteSalesRank` | mindestens 3 Produkte mit Rang; entfällt, wenn das Hauptregal schon so heißt |
| Neu bei Amazon | `sortBy: NewestArrivals` | Suchkategorie gesetzt (Amazon sortiert in „All“ nicht), mindestens 2 Produkte |
| Bei Amazon gut bewertet | `sortBy: AvgCustomerReviews`, `minReviewsRating: 4` | Suchkategorie gesetzt, mindestens 2 Produkte; Sterne werden nie angezeigt |

- Gleiche Suchbegriffe und Suchkategorie wie das Hauptregal. Produkte aus dem Hauptregal oder einem früheren Regal erscheinen nicht noch einmal, Dubletten (gleicher Titel und Marke) auch nicht.
- Stündlicher Lauf `bid_amazon_extras`: bis zu 12 fällige Kategorien, jede einmal am Tag, 3 Anfragen je Kategorie (bei 36 Kategorien gut 100 Anfragen am Tag).
- Je Regal abschaltbar unter BrauchIchDoch → Produkte → „3. Weitere Regale“ (Option `bid_amazon_extra_shelves`).
- Bewusst nicht: Angebote, Rabatte, Preisgruppen (Preisbezug, Amazon-Preise nie, REGELN „keine Deals“) und „Bestseller“ (keine Datenbasis). `[OFFEN]` Marken-Regale (`brand`-Filter) und Zubehör (`getVariations`) brauchen gepflegte Marken bzw. feste Produkte, später.
- `[ANNAHME]` Der Hinweis „nur Produkte mit im Schnitt mindestens 4 von 5 Sternen bei Amazon“ beschreibt den Suchfilter, nicht eine von uns geprüfte Bewertung. Vor dem öffentlichen Start mit den Amazon-Richtlinien abgleichen.

## Regal je Beitrag

Im Editor jedes Beitrags (auch Durchblick und Kollektionen) gibt es rechts den Kasten **„Amazon-Produkte zu diesem Beitrag“**. Mit Suchbegriffen zeigt der Beitrag ein eigenes Regal zu seinem Thema (z. B. „Fusselrasierer“ statt des Regals „Oberteile“), leer bleibt es beim Regal der Kategorie. Die Suche läuft kurz nach dem Speichern im Hintergrund und danach täglich. Suchkategorie und Reihenfolge kommen von der ersten Kategorie des Beitrags. Post-Meta: `bid_amazon_post_keywords`, `bid_amazon_post_auto`, `bid_amazon_post_filled`. Die Startbeiträge bekommen ihre Suchbegriffe aus `data/shelf-keywords.json` → `posts`, sobald es sie gibt (gepflegte bleiben).

Browse Nodes werden erst eingetragen, wenn ihre IDs nach der Freischaltung über die API geprüft sind.

## Technik

| Teil | Datei |
|---|---|
| Regal, tägliche Suche, Ausgabe | `plugins/bid-sources/src/Amazon/Shelf.php` |
| Regal je Beitrag (Kasten im Editor) | `plugins/bid-sources/src/Amazon/PostShelf.php` |
| Admin-Seite | `plugins/bid-sources/src/Amazon/ProductsPage.php` |
| Template-Tag | `bid_sources_amazon_shelf( $term_id, $post_id )` |
| Theme | Pattern `brauchichdoch/product-shelf` in Beitrags- und Kategorievorlagen |

Term-Meta: `bid_amazon_shelf` (fest), `bid_amazon_shelf_auto` (Suche), `bid_amazon_shelf_hidden` (ausgeblendet), `bid_amazon_shelf_keywords`. Produktdaten liegen nur in `bid_amazon_items` und werden höchstens 24 Stunden gehalten; der stündliche Abgleich hält sie aktuell.

- [OFFEN] Partnerfeeds (Awin) bekommen ein eigenes, getrenntes Regal, sobald Feeds da sind.
