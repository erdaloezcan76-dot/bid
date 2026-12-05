# Checkliste Livegang

Stand 05.12.2026. Reihenfolge einhalten. Jeder Schritt mit Haken erst, wenn er auf der Seite selbst geprüft ist. Schritte mit **E** entscheidet oder erledigt der Inhaber; alles, was die Live-Seite ändert, nur mit seiner Freigabe (CLAUDE.md Abschnitt 1).

## A. Muss vor dem Livegang

- [ ] **E:** Impressum vollständig (Name, ladungsfähige Anschrift, E-Mail; bei redaktionellen Inhalten Verantwortlicher nach § 18 Abs. 2 MStV; ggf. USt-ID). Kein `[PLATZHALTER` mehr.
- [ ] **E:** Testnachricht über das Kontaktformular, Eingang geprüft.
- [ ] Datenschutzerklärung vollständig statt Stichpunktliste: Verantwortlicher, Zwecke und Rechtsgrundlagen je Verarbeitung, Hostinger als Auftragsverarbeiter, Speicherdauer der Server-Protokolle (**E** fragt bei Hostinger), Kontaktformular, Einwilligungsbanner, Partnerlinks und Bilder von Amazon/Partnern, Rechte der Betroffenen, Beschwerderecht. **E:** rechtlich prüfen lassen.
- [ ] Seite „So arbeiten wir“: Platzhalter „Wer hier schreibt“ füllen (**E**, keine erfundenen Personen).
- [ ] Alle vier Pflichtseiten veröffentlicht (Impressum, Datenschutz, Werbung und Partnerlinks, So arbeiten wir); Fuß zeigt sie.
- [ ] Bereits angelegte Startbeiträge nach `docs/redaktion/TEXTREGELN.md` korrigiert (Stirnlampe, Kollektion „Dunkle Jahreszeit“, Merinosocken, Jeans, Schuhe imprägnieren). Die Änderungen in `starter-content.json` wirken nur bei neu angelegten Inhalten.
- [ ] Nur Welten veröffentlicht, die wirklich Inhalt haben. Leere Kategorien und Formate ohne Beiträge (z. B. „Brauch ich wirklich nicht“) nicht im Menü und nicht verlinkt, oder mit Inhalt füllen. Die Startseite verspricht diesen Bereich.
- [ ] Amazon: Partner erst einschalten, wenn der Zugang in `wp-config.php` steht und Produkte erscheinen. Pflichtsatz im Fuß sichtbar. Ohne Amazon: kein leeres Regal, kein Pflichtsatz nötig.
- [ ] Einwilligungsbanner im privaten Fenster von Hand durchgeklickt (vier Zustände wie in `docs/recht/ABMAHN-PRUEFUNG.md`).
- [ ] Freigabe von **E** für den Start.

## B. Umschalten (nur nach Freigabe von E)

1. Hostinger-Wartungsmodus aus.
2. mu-plugins `bid-staging-gate.php` und `bid-setup.php` entfernen.
3. `wp-config.php`: `WP_ENVIRONMENT_TYPE` ist `production` (oder nicht gesetzt).
4. Einstellungen → Lesen: „Suchmaschinen davon abhalten …“ **aus** (`blog_public` = 1; `bid-setup.php` hatte es auf 0 gesetzt).
5. Prüfen: `/robots.txt` sperrt nicht mehr alles, `/wp-sitemap.xml` erreichbar, Quelltext der Startseite ohne `noindex`.
6. Google Search Console und Bing Webmaster Tools: Domain bestätigen, Sitemap einreichen (kostenlos).

## C. Erste Woche danach

- Search Console: Abdeckung und Fehler ansehen, wichtige Seiten zur Indexierung anfordern.
- PageSpeed Insights für Startseite, eine Welt, einen Beitrag (mobil).
- Fremdblick: eine Person ohne Vorwissen fünf Minuten durch die Seite klicken lassen und notieren, wo sie hängen bleibt.
