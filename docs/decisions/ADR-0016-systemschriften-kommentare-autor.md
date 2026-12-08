# ADR-0016: Systemschriften, keine Kommentare, keine Avatare, neutraler Autorname

- **Status:** angenommen
- **Datum:** 06.12.2026
- **Entscheider:** E (Vorgabe „sehr wichtig“: Kommentarfunktion komplett aus, Avatare weg, Google Fonts weg, nur Roboto und auf dem iPhone San Francisco, ohne selbst zu hosten; Autor soll „Brauch ich doch! Redaktion“ heißen, der Admin darf nicht auffindbar sein), Umsetzung Claude

## Kontext

- Das Theme lieferte zwei variable Webfonts selbst aus (Archivo für Überschriften, Inter für Text, je eine WOFF2-Datei). Keine Fremdserver, aber zusätzliche Ladezeit und Dateien. E will gar keine Schriftdateien mehr.
- Kommentare waren nur „geschlossen“ (`comments_open` false). Admin-Menüs, Spalten, Diskussionsoptionen, Kommentar-Feeds, REST-Routen und Blöcke gab es weiter.
- Avatare: nur `show_avatars` aus.
- Der Login `brauchichdoch-admin` stand als Autorname im Admin und konnte über Adressname (`/author/…`, `?author=1` mit Weiterleitung), CSS-Klassen und Anmeldefehler sichtbar werden. Tierstartklar hat dafür `UserPrivacy`.

## Entscheidung

### Schriften (`theme.json`, bid-core `Privacy\Webfonts`)
- Beide Schriftfamilien (Slugs `display` und `body` bleiben, damit CSS und Inhalte weiter passen) nutzen den Systemstapel
  `-apple-system, BlinkMacSystemFont, "SF Pro Text", "SF Pro Display", Roboto, system-ui, "Segoe UI", "Helvetica Neue", Helvetica, Arial, sans-serif`.
  iPhone, iPad und Mac zeigen San Francisco, Android Roboto, Windows Segoe UI (oder Roboto, falls installiert).
- `theme/brauchichdoch/assets/fonts` ist gelöscht, `fontFace` entfällt.
- bid-core sperrt zusätzlich: Schriftbibliothek von WordPress (Sammlung „Google Fonts“, Installieren im Website-Editor), Ausgabe von `@font-face` durch WordPress, Stylesheets und Ressourcen-Hinweise zu Schriftdiensten (fonts.googleapis.com, fonts.gstatic.com, fonts.bunny.net, Typekit, Font Awesome CDN, fonts.net). Filter `bid_no_webfonts`.
- Ausnahme ohne Browserbezug: Die Vorschaubilder (ADR-0011) zeichnet der Server mit GD aus TTF-Dateien in `bid-catalog/assets/fonts`. Diese Dateien gehen nie an Browser.

### Kommentare und Avatare (bid-core `Privacy\Discussion`)
Kommentare und Pingbacks zu; keine Unterstützung „comments“/„trackbacks“ bei allen Inhaltstypen (Kasten „Diskussion“ und Kommentarspalte entfallen); Diskussionsoptionen fest „geschlossen“; Menüs „Kommentare“ und „Einstellungen → Diskussion“, Werkzeugleisten-Zähler, Dashboard-Kasten und Widget entfernt, direkte Aufrufe ins Dashboard; kein Kommentar-Feed (301 zur Startseite), kein `X-Pingback`, `wp-comments-post.php` 403; REST `/wp/v2/comments` und XML-RPC-Kommentar-/Pingback-Methoden entfernt; Kommentar-Blöcke und `core/avatar` serverseitig und im Editor abgemeldet; `get_avatar()` leer, Avatar-Adressen leer. Filter `bid_disable_comments`.

