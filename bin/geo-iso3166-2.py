#!/usr/bin/env python3
"""
"Use my location" (F17): the province of a reverse-geocoding answer comes with its ISO 3166-2 code (Nominatim's
ISO3166-2-lvl4, e.g. "SA-03", "EG-GZ"), but the bundled province lists (public/assets/json/geo/json/states/<cc>.json)
key their entries with their own codes ("MDM", "JIZ"). This script writes the map between the two,
public/assets/json/iso-3166-2-efb.json:

    {"src": "...", "map": {"sa": {"01": "RYD", "03": "MDM", ...}, "eg": {"GZ": "JIZ", ...}, ...}}

name-address-efb.js (EFBNameAddr.fill) reads it to pick the province by code before it compares names.

How the map is made (nothing is typed per place): the ISO 3166-2 code of each subdivision and its names in English,
Arabic, Persian and Turkish come from Wikidata (property P300, dissolved items left out); an entry of the bundled list
is the subdivision whose name, made comparable (lower case, no diacritics, Arabic / Persian letter forms made one,
generic words such as "Province", "Governorate", "منطقة", "استان" left out), equals one of the entry's two names, or
holds it (or the reverse) when that leaves only one candidate. bin/geo-iso3166-2-overrides.json fixes what names cannot
decide (each fix is checked: its code must be in Wikidata and its entry in the bundled list). A country is written only
when every entry of its bundled list found exactly one code and no code is used twice; any other country is reported
and left out (a wrong province is worse than none: the page then compares names).

    python3 -I bin/geo-iso3166-2.py <geo json dir> <wikidata.json> [out.json]
    python3 -I bin/geo-iso3166-2.py --query        prints the SPARQL query (run it at query.wikidata.org, save as JSON)

<geo json dir> is the folder bin/fetch-public-assets.sh writes (public/assets/json/geo/json). Wikidata is CC0.
"""
import json, os, re, sys, unicodedata

COUNTRIES = ['sa', 'ae', 'eg', 'ir', 'iq', 'kw', 'qa', 'bh', 'om', 'jo', 'tr', 'ye', 'lb', 'sy', 'ps', 'ly', 'ma', 'dz', 'tn', 'sd', 'af']
QUERY = ('SELECT ?code ?en ?ar ?fa ?tr WHERE { ?s wdt:P300 ?code . FILTER(REGEX(?code,"^(' + '|'.join(c.upper() for c in COUNTRIES)
         + ')-")) FILTER NOT EXISTS { ?s wdt:P576 ?end } OPTIONAL{?s rdfs:label ?en FILTER(lang(?en)="en")} '
         'OPTIONAL{?s rdfs:label ?ar FILTER(lang(?ar)="ar")} OPTIONAL{?s rdfs:label ?fa FILTER(lang(?fa)="fa")} '
         'OPTIONAL{?s rdfs:label ?tr FILTER(lang(?tr)="tr")} }')
GENERIC = {
    'province', 'provinces', 'governorate', 'region', 'emirate', 'state', 'district', 'municipality', 'wilaya', 'wilayat',
    'prefecture', 'ostan', 'mintaqat', 'muhafazat', 'muhafazah', 'il', 'ili', 'city', 'of', 'the', 'and', 'va', 've',
    'al', 'el', 'ar', 'as', 'ad', 'ash', 'az', 'an', 'at', 'aj', 'e',
    'منطقه', 'المنطقه', 'استان', 'محافظه', 'اماره', 'ولایه', 'ولایت', 'مدینه', 'شهر', 'و', 'ili',
}


def key(s):
    """The same folding as placeKey() in name-address-efb.js, plus Latin diacritics."""
    s = unicodedata.normalize('NFKC', str(s or '')).lower()
    s = re.sub('[ً-ٰ۟ـ]', '', s)
    s = re.sub('[يىیئ]', 'ی', s).replace('ك', 'ک').replace('ک', 'ک').replace('ة', 'ه')
    s = re.sub('[أإآٱ]', 'ا', s).replace('ؤ', 'و').replace('‌', ' ').replace('‍', ' ')
    s = ''.join(c for c in unicodedata.normalize('NFKD', s) if not unicodedata.combining(c))
    s = unicodedata.normalize('NFC', s)
    s = re.sub(r"[ʿʾ'‘’`]", '', s)
    s = re.sub(r'[\-‐-―_.,;:"()\[\]/\\]', ' ', s)
    return ' '.join(w for w in s.split() if w not in GENERIC)


