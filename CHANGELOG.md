# Changelog

Alle nutzerrelevanten Änderungen, je Komponente nach SemVer.

## [Unreleased]

### Geändert
- Theme 0.3.2, Plugins: Werbekennzeichnung nach der Abmahn-Checkliste (Prüfbericht: docs/recht/ABMAHN-PRUEFUNG.md): Amazon- und Partnerboxen tragen oben „Anzeige“, das Sternchen an den Knöpfen entfällt. bid-affiliate setzt hinter jeden Partnerlink im Fließtext sichtbar „Anzeige“ und ergänzt rel="sponsored nofollow noopener" (erkannt an rel, `data-bid-partner` oder bekannten Partner-Domains, Filter `bid_affiliate_link_hosts`). Der Hinweis „Anzeige“ über Inhalten mit Partnerlinks gilt jetzt für alle Inhaltstypen, nicht nur Beiträge. Mit einem Standard-Theme zeigt bid-affiliate den Werbehinweis samt Amazon-Pflichtsatz selbst am Seitenende.
- bid-affiliate: Klicks auf Partnerlinks werden nur noch gezählt, wenn im Banner „Statistik“ erlaubt ist (Entscheidung des Inhabers vom 29.11.2026). Ablehnung und Widerruf wirken sofort.
- Seitenentwürfe: Datenschutz nennt Server-Protokolle, Einwilligung und Referrer-Regel ehrlich; Impressum mit Platzhalter für den zweiten Kontaktweg; „Sternchen“ durch „Anzeige“ ersetzt. Bereits angelegte Entwürfe ändern sich dadurch nicht.
- bid-core: KI-Bilder auch für Kategorien. Jede Kategorie bekommt ein Stimmungsbild (Motivvorschläge für alle 36 Kategorien). Beiträge ohne eigenes Bild zeigen auf der Website automatisch das Bild ihrer Kategorie, notfalls das der Elternkategorie. Im Admin bleibt sichtbar, ob ein eigenes Bild gesetzt ist. Template-Tag `bid_core_term_image()`.
- Theme 0.2.0: neue Gestaltung nach freigegebenem Entwurf. Warmer heller Grund, Gelb als Akzent, Schriften Archivo und Inter lokal eingebunden (OFL, keine externen Server). Neuer Kopf mit Suche, Startseite mit Aufmacher, Formaten, Bildkarten und Produktwelt-Kacheln, Welt-Seite mit Bild und Aufmacher, Beiträge mit Brotkrumen, Lesezeit, großem Bild und „Passt auch dazu“. Rohe Schlagwörter werden nicht mehr angezeigt. „Was interessiert dich?“ erscheint erst ab zwei Welten.
- bid-advisor: Entdecken-Karten zeigen das Beitragsbild.
- bid-catalog: Template-Tag `bid_catalog_world_of_post()`.
- bid-core: Startinhalte werden Welt für Welt angelegt (je Welt ein Knopf). Zuerst „Mode & Bekleidung“ mit sechs Beiträgen, die übrigen Welten bleiben Entwürfe, bis sie einzeln angelegt werden.

### Behoben
- Theme 0.1.1: Stylesheet repariert, das bei einem früheren Zusammenführen durcheinandergeraten war. Beitragskarten haben wieder Rahmen und Abstände, die Kategorien im Kopf einer Welt sind lesbar, die neue Versionsnummer umgeht den Browser-Zwischenspeicher.
- Theme: Kategorien im Kopf einer Produktwelt waren auf dunklem Hintergrund unsichtbar (schwarze Schrift auf Schwarz); jetzt helle Chips.

