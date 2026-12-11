# ADR-0018: Amazon-Boxen sparsam abfragen und bei Ausfall Ersatzkacheln zeigen

- **Status:** vorgeschlagen (PR zur Freigabe durch E)
- **Datum:** 08.12.2026
- **Entscheider:** E (Auftrag „Amazon-Boxen sparsam, ausfallsicher und nie leer“, Vorlage aus Kauf bei Jack), Umsetzung Claude

## Kontext

Bestandsaufnahme am 08.12.2026 (vor dieser Änderung):

- Seiten lasen schon nur aus dem Speicher. Abgefragt wurde im Hintergrund per WP-Cron, gebündelt (getItems bis 10 ASINs), ohne Preise, Texte 23 Stunden, eine Drossel mit 20 Anfragen je 10 Minuten und 1,1 Sekunden Abstand, wachsende Pause nur nach 429.
- Geschätzt 450 bis 650 Anfragen am Tag: rund 66 bis 130 Kategorie-Suchen, rund 200 Zusatzregale (Top 10, Neu, gut bewertet), bis zu 240 stündliches Nachladen per getItems, Varianten bis 96.
- Das Nachladen erneuerte **jede je gespeicherte ASIN**, auch solche aus keiner Box mehr, und holte Daten, die die Tagessuche kurz danach ohnehin lieferte. Es gab keine Laufsperre, keine Reihenfolge nach Aufrufen, keine Pause bei 401/403 oder Serverfehlern.
- Ohne gültige Daten verschwand eine Box ganz.

## Entscheidung

### Teil A: Sparsame Abfragen (bid-sources)

- `RunGuard`: Amazon wird nur im Hintergrund (WP-Cron), im Admin oder per WP-CLI abgefragt, nie beim Seitenaufruf. Im Hintergrund hält eine Sperre (Transient `bid_amazon_run_lock`, 2 Minuten) parallele Läufe fern. Jeder Lauf hat ein Budget: höchstens 15 Anfragen (`bid_amazon_run_budget`) und 20 Sekunden.
- `Demand`: Seitenaufrufe merken nur, welche Boxen gezeigt wurden und welche ASINs keine gültigen Daten hatten (Option `bid_amazon_demand_state`, höchstens 600 Boxen und 1.000 ASINs, 7 Tage). Neue Lücken planen einen Hintergrundlauf in einer Minute ein (`bid_amazon_queue`). Nach dem Update werden alle Boxen mit Suchbegriffen einmal als gesehen eingetragen, damit die erste Woche wie bisher läuft.
- Suchen (Regale, Zusatzregale, Beitragsregale): fällig nach 22 Stunden, damit die Daten vor ihrem Ablauf nach 23 Stunden erneuert sind. Wartende und nie gefüllte Boxen zuerst, dann zuletzt angesehene. Boxen, die 7 Tage niemand gesehen hat, werden nicht mehr erneuert. Suche ohne Treffer: erneut nach 6 Stunden. Gespeichert werden weiter nur ASINs und ihre Reihenfolge (Term- und Post-Meta, keine Transients).
- `Refresher` (getItems) lädt nur noch, was gebraucht wird: fehlende ASINs angesehener Boxen und fest gewählte Produkte kurz vor Ablauf, je 10 ASINs pro Anfrage. Alles andere erneuert die Suche, die Produktdaten gleich mitliefert. Von Amazon nicht gelieferte ASINs warten 6 Stunden.
- `Backoff`: Pause für alle Abfragen mit bis zu 20 % Zufallsanteil. 429: 5 Minuten, verdoppelt bis 60 (Retry-After geht vor, mindestens 60 Sekunden). 401/403 und Anmeldefehler (z. B. AssociateNotEligible): 30 Minuten bis 6 Stunden. Netz- und Serverfehler: ab dem dritten in Folge 5 bis 60 Minuten. Die erste erfolgreiche Antwort setzt alles zurück, neue Zugangsdaten (Fingerabdruck aus ID und Tag, nie das Geheimnis) heben die Pause auf, „Verbindung jetzt testen“ ebenso.
- `Usage` zählt zusätzlich Fehler. Admin unter BrauchIchDoch → Produkte: „Abruf-Übersicht“ mit gefüllten und wartenden Boxen, Anfragen heute (davon Fehler), Fehlern in Folge, nächstem Versuch und dem Knopf „Offene Boxen jetzt laden“, der nur vormerkt.

