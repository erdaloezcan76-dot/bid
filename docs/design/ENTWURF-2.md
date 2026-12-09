# Gestaltung nach Entwurf 2 (Theme 0.4.0)

> Stand 01.12.2026. Verbindliche Entscheidung E vom 01.12.2026: „Ja, diese Beiträge ohne Bilder gefallen mir sehr gut. So muss es sein. … nur dass die Kategorien, die Hauptkategorien nur Bilder bekommen, keine Unterkategorien.“
> Entwurf: https://claude.ai/artifact/RX3paMCh1TVvHn7dD22YeQ (Startseite, Welt, Kategorie, Beitrag, KI-Bilder).

## Regeln

- **Bilder** nur für Produktwelten und Hauptkategorien. Unterkategorien und Beiträge haben nie ein Bild.
- **Beiträge** erscheinen als Textkachel: Format mit Symbol und Kernsatz auf der Flächenfarbe der Welt. Ab der vierten Karte als schlanke Zeile.
- **Text oben und unten** auf jeder Übersichtsseite, damit Suchmaschinen etwas zu lesen haben. Dazwischen Beiträge und „Passende Produkte“.
- „Bestseller“ oder „Beliebt“ nur mit Datenbeleg (ADR-0003). Ohne Beleg heißt das Regal „Passende Produkte“.
- Leicht statt klobig: weiße Flächen, 1px-Linien (#E4E0D8), Rundung 14px, kräftige Systemschrift (700/800) für Überschriften (seit ADR-0016 keine Webfonts mehr, vorher Archivo).

## Wo E die Texte pflegt

| Seite | Text oben | Text unten |
|---|---|---|
| Startseite | fest im Theme (Markenaussage) | Inhalt der statischen Startseite (Einstellungen → Lesen → Startseite), z. B. Einleitung und häufige Fragen als Block „Details“ |
| Produktwelt | Auszug der Welt (ohne Auszug: Feld „Kurzbeschreibung“) | Inhalt der Welt im Editor |
| Kategorie | Beschreibung der Kategorie | Feld „Text unten auf der Seite“ der Kategorie |
| Beitrag | Auszug | – (Kernsatz im Feld „Kernsatz“ rechts im Editor) |
| „So arbeiten wir“ auf der Startseite | Auszug der Seite „So arbeiten wir“ | – |
| Formate auf der Startseite | Beschreibung des Formats | – |

Starttexte für alle sechs Welten und ihre Startkategorien liegen in `plugins/bid-core/data/page-texts.json`. Sie werden einmal automatisch in leere Felder gesetzt, danach per „Seitentexte einsetzen“ unter BrauchIchDoch → Startinhalte (nur leere oder unveränderte Felder).

## Aufbau

> Seit Theme 0.16.0 (ADR-0019, 08.12.2026): schwarzer Aufmacher, Band „Ehrlich gesagt“, Fazit-Stempel, ruhige Anzeigen, Entdecken als Reiter.

- **Startseite:** Aufmacher auf Schwarz (Aussage „Brauchst du nicht. Außer, wenn doch.“, „Was interessiert dich?“, Aufmacher-Beitrag mit Bild seiner Welt und Stempel), Band „Ehrlich gesagt“ (gelb), Produktwelten, Frisch auf dem Tisch (6 Karten), Entdecken als Reiter (je 6 Karten), Formate, So arbeiten wir, Text unten.
- **Produktwelt:** Kopf mit Bild, Kategorien als Karten (Bild der Hauptkategorie oder Farbfläche), Aufmacher und weitere Beiträge, Passende Produkte der Welt, Text unten.
- **Kategorie:** Kopf (Bild nur bei Hauptkategorien), Unterkategorien als Chips, Beiträge mit Seitenzahlen, Passende Produkte, Text unten, „Mehr aus …“.
- **Beitrag:** Kopf mit Format, „Kurz gesagt“, Inhalt, Passende Produkte, „Passt auch dazu“ als Zeilen.

## Hinweis zur Website-Bearbeitung

Wurde eine Vorlage (z. B. „Startseite“) früher im Website-Editor geändert, liegt diese Fassung in der Datenbank und überdeckt die neue Vorlage des Themes. Abhilfe: **Design → Editor → Vorlagen → Startseite → ⋮ → Anpassungen zurücksetzen**.

## Produktkarte (verbindlich seit 09.12.2026, Theme 0.16.2)

Wunsch von E: alle Produktboxen seitenweit gleich, keine Box in Box.

- **Eine Vorlage:** Jedes Amazon-Produkt in einem Regal kommt aus `Shelf::item()` (bid-sources). Neue Regalarten bauen kein eigenes Karten-Markup.
- **Ein CSS-Ort:** Abschnitt „Produktkarte“ am Ende von `theme/brauchichdoch/style.css`. Plugins ergänzen nur die Aufteilung (z. B. zwei Seiten bei „Dies oder das?“), keine Kartenregeln.
- **Nur ein Rahmen:** Das Regal ist die Karte. Produkte darin haben keinen eigenen Rahmen und keinen eigenen Hintergrund.
- **Zwei Anordnungen:**
  - Kacheln (`.bid-shelf__list`): große Regale auf Welten, Kategorien, Startseite.
  - Zeilen (`.bid-shelf__list--compact` und Seitenleiste im Beitrag): Bild 120 px links, Text rechts, Trennlinie, mehrspaltig ab 2 × 280 px.
- **Knopf „Bei Amazon ansehen“:** überall gleich (12 px, 31 px hoch, volle Breite der Textspalte, Text mittig).
