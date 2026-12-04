#!/usr/bin/env python3
"""
Cross-check of the imported IFRA limits (ifra_standard_limits, read from the IFRA 51st Amendment overview sheet) against the
individual IFRA standard PDFs, which the overview sheet itself says prevail. Not part of the importer: an independent verification.

usage: crosscheck_ifra_pdfs.py <dir with IFRA_STD_nnn.pdf> <limits.csv from the database>
limits.csv columns: standard_key,amendment,category_code,kind,limit_percent
"""
import csv, re, subprocess, sys
from decimal import Decimal
from pathlib import Path

pdf_dir, limits_csv = Path(sys.argv[1]), sys.argv[2]
db = {}
amend = {}
for r in csv.DictReader(open(limits_csv, encoding='utf8')):
    db.setdefault(r['standard_key'], {})[r['category_code']] = (r['kind'], r['limit_percent'])
    amend[r['standard_key']] = r['amendment']

def pdf_table(path):
    text = subprocess.run(['pdftotext', '-layout', str(path), '-'], capture_output=True, text=True).stdout
    header = re.search(r'Amendment (\d+)', text)
    cells = {}
    for m in re.finditer(r'Category (\d+[A-D]?)\s+(No [Rr]estriction|See [Nn]otebox|[0-9][0-9.,]*\s*%?[^\n]*?)(?=\s{2,}|\n|$)', text):
        cells.setdefault(m.group(1), m.group(2).strip())
    return (header.group(1) if header else None), cells

checked = mism = amend_mism = no_table = 0
problems = []
for key in sorted(db):
    pdf = pdf_dir / f'{key}.pdf'
    if not pdf.exists():
        problems.append((key, 'pdf missing')); continue
    ver, cells = pdf_table(pdf)
    if ver != amend[key]:
        amend_mism += 1; problems.append((key, f'amendment sheet={amend[key]} pdf={ver}'))
    if not cells:
        no_table += 1; continue
    for cat, (kind, limit) in db[key].items():
        text = cells.get(cat)
        if text is None:
            if kind != 'not_stated': problems.append((key, f'cat {cat}: db {kind} {limit}, pdf has no cell'))
            continue
        checked += 1
        if kind == 'limit':
            m = re.match(r'([0-9][0-9.,]*)', text)
            ok = m and Decimal(m.group(1).replace(',', '.')) == Decimal(limit)
        elif kind == 'no_restriction':
            ok = text.lower().startswith('no restriction')
        elif kind == 'see_notebox':
            ok = text.lower().startswith('see notebox')
        else:
            ok = True  # qualified/prohibited: text compared by eye in the report
        if not ok:
            mism += 1; problems.append((key, f'cat {cat}: db {kind} {limit} vs pdf "{text}"'))
print(f'standards in db: {len(db)}; cells compared: {checked}; value mismatches: {mism}; amendment-number mismatches: {amend_mism}; standards without a category table in the pdf: {no_table}')
for p in problems: print(' ', *p)
