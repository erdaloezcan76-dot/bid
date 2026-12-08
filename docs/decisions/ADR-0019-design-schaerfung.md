# ADR-0019: Design-Schärfung „frecher, kürzer, Gelb für die Redaktion“

- **Status:** vorgeschlagen (PR zur Freigabe durch E)
- **Datum:** 08.12.2026
- **Entscheider:** E („alles“ auf die acht Vorschläge der Design-Kritik vom 08.12.2026), Umsetzung Claude

## Kontext

Kritik der Live-Seite am 08.12.2026 (Desktop 1280 px, Handy 375 px, nur notwendige Cookies), Mockups unter `/mnt/project-files/design-kritik/`:

- Elegant, aber nicht frech. Die Marke lebte nur im Logo, im Fußbereich und im Sticker im Beitrag.
- Startseite rund 23.900 px am Desktop und rund 60.800 px am Handy. Dieselben Beiträge standen unter „Neue Beiträge“ und „Entdecken → Neu bei uns“.
- Das Gelb gehörte vor allem den Amazon-Anzeigen (gelbe Fläche, gelber Knopf): Werbung war lauter als Redaktion.
- Auf der Startseite 22-mal „Dies oder das?“, aber je nur einmal „Brauch ich doch!“ und „Brauch ich wirklich nicht“, obwohl es davon 216 und 81 Startbeiträge gibt. Es gab keinen Entdecken-Bereich für die beiden Markenformate.
- Titel wiederholten das Format („Dies oder das? Dies oder das? …“ mit Etikett).
- Amazon-Titel mit bis zu 200 Zeichen auf Karten.
- Im Beitrag „Heißluftfritteuse oder Backofen“ standen vier Produktquellen (kleine Box, „Dies oder das?“-Regale, Top-Liste der Kategorie, Box unter dem Text) mit Wasserkocher, Toaster und Fleischwolf.

## Entscheidung

