# Checkliste Livegang

Stand 06.12.2026 (Textprüfung aller 2.176 Startinhalte, Seitentexte und FAQs am 06.12.2026 ohne Befund, Prüfskript siehe `docs/redaktion/TEXTREGELN.md`). Reihenfolge einhalten. Jeder Schritt mit Haken erst, wenn er auf der Seite selbst geprüft ist. Schritte mit **E** entscheidet oder erledigt der Inhaber; alles, was die Live-Seite ändert, nur mit seiner Freigabe (CLAUDE.md Abschnitt 1).

## A. Muss vor dem Livegang

- [ ] **E:** Impressum vollständig (Name, ladungsfähige Anschrift, E-Mail; bei redaktionellen Inhalten Verantwortlicher nach § 18 Abs. 2 MStV; ggf. USt-ID). Kein `[PLATZHALTER` mehr.
- [ ] **E:** Zweiter schneller Kontaktweg neben der E-Mail: Telefonnummer in BrauchIchDoch → Impressum eintragen (das Kontaktformular ist seit 05.12.2026 auf Wunsch von E entfernt). Ohne zweiten Weg bleibt ein Abmahnrisiko.
- [ ] Datenschutzerklärung: vollständiger Entwurf liegt vor (seit 05.12.2026). **E:** Platzhalter füllen (Anschrift, Hoster-Vertrag, Protokolldauer bei Hostinger erfragen, E-Mail-Anbieter, Aufsichtsbehörde) und rechtlich prüfen lassen.
- [ ] Seite „So arbeiten wir“: Platzhalter „Wer hier schreibt“ füllen (**E**, keine erfundenen Personen).
- [ ] Alle vier Pflichtseiten veröffentlicht (Impressum, Datenschutz, Werbung und Partnerlinks, So arbeiten wir); Fuß zeigt sie.
- [ ] Startbeiträge auf den neuen Stand gebracht: BrauchIchDoch → Startinhalte → „Startbeiträge aktualisieren“. Von Hand bearbeitete Beiträge werden übersprungen und im Hinweis genannt, diese einzeln mit `starter-content.json` abgleichen.
- [ ] Seitenentwürfe aktualisiert (Knopf „Seitenentwürfe aktualisieren“ auf derselben Seite), damit der neue Datenschutz-Entwurf ankommt.
- [ ] Nur Welten veröffentlicht, die wirklich Inhalt haben. Leere Kategorien und Formate ohne Beiträge (z. B. „Brauch ich wirklich nicht“) nicht im Menü und nicht verlinkt, oder mit Inhalt füllen. Die Startseite verspricht diesen Bereich.
- [ ] Amazon: Partner erst einschalten, wenn der Zugang in `wp-config.php` steht und Produkte erscheinen. Pflichtsatz im Fuß sichtbar. Ohne Amazon: kein leeres Regal, kein Pflichtsatz nötig.
- [ ] Amazon-Box „Bei Amazon gut bewertet“ (Filter „mindestens 4 von 5 Sternen“): vor dem Start mit den Amazon-Richtlinien abgleichen oder ausblenden (`docs/amazon/PRODUKTE.md`, [ANNAHME]).
- [ ] Einwilligungsbanner im privaten Fenster von Hand durchgeklickt (vier Zustände wie in `docs/recht/ABMAHN-PRUEFUNG.md`).
- [ ] SEO (ADR-0011): BrauchIchDoch → SEO prüfen (Titel und Beschreibung der Startseite, Profile in sozialen Netzwerken). Eine Welt, eine Kategorie und einen Beitrag im Quelltext ansehen: `<title>`, `description`, `canonical`, `og:image`, `application/ld+json`. Vorschaubild einmal im Browser öffnen.
- [ ] Freigabe von **E** für den Start.

## B. Umschalten (nur nach Freigabe von E)

1. Hostinger-Wartungsmodus aus.
2. mu-plugins `bid-staging-gate.php` und `bid-setup.php` entfernen.
3. `wp-config.php`: `WP_ENVIRONMENT_TYPE` ist `production` (oder nicht gesetzt).
4. Einstellungen → Lesen: „Suchmaschinen davon abhalten …“ **aus** (`blog_public` = 1; `bid-setup.php` hatte es auf 0 gesetzt).
5. LiteSpeed Cache → Werkzeuge → „Alles leeren“ (sonst können Weiterleitungen oder die Wartungsseite aus der Testzeit im Cache liegen, ADR-0009). Danach im Privatfenster prüfen: Antwortkopf `x-litespeed-cache: miss`, beim zweiten Aufruf `hit`.
6. Prüfen: `/robots.txt` sperrt nicht mehr alles, `/wp-sitemap.xml` erreichbar, Quelltext der Startseite ohne `noindex`.
7. Google Search Console und Bing Webmaster Tools: Domain bestätigen, Sitemap einreichen (kostenlos).
8. BrauchIchDoch → Datenschutz-Scan → „Jetzt prüfen“ (ADR-0013). Die Tabelle muss echte Seitentitel zeigen, nicht „Demnächst verfügbar“. Läuft auch von selbst innerhalb einer Stunde, solange der letzte Lauf nur Wartungsseiten sah. Unter „Unbekannt“ darf nichts stehen; unter „Bekannt“ mindestens `bid_consent` und, sobald Produkte da sind, `m.media-amazon.com` (nach Einwilligung). Danach die Cookie-Seite ansehen.

## C. Erste Woche danach

- Search Console: Abdeckung und Fehler ansehen, wichtige Seiten zur Indexierung anfordern. Unter „Verbesserungen“ Brotkrumen und strukturierte Daten auf Fehler prüfen; einzelne Seiten mit dem Test für Rich-Suchergebnisse (search.google.com/test/rich-results) und dem Schema-Validator (validator.schema.org) prüfen.
- Teilen testen: eine Beitragsadresse in WhatsApp oder LinkedIn einfügen (LinkedIn Post Inspector zeigt das Vorschaubild).
- PageSpeed Insights für Startseite, eine Welt, einen Beitrag (mobil).
- Fremdblick: eine Person ohne Vorwissen fünf Minuten durch die Seite klicken lassen und notieren, wo sie hängen bleibt.
