# ADR-0010: Beitragsseiten in voller Breite mit Seitenleiste

- Status: angenommen
- Datum: 2026-12-05
- Entscheidung: E (Karte, Variante B „Bühne + Produkt-Leiste“)

## Kontext
Startseite, Welten und Kategorien nutzen die Seitenbreite (1240 px), Beitragsseiten waren eine schmale, mittige Spalte. Das wirkte uneinheitlich und ließ rechts viel Fläche leer.

## Entscheidung
Beiträge, Durchblick und Kollektionen (Theme 0.8.0):
- Oben eine breite Bühne: Kopf (Brotkrumen, Format, Titel, Anriss, Meta) links, „Kurz gesagt“ rechts als Fläche in der Weltfarbe mit Punktraster und Sticker „Brauch ich ~~nicht~~ doch!“. Ohne Kernsatz steht nur der Kopf.
- Darunter Text links (ca. 770 px), rechts eine Seitenleiste (360 px): Produkte aus bid-sources (kompakte Zeilen) und „In diesem Beitrag“ (Zwischenüberschriften, läuft beim Scrollen mit). Ohne Produkte und mit weniger als zwei Zwischenüberschriften entfällt die Leiste.
- Unten „Passt auch dazu“ als drei Karten über die volle Breite.
- Unter 961 px eine Spalte: Bühne, Text, Produkte; das Inhaltsverzeichnis entfällt dort.
- Normale Seiten (Impressum usw.) nutzen dieselbe Struktur ohne Kernsatz und Leiste, links ausgerichtet.

Sprungziele: Das Theme gibt h2 im Beitragstext ohne eigene id eine id aus dem Text (Filter `the_content`, Priorität 30). Reine Darstellung, keine Daten.

## Folgen
- Ersetzt die Lesespalte aus Theme 0.7.0 für Beiträge und E's Wahl „Regal so breit wie der Text“.
- Das Regal am Beitragsende (`brauchichdoch/product-shelf`) steht in Beiträgen jetzt in der Seitenleiste (`brauchichdoch/article-aside`); auf Kategorieseiten bleibt es breit.
- Im Website-Editor gespeicherte Beitragsvorlagen überdecken die Dateien und müssen ggf. zurückgesetzt werden.
