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
- **Nur passende Produkte (ADR-0020, 10.12.2026):** Für die Rangliste zählen nur Treffer, deren Name zu den Suchbegriffen passt (`Amazon\Relevance`, Grundwort am Wortende: „Holzkohlegrill“ passt zu „grill“, „Grillanzünder“ nicht). Sonst verdrängt billiges Zubehör mit besserem Rang das eigentliche Produkt.
- Bewusst **nicht** „Bestseller“: Das Regal zeigt die bestplatzierten Treffer *unserer Suche*, nicht die Spitze der ganzen Amazon-Kategorie. „Bestseller“ würde mehr versprechen, als die Daten belegen (TEXTREGELN, ADR-0003). Ränge gelten höchstens 24 Stunden, der stündliche Abgleich hält sie aktuell.
- [OFFEN] Ob Amazon für eine Suchkategorie die Sortierung „Featured“ annimmt, zeigt sich erst mit freigeschaltetem Zugang. Die Rückfalllösung „All“ sorgt dafür, dass Regale trotzdem gefüllt werden.

## Top-10-Liste und weitere Regale (Stand 05.12.2026, abends)

Wunsch von E: alles nutzen, was die Creators API hergibt, und eine 10er-Box wie die „Bestseller“-Box von Tierstartklar/Kauf bei Jack. Die API liefert keine fertigen Listen (keine Bestseller-, Neuheiten- oder Angebotsliste), sondern Suchen mit Sortierung und Filtern. Daraus entstehen (Klasse `Amazon\Extras`):

| Box | Anfrage | Wo | Bedingung |
|---|---|---|---|
| Bei Amazon häufig gekauft: Top 10 | `sortBy: Featured`, bis zu 10 Produkte, geordnet nach `websiteSalesRank`, nummerierte Liste | Kategorie: ganz oben, mit Plätzen 1–10. Welt: ganz oben, abwechselnd aus den Top-Listen ihrer Kategorien, ebenfalls mit Plätzen 1–10 (Wunsch von E; der Hinweis sagt „je Kategorie nach dem Amazon-Verkaufsrang“). Beitrag: nach dem eigenen Regal, Top-Liste der Kategorie | mindestens 3 Produkte mit Rang; Überschrift nennt die echte Zahl („Top 7“) |
| Neu bei Amazon | `sortBy: NewestArrivals` | Kategorie und Welt, unter „Passende Produkte“, 4 Produkte | Suchkategorie gesetzt (Amazon sortiert in „All“ nicht), mindestens 2 Produkte |
| Bei Amazon gut bewertet | `sortBy: AvgCustomerReviews`, `minReviewsRating: 4` | Kategorie und Welt, 4 Produkte | Suchkategorie gesetzt, mindestens 2 Produkte; Sterne werden nie angezeigt |
| Produkt-Highlight im Beitrag | 1 Produkt aus dem eigenen Regal des Beitrags, sonst aus dem Regal der Kategorie, nie aus der Top-Liste | vor der zweiten h2 (Klasse `Amazon\InPost`) | mindestens 2 h2 |
| Box mitten im Beitrag | „gut bewertet“, sonst „neu“, sonst „Passende Produkte“ der Kategorie, 3 Produkte | vor der vierten h2, bei genau drei vor der dritten | Option `bid_amazon_inline_box` |
| Box unter dem Beitrag | „Neu bei Amazon“ und „gut bewertet“, je 4 | Template-Tag `bid_sources_amazon_post_more()` vor „Passt auch dazu“ | Produkte aus Text und Seitenleiste werden ausgelassen |

- Warum nicht „Bestseller“: Die API hat keine Bestsellerliste. Unsere Liste ordnet eine Suche nach Amazons Verkaufsrang, das belegt „häufig gekauft“, aber nicht „Bestseller“ (REGELN: Begriffe nur mit Datenbeleg). Tierstartklar nennt dieselbe Box seit 29.11.2026 ebenfalls „Bei Amazon häufig gekauft“; der interne Typ heißt dort nur `bestseller`.
- Gleiche Suchbegriffe und Suchkategorie wie das Hauptregal. Produkte der Top-Liste, der Box im Beitrag oder eines früheren Regals erscheinen nicht noch einmal, Dubletten (gleicher Titel und Marke) auch nicht. „Passende Produkte“ zeigt also die übrigen Treffer.
- Lauf `bid_amazon_extras`: stündlich bis zu 12 fällige Kategorien, jede einmal am Tag, 3 Anfragen je Kategorie. Sind danach noch Kategorien offen, folgt `bid_amazon_extras_soon` nach 2 Minuten, bis alle durch sind. Nach einem Update (Option `bid_amazon_extras_version`) und nach „Speichern und jetzt füllen“ startet ein Lauf sofort.
- Je Box abschaltbar unter BrauchIchDoch → Produkte → „3. Weitere Regale“ (Optionen `bid_amazon_extra_shelves`, `bid_amazon_inline_box`).
- Bewusst nicht: Angebote, Rabatte, Preisgruppen (Preisbezug, Amazon-Preise nie, REGELN „keine Deals“). `[OFFEN]` Marken-Regale (`brand`-Filter) und Zubehör (`getVariations`) brauchen gepflegte Marken bzw. feste Produkte, später.
- `[ANNAHME]` Der Hinweis „nur Produkte mit im Schnitt mindestens 4 von 5 Sternen bei Amazon“ beschreibt den Suchfilter, nicht eine von uns geprüfte Bewertung. Vor dem öffentlichen Start mit den Amazon-Richtlinien abgleichen.

