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
| Telefonnummer | nein (zweiter Kontaktweg ist das Kontaktformular) | geschützt, klickbar (`tel:`) |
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

## Schutz gegen Adresssammler

- Im HTML steht der Wert nur rückwärts (`ed.elpmaxe@ollah`). CSS (`direction: rtl; unicode-bidi: bidi-override`) zeigt ihn richtig herum. Bots, die nur den Quelltext lesen, finden keine Adresse.
- Markieren und Kopieren ist abgeschaltet.
- `assets/kontakt.js` baut daraus einen `mailto:`- bzw. `tel:`-Link mit unsichtbarem, richtig herum geschriebenem Text für Screenreader.
- Ohne JavaScript bleibt die Adresse für Menschen sichtbar und abschreibbar. Damit bleibt das Impressum „leicht erkennbar und unmittelbar erreichbar“ (§ 5 DDG). [OFFEN] Rechtliche Prüfung wie beim übrigen Impressum vor dem öffentlichen Start.
- E-Mail-Adressen, die irgendwo direkt im Text von Seiten oder Beiträgen stehen, auch als `mailto:`-Link, ersetzt der Filter `the_content` durch dieselbe geschützte Ausgabe. Ausgenommen sind Formularwerte, Skripte und Code-Blöcke.

## Grenzen

- Bots mit echtem Browser (die JavaScript ausführen) können die Adresse lesen. Das gilt für jede Lösung, bei der Menschen die Adresse anklicken können.
- Anschrift und Umsatzsteuer-ID sind bewusst normaler Text.
