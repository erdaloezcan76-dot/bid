# Prüfung gegen die Abmahn-Checkliste

Stand 29.11.2026. Grundlage: Abmahn-Checkliste für Webseiten (aus Tierstartklar übernommen, Stand 29.11.2026), von E am 29.11.2026 vorgegeben. Geprüft wurden Theme `brauchichdoch` und die Plugins `bid-core`, `bid-catalog`, `bid-sources`, `bid-affiliate`, `bid-advisor` auf dem Stand von `main` (8c84d84) plus die Änderungen dieses Pull Requests.

**Keine Rechtsberatung.** Das ist eine technische Prüfung mit ehrlicher Einschätzung. Vor dem öffentlichen Start bleibt eine rechtliche Prüfung von Impressum, Datenschutzerklärung und Partnerbedingungen nötig (siehe „Offen für E“).

Legende: ✅ erfüllt · 🔧 in diesem PR behoben · ⚠️ offen · ➖ trifft nicht zu

## 1. Werbekennzeichnung

| Punkt | Stand | Umsetzung |
|---|---|---|
| Partnerlink im Fließtext trägt sichtbar „Anzeige“ direkt am Link | 🔧 | Vorher nur Sternchen und Hinweis am Seitenende. Jetzt setzt bid-affiliate hinter jeden Partnerlink im Inhalt `Anzeige` (`Domain\Disclosure`). Erkannt an `rel="sponsored"`, `data-bid-partner` oder an bekannten Partner-Domains (Amazon, amzn.to, Awin, ADCELL, CJ, TradeTracker, Tradedoubler; erweiterbar über den Filter `bid_affiliate_link_hosts`). Funktioniert auch mit einem Standard-Theme. |
| Produktboxen, Banner, Vergleichsknöpfe mit „Anzeige“ | 🔧 | Amazon-Box und Partner-Box tragen oben „Anzeige“. Das Regal „Passende Produkte“ hatte es schon. Das Sternchen an den Knöpfen entfällt, weil es ohne „Anzeige“ nicht reicht und mit „Anzeige“ überflüssig ist. Banner gibt es nicht. |
| Hinweis über Inhalten mit Partnerlinks | 🔧 | Galt nur für Beiträge, jetzt für alle Inhaltstypen (Durchblick, Kollektionen, Seiten). |
| Tabellen: Erklärung direkt über der Tabelle | ➖ | Es gibt keine Vergleichstabellen mit Partnerlinks. Bei einer künftigen Tabelle gilt: Hinweis direkt darüber. |
| Technisch `rel="sponsored"` | ✅ 🔧 | Alle Boxen und Regale hatten es. Neu: Partnerlinks im Fließtext bekommen es automatisch ergänzt, auch wenn es beim Einfügen vergessen wurde. |
| Amazon-Pflichtsatz wörtlich | ✅ 🔧 | Im Fuß, sobald Amazon als Partner eingeschaltet ist (Theme-Muster `disclosure`). Neu: mit einem Standard-Theme setzt bid-affiliate den Hinweis selbst. Auf der Seite „Werbung und Partnerlinks“ steht er ebenfalls. |
| Vergleichsrechner: tatsächliche Zieladresse und beide Rollen | ➖ | Keine Vergleichsrechner eingebunden. Bei späterer Einbindung den Punkt vorher umsetzen. |
| Nur Tippgeber, keine Versicherungsberatung | ➖ | Keine Versicherungen, keine Tarifempfehlungen nach persönlichen Angaben. |

## 2. Gesundheits- und andere sensible Angaben

| Punkt | Stand | Umsetzung |
|---|---|---|
| Antworten aus Rechnern/Quizzen nicht in URL, teilbare Links oder Statistik | ✅ | Es gibt keine Quizze. Die einzige Auswahl („Was interessiert dich?“) speichert nur Welt-Schlüssel im Browser und sendet nichts. |
| Referrer auf Ergebnis- und Suchseiten begrenzen | 🔧 | bid-core setzt für alle Seiten `Referrer-Policy: strict-origin-when-cross-origin` (Kopfzeile plus Meta-Tag). Shops und Bildserver sehen nur die Domain, keine Suchbegriffe (`?s=`) oder Parameter. |
| Eingehende Referrer vor der Statistik bereinigen | ✅ | Die einzige Statistik (Klickzählung) speichert keine Referrer, nur Tag, Inhalts-ID, Partner, Anzahl. |
| Zugriffsprotokolle beim Hoster prüfen und im Datenschutz nennen | ⚠️ | Im Datenschutz-Entwurf jetzt genannt, mit Platzhalter. **E:** bei Hostinger klären, ob die Protokolle volle Adressen mit Parametern speichern und wie lange. |

