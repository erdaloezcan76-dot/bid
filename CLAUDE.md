# CLAUDE.md – Dauerhafte Entwicklungsregeln für BrauchIchDoch.de

> Verbindliche Arbeitsgrundlage für jede KI-gestützte und menschliche Entwicklung in diesem Repository.
> Sie hat Vorrang vor Gewohnheiten und vor dem Chatverlauf. Änderungen nur per Pull Request.

## 1. Rollen und Entscheidungsrechte

| Rolle | Verantwortung |
|---|---|
| **Inhaber (E)** | Alle geschäftlichen, rechtlichen und strategischen Entscheidungen, Budget, Veröffentlichung, Kosten. Gibt Releases und Produktivänderungen frei. |
| **ChatGPT** | Unabhängige Prüfung von Strategie und Konzept. |
| **Claude (technische Leitung)** | Architektur, Programmierung, Tests, Dokumentation, Release-Vorbereitung. Trifft technische Entscheidungen selbst und dokumentiert sie als ADR. Bei wirtschaftlich, rechtlich oder technisch erheblichen Entscheidungen wird E eingebunden. |

### Freigabepflichtig (immer vorher fragen)
- Kostenpflichtige Dienste, Lizenzen, Abos, Domains, Hosting-Pakete.
- Jede Änderung an produktiven Systemen (Live-Server, Live-Datenbank, DNS, E-Mail-Versand an echte Nutzer).
- Öffentliches Veröffentlichen, Push auf `main` ohne PR, Aktivierung einer Partner-Integration auf der öffentlichen Seite.
- Irreversible Schritte (Massenlöschungen, Datenmigrationen auf Produktion).

### Selbstständig erlaubt
- Branches, Commits, Pull Requests, die geschützte Testumgebung, Analysen, Prototypen, Dokumentation, Tests.

## 2. Sprache
- Projektsprache **Deutsch** (Doku, Commit-Body, Issues). Code-Bezeichner, Hooks und Commit-Titel **Englisch** (`type(scope): summary`).
- Annahmen `[ANNAHME]`, offene Punkte `[OFFEN]`, Platzhalter `[PLATZHALTER]`.
- Öffentliche Texte: frech, ehrlich, per „du“. Nie irreführend, keine unbelegten Superlative.
- Zeigen statt verkaufen: kein „Kaufberatung“, „Kaufempfehlung“, „wir empfehlen“. Der Bereich heißt „Durchblick“. Regeln: `docs/redaktion/TEXTREGELN.md`.

## 3. Grundlage
- Freigegebenes Gesamtkonzept (29.11.2026) und die Entscheidungen in `docs/decisions/`.
- Tierstartklar (Repository `genesis`) ist nur Referenz und wird nie verändert. Übernommener Code wird angepasst, **nie** mit Zugangsdaten, personenbezogenen Daten oder Konfiguration.

## 4. Technische Grundregeln

### Architektur (ADR-0002)
- WordPress Core bleibt unverändert. **Theme = Darstellung**, **Plugins = Funktionen und Daten**.
- Fünf Plugins: `bid-core`, `bid-catalog`, `bid-sources`, `bid-affiliate`, `bid-advisor`, dazu das Theme `brauchichdoch`.
- Plugins laufen auch mit einem Standard-Theme. Das Theme degradiert ohne Plugins sauber.
- Kommunikation nur über Hooks, Template-Tags mit `function_exists`, Blöcke oder REST.
- **Alles, was E später selbst steuern will, ist Admin-Einstellung oder Datensatz, nie Code:** Produktwelten, Kategorien, Formate, Partner, Feeds, Suchbegriffe, Boxen, Saison, Ausschlusslisten, Intervalle, Vergütungssätze, Status, SEO.

### Amazon und Partner (ADR-0003, `docs/amazon/REGELN.md`)
- Amazon-Preise werden **nie** angezeigt, auch keine Spannen.
- Amazon-Daten und Partnerdaten sind strikt getrennt (eigene Tabellen, eigener Cache, eigene Vorlagen, keine gemischten Listen).
- Amazon-Links gehen direkt zu Amazon, kein `/go/`. Partner-Tracking-Links bleiben unverändert.
- Amazon-Daten gehen **nie** an externe KI, nie in Newsletter, Exporte, Sitemaps oder strukturierte Daten.
- Jeder Partner ist einzeln an- und abschaltbar, je Welt und je Seite. Ohne gültige Daten: Ersatzdarstellung oder Box ausblenden.
- Keine erfundenen Eigenschaften, Bewertungen, Verkaufszahlen. Begriffe wie „beliebt“ oder „neu“ nur mit Datenbeleg.

### Code-Standards
- PHP ≥ 8.3, WordPress Coding Standards (PHPCS), PHPStan Level 6, PHPUnit mit Brain Monkey.
- Präfixe: Slugs `bid-…`, Funktionen/Hooks/Optionen `bid_`, Namespace `BrauchIchDoch\<Plugin>`, REST `bid/v1`, Tabellen `{$wpdb->prefix}bid_…`.
- Textdomain je Komponente = Ordnername. Alle Ausgabetexte übersetzbar.

### Sicherheit (nicht verhandelbar)
- Eingaben bereinigen (`sanitize_*`), Ausgaben escapen (`esc_*`, `wp_kses`).
- Zustandsändernde Aktionen: Nonce + `current_user_can`. REST immer mit `permission_callback`.
- Datenbank nur über `$wpdb->prepare()` oder WP-APIs.
- **Keine Geheimnisse im Repository.** API-Schlüssel nur in `wp-config.php` oder Umgebungsvariablen.
- Datenschutz: Datensparsamkeit, keine externen Ressourcen ohne Einwilligung (Schriften lokal), Personalisierung nur lokal im Browser.

### Indexierung (ADR-0004)
- robots.txt (Crawl-Sperre) und noindex werden getrennt behandelt. Was noindex tragen soll, darf nicht per robots.txt gesperrt sein.
- Testumgebung: Zugang nur nach Anmeldung (Hostinger-Wartungsmodus plus `bid-staging-gate`) plus noindex (ADR-0004, Nachtrag 29.11.2026).

## 5. Git-Arbeitsablauf
- `main` ist immer releasefähig. Arbeit in Branches `feature/…`, `fix/…`, `docs/…`, `chore/…`, jede Änderung per PR mit grüner CI.
- Conventional Commits, SemVer je Komponente, Einträge in `CHANGELOG.md` unter `[Unreleased]`.

## 6. Definition of Done
1. `composer check` grün (PHPCS, PHPStan, PHPUnit).
2. Tests für neue Logik vorhanden.
3. Sicherheitsregeln eingehalten.
4. Doku und `CHANGELOG.md` aktualisiert.

## 7. Dokumentation
- Entscheidungen als ADR in `docs/decisions/`. Was nicht im Repository steht, gilt als nicht entschieden.
