# ADR-0011: SEO seitenweit (Titel, Beschreibung, Open Graph, Schema.org, Vorschaubilder)

| Feld | Inhalt |
|---|---|
| Status | Angenommen |
| Datum | 2026-12-05 |
| Entscheider | Inhaber (Auftrag „komplette SEO seitenweit, Google-konform, Open Graph, Schema.org, eigene Vorschaubilder je Seite“), technische Leitung (Umsetzung) |

## Kontext
Sitemaps, noindex je Inhalt und robots.txt gab es schon (ADR-0004, ADR-0006). Es fehlten: SEO-Titel und Meta-Beschreibung je Seite, Canonicals auf Archiven, Open Graph und X Cards, strukturierte Daten und Vorschaubilder für soziale Netzwerke. E will alles im Admin steuern können, ohne Zusatzdienste. Amazon-Daten dürfen nie in strukturierte Daten (ADR-0003).

## Optionen
1. Yoast SEO oder Rank Math. Viele Funktionen, aber eigene Datenhaltung, Werbung im Admin, kostenpflichtige Teile, und sie kennen unsere Welten, Kategorien, Kernsätze und Regeln nicht.
2. Eigenes Modul in bid-catalog (gewählt), das die vorhandenen Daten nutzt.

## Entscheidung
Option 2, Namespace `BrauchIchDoch\Catalog\Seo`. Erkennt das Modul Yoast, Rank Math, AIOSEO, SEOPress oder The SEO Framework, gibt es nichts aus (Filter `bid_seo_disabled`).

**Titel** (`<title>`): gepflegtes Feld „SEO-Titel“, sonst „Name | Brauch ich doch!“. Die Marke kommt nur dazu, wenn das Ganze höchstens 60 Zeichen hat. Kategorien: „Name – Welt | Marke“, wenn es passt. Seite 2 ff.: „Name – Seite 2“. Trenner unter BrauchIchDoch → SEO.

**Meta-Beschreibung**: gepflegtes Feld, sonst Auszug → Kernsatz → Kurzbeschreibung der Welt → Textanfang; Kategorien: Beschreibung oben → Text unten. Gekürzt auf 155 Zeichen an der Wortgrenze. Übersichten Durchblick und Kollektionen: Text unter BrauchIchDoch → SEO, sonst fester Satz.

**Canonical**: eigene Ausgabe für alle Seiten (ersetzt `rel_canonical` von WordPress), Seite 2 ff. auf sich selbst, nie mit Filter- oder Kampagnenparametern.

**Indexierung**: noindex, follow für Suche, 404, Filteradressen (`bidf_…`), Schlagwörter, Datums- und Autorenarchive, abgeschaltete Formate, Kategorien/Formate mit dem neuen Schalter „Nicht in Suchmaschinen“ (die fehlen auch in der Sitemap). Seiten mit noindex bekommen keinen Canonical. Die Testumgebung behält noindex, nofollow aus bid-core (ADR-0004).

**Open Graph und X Cards**: `og:locale` de_DE, Typ (article für Beiträge/Durchblick/Kollektionen), Titel, Beschreibung, Adresse, Bild mit Breite, Höhe und `og:image:alt`, Veröffentlichungs-/Änderungsdatum, Rubrik (Welt), `twitter:card` summary_large_image.

**Vorschaubilder**: Jede Seite bekommt eine eigene Markengrafik 1200 × 630 (PNG), mit GD auf dem eigenen Server gezeichnet: Weltfarbe wie die Textkacheln (`brauchichdoch_tint`), Punkteraster, einer von vier gelben Akzenten (fest je Seite), Sticker „Brauch ich ~~nicht~~ doch!“, Art der Seite oben, Titel groß, Kernsatz darunter, weißer Fuß mit Logo und Domain. Schriften Archivo und Inter (OFL, aus den Theme-Schriften als TTF erzeugt) liegen in `bid-catalog/assets/fonts`. Gespeichert in `wp-content/uploads/bid-og/`, neu gezeichnet nur bei geänderten Inhalten (Name enthält einen Fingerabdruck), alte Fassungen werden gelöscht. Keine KI-Bilder, keine Produktbilder, keine externen Dienste. Ohne GD: Standardgrafik `assets/og/default.png` oder ein Ersatzbild aus der Mediathek. Optional „Beitragsbild bevorzugen“.

**Schema.org (JSON-LD, ein `@graph`)**: Organization (Logo, sameAs aus den Profilen), WebSite mit SearchAction, WebPage bzw. CollectionPage (Welten, Kategorien, Formate, Kollektionen, Übersichten) bzw. SearchResultsPage, BreadcrumbList (dieselben Stufen wie die sichtbaren Brotkrumen, plus aktuelle Seite), Article für Beiträge und Durchblick (Autor und Herausgeber = Organisation, keine Personennamen), FAQPage, wenn der Text Fragen enthält. Ausgabe mit `JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG`: echte Umlaute, keine HTML-Entities, kein Ausbruch aus dem Script-Tag. **Nie** Product, Offer, Preis, Bewertung oder Daten von Amazon und Partnern.

**FAQ-Format** (abgestimmt mit der Redaktion): je Frage ein Block „Details“ (`core/details`, Frage im `summary`), meist unter einer H2 „Häufige Fragen“; im Kategorie-Text unten dasselbe als schlichtes HTML. Rückfall: H2 mit „Fragen“ oder „FAQ“, darunter H3-Fragen mit „?“.