### Teil B: Ersatzkacheln (bid-sources, Theme)

- Schalter `bid_amazon_fallback_tiles` (Standard an). Ohne Partner-Tag, ohne freigegebenen Amazon-Partner oder ohne Bedarf gibt es keine Kacheln.
- Kacheln nur für Plätze ohne gültige Daten (abgelaufen, Pause, Ausfall, noch nie geladen). Die Box behält ihre Anzahl wie im Normalbetrieb (Regal 8, im Beitrag 6, Top-Liste 10, Neu und gut bewertet je 4), echte Karten bleiben stehen. Von der Redaktion gesperrte Produkte (Claims) bekommen keine Kachel. Tabellen und Vergleiche, Textlinks, das Highlight und die kleine Box im Text bleiben unverändert.
- Eigene Wortliste `plugins/bid-sources/data/product-types.json`: 32 Themen mit 10 bis 19 markenlosen Produktarten, je mit Symbol und Erkennungswörtern, dazu verwandte Themen als Reserve. Beim Speichern eines Produkts wird nur das eigene Wort in der neuen Spalte `kind` abgelegt (z. B. „Skibrille“), nie der Amazon-Titel; es bleibt nach Ablauf der Amazon-Daten erhalten.
- Reihenfolge: ASINs mit bekannter Produktart (Link `/dp/ASIN?tag=…`), dann weitere Produktarten des Themas (im Suchbegriff genannte zuerst, sonst je Box gedreht, dann verwandte Themen, Link `/s?k=…&tag=…`), ohne Wortliste eine Kachel zur Suche der Box. Kein Titel doppelt auf einer Seite. Zehn Kurztexte im Wechsel, ohne Zusagen, Preise oder Bewertungen.
- Boxen mit Kacheln verlieren Rangnummern und Wörter wie „häufig gekauft“, „Top“, „Neu“, „gut bewertet“; die Überschrift wechselt neutral („Passende Auswahl: …“, „Ideen zum Thema: …“, „Rund ums Thema: …“, „Auswahl bei Amazon: …“). Keine strukturierten Daten.
- Bild: eigenes Linien-Symbol (SVG) auf wechselnder Pastellfläche mit Abzeichen „Symbolbild“. Lädt ein echtes Amazon-Bild nicht, erscheint ein neutraler Platzhalter statt eines leeren Rahmens.
- Kennzeichnung unverändert („Anzeige“, Sternchen, „Bei Amazon ansehen*“, Pflichtsatz). Fußzeile zusätzlich: „Symbolbilder zeigen nicht das verlinkte Produkt. Die Reihenfolge ist keine Bewertung.“ Über reinen Ersatzboxen: „Produktbilder und Details sind gerade nicht abrufbar. Die Kacheln führen direkt zu Amazon.“
- Seiten mit Kacheln bleiben höchstens 15 Minuten im LiteSpeed-Cache (`bid_amazon_fallback_rendered`). Neue Amazon-Daten leeren den Amazon-Cache wie bisher, dann erscheinen die echten Produkte automatisch.

## Bewusst nicht (oder noch offen)

- **KI-Symbolbilder je Produktart**: `[OFFEN]` Entscheidung von E, weil sie der Regel „keine KI-Produktbilder“ (29.11.2026) widersprechen.
- **Verkaufsrang nur 1 Stunde**: Der Rang bleibt wie bisher bis zu 23 Stunden mit den übrigen Produktdaten gespeichert (Lizenz 2(c)(viii) begrenzt Inhalte auf 24 Stunden). Ihn nicht zu speichern, würde die Top-Listen umbauen.
- **Server-Cron**: WP-Cron läuft nur bei Besuchen. Empfehlung: in Hostinger alle 5 Minuten `php …/public_html/wp-cron.php` aufrufen und `DISABLE_WP_CRON` setzen (Produktivänderung, nur nach Freigabe von E).

## Folgen

- Erwartet: deutlich weniger getItems-Anfragen, Suchen nur für angesehene Boxen; „Anfragen heute“ im Admin wird vor und nach dem Einspielen verglichen.
- Datenbank: neue Spalte `kind` in `bid_amazon_items` (Schema 5, per dbDelta beim nächsten Admin-Aufruf).
- Boxen wirken bei Störungen nie leer; Klicks auf Kacheln führen direkt zu Amazon mit Partner-Tag.