## 3. Statistik und Cookies

| Punkt | Stand | Umsetzung |
|---|---|---|
| Jede Messung erst nach aktiver Einwilligung „Statistik“ | 🔧 | Die cookielose Klickzählung (ADR-0007) lief vorher ohne Einwilligung. Entscheidung E (29.11.2026): nur nach Einwilligung. Neuer Banner in bid-core, Klickskript sendet nur nach „Statistik erlauben“. Andere Messungen gibt es nicht (keine Lesezeit, kein Scrollen, kein Analysedienst). |
| „Nur notwendige“ und Widerruf stoppen sofort | 🔧 | Die Einwilligung wird vor jedem Klick neu geprüft. Bei Widerruf lädt die Seite neu. Laufende Übertragungen gibt es nicht (ein Klick ist ein einzelner `sendBeacon`). |
| Test mit frischem Browser in vier Zuständen | 🔧 | Am 29.11.2026 automatisiert (Chromium, Playwright) mit den echten Skripten geprüft: vor Zustimmung Banner sichtbar, 0 Übertragungen; nach Ablehnung 0; nach Zustimmung 1 je Klick; nach Widerruf 0; veraltete Version fragt neu. **Auf der Testseite nach dem Hochladen einmal von Hand wiederholen.** |
| Keine zweite versteckte Abmeldung nötig | ✅ | Ein Schalter für alles. Widerruf über „Datenschutz-Einstellungen“ im Fuß und `[bid_einwilligung]` auf der Datenschutzseite. |
| Externe Produktbilder | ✅ | Erst nach Einwilligung im Banner (Stufe „Produktbilder“, einzeln wählbar, ohne Vorauswahl, „Nur notwendige“ gleichwertig) oder einzeln per Klick („Bild laden“). Widerruf auf der Datenschutzseite und über „Datenschutz-Einstellungen“ im Fuß. Entscheidung von E am 05.12.2026: Bilder nach Einwilligung sofort laden. |

## 4. Impressum

| Punkt | Stand | Umsetzung |
|---|---|---|
| Angaben nach § 5 DDG | 🔧 ⚠️ | Nachtrag 05.12.2026: Eingabemaske „BrauchIchDoch → Impressum“ (Daten nur in der Datenbank, nie im Repository). Impressum und Datenschutz holen die Angaben per `[bid_kontakt]`, Name, E-Mail und Telefon sind gegen Adresssammler geschützt (siehe `docs/recht/KONTAKTDATEN.md`). **E:** Angaben selbst in der Maske eintragen, nicht im Chat. Entwürfe mit altem Platzhalter: Knopf „Angaben in Impressum und Datenschutz einsetzen“ in der Maske. Generator für Rechtstexte unter „BrauchIchDoch → Rechtstexte“. |
| Zweiter schneller Kontaktweg (Telefon oder Kontaktformular, Testnachricht) | ⚠️ | Nachtrag 05.12.2026: E will kein Kontaktformular im Impressum; es ist entfernt. **E:** Telefonnummer in der Maske eintragen, sonst fehlt der zweite Kontaktweg. Vorher, 02.12.2026: Kontaktformular `[bid_kontaktformular]` aus Tierstartklar übernommen und im Impressum-Entwurf eingebaut. Ohne JavaScript, ohne Fremddienst, keine Speicherung in der Datenbank, Spamschutz per verstecktem Feld, signiertem Zeitstempel und höchstens drei Nachrichten pro Stunde. Empfänger ist seit 05.12.2026 die E-Mail-Adresse aus der Impressum-Maske, ohne sie die Administrator-E-Mail (Filter `bid_contact_inbox`). |
| Fremde Telefonnummern trennen | ➖ | Keine fremden Nummern auf der Seite. |
| Impressum und Datenschutz erreichbar | ⚠️ | Beide Seiten sind Entwürfe. Der Fuß zeigt sie automatisch, sobald sie veröffentlicht sind. Vor dem öffentlichen Start veröffentlichen. |

