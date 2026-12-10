# ADR-0017: Amazon-Textlinks im Fließtext, ohne Schnittstelle

- **Status:** angenommen
- **Datum:** 06.12.2026
- **Entscheider:** E (Vorgabe: in jedem Beitrag bis zu 3 Amazon-Textlinks im Textfluss, mit Sternchen und Partner-ID, weil auf die API wegen Drosselung nicht immer Verlass ist), Umsetzung Claude

## Kontext

- Alle Amazon-Boxen (Regale, Highlight, Top 10, Vergleiche) brauchen Produktdaten aus der Creators API. Drosselt Amazon (429) oder fällt die Schnittstelle aus, bleiben sie leer, und ein Beitrag hat dann keinen einzigen Weg zu Amazon.
- Jeder der rund 2.150 Startbeiträge hat schon gepflegte Amazon-Suchbegriffe (Kasten „Amazon-Produkte zu diesem Beitrag“, `bid_amazon_post_keywords`), jede Kategorie ebenso (`bid_amazon_shelf_keywords`).
- Der Amazon-Hinweis mit Sternchen („* Als Amazon-Partner verdiene ich an qualifizierten Verkäufen.“) steht seitenweit im Fuß, über jedem Beitrag mit Partnerlinks steht „Anzeige: Dieser Beitrag enthält Partnerlinks …“.

## Entscheidung

bid-sources `Amazon\TextLinks` (reine Logik) und `Amazon\TextLinkOutput` (WordPress) setzen bis zu 3 Links in den Fließtext von Beitrag, Durchblick und Kollektion.

### Ziel der Links
- **Amazon-Suche** `https://www.amazon.de/s?k=<Suchbegriff>&tag=<Partner-Tag>`. Kein API-Aufruf, keine Produktdaten, kein Preis, kein Cache.
- Feste Begriffe der Redaktion dürfen statt eines Suchbegriffs eine **ASIN** tragen, dann `https://www.amazon.de/dp/<ASIN>?tag=…`.
- Partner-Tag nur aus `BID_AMAZON_PARTNER_TAG` (wp-config.php oder Umgebung). Fehlt er, gibt es keine Textlinks, nie einen Link ohne Tag.
- Direkt zu Amazon, kein `/go/`, keine Kürzung oder Verschleierung.

### Welche Wörter (automatisch)
1. Rang 0: Suchbegriffe des Beitrags. Wortpaare und die ersten zwei Hauptwörter, ohne Zusätze nach „mit“, „für“ usw.; gesucht wird der ganze Suchbegriff des Beitrags.
2. Rang 1: Suchbegriffe der Kategorie und ihrer Elternkategorien, ebenso.
3. Rang 2: Wortschatz der **eigenen Welt** (Suchbegriffe aller Beiträge und Kategorien dieser Welt). Nur das Produkt am Anfang eines Suchbegriffs (Wortpaar oder Wort ab 8 Buchstaben), gesucht wird genau dieses Wort, damit der Link hält, was das Wort verspricht. Nie am Satzanfang (dort sind auch Eigenschaftswörter groß).
- Nur Hauptwörter (im Text groß geschrieben), auch gebeugt („Regenjacken“) und mit Bindestrich („Akku-Staubsauger“). Eine Sperrliste schließt Zielgruppen, Materialien, Körperteile und allgemeine Wörter aus („Damen“, „Leder“, „Handy“, „Technik“ …).
- Nur in Absätzen und Listenpunkten. Nie in Überschriften, Links, FAQ (details/summary), Tabellen, Zitaten, Boxen (aside), Fußnoten.
- Höchstens ein Link je Absatz, jedes Wort und jeder Suchbegriff einmal, bester Rang zuerst, dann die früheste Stelle.
- Probelauf über alle 2.147 Startbeiträge (ohne „Brauch ich wirklich nicht“): 95 % bekommen 1 bis 3 Links (783 einen, 669 zwei, 504 drei), 110 keinen.
- Der Wortschatz liegt einen Tag im Transient `bid_amazon_textlink_vocab` und wird bei jeder Änderung von Suchbegriffen oder Weltzuordnung verworfen.

### Kennzeichnung
- Am Link: hochgestelltes Sternchen `*` (wie „Bei Amazon ansehen*“), für Screenreader „(Anzeige, Partnerlink zu Amazon)“, `title` „Anzeige: Partnerlink zu Amazon“.
- `rel="sponsored nofollow noopener"`, `data-bid-partner="amazon"` (damit erscheint oben „Anzeige: Dieser Beitrag enthält Partnerlinks …“, und das Klicksignal zählt), `data-bid-box="textlink"` (eigene Statistik: Klickrate der Textlinks), `data-bid-no-label` (kein zweites „Anzeige“-Etikett, das Sternchen reicht neben dem Hinweis oben und dem Fuß).
- Erklärung des Sternchens: vorhandener Fuß-Hinweis „* Als Amazon-Partner verdiene ich an qualifizierten Verkäufen.“