def joined(s):
    """Spaces left out, the Arabic article too: "Al-Qassim" / "القصيم", "Ras al-Khaimah" / "Ras Al Khaimah"."""
    return re.sub(r'^ال', '', key(s).replace(' ', ''))


def main(argv):
    if len(argv) > 1 and argv[1] == '--query':
        print(QUERY)
        return 0
    if len(argv) < 3:
        print(__doc__)
        return 2
    geo, wd = argv[1], json.load(open(argv[2], encoding='utf-8'))
    out_path = argv[3] if len(argv) > 3 else None
    over_path = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'geo-iso3166-2-overrides.json')
    overrides = json.load(open(over_path, encoding='utf-8')).get('fix', {}) if os.path.exists(over_path) else {}
    names = {}  # "SA-03" -> set of folded names
    for b in wd['results']['bindings']:
        code = b['code']['value'].upper()
        for lang in ('en', 'ar', 'fa', 'tr'):
            if lang in b:
                names.setdefault(code, set()).update(x for x in (key(b[lang]['value']), joined(b[lang]['value'])) if x)
    result, problems = {}, []
    for cc in COUNTRIES:
        f = os.path.join(geo, 'states', cc + '.json')
        if not os.path.exists(f):
            problems.append(cc + ': no bundled list')
            continue
        states = json.load(open(f, encoding='utf-8'))
        codes = sorted(c for c in names if c.startswith(cc.upper() + '-'))
        m, bad, none = {}, [], []
        for k, e in states.items():
            s = str(e.get('s') or k)
            fix = overrides.get(cc, {}).get(s)
            if fix:
                if fix not in names:
                    bad.append('%s: override %s is not a code in Wikidata' % (s, fix))
                else:
                    m[s] = fix
                continue
            mine = {x for t in (e.get('n'), e.get('l')) for x in (key(t), joined(t)) if x}
            hit = [c for c in codes if names[c] & mine]
            if len(hit) != 1:
                part = [c for c in codes if any(len(a) >= 4 and len(b) >= 4 and (a in b or b in a) for a in mine for b in names[c])]
                hit = part if len(part) == 1 else hit
            if len(hit) == 1:
                m[s] = hit[0]
            elif hit:
                bad.append('%s %s / %s: %s' % (s, e.get('n'), e.get('l'), ', '.join(hit)))
            else:
                none.append('%s %s / %s' % (s, e.get('n'), e.get('l')))
        used = {}
        for s, c in m.items():
            used.setdefault(c, []).append(s)
        bad += ['%s used by %s' % (c, ', '.join(v)) for c, v in used.items() if len(v) > 1]
        left = [c for c in codes if c not in used]
        # An entry without a code is fine only when no code is left over for it (a province that no longer exists,
        # such as Bahrain's Central Governorate); otherwise names failed and the country is left out.
        if none and left:
            bad += [x + ': no code' for x in none]
        elif none:
            print('note %s: entries of the bundled list with no current ISO code: %s' % (cc, '; '.join(none)))
        if bad:
            problems.append(cc + ': ' + '; '.join(bad) + (' (codes left: ' + ', '.join(left) + ')' if left else ''))
            continue
        result[cc] = {c.split('-', 1)[1]: s for s, c in sorted(m.items(), key=lambda x: x[1])}
        if left:
            print('note %s: ISO codes with no entry in the bundled list: %s' % (cc, ', '.join(left)))
    for p in problems:
        print('left out ' + p)
    doc = {'src': 'ISO 3166-2 codes and names: Wikidata (P300, CC0); entries: the bundled province lists. Made by bin/geo-iso3166-2.py.',
           'map': result}
    text = json.dumps(doc, ensure_ascii=False, sort_keys=True, separators=(',', ':')) + '\n'
    if out_path:
        open(out_path, 'w', encoding='utf-8', newline='\n').write(text)
        print('wrote %s: %d countries, %d codes' % (out_path, len(result), sum(len(v) for v in result.values())))
    else:
        sys.stdout.write(text)
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
