# Anbieterangaben und Schutz von Kontaktdaten

Stand: 05.12.2026. Technik aus Tierstartklar (`tierportal-core/src/Legal/Contact.php`) übernommen, ohne Daten und Konfiguration.

## Wo E die Angaben einträgt

WordPress-Admin → **BrauchIchDoch → Impressum**. Felder:

| Feld | Pflicht | Ausgabe |
|---|---|---|
| Vor- und Nachname (oder Firma mit Rechtsform) | ja | geschützt |
| Straße und Hausnummer | ja | normaler Text |
| PLZ und Ort | ja | normaler Text |
| Land | nein | normaler Text |
| E-Mail-Adresse | ja | geschützt, klickbar (`mailto:`) |
| Telefonnummer | empfohlen (kein Kontaktformular, also zweiter schneller Kontaktweg) | geschützt, klickbar (`tel:`) |
| Umsatzsteuer-ID | nein | normaler Text, nur mit Wert |
| Verantwortlich nach § 18 Abs. 2 MStV | nein, sonst Name oben | geschützt |
| Anschrift der verantwortlichen Person | nein, sonst „Anschrift wie oben“ | normaler Text |

Die Angaben liegen nur in der Datenbank (Option `bid_contact`), nie im Repository, nicht in der REST-API. Fehlt eine Pflichtangabe, zeigt der Admin einen Hinweis mit Link zur Maske. Die Maske meldet auch, ob die Seiten Impressum und Datenschutz die Angaben schon per Kurzcode übernehmen.

## Kurzcode

`[bid_kontakt feld="name|email|telefon|strasse|ort|land|anschrift|ustid|mstv" vor="Telefon: " form="zeile"]`

- `vor` erscheint nur, wenn das Feld einen Wert hat (keine leere Zeile „Telefon:“).
- `anschrift` gibt Straße, Ort und Land untereinander aus, mit `form="zeile"` durch Komma getrennt.
- `mstv` gibt die verantwortliche Person mit Anschrift oder „Anschrift wie oben“ aus.

Die Seitenvorlagen in `plugins/bid-core/data/pages.json` nutzen den Kurzcode. Unveränderte Entwürfe bringt „BrauchIchDoch → Startinhalte → Seitenentwürfe aktualisieren“ auf den neuen Stand. Bearbeitete Seiten bleiben dabei unberührt. Für sie gibt es in der Maske den Knopf „Angaben in Impressum und Datenschutz einsetzen“: Er ersetzt die alten Platzhalter durch die Kurzcodes oder setzt den Anbieterblock an den Anfang (Impressum) bzw. hinter die Überschrift „Verantwortlich“ (Datenschutz). Der übrige Text bleibt, die alte Fassung liegt in den Revisionen.

## Kein Kontaktformular

Entscheidung E (05.12.2026): Das Impressum bekommt kein Kontaktformular. Vorlage, Knopf „Angaben einsetzen“ und Generator nehmen `[bid_kontaktformular]` heraus. [OFFEN] Ohne Formular fehlt ein zweiter schneller Kontaktweg neben der E-Mail, wenn keine Telefonnummer eingetragen ist; die Maske weist darauf hin.

## Rechtstexte-Generator

WordPress-Admin → **BrauchIchDoch → Rechtstexte** (`plugins/bid-core/src/Legal/Generator.php`).

1. Prompt kopieren. Er enthält Regeln (nur Kurzcodes für persönliche Angaben, nichts erfinden, `[OFFEN: …]` markieren, du-Ansprache, Blockmarkup), Fakten zur Website und die bisherigen Texte von Impressum und Datenschutz.
2. In eine KI nach Wahl einfügen. Es wird nichts automatisch an eine KI geschickt.
3. Die JSON-Antwort `{"impressum": "…", "datenschutz": "…", "offen": […]}` einfügen. Beide Seiten werden ersetzt, ihr Status bleibt, die alte Fassung liegt in den Revisionen.

Schutz der persönlichen Daten:
- Vor dem Einbau in den Prompt werden alle Werte aus der Impressum-Maske durch ihre Kurzcodes ersetzt, übrige E-Mail-Adressen durch `[E-MAIL ENTFERNT]` und Telefonnummern durch `[TELEFON ENTFERNT]`.
- Beim Einfügen werden echte Werte aus der Maske wieder zu Kurzcodes. Fehlen im Impressum Name, Anschrift oder E-Mail als Kurzcode oder in der Datenschutzerklärung jeder Kurzcode, wird die Seite nicht gespeichert.
- Fakten liefern die Plugins über den Filter `bid_legal_facts` (Liste ganzer Sätze). Nie persönliche Daten, Zugangsdaten oder Amazon-Produktdaten (CLAUDE.md: Amazon-Daten nie an externe KI).

## Schutz gegen Adresssammler

- Im HTML steht der Wert nur rückwärts (`ed.elpmaxe@ollah`). CSS (`direction: rtl; unicode-bidi: bidi-override`) zeigt ihn richtig herum. Bots, die nur den Quelltext lesen, finden keine Adresse.
- Markieren und Kopieren ist abgeschaltet.
- `assets/kontakt.js` baut daraus einen `mailto:`- bzw. `tel:`-Link mit unsichtbarem, richtig herum geschriebenem Text für Screenreader.
- Ohne JavaScript bleibt die Adresse für Menschen sichtbar und abschreibbar. Damit bleibt das Impressum „leicht erkennbar und unmittelbar erreichbar“ (§ 5 DDG). [OFFEN] Rechtliche Prüfung wie beim übrigen Impressum vor dem öffentlichen Start.
- E-Mail-Adressen, die irgendwo direkt im Text von Seiten oder Beiträgen stehen, auch als `mailto:`-Link, ersetzt der Filter `the_content` durch dieselbe geschützte Ausgabe. Ausgenommen sind Formularwerte, Skripte und Code-Blöcke.
- Seit 06.12.2026 gilt das auch für Name (und MStV-Name) und Telefonnummer aus der Maske: Stehen sie als Klartext in einer Seite, etwa aus dem Rechtstexte-Generator oder von Hand getippt, gibt `the_content` sie geschützt aus. Der Knopf „Angaben einsetzen“ macht daraus dauerhaft Kurzcodes. Andere Schreibweisen (z. B. Telefonnummer mit anderen Leerzeichen) erkennt der Filter nicht, dann den Kurzcode verwenden.
- Feeds nennen als Autor den Namen der Website, oEmbed-Antworten haben keinen Autorennamen, Autorenseiten leiten zur Startseite, `/wp/v2/users` ist ohne Anmeldung gesperrt (`Privacy\Hardening`).

## Grenzen

- Bots mit echtem Browser (die JavaScript ausführen) können die Adresse lesen. Das gilt für jede Lösung, bei der Menschen die Adresse anklicken können.
- Anschrift und Umsatzsteuer-ID sind bewusst normaler Text.
