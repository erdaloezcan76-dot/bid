#!/usr/bin/env python3
"""Prüft alle Startbeiträge (docs/redaktion/STARTBEITRAEGE.md). Aufruf: python3 scripts/check-starter-posts.py [--min N]"""
import glob
import json
import re
import sys
from collections import Counter
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
CORE = ROOT / "plugins/bid-core/data"
SOURCES = ROOT / "plugins/bid-sources/data"
FORBIDDEN = re.compile(
    r"\d\s*(€|EUR\b|Euro)|Testsieger|Bestseller|meistverkauft|beliebteste|Nr\. ?1\b|unschlagbar|garantiert|"
    r"\bgetestet|im Test\b|Testurteil|bewiesen|klinisch|100 ?%|Kaufberatung|Kaufempfehlung|wir empfehlen|"
    r"unsere Empfehlung|jetzt kaufen|sofort zuschlagen|bei uns zu Hause|haben wir ausprobiert|unsere Erfahrung",
    re.I,
)
KW_FORBIDDEN = re.compile(r"preis|euro|€|günstig|billig|bestseller|angebot|sale", re.I)


def main() -> int:
    minimum = int(sys.argv[sys.argv.index("--min") + 1]) if "--min" in sys.argv else 0
    main_data = json.loads((CORE / "starter-content.json").read_text())
    posts = list(main_data["posts"])
    for f in sorted(glob.glob(str(CORE / "posts/*.json"))):
        posts += json.loads(Path(f).read_text())["posts"]
    keywords = dict(json.loads((SOURCES / "shelf-keywords.json").read_text()).get("posts", {}))
    for f in sorted(glob.glob(str(SOURCES / "post-keywords/*.json"))):
        keywords.update(json.loads(Path(f).read_text())["posts"])
    formats = {f["slug"] for f in json.loads((ROOT / "plugins/bid-catalog/data/formats.json").read_text())["formats"]}
    cats = json.loads((ROOT / "plugins/bid-catalog/data/categories.json").read_text())["worlds"]
    cat_world = {c: w for w, d in cats.items() for c in d["categories"]}
    slugs = [p["slug"] for p in posts]
    errors = []
    for slug, n in Counter(slugs).items():
        if n > 1:
            errors.append(f"Slug doppelt: {slug}")
    for title, n in Counter(p["title"] for p in posts).items():
        if n > 1:
            errors.append(f"Titel doppelt: {title}")
    known = set(slugs)
    for p in posts:
        s = p["slug"]
        if not re.fullmatch(r"[a-z0-9-]+", s):
            errors.append(f"{s}: ungültiger Slug")
        if p.get("category") not in cat_world:
            errors.append(f"{s}: unbekannte Kategorie {p.get('category')}")
        elif p.get("type", "post") == "post" and cat_world[p["category"]] != p.get("world"):
            errors.append(f"{s}: Welt passt nicht zur Kategorie")
        if p.get("format") and p["format"] not in formats:
            errors.append(f"{s}: unbekanntes Format {p['format']}")
        if p.get("format") == "neu-entdeckt" and s != "tracker-am-schluessel":
            errors.append(f"{s}: „Neu entdeckt“ nur mit Datenbeleg")
        for field in ("title", "excerpt", "kernsatz", "motif"):
            if not str(p.get(field, "")).strip():
                errors.append(f"{s}: {field} fehlt")
        if len(p.get("kernsatz", "")) > 120:
            errors.append(f"{s}: Kernsatz über 120 Zeichen")
        body = " ".join(p.get("paragraphs", []))
        text = " ".join([p["title"], p.get("excerpt", ""), p.get("kernsatz", ""), body])
        hit = FORBIDDEN.search(re.sub(r"\[\[[a-z0-9-]+\|", "", text))
        if hit:
            errors.append(f"{s}: verbotenes Wort „{hit.group(0)}“")
        if "<" in body or ">" in body:
            errors.append(f"{s}: HTML im Text")
        words = len(re.sub(r"\[\[[a-z0-9-]+\|([^\]]+)\]\]", r"\1", body).split())
        if s not in {"dunkle-jahreszeit"} and words < 280 and not p.get("previous"):
            errors.append(f"{s}: nur {words} Wörter")
        links = re.findall(r"\[\[([a-z0-9-]+)\|", body)
        if len(links) > 3:
            errors.append(f"{s}: {len(links)} Links im Text (höchstens 3)")
        if len(set(links)) < len(links):
            errors.append(f"{s}: dasselbe Ziel mehrfach verlinkt")
        if not p.get("previous") and not re.search(r"brauch ich (doch|wirklich nicht)", body, re.I):
            errors.append(f"{s}: Slogan „Brauch ich doch“ fehlt")
        for faq in p.get("faq", []):
            if not str(faq.get("q", "")).strip().endswith("?") or len(str(faq.get("a", "")).split()) < 15:
                errors.append(f"{s}: FAQ unvollständig")
            hit = FORBIDDEN.search(str(faq.get("q", "")) + " " + str(faq.get("a", "")))
            if hit:
                errors.append(f"{s}: verbotenes Wort in FAQ „{hit.group(0)}“")
        for target in links + list(p.get("related", [])):
            if target not in known:
                errors.append(f"{s}: Link auf unbekannten Slug {target}")
            if target == s:
                errors.append(f"{s}: verlinkt sich selbst")
        kw = keywords.get(s, "")
        if kw and KW_FORBIDDEN.search(kw):
            errors.append(f"{s}: Suchbegriffe mit Preis-/Angebotswort")
    for s in keywords:
        if s not in known:
            errors.append(f"Suchbegriffe für unbekannten Slug {s}")
    per_cat = Counter(p["category"] for p in posts)
    for c in cat_world:
        if per_cat[c] < minimum:
            errors.append(f"Kategorie {c}: nur {per_cat[c]} Beiträge (Ziel {minimum})")
    for e in errors:
        print("FEHLER", e)
    print(f"{len(posts)} Beiträge, {len(keywords)} mit Suchbegriffen, {len(errors)} Fehler")
    for w, d in cats.items():
        print(" ", w, ", ".join(f"{c}: {per_cat[c]}" for c in d["categories"]))
    return 1 if errors else 0


if __name__ == "__main__":
    sys.exit(main())
