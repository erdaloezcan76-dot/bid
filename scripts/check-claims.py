#!/usr/bin/env python3
"""Prüft alle öffentlichen Startinhalte auf heikle Aussagen (docs/redaktion/TEXTREGELN.md).

Aufruf aus dem Repository-Wurzelordner:  python3 scripts/check-claims.py
Harte Funde (Test-Eindruck, erfundene Erfahrung, Beliebtheit ohne Beleg, Preise) beenden mit Code 1.
Weiche Funde (Gesundheit, Recht, Superlative) werden nur gezählt und mit --alle gezeigt, zum Gegenlesen.
"""

import glob
import json
import re
import sys

DATA = 'plugins/bid-core/data'
SKIP = {'motif', 'slug', 'related', 'tags', 'type', 'world', 'category', 'format', 'previous', '_hinweis'}

HARD = {
    'Test-Eindruck': r'\b(getestet|im Test|Testsieger|Testurteil|Testergebnis|Vergleichssieger|Preis-Leistungs-Sieger|Testnote)\b',
    'Erfahrung': r'\b(haben wir (selbst )?(ausprobiert|getestet|benutzt|genutzt)|unsere Erfahrung|bei uns (liegt|steht|hängt|läuft)|in unserem (Test|Haushalt|Büro)|wir lieben|wir schwören|uns überzeugt)\b',
    'Beliebtheit': r'\b(Bestseller|meistverkauft|beliebteste[nrs]?|am beliebtesten|Kundenliebling|Verkaufsschlager|Nr\. ?1|Marktführer)\b',
    'Preis': r'\d+[,.]?\d*\s*(€|EUR|Euro)\b',
    'Druck': r'\b(nur heute|jetzt zuschlagen|sofort kaufen|Deal des Tages)\b',
    'Verkaufen': r'\b(Kaufberatung\w*|Kaufempfehlung\w*|wir empfehlen)\b',
}
SOFT = {
    'Gesundheit': r'\b(heilt|lindert|Immunsystem|entgiftet|klinisch|Diagnose|Krankheit\w*)\b',
    'Recht': r'\b(Bußgeld\w*|verboten|erlaubt|Pflicht|gesetzlich\w*)\b',
    'Superlativ': r'\b(der|die|das) (beste|günstigste|sicherste)\b',
    'Absolut': r'\b(garantiert|100 ?%|hundertprozentig|unschlagbar)\b',
}


def texts():
    files = [f'{DATA}/starter-content.json', f'{DATA}/page-texts.json', f'{DATA}/pages.json'] + sorted(glob.glob(f'{DATA}/posts/*.json'))
    for name in files:
        with open(name, encoding='utf-8') as handle:
            data = json.load(handle)
        rows = data['posts'] if 'posts' in data else [data]
        for row in rows:
            yield from walk(row, row.get('slug', name.split('/')[-1]) if isinstance(row, dict) else name)


def walk(node, where):
    if isinstance(node, str):
        yield where, node
    elif isinstance(node, list):
        for item in node:
            yield from walk(item, where)
    elif isinstance(node, dict):
        for key, value in node.items():
            if key not in SKIP:
                yield from walk(value, where)


def main() -> int:
    show_all = '--alle' in sys.argv
    hard = 0
    soft = {name: 0 for name in SOFT}
    for where, text in texts():
        for name, pattern in HARD.items():
            for match in re.finditer(pattern, text, re.I):
                hard += 1
                print(f'HART  {name:12} {where}: …{text[max(0, match.start() - 60):match.end() + 40]}…')
        for name, pattern in SOFT.items():
            for match in re.finditer(pattern, text, re.I):
                soft[name] += 1
                if show_all:
                    print(f'weich {name:12} {where}: …{text[max(0, match.start() - 60):match.end() + 40]}…')
    print(f'Harte Funde: {hard}. Weiche Funde zum Gegenlesen: ' + ', '.join(f'{k} {v}' for k, v in soft.items()))
    return 1 if hard else 0


if __name__ == '__main__':
    sys.exit(main())
