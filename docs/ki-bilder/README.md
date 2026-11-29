# KI-Bilder: Einrichtung und Bedienung

> Stand 29.11.2026. Gehört zu bid-core. Freigabe durch E am 29.11.2026 (Karte „KI-Bilder für Redaktionelles“ und Nachricht „mach ruhig dieses ChatGPT-Foto-Ding rein“). Übernommen aus Tierstartklar (Modul AiImages) und angepasst, ohne Zugangsdaten oder Konfiguration.

## Was das Modul macht

- Erzeugt **Stimmungsbilder** für Beiträge, Kaufberatungen, Kollektionen und Produktwelten über die OpenAI-Bild-API. **Nie Produktfotos.**
- Ein freigegebenes Bild wird zum **Beitragsbild** des Inhalts.
- Jedes KI-Bild trägt auf der Seite den Hinweis **„KI“** und in der Datei die technische Kennzeichnung „KI-erzeugt“ (IPTC, `trainedAlgorithmicMedia`).
- Bilder werden als **WebP** gespeichert, je Datei höchstens etwa 100 KB.
- Motive (englisch) sind für alle Startinhalte und Welten vorbereitet (`plugins/bid-core/data/starter-content.json`, Felder `motif` und `world_motifs`) und lassen sich je Inhalt ändern.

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

1. **BrauchIchDoch → KI-Bilder** öffnen, beim gewünschten Inhalt **„Bild bearbeiten“**.
2. Motiv prüfen und bei Bedarf ändern. Stil, Farben und Verbote (kein Text, keine Logos, keine Marken, keine erkennbaren Gesichter) ergänzt das Plugin.
3. **„Entwurf erzeugen“**. Nach bis zu einer Minute erscheint das Bild. Passt es nicht: noch einmal klicken (höchstens fünf wartende Entwürfe).
4. Entwurf ansehen, Alt-Text prüfen, **„Ausgewählten Entwurf freigeben“**. Die übrigen Entwürfe werden gelöscht.

Abschalten: `define( 'BID_KI_BILDER', false );` in der wp-config.php.

## Technik

| Teil | Datei |
|---|---|
| Ziele, Motive, Freigabe | `plugins/bid-core/src/AiImages/Images.php` |
| OpenAI-Aufruf, Budget, Speichern | `plugins/bid-core/src/AiImages/Generator.php` |
| IPTC-Kennzeichnung | `plugins/bid-core/src/AiImages/Xmp.php` |
| Dateigröße | `plugins/bid-core/src/AiImages/Optimizer.php` |
| Hinweis „KI“ am Beitragsbild | `plugins/bid-core/src/AiImages/Display.php` |
| Verwaltung | `plugins/bid-core/src/AiImages/AdminPage.php` |

## Offen

- [OFFEN] Datenschutzerklärung: Hinweis, dass Motive (keine personenbezogenen Daten) an OpenAI gesendet werden. Rechtliche Prüfung mit den übrigen Texten.
- [ANNAHME] Preise und Modellname wie bei Tierstartklar (Stand 28.11.2026); vor dem ersten Lauf in der OpenAI-Preisliste prüfen.
- [ANNAHME] Der Server kann WebP schreiben (GD mit WebP), wie bei Tierstartklar auf demselben Hostinger-Konto.