**Sitemap**: zusätzlich `lastmod` je Inhalt; Kategorien/Formate mit noindex fehlen.

**Admin**: Kasten „SEO: Titel und Beschreibung“ an Seiten, Welten, Beiträgen, Durchblick, Kollektionen; Felder SEO-Titel, Meta-Beschreibung und noindex an Kategorien und Formaten; Seite BrauchIchDoch → SEO (Startseite, Trenner, Übersichten, Organisation, Profile, X-Konto, Vorschaubilder, Ersatzbild, Schalter für Open Graph und Schema.org, Knopf „Alle Vorschaubilder löschen“). Zeichenzähler nach den Google-Längen (Titel 30–60, Beschreibung 70–155).

## Begründung
Ein eigenes Modul kennt Welten, Kategorien, Kernsätze und Formate und erzeugt daraus sinnvolle Vorgaben für über tausend Seiten, ohne dass E jede Seite pflegen muss. Keine Abhängigkeit, keine Kosten, keine Datenweitergabe. Die Markengrafiken machen geteilte Links wiedererkennbar und unterscheidbar.

## Folgen
- Google zeigt FAQ-Rich-Results seit 2023 fast nur noch für Behörden- und Gesundheitsseiten, und das Sitelinks-Suchfeld (SearchAction) gibt es seit Ende 2024 nicht mehr. Beides ist gültiges Schema.org und schadet nicht; andere Suchmaschinen und KI-Assistenten lesen es. Kein Versprechen von Rich Results.
- Titel und Beschreibung schreibt Google teils selbst um; gute Vorgaben erhöhen die Chance, dass unsere übernommen werden.
- Der erste Aufruf einer Seite zeichnet ihr Bild (rund 50 ms), danach liefert der Webserver die Datei direkt. Nach Designänderungen `OgImage::VERSION` erhöhen oder den Knopf „Alle Vorschaubilder löschen“ nutzen.
- Speichern unter BrauchIchDoch → SEO leert den Seiten-Cache (ADR-0009, `bid_*`-Optionen).
- Erweiterbar über `bid_seo_context` (Seitendaten) und `bid_seo_disabled`. Template-Tag `bid_catalog_breadcrumbs()`.

## Nachtrag 06.12.2026: Startseite
- Ein SEO-Prüfwerkzeug zeigte auf der Startseite nur „Brauch ich doch!“ als Titel und keine Beschreibung. Ursache: Der Untertitel der Website ist leer, und die Vorgaben bauten darauf auf.
- Neu: Titel ohne Eingabe „Brauch ich doch! – Shopping-Magazin für Mode & Alltag“ (53 Zeichen); „Marke – Untertitel“ nur, wenn das 30–60 Zeichen ergibt. Beschreibung ohne Eingabe: fester Satz mit 155 Zeichen über die sechs Welten. `og:title` der Startseite = SEO-Titel.
- `meta name="author"` (Redaktion + Marke) auf Startseite und Einzelseiten, `meta name="publisher"` überall. Im Schema bleiben Autor und Herausgeber die Organisation.
- Überschriften der Startseite: H1 beginnt mit „Brauch ich doch! Das Shopping-Magazin für Mode, Outdoor und Alltag“ (kleine Zeile über dem Slogan), H2 mit Suchbegriffen („Produktwelten: …“, „Neue Beiträge: …“, „Beitragsformate: …“), die Entdecken-Bereiche als H3 unter der H2 „Ideen, Fundstücke und Alltagshelfer“ (Filter `bid_advisor_area_heading`).
- Text unten auf der Startseite: Inhalt der statischen Startseite, sonst Feld unter BrauchIchDoch → SEO, sonst eingebauter Starttext (`bid-catalog/data/front-text.html`, rund 330 Wörter, Template-Tag `bid_catalog_front_text()`).
- noindex, nofollow auf der Testseite ist gewollt (ADR-0004) und fällt beim Livegang weg.

## Nachtrag 08.12.2026: Rechtsseiten aus dem Index
- Anlass: Impressum, Datenschutz und Cookie-Seite standen im Google-Index. Ursache: Seiten bekamen nur dann noindex, wenn der Haken „Nicht in Suchmaschinen“ von Hand gesetzt war oder der Text als dünn galt. Für die Rechtsseiten war nichts davon der Fall, also standen sie mit `index, follow` in der Sitemap.
- Neu: `Seo\LegalPages` setzt beim Admin-Aufruf einmalig je Seite den Haken (Meta `bid_noindex`, Merker `bid_legal_noindex_set`) für `impressum`, `datenschutz`, `cookies`, `werbung-und-partnerlinks` und die WordPress-Datenschutzseite. Ergebnis: `noindex, follow`, nicht in der Sitemap. „Über uns“ und „So arbeiten wir“ bleiben indexiert (Vertrauenssignal).
- Gesteuert wird im Kasten „Suchmaschinen“ je Seite; ein entfernter Haken wird nicht erneut gesetzt. Slugs per Filter `bid_seo_legal_page_slugs`.
- robots.txt sperrt die Seiten nicht (ADR-0004), sonst sähe Google das noindex nie. Aus dem Index fallen sie beim nächsten Crawl; schneller geht es mit „Entfernen“ oder „URL prüfen“ in der Search Console.