### Steuerung (nie Code)
- Global: BrauchIchDoch → Produkte → „6. Textlinks im Beitrag“ (Option `bid_amazon_textlinks`): an/aus (Standard an), Höchstzahl 1 bis 3 (Standard 3), Wörter, die nie verlinkt werden, Formate ohne Textlinks (Standard „Brauch ich wirklich nicht“, weil ein Kauflink dort dem Text widerspricht).
- Je Beitrag im Editor, Kasten „Amazon-Textlinks“: „Keine Amazon-Textlinks in diesem Beitrag“ (`bid_amazon_textlinks_off`) und feste Begriffe (`bid_amazon_textlinks`, eine Zeile je Link: „Wort im Text | Suchbegriff oder ASIN“), die die Automatik ersetzen. Der Kasten zeigt, welche Wörter gerade verlinkt sind.
- Nur wenn Amazon als Partner eingeschaltet und für den Beitrag bzw. seine Welt freigegeben ist (`Shelf::enabled`, wie die Regale).
- Nicht in Feeds, nicht im Admin, nur im Hauptinhalt.

## Amazon-Bedingungen (Prüfung)

Die Amazon-Seiten (PartnerNet, Associates Central) sind aus der Cloud gesperrt. Grundlage sind `docs/amazon/REGELN.md` (Programmrichtlinien Stand 14.04.2026, Betriebsvereinbarung Stand 15.10.2025) und die öffentlich zugänglichen Teile der Linking Requirements.

| Bedingung | Umsetzung |
|---|---|
| Sonderlinks enthalten die Partner-ID, unverändert, direkt zu Amazon, keine Weiterleitung über eigene Seiten | Tag aus wp-config, direkter Link, kein `/go/` |
| Links nur auf der freigegebenen Website, nicht in E-Mails, Newslettern, PDFs, offline | nur `the_content` im Hauptinhalt, nicht im Feed |
| Pflichthinweis „Als Amazon-Partner verdiene ich an qualifizierten Verkäufen“ | seitenweit im Fuß, mit Sternchen |
| Keine falschen oder irreführenden Angaben | Ankertext ist eigener Redaktionstext, Ziel ist die Suche nach genau diesem Thema; kein Produktname, kein Preis, kein „Bestseller“, kein Test |
| Keine Klick-Anreize, kein Kaufdruck | keine Aufforderung im Text, kein „jetzt kaufen“ |
| Inhalte der API höchstens 24 h, nur zum Verkauf an Amazon | nicht betroffen: Textlinks nutzen keine API-Daten |
| Werbung erkennbar (UWG, DDG) | Sternchen am Link, Hinweis über dem Beitrag, Fuß-Hinweis |

### Grenzen
- Links auf Amazon-Suchergebnisse sind zulässige Sonderlinks: von E am 06.12.2026 in PartnerNet geprüft und bestätigt (Amazon bietet sie auch selbst über die SiteStripe-Leiste an).
- Amazon zeigt auf der Suchseite Preise und eigene gesponserte Treffer. Das ist Amazons Seite, nicht unsere Aussage. Welche Produkte dort stehen, steuern wir nicht.
- Ein Kauf zählt nur innerhalb von Amazons Cookie-Laufzeit (in der Regel 24 Stunden). Suchlinks wandeln meist schlechter als Links auf ein bestimmtes Produkt.
- Eine von Hand eingetragene ASIN kann später nicht mehr lieferbar sein. Die Textlinks prüfen das bewusst nicht (das bräuchte die API). `[OFFEN]` Später kann der Linkprüfer feste ASINs gegen den Store prüfen.
- Die Wortwahl ist eine Regel, kein Sprachverständnis. Einzelne unpassende Wörter schließt E global aus oder ersetzt sie je Beitrag durch feste Begriffe.

## Verworfene Alternativen
- **Links auf ein Produkt aus dem Regal des Beitrags** (dp/ASIN): wandelt besser, braucht aber gültige API-Daten (24 h) und damit genau das, was ausfallen kann. Zudem würde ein allgemeines Wort wie „Regenjacke“ auf ein einzelnes Produkt zeigen, das wir nicht kennen. Bleibt als feste Angabe je Beitrag möglich.
- **Feste Linklisten im Code oder in den Startdaten**: nicht pflegbar und widerspricht der Regel, dass E alles im Admin steuert.
- **Externe KI wählt die Wörter**: unnötig, kostet Geld und ist schwer nachvollziehbar. Die Suchbegriffe sind schon redaktionell gepflegt.

## Folgen
- Jeder Beitrag mit passendem Wort hat auch ohne Schnittstelle einen Weg zu Amazon.
- Mehr Partnerlinks je Seite: Der Hinweis „Anzeige: Dieser Beitrag enthält Partnerlinks“ erscheint jetzt auf fast allen Beiträgen.
- Seitencache: Seiten mit Textlinks tragen das Etikett `bid_amazon`, „Speichern“ unter Produkte leert sie mit.

## Nachtrag 10.12.2026: Sternchen oben erklärt
- Enthält ein Beitrag Textlinks, lautet der Hinweis über dem Text „Anzeige: Dieser Beitrag enthält Partnerlinks, im Text mit * markiert. Kaufst du darüber, bekommen wir eine Provision. Du zahlst nicht mehr.“ Grund: Das Sternchen war bisher nur im Fuß erklärt. Ein Symbol ohne nahe Texterklärung gilt als riskant (LG Berlin II, 102 O 27/24, 02.08.2024).
- Kein zusätzlicher Hinweis am Artikelende (Entscheidung E, 10.12.2026): Er kommt erst nach dem Klick und ändert an der Erkennbarkeit nichts. Amazon-Pflichtsatz bleibt im Fuß und unter jedem Regal.
- [OFFEN] Rechtliche Prüfung der Kennzeichnung vor dem offiziellen Start (siehe `docs/recht/ABMAHN-PRUEFUNG.md`).
