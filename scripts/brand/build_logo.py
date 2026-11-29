#!/usr/bin/env python3
"""Erzeugt Logo-SVGs für „Brauch ich doch!“ (Richtung 3 „Umentschieden“, Entscheidung von E am 29.11.2026).

Die Schrift (Space Grotesk, SIL Open Font License) wird in Pfade umgewandelt, damit das Logo ohne
externe Schriften überall gleich aussieht. Aufruf:

    python3 scripts/brand/build_logo.py <SpaceGrotesk-500.ttf> <SpaceGrotesk-700.ttf> <Zielordner>
"""

import math
import sys
from pathlib import Path

from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.pens.transformPen import TransformPen
from fontTools.ttLib import TTFont

INK = "#111111"
PAPER = "#FFFFFF"
SIGNAL = "#FFD400"
GREY_LIGHT = "#6B6B6B"
GREY_DARK = "#A3A3A3"


class Face:
    def __init__(self, path):
        self.font = TTFont(path)
        self.glyphs = self.font.getGlyphSet()
        self.cmap = self.font.getBestCmap()
        self.upm = self.font["head"].unitsPerEm
        self.hmtx = self.font["hmtx"]

    def width(self, text, size, tracking=0.0):
        scale = size / self.upm
        total = 0.0
        for ch in text:
            total += self.hmtx[self.cmap[ord(ch)]][0] * scale + tracking * size
        return total - tracking * size

    def path(self, text, size, x, baseline, tracking=0.0):
        scale = size / self.upm
        pen = SVGPathPen(self.glyphs)
        cursor = x
        for ch in text:
            name = self.cmap[ord(ch)]
            tpen = TransformPen(pen, (scale, 0, 0, -scale, cursor, baseline))
            self.glyphs[name].draw(tpen)
            cursor += self.hmtx[name][0] * scale + tracking * size
        return pen.getCommands()


def fmt(v):
    return f"{v:.1f}".rstrip("0").rstrip(".")


def strike(x, y, w, thickness, color, angle=-6):
    cx, cy = x + w / 2, y
    return (f'<rect x="{fmt(x - 4)}" y="{fmt(y - thickness / 2)}" width="{fmt(w + 8)}" height="{fmt(thickness)}" '
            f'fill="{color}" transform="rotate({angle} {fmt(cx)} {fmt(cy)})"/>')


def svg(width, height, body, title):
    return (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {fmt(width)} {fmt(height)}" '
            f'width="{fmt(width)}" height="{fmt(height)}" role="img" aria-labelledby="t">'
            f'<title id="t">{title}</title>{body}</svg>\n')


def horizontal(m, b, dark=False):
    """Einzeilig für den Seitenkopf: Brauch ich ~~nicht~~ doch!"""
    size, gap, pad = 40, 11, 4
    text = PAPER if dark else INK
    grey = GREY_DARK if dark else GREY_LIGHT
    bar = SIGNAL if dark else INK
    w1 = b.width("Brauch ich", size, -0.02)
    w2 = m.width("nicht", size)
    w3 = b.width("doch!", size, -0.03)
    base = 40
    x2 = pad + w1 + gap
    x3 = x2 + w2 + gap
    total = x3 + w3 + pad
    parts = []
    if not dark:
        parts.append(f'<rect x="{fmt(x3 - 3)}" y="{fmt(base - 13)}" width="{fmt(w3 + 6)}" height="16" fill="{SIGNAL}"/>')
    parts.append(f'<path fill="{text}" d="{b.path("Brauch ich", size, pad, base, -0.02)}"/>')
    parts.append(f'<path fill="{grey}" d="{m.path("nicht", size, x2, base)}"/>')
    parts.append(strike(x2, base - 13, w2, 5, bar))
    parts.append(f'<path fill="{SIGNAL if dark else text}" d="{b.path("doch!", size, x3, base, -0.03)}"/>')
    return svg(total, 52, "".join(parts), "Brauch ich doch!")


def stacked(m, b, dark=False):
    """Zweizeilig: oben „Brauch ich nicht“, darunter groß „doch!“."""
    s1, s2, gap, pad = 30, 58, 10, 4
    text = PAPER if dark else INK
    grey = GREY_DARK if dark else GREY_LIGHT
    bar = SIGNAL if dark else INK
    w1 = b.width("Brauch ich", s1, -0.02)
    w2 = m.width("nicht", s1)
    w3 = b.width("doch!", s2, -0.04)
    x2 = pad + w1 + gap
    base1, base2 = 30, 84
    total_w = max(x2 + w2, pad + w3 + 8) + pad
    parts = []
    if not dark:
        parts.append(f'<rect x="{fmt(pad)}" y="{fmt(base2 - 20)}" width="{fmt(w3 + 8)}" height="24" fill="{SIGNAL}"/>')
    parts.append(f'<path fill="{text}" d="{b.path("Brauch ich", s1, pad, base1, -0.02)}"/>')
    parts.append(f'<path fill="{grey}" d="{m.path("nicht", s1, x2, base1)}"/>')
    parts.append(strike(x2, base1 - 10, w2, 5, bar))
    parts.append(f'<path fill="{SIGNAL if dark else text}" d="{b.path("doch!", s2, pad + 4, base2, -0.04)}"/>')
    return svg(total_w, 96, "".join(parts), "Brauch ich doch!")


def icon(b, size=512, radius_ratio=0.22, padding_ratio=0.0):
    """App-Icon und Favicon: „d!“ auf Gelb."""
    r = size * radius_ratio
    glyph = size * 0.62
    w = b.width("d!", glyph, -0.05)
    # optische Mitte: Grundlinie etwas unter der Mitte
    cap = glyph * 0.70
    x = (size - w) / 2
    base = (size + cap) / 2
    body = (f'<rect width="{size}" height="{size}" rx="{fmt(r)}" fill="{SIGNAL}"/>'
            f'<path fill="{INK}" d="{b.path("d!", glyph, x, base, -0.05)}"/>')
    return svg(size, size, body, "Brauch ich doch!")


def main():
    if len(sys.argv) != 4:
        sys.exit(__doc__)
    m, b = Face(sys.argv[1]), Face(sys.argv[2])
    out = Path(sys.argv[3])
    out.mkdir(parents=True, exist_ok=True)
    files = {
        "logo.svg": horizontal(m, b),
        "logo-dark.svg": horizontal(m, b, dark=True),
        "logo-stacked.svg": stacked(m, b),
        "logo-stacked-dark.svg": stacked(m, b, dark=True),
        "icon.svg": icon(b),
    }
    for name, content in files.items():
        (out / name).write_text(content, encoding="utf-8")
        print(name, len(content))


if __name__ == "__main__":
    main()