1. **Startseite kürzer (Theme, bid-advisor).** „Frisch auf dem Tisch“ zeigt sechs Karten (davon höchstens eine Anzeige) und einen Knopf, keine Zeilenliste mehr. Entdecken-Bereiche haben die Einstellung „Zeigen“ (Vorgabe 6, BrauchIchDoch → Entdecken) und stehen auf der Startseite als Reiter (`assets/js/front.js`, ARIA-Muster „Tabs“, ohne JavaScript untereinander). „Neu bei uns“ fehlt auf der Startseite (Filter `bid_advisor_area_active`), weil „Frisch auf dem Tisch“ dieselben Beiträge zeigt. Je Bereich höchstens eine Anzeige statt bis zu drei.
2. **Gelb für die Redaktion.** Anzeigenkarten: weiß, gestrichelter Rahmen, „Anzeige“ oben, Knopf schwarz umrandet. Gilt auch für Regal-Knöpfe, das Highlight im Text und den Hinweis „Anzeige: Dieser Beitrag enthält Partnerlinks“ (grau statt gelb). Die Kennzeichnung bleibt vollständig, nur der Blickfang wechselt.
3. **Schwarzer Aufmacher (Theme).** „Brauchst du nicht. Außer, wenn doch.“ auf Schwarz, die H1 trägt weiter Marke und Thema (SEO). „Was interessiert dich?“ steht im Aufmacher statt ganz unten. Darunter das gelbe Band „Ehrlich gesagt“ mit Titel und Kernsatz der drei neuesten Beiträge aus „Brauch ich doch!“ und „Brauch ich wirklich nicht“. Die Unterzeile nennt nicht mehr nur „Mode, Outdoor und Alltag“.
4. **Fazit-Stempel (bid-core `Content\Verdict`, Theme).** Feld „Fazit-Stempel“ im Editor (Meta `bid_verdict`): „Brauch ich doch!“, „Brauch ich nicht“, „Kommt drauf an“, „Kein Stempel“ oder „Vorgabe des Formats“. Vorgabe: die Formate „Brauch ich doch!“ und „Brauch ich wirklich nicht“ wie ihr Name, „Dies oder das?“ und „Teuer oder günstig?“ = „Kommt drauf an“, alle anderen ohne Stempel. Der Stempel ist das Fazit des Textes, nie ein Test und nie aus Produktdaten. Er steht auf der Karte (oben rechts) und als Sticker im Kasten „Kurz gesagt“. Template-Tag `bid_core_verdict()`.
5. **Mehr Markenformate (bid-advisor).** Neue Entdecken-Bereiche „Brauch ich doch!“ und „Brauch ich wirklich nicht“ vorn. Gespeicherte Bereichslisten bekommen sie einmalig dazu (`Areas::upgrade()`, Option `bid_discovery_rev`); wer sie löscht, bekommt sie nicht zurück.
6. **Titel ohne doppeltes Format (Theme).** Karten, Zeilen, Aufmacher und die Beitragsüberschrift lassen den Formatnamen vorn weg, weil das Etikett ihn zeigt. Aus „A oder B“ wird wieder eine Frage. Der gespeicherte Titel (SEO-Titel, Browser-Tab, Sitemap) bleibt unverändert. Frechere Titel für die elf „Dies oder das?“-Beiträge stehen als Vorschlag in `docs/redaktion/TITEL-VORSCHLAEGE.md` und werden nur von Hand gesetzt.
7. **Kurze Amazon-Titel (bid-sources `Shelf::short_title()`).** Auf Karten, im Regal und im Highlight: Marke vorn weg (steht darüber), alles ab dem ersten Trenner „|“, „ – “ oder „ - “ weg, höchstens 60 Zeichen am Wortende mit „…“. Gekürzt, nie umformuliert. Der volle Titel steht im `title`-Attribut und auf der Amazon-Seite. Vergleichstabellen und die Amazon-Box zeigen weiter den vollen Titel. `[ANNAHME]` Kürzen für die Darstellung ist mit den Amazon-Bedingungen vereinbar, weil nichts verändert oder hinzugefügt wird; vor dem öffentlichen Start mit den Programmrichtlinien abgleichen `[OFFEN]`.
8. **Ein Regal je Beitrag (bid-sources `Amazon\Focus`).** Beiträge zeigen nur die genaueste Quelle mit Daten: erst die „Dies oder das?“-Regale, sonst das eigene Regal des Beitrags (Seitenleiste plus Highlight im Text), sonst „Passende Produkte“ der Kategorie in der Seitenleiste. Kleine Box im Text, Box unter dem Text und Top-Liste der Kategorie entfallen in Beiträgen. Kategorie- und Weltseiten bleiben unverändert. Schalter unter BrauchIchDoch → Produkte → „Weitere Regale“ (Option `bid_amazon_post_focus`, Standard an).

## Folgen

- **SEO:** H1 der Startseite enthält weiter Marke und Thema. Titel-Tags bleiben. Die Startseite verliert Links auf ältere Beiträge in der Zeilenliste; Format-, Kategorie- und Weltseiten verlinken sie weiter. Reiter-Inhalte stehen im HTML (nur ausgeblendet), Suchmaschinen sehen sie.
- **Einnahmen:** Weniger Produktflächen je Beitrag und auf der Startseite. Bewusst: Passung und Vertrauen vor Menge (Projektvorgabe „Nutzerbedarf geht vor Menge“, keine aggressive Verkaufspsychologie). Ob die Klickrate je Box steigt, zeigt die Statistik (ADR-0015) nach einigen Wochen.
- **Recht:** Werbekennzeichnung unverändert vollständig. Stempel sind redaktionelle Meinung und stehen nie neben Test-Begriffen.
- **Barrierefreiheit:** Reiter mit Tastatur (Pfeile, Pos1, Ende), Stempel mit Screenreader-Text „Fazit:“, Kontraste Schwarz/Gelb und Schwarz/Weiß.
- **Abschaltbar:** Fokus-Regel (Produkte-Seite), Zahl je Bereich und die Bereiche selbst (Entdecken-Seite), Stempel je Beitrag („Kein Stempel“).

## Verworfen

- Laufband (Ticker) mit Bewegung: Unruhe und Barrierefreiheit; stattdessen das stehende Band „Ehrlich gesagt“.
- Stempel automatisch aus Amazon-Daten: wäre ein Urteil ohne Prüfung.
- Titel in der Datenbank automatisch umschreiben: ändert URLs nicht, aber Titel-Tags und Suchtreffer; bleibt eine Redaktionsentscheidung.