## Nachtrag 08.12.2026: Tempo, Drosselung und gemeinsames Kontingent (Vorgabe von E)

- **Tagesbudget je Seite:** E betreibt 4 Seiten mit demselben Amazon-Partnerzugang. Diese Seiten teilen sich die Anfragen-Grenze. Darum gilt `min(bid_amazon_daily_limit, bid_amazon_site_budget)`. Das Budget ist unter BrauchIchDoch → Produkte einstellbar, der Standardwert ist 1.500 [ANNAHME: 4 × 1.500 bleibt unter der Startgrenze von 8.640 je Tag].
- **Drosselung:** „RequestThrottled“ oder HTTP 429 löst eine Pause aus (Backoff). Danach fragt die Seite bis Mitternacht (UTC) im halben Tempo: halbes 10-Minuten-Fenster, doppelter Abstand zwischen Anfragen und halbes Budget je Lauf (`Amazon\Pace`, Option `bid_amazon_slow_day`).
- **Verteilung:** Reine Erneuerungen verbrauchen je Stunde höchstens ein Zweiundzwanzigstel der Regale. Bei Beiträgen ist es ein 168stel. Leere und wartende Boxen gehen immer vor. Ein baldiger Folgelauf wird nur für sie eingeplant (Option `bid_amazon_spread`).
- **Hinweise im Admin:** Ein gelber Hinweis erscheint bei Drosselung oder halbem Tempo, ein roter bei gesperrtem Zugang (Backoff `auth`). Beide zeigen sich auf allen Admin-Seiten für die Redaktion.
- **Läufe unter 1 Minute:** Die Warteschlange beginnt nach 35 Sekunden keinen neuen Schritt mehr. Das Laufprotokoll (`Amazon\RunLog`) zeigt Start, Ende, Dauer, Anfragen, Abbruch und die letzte Fehlermeldung.
- **Server-Cron:** Er soll künftig jede Minute laufen statt alle 5 Minuten. Diese Änderung am Hostinger-Cron nimmt Claude erst nach E's Freigabe vor.

## Nachtrag 11.12.2026: Boxen füllten sich kaum (41 von 600)

- **Befund:** 176 Anfragen bis 15 Uhr bei 1.500 Budget. Das Fenster von 20 Anfragen je 10 Minuten (nach Drosselung 10) war schnell voll. Regal- und Einzelprodukt-Läufe beendeten sich dann sofort, ohne den nächsten Lauf einzuplanen, und es ging erst mit dem stündlichen Lauf weiter. „Weitere Regale“ lief während einer Pause alle 10 Minuten mit 0 Anfragen. In der `.htaccess` fehlte der `noabort`-Block für wp-cron.php.
- **Fenster nur noch Notbremse:** 150 Anfragen je 10 Minuten. Es begrenzen das Laufbudget (15 Anfragen, 20 Sekunden), der Abstand (1,1 s, nach Drosselung bis Mitternacht 4 s) und das Tagesbudget (0 = keine eigene Grenze).
- **Selbstheilung** (`Demand::heal` auf `init` im Cron): Ist etwas offen, kein Lauf geplant und keiner aktiv, wird der nächste eingeplant. Normal geschieht das höchstens alle 5 Minuten, nach einer Pause zu deren Ende.
- **Zügiges Laden** (Knopf „Offene Boxen jetzt laden“): bis zu 100 Anfragen und 40 Sekunden je Lauf, 15 Sekunden Abstand zwischen Läufen, höchstens 2 Stunden. Kein Lauf dauert länger als 40 Sekunden, weil WP-Cron seine Sperre nach 60 Sekunden weitergibt.
- **Laufanzeige:** Der Eintrag wird beim Start gespeichert, die Anfragen nach jeder Anfrage. Fehlt nach 2 Minuten das Ende, gilt der Lauf als „vom Server abgebrochen“. Die erste PHP-Warnung und schwere Fehler werden ohne Serverpfade gespeichert.
- **Betrieb** (Produktivänderung, nach Go von E): LiteSpeed-Block ganz oben in der `.htaccess` (`docs/amazon/PRODUKTE.md`). Der Server-Cron läuft schon seit 08.12. jede Minute.
- Weiter offen: KI-Symbolbilder (Entscheidung von E).
