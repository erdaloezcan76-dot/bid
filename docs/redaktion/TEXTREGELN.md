# Textregeln für alle öffentlichen Texte

Stand 05.12.2026. Gilt für Beiträge, Durchblick-Seiten, Kollektionen, Seiten, Theme-Texte und Admin-Vorgaben, die öffentlich erscheinen. Ergänzt CLAUDE.md Abschnitt 2 und `docs/amazon/REGELN.md`.

**Ton:** frech, ehrlich, per „du“. Frech heißt Witz und klare Meinung zur *Einordnung*, nicht steile Behauptungen über *Produkte*.

## Nie

- **Erfundene Erfahrung.** Kein „bei uns liegt eine im Flur“, „wir nutzen seit Jahren“, „hat uns überzeugt“, solange es niemand wirklich ausprobiert hat. Wurde etwas ausprobiert, steht das ausdrücklich dabei (wer, wie lange, wofür).
- **Test-Eindruck ohne Test.** Kein „getestet“, „im Test“, „Testsieger“, „Testurteil“, „Vergleichssieger“, keine Noten, Sterne oder Punktzahlen.
- **Beliebtheit ohne Beleg.** „Bestseller“, „beliebt“, „meistverkauft“, „Kundenliebling“ nur mit Datenbeleg (ADR-0003). Sonst „Passende Produkte“.
- **Heilversprechen und Wirkgarantien.** Kein „bewiesen“, „klinisch“, „garantiert“, „100 %“. Bei Beauty und Gesundheit: „kann“, „in der Regel“, „viele empfinden“.
- **Amazon-Preise** und Preisspannen.
- **Interner Baustand im Text.** Kein „Produkte ergänzen wir, sobald …“, „bald“, „demnächst“.
- **Kopierte Händler- oder Herstellertexte.**

## Lieber so

| Statt | Besser |
|---|---|
| „Meistens liegt es an …“, „fast immer“ | „Oft liegt es an …“ |
| „hält deutlich länger“ | „kann deutlich länger halten“ |
| „Wir haben uns X angeschaut“ (klingt nach Prüfung) | „Wir ordnen X ein“ |
| „Das beste Produkt für …“ | „Worauf es bei … ankommt“ |
| „Das brauchst du!“ als Tatsache | „Brauchst du das? Wenn …, wahrscheinlich doch.“ |

Faustregel: Jede Aussage über ein Produkt muss aus Herstellerangaben, allgemein bekanntem Wissen oder einer belegten Quelle stammen. Was nur Meinung ist, klingt auch so.

## Zeigen statt verkaufen (Entscheidung des Inhabers, 05.12.2026)

Brauch ich doch! ist **kein Shop und keine Beratungsstelle**. Wir verkaufen nichts, wir zeigen, was es gibt, was cool ist und was man wirklich braucht, und erklären, wofür etwas taugt. Entscheiden tut der Leser. Der Ton ist jung und locker, passend zum Logo „Brauch ich ~~nicht~~ doch!“.

| Nicht mehr | Stattdessen |
|---|---|
| „Kaufberatung“ (Bereich, Menü, Titel, Admin) | **„Durchblick“** |
| „Ratgeber“ | „Durchblick“, „Ideen“ oder einfach weglassen |
| „Unsere Empfehlung“, „Wir empfehlen“, „Empfehlung der Redaktion“ | „Kann sich lohnen, wenn …“, „Spannend für alle, die …“ |
| „Kaufempfehlung“, „Jetzt kaufen“, „Sofort zuschlagen“ | „Bei Amazon ansehen“, „Bei [Partner] ansehen“ |
| „Wanderschuhe kaufen: …“ (Titel) | „Wanderschuhe: was wirklich zählt und was nicht“ |
| „Lass dich beraten“ | „Lass dir im Laden die Passform zeigen“ |
| „Ehrliche Kaufberatung für den Alltag“ | „Kein Shop. Keine Kasse. Nur Durchblick.“ |

Erlaubt bleibt, was dem Leser praktisch hilft: „Worauf du beim Kauf achten kannst“, „Für wen sich das lohnt“, Tipps zu Passform, Pflege und Material. Das ist Information, kein Verkaufsdruck.

