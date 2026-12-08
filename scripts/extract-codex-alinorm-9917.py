#!/usr/bin/env python3
"""
E-02: reads the Codex tables for named vegetable oils and animal fats out of ALINORM 99/17 (Report of the 16th Session of the Codex Committee on
Fats and Oils, Appendix II = Draft Standard for Named Vegetable Oils, Appendix III = Draft Standard for Named Animal Fats, both at Step 8) and writes
the extraction template that `php artisan etl:codex --file=<csv>` imports.

Usage: python3 -I scripts/extract-codex-alinorm-9917.py <X1736e.pdf> <out.csv> <YYYY-MM-DD read date>
Needs `pdftotext` (poppler). The PDF is downloaded from https://www.fao.org/4/X1736e/X1736e.pdf and is NOT committed (FAO copyright).

Rules: a cell is copied as printed. A cell that is not a plain "a-b", "ND", "ND-b" or a single "<", "<=", ">=" bound is NOT turned into a number: it is
written with empty min and max and its printed text in raw_text, so the importer reports it and a person decides. Nothing is filled from memory.
"""
import csv
import re
import subprocess
import sys

SOURCE_URL = 'https://www.fao.org/4/X1736e/X1736e.pdf'
VERSION = 'ALINORM 99/17 (Apr 1999), Appendix II/III: Draft Standards at Step 8 (NOT the current CXS 210/211 edition)'
EXTRACTED_BY = 'scripts/extract-codex-alinorm-9917.py (pdftotext layout) + eye check of the rendered pages'

# Column order as printed. Value = the soapformulator oil_key the same oil is stored under (or the Codex name when the soap data has no such oil).
VEG_A = [('arachis-oil', 'Arachis oil'), ('babassu-oil', 'Babassu oil'), ('coconut-oil', 'Coconut oil'), ('cottonseed-oil', 'Cottonseed oil'),
         ('grapeseed-oil', 'Grapeseed oil'), ('maize-oil', 'Maize oil'), ('mustardseed-oil', 'Mustardseed oil'), ('palm-oil', 'Palm oil'),
         ('palm-kernel-oil', 'Palm kernel oil')]
VEG_B = [('palm-olein', 'Palm olein'), ('palm-stearin', 'Palm stearin'), ('rapeseed-oil', 'Rapeseed oil'),
         ('canola-oil', 'Rapeseed oil (low erucic acid)'), ('safflower-oil', 'Safflowerseed oil'), ('sesame-oil', 'Sesameseed oil'),
         ('soybean-oil', 'Soya bean oil'), ('sunflower-oil', 'Sunflowerseed oil')]
ANIMAL = [('lard', 'Lard'), ('rendered-pork-fat', 'Rendered pork fat'), ('premier-jus', 'Premier jus (oleo stock)'), ('tallow', 'Edible tallow')]

COLUMNS = ['standard', 'oil_key', 'oil_name', 'property', 'min', 'max', 'unit', 'condition_note', 'raw_text', 'source_url', 'source_page',
           'retrieved_on', 'document_version', 'extracted_by', 'reviewed_by', 'reviewed_on']


def page(pdf, number):
    return subprocess.run(['pdftotext', '-f', str(number), '-l', str(number), '-layout', pdf, '-'], capture_output=True, text=True, check=True).stdout


def cells(line, count):
    parts = [p.strip() for p in re.split(r'\s{2,}', line.strip()) if p.strip()]
    return parts


def split_range(text):
    """Returns (min, max, plain). plain=False when the printed cell is not one of the shapes this script reads."""
    t = text.replace('≤', '<=').replace('≥', '>=').replace('º', '').strip()
    t = re.sub(r'\s+', '', t)
    if t == 'ND':
        return None, '0.05', True  # the table's own footnote: ND = non detectable, defined as <= 0.05 %
    m = re.fullmatch(r'ND-(\d+(?:\.\d+)?)', t)
    if m:
        return None, m.group(1), True
    m = re.fullmatch(r'(\d+(?:\.\d+)?)-(\d+(?:\.\d+)?)', t)
    if m:
        return m.group(1), m.group(2), True
    m = re.fullmatch(r'(?:<=|<)(\d+(?:\.\d+)?)', t)
    if m:
        return None, m.group(1), True
    m = re.fullmatch(r'>=(\d+(?:\.\d+)?)', t)
    if m:
        return m.group(1), None, True
    return None, None, False


def row(rows, standard, key, name, prop, text, unit, note, src_page):
    low, high, plain = split_range(text)
    rows.append({
        'standard': standard, 'oil_key': key, 'oil_name': name, 'property': prop, 'min': low or '', 'max': high or '', 'unit': unit,
        'condition_note': note + (' ' if note else '') + ('ND: non detectable, defined as <= 0.05 % in the table footnote.' if text.strip() == 'ND' else ''),
        'raw_text': text.strip() if (text.strip() == 'ND' or not plain or '<' in text or '≤' in text or '≥' in text or text.strip().startswith('ND')) else '',
        'source_url': SOURCE_URL, 'source_page': src_page, 'retrieved_on': READ_ON, 'document_version': VERSION, 'extracted_by': EXTRACTED_BY,
        'reviewed_by': '', 'reviewed_on': '',
    })


def fatty_acid_block(rows, standard, text, columns, src_page):
    seen = 0
    for line in text.splitlines():
        m = re.match(r'^(C\d{1,2}:\s?\d)\s{2,}(.*)$', line.strip())
        if not m:
            continue
        code = m.group(1).replace(' ', '')
        parts = cells(m.group(2), len(columns))
        if len(parts) != len(columns):
            raise SystemExit(f'{code}: expected {len(columns)} cells, got {len(parts)}: {parts}')
        seen += 1
        for (key, name), cell in zip(columns, parts):
            row(rows, standard, key, name, 'fa:' + code, cell, '% of total fatty acids', '', src_page)
    return seen