### Autorname (bid-core `Privacy\UserPrivacy`, aus Tierstartklar übernommen)
- Öffentlicher Name und Spitzname, die den Anmeldenamen enthalten oder leer sind, werden einmalig zu „Brauch ich doch! Redaktion“ (Filter `bid_public_author_name`). Neue Konten ebenso beim Anlegen.
- Adressname (`user_nicename`) wird neutral (`autor-<Prüfsumme>`), nicht mehr aus dem Login abgeleitet.
- Autorenseiten und `?author=N` liefern für Besucher 404 (vor `redirect_canonical`, also ohne Weiterleitung auf den Adressnamen). Autorenlinks zeigen auf die Startseite.
- REST `/wp/v2/users` nur für Angemeldete; Feeds und oEmbed nennen „Brauch ich doch! Redaktion“; CSS-Klassen `author-<name>` entfallen; Anmeldefehler sagen nicht, ob es den Benutzernamen gibt.
- Bleibt wie bisher: Sitemap ohne Autoren (bid-catalog `Seo\Visibility`), Schema.org-Autor ist die Organisation (`Seo\Schema`).
- Die bisherigen Teile in `Hardening` (Autorenseiten, Benutzer-Routen, Feed- und oEmbed-Autor) sind in `UserPrivacy` aufgegangen.

## Folgen

- Optik: Überschriften waren Archivo 800, jetzt die Systemschrift in 800 (bei SF und Roboto vorhanden). Systemschriften laufen etwas breiter; Abstände und Größen bleiben unverändert.
- Weniger Anfragen und kein Schriftwechsel beim Laden (kein FOUT), besser für Core Web Vitals.
- Der Anmeldename selbst lässt sich in WordPress nicht über die Oberfläche ändern. Wer ihn ändern will: neues Administratorkonto mit neutralem Login anlegen, damit anmelden, altes Konto löschen und Inhalte dem neuen zuordnen. [OFFEN] Entscheidung E.

## Nachtrag 08.12.2026: Emoji, oEmbed, fremde Ressourcen-Hinweise

Auf Wunsch von E derselbe Stand wie bei Tierstartklar: Beim Seitenaufruf geht keine Verbindung zu fremden Servern raus.

Schon vorher da: Emoji-Skript auf der Besucherseite aus (`Hardening`, PR 33), Webfonts, Kommentare und Gravatar (oben), Amazon-Bilder und Einbettungen nur nach Einwilligung (`ExternalMedia`, `Consent`).

Neu in bid-core `Privacy\Hardening` (Filter `bid_privacy_hardening`):
- Emoji auch im Admin, in der Einbett-Ansicht und im klassischen Editor (TinyMCE-Erweiterung `wpemoji`) aus; `emoji_svg_url` ist `false`.
- Ressourcen-Hinweise `dns-prefetch`, `preconnect`, `prefetch`, `prerender` zu fremden Hosts werden entfernt (z. B. `s.w.org`). Eigene Hinweise bleiben. Amazon-Bilder liefen nie über solche Hinweise, sie bleiben Platzhalter bis zur Einwilligung.
- oEmbed als Anbieter aus: keine Erkennungslinks, kein `wp-embed`, keine Route `/wp-json/oembed/1.0`, `/embed/` leitet per 301 auf die normale Seite.
- oEmbed als Nutzer: `embed_oembed_discover` aus, also nur die in WordPress eingebauten Anbieter. Deren iframes zeigt `ExternalMedia` weiter erst nach Einwilligung „Externe Medien“.
- Kopf ohne RSD, `wlwmanifest` und Generator (WordPress-Version).

Datenschutzerklärung: Abschnitt 8 nennt Emoji und oEmbed (`Legal\Contact::PRIVACY_EXTRAS`). Die veröffentlichte Seite wird beim nächsten Admin-Aufruf einmalig angepasst (Option `bid_privacy_text_version`), solange der alte Satz dort unverändert steht; sonst über „Angaben in Impressum und Datenschutz einsetzen“. Rechtstexte-Generator und Datenschutz-Scan kennen die neuen Fakten.

Schriften: Theme und Plugins laden keine Schriftdateien. Die Archivo-/Inter-TTFs in `bid-catalog/assets/fonts` nutzt nur der Server für Vorschaubilder (ADR-0011).
