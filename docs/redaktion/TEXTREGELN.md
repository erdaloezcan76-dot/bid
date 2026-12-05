# Textregeln für alle öffentlichen Texte

Stand 05.12.2026. Gilt für Beiträge, Kaufberatungen, Kollektionen, Seiten, Theme-Texte und Admin-Vorgaben, die öffentlich erscheinen. Ergänzt CLAUDE.md Abschnitt 2 und `docs/amazon/REGELN.md`.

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

## Prüfmechanik

1. **Automatisch beim Speichern:** bid-catalog prüft jeden Inhalt (Kasten „Veröffentlichungsprüfung“ rechts im Editor) und warnt bei Begriffen aus der Liste unter BrauchIchDoch → Prüfung (Standard seit 05.12.2026 erweitert um „getestet“, „im Test“, „Testurteil“, „Vergleichssieger“, „Preis-Leistungs-Sieger“, „Kundenliebling“, „haben wir ausprobiert“, „unsere Erfahrung“, „bewiesen“, „klinisch“, „zertifiziert“, „100 %“). Ist die Liste im Admin schon einmal gespeichert worden, gelten die gespeicherten Begriffe: dann die neuen dort von Hand ergänzen.
2. **Von Hand vor dem Veröffentlichen:** die „Nie“-Liste oben einmal durchgehen, vor allem „wir“-Sätze (erfundene Erfahrung) und Mengenwörter („immer“, „nie“, „meistens“).
3. **Monatlich:** Stichprobe von fünf Inhalten gegen diese Datei und `docs/recht/ABMAHN-PRUEFUNG.md`.