def main(pdf, out, read_on):
    global READ_ON
    READ_ON = read_on
    rows = []

    # Appendix II, Table 1 (fatty acids), PDF pages 38 and 39.
    assert fatty_acid_block(rows, 'cxs_210', page(pdf, 38), VEG_A, 'pdf p.38 (App. II, Table 1)') == 21
    assert fatty_acid_block(rows, 'cxs_210', page(pdf, 39), VEG_B, 'pdf p.39 (App. II, Table 1)') == 21

    # Appendix II, Table 2 (chemical and physical characteristics of crude oils), PDF pages 43 and 44.
    for pg, columns, label in ((43, VEG_A, 'pdf p.43 (App. II, Table 2)'), (44, VEG_B, 'pdf p.44 (App. II, Table 2)')):
        lines = page(pdf, pg).splitlines()
        temps = None
        for i, line in enumerate(lines):
            s = line.strip()
            if s.startswith('RELATIVE DENSITY'):
                values = cells(s[len('RELATIVE DENSITY'):], len(columns))
                temps = cells(lines[i + 1].strip()[len('(xº C/water at 20ºC)'):], len(columns))
                assert len(values) == len(columns) and len(temps) == len(columns), (values, temps)
                for (key, name), v, t in zip(columns, values, temps):
                    row(rows, 'cxs_210', key, name, 'density', v, 'relative density (x C/water at 20 C)', f'Measured at {t.replace("º", " ")} (printed "{t}").', label)
            elif s.startswith('SAPONIFICATION VALUE'):
                values = cells(s[len('SAPONIFICATION VALUE'):], len(columns))
                assert len(values) == len(columns), values
                for (key, name), v in zip(columns, values):
                    row(rows, 'cxs_210', key, name, 'sap', v, 'mg KOH/g oil', '', label)
            elif s.startswith('IODINE VALUE'):
                values = cells(s[len('IODINE VALUE*'):], len(columns))
                assert len(values) == len(columns), values
                for (key, name), v in zip(columns, values):
                    wijs = key in ('palm-oil', 'palm-kernel-oil', 'palm-olein', 'palm-stearin')
                    row(rows, 'cxs_210', key, name, 'iodine', v, '', 'Wijs method (footnote *).' if wijs else 'Calculated from the fatty acid composition (footnote *).', label)

    # Appendix III animal fats: fatty acids (PDF p.48; two columns, each shared by two fats) and chemical/physical (PDF p.51).
    animal_columns = [[ANIMAL[0], ANIMAL[1]], [ANIMAL[2], ANIMAL[3]]]
    for line in page(pdf, 48).splitlines():
        m = re.match(r'^(C\d{1,2}:\d{1,2})\s{2,}(.*)$', line.strip())  # plain chain codes only: ISO, ANTI ISO and the ")" group rows are not read
        if not m:
            continue
        parts = cells(m.group(2), 2)
        if len(parts) != 2:
            continue
        for group, cell in zip(animal_columns, parts):
            if cell.startswith(')'):
                continue  # C6:0-C12:0 are printed only as a group total ("< 0.5 in total"): there is no per-acid range to store
            for key, name in group:
                row(rows, 'cxs_211', key, name, 'fa:' + m.group(1), cell, '% of total fatty acids', 'Printed once for the pair: ' + ' / '.join(n for _, n in group) + '.', 'pdf p.48 (App. III, sec. 3)')

    p51 = page(pdf, 51).splitlines()
    for i, line in enumerate(p51):
        s = line.strip()
        if s.startswith('2.4 Saponification value'):
            values = cells(s[len('2.4 Saponification value'):], 4)
            assert len(values) == 4, values
            for (key, name), v in zip(ANIMAL, values):
                row(rows, 'cxs_211', key, name, 'sap', v, 'mg KOH/g fat', '', 'pdf p.51 (App. III, 2.4)')
            iodine = cells(p51[i + 2].strip(), 4)  # the value row printed under 2.4; its label "2.5 Iodine value (Wijs)" is at the top of pdf p.52
            assert len(iodine) == 4 and iodine == ['55-65', '60-72', '36-47', '40-53'], iodine
            for (key, name), v in zip(ANIMAL, iodine):
                row(rows, 'cxs_211', key, name, 'iodine', v, '', 'Wijs. The value row is printed at the foot of pdf p.51 and its row label (2.5 Iodine value (Wijs)) at the top of pdf p.52: assigned by position.', 'pdf p.51-52 (App. III, 2.5)')
        if s.startswith('2.1 Relative density'):
            values = cells(s[len('2.1 Relative density'):], 4)
            assert len(values) == 4, values
            for (key, name), v in zip(ANIMAL, values):
                row(rows, 'cxs_211', key, name, 'density', v, 'relative density (40 C/water at 20 C)', 'Measured at 40 C.', 'pdf p.51 (App. III, 2.1)')

    # A cell the script could not read as a number keeps its printed text and no min/max.
    with open(out, 'w', newline='', encoding='utf-8') as handle:
        writer = csv.DictWriter(handle, fieldnames=COLUMNS)
        writer.writeheader()
        writer.writerows(rows)
    unread = [r for r in rows if r['min'] == '' and r['max'] == '']
    print(f'{len(rows)} rows written; {len(unread)} with no readable number:')
    for r in unread:
        print(' ', r['standard'], r['oil_key'], r['property'], repr(r['raw_text']))


if __name__ == '__main__':
    main(sys.argv[1], sys.argv[2], sys.argv[3])
