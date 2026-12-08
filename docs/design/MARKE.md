# Marke „Brauch ich doch!“

Stand 29.11.2026. Logo-Richtung 3 „Umentschieden“, ausgewählt von E am 29.11.2026 aus drei Entwürfen.

| Datei (`theme/brauchichdoch/assets/brand/`) | Einsatz |
|---|---|
| `logo.svg` / `logo-dark.svg` | einzeilig, Seitenkopf auf Weiß bzw. Schwarz |
| `logo-stacked.svg` / `logo-stacked-dark.svg` | zweizeilig, Startseite, Social, Druck |
| `icon.svg`, `favicon.ico`, `icon-32/48/96/192/512.png`, `apple-touch-icon.png` | Favicon und App-Icon („d!“ auf Gelb) |

- Farben: Schwarz `#111111`, Weiß `#FFFFFF`, Signalgelb `#FFD400`, Grau für „nicht“ `#6B6B6B` (auf Schwarz `#A3A3A3`).
- Schrift im Logo: Space Grotesk 500/700 (SIL Open Font License), in Pfade umgewandelt. Die Seite lädt dafür keine externe Schrift.
- Neu erzeugen: `python3 scripts/brand/build_logo.py <SpaceGrotesk-500.ttf> <SpaceGrotesk-700.ttf> theme/brauchichdoch/assets/brand`, danach `node scripts/brand/render_icons.js theme/brauchichdoch/assets/brand` (Playwright) und `favicon.ico` aus 16, 32 und 48 px (Google-Suche braucht Vielfache von 48 px).
- `favicon.ico` liegt zusätzlich als Kopie im Web-Root (`public_html/favicon.ico`). Browser und Suchmaschinen fragen dort direkt nach. Fehlt die Datei, leitet das Theme `/favicon.ico` auf die Theme-Datei um. Nach einer neuen Icon-Fassung die Kopie im Web-Root mit austauschen.
- Ist im Customizer ein Website-Icon gesetzt, hat es Vorrang vor den Icons des Themes.
- `[OFFEN]` Markenprüfung durch E vor dem öffentlichen Start.