## 5. Ehrliche Aussagen

| Punkt | Stand | Umsetzung |
|---|---|---|
| Keine Sätze wie „nichts wird gespeichert“ | 🔧 | Datenschutz-Entwurf sagte „keine IP-Adressen gespeichert“ zur Klickzählung, obwohl der Server jeden Aufruf protokolliert. Jetzt: Die Zählung selbst speichert keine IP, der Aufruf landet aber im Server-Protokoll. |
| Keine Versprechen auf fehlende Funktionen | 🔧 | „Beiträge mit Partnerlinks tragen oben einen Hinweis ‚Anzeige‘“ stimmte nur für Beiträge, jetzt für alle Inhalte. „Eigener Bereich für Dinge, die du nicht brauchst“ gibt es (Format „Brauch ich wirklich nicht“). |
| Keine Prüf- oder Test-Behauptungen ohne Test | ✅ | Startinhalte geprüft: keine Testsiege, Bewertungen oder „getestet“. „So arbeiten wir“ sagt ausdrücklich, dass Selbstausprobiertes gekennzeichnet wird. Hinweis: Beim Format „Was taugt das?“ darauf achten, dass es nach Einordnung klingt, nicht nach Test. |
| Gesundheits- und Rechtstexte vorsichtig | ✅ | Beauty- und Alltagsbeiträge formulieren vorsichtig („in der Regel“, „kann“). Keine Diagnosen oder Dosen. |
| Regal-Untertitel | 🔧 | Das Regal sagte „Ausgesucht zu …“, obwohl ein Teil automatisch per Suchbegriff kommt. Jetzt: „Passend zu …“. |

## 6. Testdaten

| Punkt | Stand | Umsetzung |
|---|---|---|
| Beispiel-Shops, Testprodukte, Platzhalter vor dem Start löschen | ✅ ⚠️ | Im Code keine Testshops oder Testprodukte, nur Beispielnamen in Kommentaren und Doku (`awin-beispielshop`). Bei Aktivierung entstehen Amazon und Awin als **ausgeschaltete** Partner. **Vor dem Start:** `[PLATZHALTER` auf allen Seiten suchen, Startinhalte prüfen, das mu-plugin `bid-staging-gate` entfernen. |

## 7. Verzeichnisse mit fremden Daten

➖ Trifft nicht zu. Es gibt kein Verzeichnis mit Betrieben oder Personen und keine OpenStreetMap-Daten.

## 8. Laufend

- Bei jeder neuen Funktion diese Datei durchgehen: Werbehinweis („Anzeige“ am Link), Einwilligung (neue Messung meldet eine Stufe über `bid_consent_categories` an), Datenschutz-Entwurf, Impressum.
- Neue Partnernetzwerke mit eigenen Tracking-Domains im Filter `bid_affiliate_link_hosts` oder in `Disclosure::HOSTS` ergänzen.
- Vor dem öffentlichen Start von außen prüfen lassen und Funde sofort beheben.

## Offen für E

1. Impressumsdaten nach § 5 DDG in der Maske „BrauchIchDoch → Impressum“ eintragen, dazu eine Telefonnummer als zweiten Kontaktweg (kein Kontaktformular mehr).
2. Bei Hostinger erfragen: Speichern die Zugriffsprotokolle volle Adressen mit Parametern, und wie lange?
3. Datenschutzerklärung rechtlich prüfen lassen (inklusive Einwilligung ohne Server-Protokoll, ADR-0007 Nachtrag).
4. Die vier Seitenentwürfe auf der Testseite haben noch den alten Text. Nachtrag 02.12.2026: unter BrauchIchDoch → Startinhalte gibt es den Knopf „Seitenentwürfe aktualisieren“. Er ersetzt nur unveröffentlichte Entwürfe, die niemand von Hand bearbeitet hat.
5. Nach dem Hochladen den Banner auf der Testseite von Hand durchklicken (abgemeldet, privates Fenster).
