# KI-Bilder: Einrichtung und Bedienung

> Stand 01.12.2026. Gehört zu bid-core. Freigabe durch E am 29.11.2026 (Karte „KI-Bilder für Redaktionelles“ und Nachricht „mach ruhig dieses ChatGPT-Foto-Ding rein“). Übernommen aus Tierstartklar (Modul AiImages) und angepasst, ohne Zugangsdaten oder Konfiguration.

## Was das Modul macht

- Erzeugt **Stimmungsbilder** nur für **Produktwelten** und **Hauptkategorien** über die OpenAI-Bild-API. **Nie Produktfotos.**
- Ein freigegebenes Bild wird zum **Bild der Welt** oder zum **Kategoriebild**.
- **Bilder nur für Welten und Hauptkategorien** (verbindliche Entscheidung E vom 01.12.2026, ersetzt die Vererbung vom 29.11.2026): Unterkategorien bekommen kein Bild, Beiträge auch nicht. Karten und Beiträge zeigen stattdessen eine Textkachel mit Format-Symbol und **Kernsatz** (Feld „Kernsatz“ am Beitrag, ohne Eintrag der erste Satz des Auszugs). So bleibt die Zahl der Bilder klein und die Seite ruhig.
- Jedes KI-Bild trägt auf der Seite den Hinweis **„KI“** und in der Datei die technische Kennzeichnung „KI-erzeugt“ (IPTC, `trainedAlgorithmicMedia`).
- Bilder werden als **WebP** gespeichert, je Datei höchstens etwa 100 KB.
- Motive (englisch) sind für alle Startinhalte und Welten vorbereitet (`plugins/bid-core/data/starter-content.json`, Felder `motif`, `world_motifs` und `category_motifs`) und lassen sich je Inhalt ändern.

## Kosten

| Qualität | Preis je Bild (Schätzung) |
|---|---|
| Mittel (Standard) | ca. 5 Cent |
| Hoch (nur bei Bedarf) | ca. 20 Cent |

Jeder Klick erzeugt **ein** Bild. Die **Budgetsperre** steht auf **10 € im Monat**, danach sind die Knöpfe gesperrt. Die Beträge sind Schätzungen; maßgeblich ist die Abrechnung im OpenAI-Konto.

## Einrichtung (einmalig, E)

1. Bei OpenAI unter **API keys** einen neuen Schlüssel anlegen. Empfehlung: eigenes Projekt „BrauchIchDoch Bilder“, Datenfreigabe aus, Ausgabenlimit 10 US-Dollar im Monat.
2. Im Hostinger-Dateimanager die `wp-config.php` von brauchichdoch.de öffnen.
3. **Über** der Zeile `/* That's all, stop editing! */` einfügen:
   ```php
   define( 'BID_OPENAI_KEY', 'hier-den-schluessel-einfuegen' );
   // optional:
   // define( 'BID_KI_BUDGET_CENT', 1000 );         // Monatsbudget in Cent
   // define( 'BID_KI_BILD_MODELL', 'gpt-image-2' ); // anderes Bildmodell
   ```
4. Speichern. Unter **BrauchIchDoch → KI-Bilder** steht dann „OpenAI-Schlüssel: gesetzt“.

Der Schlüssel gehört **nie** ins Repository, in eine E-Mail oder in den Chat.

## Bedienung

1. **BrauchIchDoch → KI-Bilder** öffnen. Oben stehen die Produktwelten, dann die Hauptkategorien. Beim gewünschten Ziel **„Bild bearbeiten“**.
2. Motiv prüfen und bei Bedarf ändern. Stil, Farben und Verbote (kein Text, keine Logos, keine Marken, keine erkennbaren Gesichter) ergänzt das Plugin.
3. **„Entwurf erzeugen“**. Nach bis zu einer Minute erscheint das Bild. Passt es nicht: noch einmal klicken (höchstens fünf wartende Entwürfe).
4. Entwurf ansehen, Alt-Text prüfen, **„Ausgewählten Entwurf freigeben“**. Die übrigen Entwürfe werden gelöscht.

### Im Stapel