**Was die Umbenennung nicht ändert (ehrlicher Hinweis, keine Rechtsberatung):**
- Die **Werbekennzeichnung bleibt**. Partnerlinks, Boxen und Regale tragen weiter „Anzeige“, Beiträge mit Partnerlinks den Hinweis oben. Ob ein Text „Beratung“ heißt oder „Durchblick“, ist für die Kennzeichnungspflicht egal: Entscheidend ist, dass wir an Klicks und Käufen verdienen.
- **Falsche Tatsachenaussagen** über Produkte bleiben angreifbar, egal wie der Bereich heißt. Deshalb gilt die „Nie“-Liste oben weiter vollständig.
- „Wir verkaufen nichts“ ist wahr, darf aber nie so klingen, als hätten wir kein Geld im Spiel. Wo „Wir verkaufen nichts“ steht, ist der Partnerlink-Hinweis nicht weit (Seite „So arbeiten wir“, Abschnitt „Wie wir Geld verdienen“).

Technik: Der interne Schlüssel `bid_guide` bleibt. Alte Adressen `/kaufberatung/…` leiten per 301 auf `/durchblick/…` (ADR-0005, Nachtrag). Die Veröffentlichungsprüfung warnt bei „Kaufberatung“, „Kaufempfehlung“, „wir empfehlen“, „unsere Empfehlung“, „Empfehlung der Redaktion“, „jetzt kaufen“ und „sofort zuschlagen“.

## Prüfmechanik

**Amazon-Titel:** Amazon-Texte werden nie umgeschrieben. Auf Karten werden lange Titel nur gekürzt (Marke vorn weg, ab „|“ oder Gedankenstrich weg, höchstens 60 Zeichen mit „…“, ADR-0019); der volle Titel bleibt im title-Attribut. Produkte, deren Titel oder Merkmale mit „Testsieger“, „Warentest“, „Nr. 1“, „Bestseller“, „risikofrei“ und Ähnlichem werben, blendet bid-sources komplett aus (`Amazon\Claims`, Liste unter BrauchIchDoch → Produkte, Abschnitt 5). „dermatologisch getestet“ steht bewusst nicht auf der Standardliste (Herstellerangabe, kein Test von uns); bei Bedarf dort ergänzen.

0. **Skript über alle Startinhalte:** `python3 scripts/check-claims.py` (mit `--alle` auch weiche Funde zum Gegenlesen). Harte Funde (Test-Eindruck, erfundene Erfahrung, Beliebtheit ohne Beleg, Preise, Kaufdruck, „Kaufberatung“/„wir empfehlen“) beenden mit Fehlercode. Vor jedem PR mit neuen Texten laufen lassen. Stand 06.12.2026: 0 harte Funde in 2.176 Startinhalten, Seitentexten und FAQs.

1. **Automatisch beim Speichern:** bid-catalog prüft jeden Inhalt (Kasten „Veröffentlichungsprüfung“ rechts im Editor) und warnt bei Begriffen aus der Liste unter BrauchIchDoch → Prüfung (Standard seit 05.12.2026 erweitert um „getestet“, „im Test“, „Testurteil“, „Vergleichssieger“, „Preis-Leistungs-Sieger“, „Kundenliebling“, „haben wir ausprobiert“, „unsere Erfahrung“, „bewiesen“, „klinisch“, „zertifiziert“, „100 %“, ebenfalls 05.12. um die Kauf- und Empfehlungswörter aus „Zeigen statt verkaufen“). Ist die Liste im Admin schon einmal gespeichert worden, gelten die gespeicherten Begriffe: dann die neuen dort von Hand ergänzen.
2. **Von Hand vor dem Veröffentlichen:** die „Nie“-Liste oben einmal durchgehen, vor allem „wir“-Sätze (erfundene Erfahrung) und Mengenwörter („immer“, „nie“, „meistens“).
3. **Monatlich:** Stichprobe von fünf Inhalten gegen diese Datei und `docs/recht/ABMAHN-PRUEFUNG.md`.