### Hinzugefügt
- bid-core: Einwilligungs-Banner „Statistik“ (nur wenn ein Plugin eine Stufe anmeldet, Filter `bid_consent_categories`). „Nur notwendige“ und „Statistik erlauben“ gleichwertig, Auswahl nur im Browser, Widerruf über „Datenschutz-Einstellungen“ im Fuß oder `[bid_einwilligung]` auf der Datenschutzseite. Template-Tag `bid_core_consent_active()`.
- bid-core: Referrer-Policy `strict-origin-when-cross-origin` (Kopfzeile und Meta-Tag). Fremde Seiten sehen nur die Domain, keine Suchbegriffe oder Parameter.
- Theme 0.3.1: Kategorieseiten mit eigenem Kopf wie die Produktwelten: Brotkrumen mit Welt, Titel, Beschreibung, Unterkategorien und Kategoriebild.
- bid-sources: Seite **BrauchIchDoch → Produkte**. Amazon durchsuchen (ohne Preise), Shortcode für Beiträge kopieren, Produkte ins Regal einer Kategorie legen. Regale „Passende Produkte“ je Kategorie: feste Produkte plus tägliche automatische Suche nach Suchbegriffen, entfernte Treffer bleiben weg. Shortcode `[bid_amazon_regal]`, Template-Tag `bid_sources_amazon_shelf()`.
- bid-catalog: Template-Tag `bid_catalog_world_partners_for_term()`.
- Theme 0.3.0: Regal „Passende Produkte“ unter Beiträgen und auf Kategorieseiten, mit einem Hinweis zum Laden der Produktbilder statt eines Hinweises je Bild.
- bid-core: KI-Bilder (BrauchIchDoch → KI-Bilder). Stimmungsbilder für Beiträge und Welten über die OpenAI-Bild-API, Schlüssel nur in wp-config.php, Budgetsperre 10 € im Monat, Kennzeichnung „KI“ sichtbar und in der Datei. Motive für alle Startinhalte vorbereitet. Anleitung: docs/ki-bilder/README.md.
- Projektgrundlage: CLAUDE.md, Entscheidungsprotokolle ADR-0001 bis ADR-0004, Amazon-Regeln, CI.
- bid-core: erste Seiten als Entwurf („So arbeiten wir“, „Werbung und Partnerlinks“, Impressum und Datenschutz mit Platzhaltern), einmalig angelegt, nie veröffentlicht oder überschrieben.
- bid-core 0.1.0: Admin-Zentrale „BrauchIchDoch“, eigene Rechte, Schutz der Testumgebung (noindex, robots.txt-Regeln), Systemstatus.
- bid-catalog 0.1.0: Produktwelten als Datensätze mit Status, Partnerfreigabe und einstellbaren Startbedingungen; zwölf redaktionelle Formate, im Admin änderbar; sechs Welten und vorbereitete Welten als Entwürfe beim Aktivieren.
- bid-affiliate 0.1.0: Partnerverzeichnis mit Schaltern je Partner, Welt und Seite; Linkregeln (Amazon direkt, Partner-Tracking unverändert); Vergütungssätze mit Quelle und Prüfdatum.
- bid-sources 0.1.0: getrennte Tabellen für Amazon und Feeds, Anfrage-Budget; Amazon-Anbindung (Creators API) ohne Preise, Zugangsdaten nur aus wp-config.php oder Umgebungsvariablen, Tageszähler mit Kontingent, Pause bei Drosselung.
- bid-sources: stündliche Aktualisierung der Amazon-Daten (Texte 23 h, Verfügbarkeit 1 h, abgelaufene Inhalte werden geleert), Produktbox `[bid_amazon asin="…"]` ohne Preis; ohne gültige Daten oder bei abgeschaltetem Partner wird nichts gezeigt, Bilder erst nach Einwilligung.
- bid-catalog: Kategorien der Welten (hierarchisch, je Kategorie eine Welt, Unterkategorien erben); je Welt pflegbar: Feed-Regeln für die automatische Zuordnung von Partnerartikeln, Ausschlussliste, Amazon-Suchbegriffe und Browse Nodes; Startkategorien und Regeln für die sechs Welten werden einmalig angelegt.
- bid-sources: Partner-Feed-Import (zuerst Awin) für CSV und XML, auch gzip, in Hintergrund-Abschnitten; Feed-Adresse nur aus wp-config.php (`BID_FEED_URL_<PARTNER>`); nur Tracking-Links der Netzwerk-Domains, nie direkte Shop-Links; einstellbarer Importabstand, Zustand und „Jetzt importieren“ unter BrauchIchDoch → Feeds; alte Artikel werden erst nach einem vollständigen, brauchbaren Lauf entfernt.
- bid-core: Startinhalte für die geschützte Testseite unter BrauchIchDoch → Startinhalte. Ein Klick veröffentlicht die sechs Startwelten und legt neun redaktionelle Beiträge, eine Kaufberatung und eine Kollektion an, ohne Produktdaten und Preise. Ein weiterer Klick entfernt sie wieder.
- bid-affiliate: Einnahmen-Übersicht unter BrauchIchDoch → Einnahmen, je Monat, Partner und Welt, mit getrennten Spalten für bestätigt, offen und abgelehnt. Awin-Buchungen werden täglich abgerufen (Zugangsdaten nur aus wp-config.php), Amazon und andere Partner lassen sich von Hand als Monatswert erfassen, Amazon nie je Artikel (`docs/partner/EINNAHMEN.md`).
- bid-affiliate: anonymes Klicksignal (ADR-0007). Klicks auf Partnerlinks werden je Tag, Inhalt und Partner gezählt, ohne IP-Adressen, Cookies oder Gerätedaten. Es gibt eine Obergrenze je Tag und eine Auswertung unter BrauchIchDoch → Klicks. „Beliebt“ und „Häufig geklickt“ in Entdecken zeigen Inhalte erst ab einer Mindestzahl an Klicks.
- Theme: eigene Vorlagen für Kaufberatung (Lesebreite, „aktualisiert am“) und Kollektion (volle Breite für Produktboxen), Archive mit kurzer Einleitung, Abschnitt „Mehr …“ mit drei weiteren Inhalten desselben Typs.
- bid-affiliate: Partner je Seite abschaltbar (Kasten „Partner auf dieser Seite“). Amazon- und Partnerboxen erscheinen nur, wenn der Partner global an ist, in der Produktwelt des Inhalts freigegeben ist und auf der Seite nicht abgeschaltet wurde. Inhalte ohne Welt prüfen nur den globalen Schalter.
- bid-core: externe Produktbilder (Amazon, Partner) erst nach Klick auf „Bild laden“; „Bilder immer laden“ speichert nur der Browser, widerrufbar über `[bid_bilder_einwilligung]` (auf der Datenschutzseite). Die Boxen zeigen ohne Einwilligung einen Platzhalter.
- bid-catalog: Sitemaps über WordPress (`/wp-sitemap.xml`) nur mit Seiten, Welten, redaktionellen Inhalten, Weltkategorien und aktiven Formaten, ohne Autorenseiten und Schlagwörter (ADR-0006); noindex je Inhalt von Hand oder automatisch bei zu kurzem Text, solche Inhalte fehlen in der Sitemap. bid-core schaltet Sitemaps außerhalb der Produktion ab.
- bid-catalog: Veröffentlichungsprüfung für Beiträge, Kaufberatungen und Kollektionen. Ein Eurobetrag im selben Abschnitt wie ein Amazon-Produkt verhindert die Veröffentlichung (fest eingebaut). Hinweise im Editor zu fehlender oder unveröffentlichter Welt, fehlendem Auszug, Mindestlänge und Begriffen ohne Datenbeleg; Mindestlängen und Begriffe unter BrauchIchDoch → Prüfung.
- bid-catalog: Inhaltstypen Kaufberatung (`/kaufberatung/`) und Kollektion (`/kollektionen/`) mit Welten-Kategorien, Formaten und Schlagwörtern (ADR-0005); Navigationspunkte erscheinen erst mit veröffentlichtem Inhalt. Entdecken und Weltseiten zeigen alle redaktionellen Typen, der Bereich „Kollektionen“ nutzt das neue Kriterium „Inhaltstypen“.
- bid-sources: Feed-Artikel werden beim Import über die Feed-Regeln der Produktwelten einer Welt zugeordnet (neue Spalte `world`); Übersicht „Artikel je Produktwelt“ unter Feeds.
- bid-sources: Partner-Produktbox `[bid_partner partner="…" id="…"]` mit eigener Vorlage; Preis nur bei Freigabe des Partners, mit Datum und MwSt.-Hinweis; nicht lieferbare oder abgelaufene Artikel werden nicht gezeigt.
- bid-advisor 0.1.0: Grundgerüst.
- bid-advisor: Entdeckungsbereiche (Neu bei uns, Fundstücke, Alltagshelfer, Saison, Gönn ich mir, Beliebt, Häufig geklickt, Markenwelten, Kollektionen) als Einstellung unter BrauchIchDoch → Entdecken: umbenennen, sortieren, schalten, Kriterium und Mindestzahl einstellen, neue Bereiche anlegen; ein Bereich erscheint nur mit genug belegten Treffern; Beiträge aus unveröffentlichten Welten erscheinen nie; Shortcode `[bid_entdecken]`.
- Theme: Abschnitt „Entdecken“ auf der Startseite mit Karten, die sich nach der lokalen Interessenauswahl sortieren.
- Theme brauchichdoch 0.1.0: Block-Theme Richtung A mit Startseite und lokaler Interessenauswahl.
- Theme: Vorlagen für Beiträge (Format-Abzeichen, Vorspann, Kategorie, Datum, Schlagwörter), Archive, Formate, Kategorien, Suche und 404 mit Kartenraster; Weltseiten mit Kopf, Kategorien und Beiträgen der Welt; Anzeige-Hinweis über Beiträgen mit Partnerlinks.
- Theme: Logo „Brauch ich ~~nicht~~ doch!“ als SVG im Seitenkopf, Favicon und App-Icons („d!“ auf Gelb).