Oben auf der Seite **„Bilder im Stapel erzeugen“**: Bereich wählen (alle, nur Welten, nur Hauptkategorien), Qualität wählen, dann **„Nächste 10“**, **„Nächste 20“** oder **„Alle offenen“**. Offen heißt: kein Bild, kein wartender Entwurf, Motiv hinterlegt. Der Stapel erzeugt ein Bild nach dem anderen, im Hintergrund über WP-Cron; läuft der auf dem Server nicht, geht es weiter, solange die Seite offen ist. Er hält beim Monatsbudget an und lässt sich jederzeit anhalten. Ohne Haken bei „ohne Prüfung freigeben“ landet jedes Bild als Entwurf und wartet in der Liste auf „Prüfen“.

**Sammelfreigabe** (Wunsch des Inhabers vom 05.12.2026): Warten Entwürfe, steht über der Liste der Knopf **„Alle N Entwürfe freigeben“**. Nach einer Sicherheitsabfrage wird bei jedem Bildplatz der neueste Entwurf zum Bild, weitere Entwürfe desselben Platzes werden gelöscht, Alt-Text ist der Titel. Die Kennzeichnung „KI“ auf der Seite bleibt, sie hängt am Bild. Einzelne Bilder lassen sich danach über „Bild bearbeiten“ ersetzen.

**Fehlschläge:** Der Grund steht in der Liste unter „Fehlgeschlagen“ und oben in der Detailansicht (Meta `bid_ai_error`, wird bei Erfolg oder Freigabe gelöscht). Vorübergehende Fehler (keine Verbindung, Ratenbegrenzung 429, Serverfehler 5xx) stellt der Stapel einmal hinten an, bevor er sie zählt. Eine atomare Sperre (Option `bid_ki_batch_lock` über `add_option`) verhindert, dass Hintergrundaufgabe und offene Seite gleichzeitig ein Bild anfragen. Fehlgeschlagene Plätze bleiben offen und laufen beim nächsten „Alle offenen erzeugen“ wieder mit.

**Standard-Motive** stehen in `plugins/bid-core/data/starter-content.json` (`world_motifs` je Slug, `category_motifs` je Kategoriename) und gelten, solange im Admin kein eigenes Motiv gespeichert ist. Seit 05.12.2026 auch für die intern vorbereiteten Welten Kaffee & Genuss, Küche, Wohnen & Schlafen, Auto & Zubehör, Freizeit & Reisen. Kategorien, die später im Admin angelegt werden, brauchen ein Motiv von Hand.

Abschalten: `define( 'BID_KI_BILDER', false );` in der wp-config.php.

## Technik

| Teil | Datei |
|---|---|
| Ziele, Motive, Freigabe, Vererbung | `plugins/bid-core/src/AiImages/Images.php` |
| Ziel (Inhalt oder Kategorie, Schlüssel `post:12` / `term:5`) | `plugins/bid-core/src/AiImages/Target.php` |
| OpenAI-Aufruf, Budget, Speichern | `plugins/bid-core/src/AiImages/Generator.php` |
| IPTC-Kennzeichnung | `plugins/bid-core/src/AiImages/Xmp.php` |
| Dateigröße | `plugins/bid-core/src/AiImages/Optimizer.php` |
| Hinweis „KI“ am Beitragsbild, Vererbung über Filter `post_thumbnail_id` | `plugins/bid-core/src/AiImages/Display.php` |
| Verwaltung | `plugins/bid-core/src/AiImages/AdminPage.php` |

Kategoriebilder liegen als Term-Meta `bid_category_image` (Anhang-ID). Template-Tag für Kategorieseiten: `bid_core_term_image( $term_id )`.

## Offen

- [OFFEN] Datenschutzerklärung: Hinweis, dass Motive (keine personenbezogenen Daten) an OpenAI gesendet werden. Rechtliche Prüfung mit den übrigen Texten.
- [ANNAHME] Preise und Modellname wie bei Tierstartklar (Stand 28.11.2026); vor dem ersten Lauf in der OpenAI-Preisliste prüfen.
- [ANNAHME] Der Server kann WebP schreiben (GD mit WebP), wie bei Tierstartklar auf demselben Hostinger-Konto.
