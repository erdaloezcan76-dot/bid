# ADR-0012: Gestaffelte Freigabe für Suchmaschinen

| Feld | Inhalt |
|---|---|
| Status | Angenommen |
| Datum | 2026-12-06 |
| Entscheider | technische Leitung (Wunsch des Inhabers vom 06.12.2026) |

## Kontext
Zum Start liegen rund 2.176 redaktionelle Inhalte bereit (Beiträge, Durchblicke, Kollektionen in 11 Welten). Eine neue Domain, die am ersten Tag über 2.000 Seiten anbietet, wirkt auf Suchmaschinen wie massenhaft erzeugter Inhalt. Google crawlt eine junge Domain ohnehin langsam; was es nicht prüfen kann, landet als „Gefunden – zurzeit nicht indexiert“. Die Inhalte sollen deshalb in Chargen freigegeben werden, die wichtigsten zuerst.

## Optionen
1. **Nur aus der Sitemap lassen.** Reicht nicht: Google findet die Seiten über interne Links trotzdem und indexiert sie ungesteuert.
2. **robots.txt-Sperre.** Falsch: Gesperrte Seiten werden nicht gecrawlt, können aber ohne Inhalt als nackte Adresse im Index landen. Zudem sähe Google ein späteres noindex nie (ADR-0004).
3. **Inhalte erst nach und nach veröffentlichen (Entwurf).** Würde interne Links, Regale und Welt-Übersichten für Besucher zerreißen.
4. **noindex, follow und nicht in der Sitemap, je Charge freigeben.** Besucher sehen alles, Links bleiben verfolgbar, Google indexiert nur Freigegebenes.

## Entscheidung
Option 4, Modul `Seo\Rollout` in bid-catalog, Admin-Seite BrauchIchDoch → Google-Freigabe.
- Betroffen sind nur Beiträge, Durchblicke und Kollektionen. Startseite, Seiten, Welten und Kategorien sind immer freigegeben; sie bilden das Gerüst, über das Google die Chargen findet.
- Nicht freigegeben: `noindex, follow` im Kopf, nicht in der Sitemap. Freigabe = Post-Meta `bid_released` (Zeitpunkt, UTC).
- Charge: stündliche Prüfung per WP-Cron, nur in der Produktion. Die erste Charge sofort nach dem Livegang, danach nach dem eingestellten Abstand. Standard **200 Inhalte alle 3 Tage** (rund 11 Chargen, etwa 5 Wochen für den Startbestand). Menge 10–1.000, Abstand 1–30 Tage.
- Sitemap: Freigegebene erscheinen mit `lastmod` = Freigabezeitpunkt (falls später als die letzte Änderung), damit Google die neuen Einträge erkennt.
- Schalter: Staffelung an/aus (aus = alles sofort indexierbar), Automatik an/aus (aus = nur von Hand), Knopf „Jetzt freigeben“, „Alle Freigaben zurücknehmen“ (nur vor dem Livegang).
- Je Inhalt im Editor (Kasten „Google-Freigabe“): automatisch, in der nächsten Charge zuerst, sofort freigeben, zurückhalten; Freigabe zurücknehmen.
- Ausgenommen: Inhalte mit noindex von Hand, zu kurze Inhalte (`bid_thin`) und Inhalte unveröffentlichter Welten.
- Fortschritt sichtbar: freigegeben/gesamt, Warteschlange, nächste Charge, Vorschau der nächsten 30 mit Punkten, Verlauf der letzten 30 Chargen.

### Rangfolge
1. Von Hand vorgezogene Inhalte, nach Punkten.
2. Danach reihum je Welt in Menüreihenfolge (jede Charge deckt alle Welten ab; Inhalte ohne Welt am Ende jeder Runde), innerhalb der Welt nach Punkten, bei Gleichstand ältere zuerst.

Punkte (`Rollout::score()`):
| Merkmal | Punkte |
|---|---|
| Durchblick / Kollektion / Beitrag | 30 / 20 / 10 |
| je interner Link von einem anderen Inhalt | 3, höchstens 30 |
| je 150 Wörter Text | 1, höchstens 15 |
| hat häufige Fragen | 5 |

Durchblicke zuerst, weil sie die Säulenseiten eines Themas sind und in die Beiträge verlinken. Viel verlinkte Inhalte zuerst, weil sie innerhalb des eigenen Themenclusters als wichtig gelten. Der Filter `bid_rollout_score` erlaubt später weitere Signale.

## Begründung
noindex, follow ist der einzige Weg, der Google die Indexierung zuverlässig verwehrt und trotzdem Besucher und interne Links unberührt lässt. Die Sitemap allein steuert nur, was Google zuerst anschaut, nicht was es indexiert.

Google nimmt Sitemap-Pings seit 2023 nicht mehr an. Eingereicht wird die Sitemap einmal in der Google Search Console (`/wp-sitemap.xml`); Google liest sie danach selbst regelmäßig und erkennt neue Einträge über `lastmod`. Die Indexing API ist nur für Stellenanzeigen und Livestreams erlaubt und wird nicht genutzt.

## Folgen
- Auf der Testseite ändert sich nichts Sichtbares: Sie trägt ohnehin überall noindex und hat keine Sitemap (ADR-0004). Automatische Chargen starten erst in der Produktion.
- Neue Inhalte nach dem Start reihen sich in die Warteschlange ein. Wichtige neue Inhalte im Editor auf „Sofort freigeben“ stellen.
- [OFFEN] Suchnachfrage je Inhalt (z. B. aus der Search Console oder Keyword-Listen) als weiteres Signal über `bid_rollout_score`, sobald Daten vorliegen.
- Nach jeder Charge feuert `bid_rollout_released` (z. B. für das Leeren eines Seiten-Caches, ADR-0009).
- In der Search Console die Berichte „Seiten“ und „Sitemaps“ beobachten. Steigt „Gecrawlt – zurzeit nicht indexiert“ stark, Abstand vergrößern statt Menge erhöhen.
