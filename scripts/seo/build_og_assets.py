"""Erzeugt die Schriften für die Vorschaubilder (ADR-0011) aus den Theme-Schriften.

GD kann keine WOFF2-Dateien lesen. Dieses Skript schneidet aus den variablen Theme-Schriften
feste Schnitte als TTF heraus (Archivo 800, Inter 500 und 700). Lizenz: SIL OFL, Texte liegen daneben.

    pip install fonttools brotli
    python3 scripts/seo/build_og_assets.py

Das Logo (assets/og/logo.png, 874 × 104) ist theme/brauchichdoch/assets/brand/logo.svg in doppelter
Größe als PNG mit Transparenz; logo-512.png ist eine Kopie von icon-512.png.

Seit ADR-0016 liefert das Theme keine Schriftdateien mehr aus. Die WOFF2-Quellen liegen nur noch in der
Git-Geschichte (vor dem Commit „feat(core): disable comments, avatars and webfonts“); für einen Neubau
vorher nach theme/brauchichdoch/assets/fonts zurückholen. Die TTF-Dateien nutzt nur der Server (GD).
"""

from pathlib import Path

from fontTools.ttLib import TTFont
from fontTools.varLib import instancer

ROOT = Path(__file__).resolve().parents[2]
SRC = ROOT / "theme/brauchichdoch/assets/fonts"
DST = ROOT / "plugins/bid-catalog/assets/fonts"

for source, weight, target in (
    ("archivo-latin-wght.woff2", 800, "archivo-800.ttf"),
    ("inter-latin-wght.woff2", 500, "inter-500.ttf"),
    ("inter-latin-wght.woff2", 700, "inter-700.ttf"),
):
    font = instancer.instantiateVariableFont(TTFont(SRC / source), {"wght": weight})
    font.flavor = None
    font.save(DST / target)
    print("geschrieben:", DST / target)