## Vergleiche (Stand 06.12.2026, ADR-0014)

Die Creators API hat keine Vergleichsfunktion. Vier Formate bauen darauf auf, jedes einzeln abschaltbar unter **BrauchIchDoch → Produkte → „4. Vergleiche“**:

| Format | Wo und wie | Daten |
|---|---|---|
| „Dies oder das?“ | Format `dies-oder-das`. Editor-Kasten „Regale je Seite“: Name und Suchbegriffe je Seite. Vor „Häufige Fragen“ je Seite 3 Produkte, Anker `#bid-duel-a` / `#bid-duel-b` | 2 Suchen je Beitrag, stündlich höchstens 3 Beiträge, jeder alle 7 Tage. Startwerte: `data/duel-keywords.json` |
| Schnellcheck „Brauch ich das?“ | BrauchIchDoch-Menü → **Schnellchecks** (bid-advisor). Erscheint in den genannten Beiträgen oder per `[bid_schnellcheck slug="…"]` | keine Amazon-Daten, Auswertung nur im Browser |
| Steckbrief-Vergleich | `[bid_amazon_vergleich asins="ASIN1,ASIN2,ASIN3" titel="…"]` im Beitrag, ASINs per „Kopieren“ aus der Suche | Marke, Modell, Farbe, Größe, Maße, Gewicht, Stückzahl, Energieeffizienz, Garantie, Varianten, 3 Merkmale. Leere Zeilen fallen weg, unter 2 Produkten nichts |
| „Gibt’s auch in …“ | am Produkt-Highlight und im Steckbrief | `getVariations` je Elternprodukt, nur für angezeigte Produkte, höchstens 4 je Stunde, 23 h Zwischenspeicher |

Nie Preise, nie Sterne, nie ein Sieger. Neue Felder in `Request::RESOURCES`: `itemInfo.productInfo`, `itemInfo.manufactureInfo`, `itemInfo.technicalInfo` (keine zusätzlichen Anfragen).

## Regal je Beitrag

Im Editor jedes Beitrags (auch Durchblick und Kollektionen) gibt es rechts den Kasten **„Amazon-Produkte zu diesem Beitrag“**. Mit Suchbegriffen zeigt der Beitrag ein eigenes Regal zu seinem Thema (z. B. „Fusselrasierer“ statt des Regals „Oberteile“), leer bleibt es beim Regal der Kategorie. Die Suche läuft kurz nach dem Speichern im Hintergrund und danach täglich. Suchkategorie und Reihenfolge kommen von der ersten Kategorie des Beitrags. Post-Meta: `bid_amazon_post_keywords`, `bid_amazon_post_auto`, `bid_amazon_post_filled`. Die Startbeiträge bekommen ihre Suchbegriffe aus `data/shelf-keywords.json` → `posts`, sobald es sie gibt (gepflegte bleiben).

Browse Nodes werden erst eingetragen, wenn ihre IDs nach der Freischaltung über die API geprüft sind.

## Abrufe drosseln (Stand 08.12.2026, ADR-0018)

Amazon sperrt bei zu vielen Anfragen (HTTP 429). Deshalb holen alle Läufe nur wenig auf einmal:

- **Nie beim Seitenaufruf** (`Amazon\RunGuard`): Besucherseiten lesen nur aus dem Speicher. Abgefragt wird im Hintergrund (WP-Cron), im Admin oder per WP-CLI.
- **Ein Lauf zur Zeit**, höchstens 15 Anfragen und 20 Sekunden je Lauf (Option `bid_amazon_run_budget`). Der Rest wartet auf den nächsten Lauf.
- `Amazon\Throttle`: 1,1 s Abstand, nach einer Drosselung bis Mitternacht (UTC) 4 s. Fenster höchstens 150 Anfragen je 10 Minuten (nur Notbremse; bis 11.12.2026 waren es 20, siehe unten).
- **Pausen nach Störungen** (`Amazon\Backoff`, mit bis zu 20 % Zufall): 429 5 → 10 → 20 → 40 → 60 Minuten (Retry-After zählt), 401/403/Anmeldung 30 Minuten bis 6 Stunden, Netz/5xx ab dem dritten Fehler 5 bis 60 Minuten. Erfolg, neue Zugangsdaten oder „Verbindung jetzt testen“ setzen zurück.
- **Nur angesehene Boxen** (`Amazon\Demand`): Seiten merken gezeigte Boxen und fehlende ASINs. Wartende und nie gefüllte Boxen zuerst, dann zuletzt angesehene; 7 Tage nicht angesehen: keine Erneuerung.
- Suchen je Box nach 22 Stunden (Daten gelten 23), ohne Treffer nach 6 Stunden. Beiträge wöchentlich.
- getItems (`Amazon\Refresher`) nur für fehlende ASINs angesehener Boxen und fest gewählte Produkte, je 10 ASINs pro Anfrage. Nicht gelieferte ASINs warten 6 Stunden.
- Übersicht unter BrauchIchDoch → Produkte → „Abruf-Übersicht“: Boxen, Anfragen heute, Tempo (normal/langsam, Drosselungen heute, zügiges Laden), nächster Lauf, letzter Lauf (läuft / vom Server abgebrochen nach n Anfragen / Ende), erste PHP-Warnung des Laufs.
- **Knopf „Offene Boxen jetzt laden“**: merkt vor und startet zügiges Laden (`Pace::burst`, Option `bid_amazon_burst_until`): bis zu 100 Anfragen und 40 Sekunden je Lauf, Läufe im Abstand von 15 Sekunden, höchstens 2 Stunden oder bis nichts mehr offen ist.
- **Selbstheilung** (`Demand::heal`, bei jedem Cron-Aufruf): Ist etwas offen (wartende Boxen, fehlende ASINs, Rest aus dem letzten Lauf in `bid_amazon_open`), kein Lauf geplant und keiner aktiv, wird der nächste eingeplant: normal höchstens alle 5 Minuten, nach einer Pause zu deren Ende, beim zügigen Laden sofort. Vorher plante nach einer Pause oder einem vollen Fenster niemand weiter, und es ging erst mit dem stündlichen Lauf weiter.
- **Tagesbudget dieser Seite** (`bid_amazon_site_budget`): Standard 1.500, 0 = keine eigene Grenze, höchstens 8.640.
- **Server-Cron** (eingerichtet 08.12.2026, `DISABLE_WP_CRON` in wp-config.php): Hostinger-Cron `wget -q -O /dev/null "https://brauchichdoch.de/wp-cron.php?doing_wp_cron"`, Ziel **jede Minute** (bis 11.12. alle 5 Minuten).
- **LiteSpeed**: Ganz oben in die `.htaccess`, sonst bricht LiteSpeed den Cron-Prozess ab, sobald wp-cron.php geantwortet hat:
  ```
  # BEGIN Cron
  <IfModule LiteSpeed>
  RewriteEngine On
  RewriteCond %{REQUEST_URI} wp-cron\.php
  RewriteRule .* - [E=noabort:1,E=noconntimeout:1]
  </IfModule>
  # END Cron
  ```

### Befund 11.12.2026 (nur 41 von 600 Boxen gefüllt, 176 Anfragen bis 15 Uhr)

- Das Fenster von 20 Anfragen je 10 Minuten (nach Drosselung 10) war die eigentliche Bremse. War es voll, beendeten sich Regal- und Einzelprodukt-Läufe sofort, ohne den nächsten Lauf einzuplanen. Es ging erst mit dem nächsten stündlichen Lauf weiter, daher rund 12 Anfragen je Stunde.
- „Weitere Regale“ plante sich während einer Pause alle 10 Minuten neu ein und lief dann mit 0 Anfragen (der „0 s“-Lauf in der Übersicht). Jetzt erst zum Ende der Pause.
- Die `.htaccess` hatte keinen `noabort`-Block für wp-cron.php.

## Ersatzkacheln (Stand 08.12.2026, ADR-0018)

- Fehlen Amazon-Daten, füllen eigene Kacheln die leeren Plätze; Anzahl und Raster der Box bleiben, echte Karten bleiben stehen. Gilt für Kategorie-, Beitrags- und Weltregale, Top-Liste, „Neu“ und „gut bewertet“. Nicht für Vergleiche, Duell, Highlight, die kleine Box im Text und Textlinks.
- Titel aus `plugins/bid-sources/data/product-types.json` (Themen → Produktarten mit Symbol und Erkennungswörtern, verwandte Themen). Ergänzen: Datei bearbeiten oder Filter `bid_amazon_product_types`. Jede Art: `[Name, Symbol, [Erkennungswörter]]`, Symbole siehe `Amazon\Icons`.
- Ausschalten: Option `bid_amazon_fallback_tiles` = `0`.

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
