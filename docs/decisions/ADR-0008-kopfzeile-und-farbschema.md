# ADR-0008: Kopfzeile in einer Reihe und Farbschema Hell/Dunkel/Automatisch

| Feld | Inhalt |
|---|---|
| Status | Angenommen |
| Datum | 2026-12-05 |
| Entscheider | Inhaber (Wunsch), technische Leitung (Umsetzung) |

## Kontext
Logo, Menü und Suche standen auf breiten Bildschirmen in drei Zeilen. E wünscht eine Zeile und einen Umschalter Tag/Nacht mit Automatik nach Geräteeinstellung.
Sechs Welten plus Durchblick und Kollektionen passen bei rund 1.200 px Breite nicht neben Logo und Suche.

## Optionen
1. Menü in einer Zeile, was nicht passt, unter „Mehr“ (Priority-Navigation per Skript). Ohne Skript scrollt die Zeile seitlich.
2. Ab einer festen Breite (z. B. 1.400 px) nur noch Menüknopf. Einfach, aber auf üblichen Laptops wäre das Menü versteckt.
3. Kleinere Schrift und Abstände, bis alles passt. Reicht nicht und wird bei neuen Welten wieder zu eng.

Farbschema: Speicherung per Cookie (Server kennt Auswahl) oder nur lokal im Browser.

## Entscheidung
- Option 1. Ab 961 px eine Zeile: Logo, Menü (Rest unter „Mehr“), Lupe, Farbschema. Bis 960 px Menüknopf mit aufklappender Liste.
- Suche als Lupe, die ein Suchfeld unter der Zeile öffnet. Ohne Skript bleibt das Suchfeld sichtbar.
- Farbschema Hell, Dunkel, Automatisch. Standard Automatisch (`prefers-color-scheme`). Eine eigene Wahl speichert nur der Browser (`localStorage` `bid_color_scheme`), kein Cookie, kein Serverkontakt. „Automatisch“ speichert nichts.
- Ein kleines Inline-Skript im `<head>` setzt `data-bid-theme` vor dem ersten Zeichnen, damit nichts hell aufblitzt. Ohne Skript gilt die Geräteeinstellung per Media Query.
- Das dunkle Schema überschreibt nur Farbvariablen (WordPress-Palette und `--bid-*`), keine eigenen Regeln je Baustein. Gelb bleibt Gelb, Text auf Gelb ist immer Schwarz (`--bid-on-signal`). Produktbilder bleiben auf weißem Grund.

## Begründung
Alle Welten bleiben auf dem Laptop direkt sichtbar, neue Welten brauchen keine Anpassung im Code. Lokale Speicherung ist datenschutzneutral und braucht keine Einwilligung (§ 25 Abs. 2 Nr. 2 TDDDG, vom Nutzer ausdrücklich gewünschte Funktion).

## Folgen
- Neue Farben im Theme nur noch über Variablen, nie fest (`#fff` usw.), sonst fehlen sie im dunklen Schema.
- Die Datenschutzerklärung (Entwurf) nennt den Eintrag `bid_color_scheme`.
- Hat jemand den Kopf im Website-Editor gespeichert, gilt diese gespeicherte Fassung. Dann dort „Kopfbereich“ auf die Theme-Fassung zurücksetzen.
