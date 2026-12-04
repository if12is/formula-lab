"""Independent check of the E-06 usage ranges (FU3 item 2).

Re-reads the ChemExpo composition zip with Python's csv module, applies the importer's documented filters (config/usage_ranges.php) and works out
min / median / max with fractions.Fraction (exact rationals, no float), then compares every group with the rows `etl:cpdat` stored.

  python3 -I cpdat_parity.py <zip> <db-export.csv> <report.json>

db-export.csv: psql \\copy of level, puc_general_category, puc_product_family, puc_product_type, substance_key, n_records,
min_percent, median_percent, max_percent from usage_ranges where removed_at is null.
Only the standard library is used. Nothing here shares code with the PHP importer or the TypeScript engine.
"""
import csv
import io
import json
import re
import sys
import zipfile
from decimal import ROUND_HALF_UP, Context, Decimal, InvalidOperation
from fractions import Fraction

SCOPE = [("Personal care", None), ("Cleaning products and household care", None), ("Home maintenance", "degreaser")]
UNITS = {"percent", "weight fraction"}
SIG = Context(prec=15, rounding=ROUND_HALF_UP)  # a source number is only ever read to 15 significant digits (float noise in the file)
CAS = re.compile(r"^\d{2,7}-\d{2}-\d$")


def fraction(text):
    """Text -> exact Fraction in [0, 1] or None."""
    try:
        d = SIG.plus(Decimal(text.strip()))
    except InvalidOperation:
        return None
    if not d.is_finite() or d < 0 or d > 1:
        return None
    return Fraction(d)


def first_cas(cell):
    for token in re.split(r"[\s,;/]+", cell):
        if CAS.match(token):
            return token
    return None


def median(sorted_values):
    n = len(sorted_values)
    mid = n // 2
    return sorted_values[mid] if n % 2 else (sorted_values[mid - 1] + sorted_values[mid]) / 2


def main(zip_path, db_path, out_path):
    groups = {}
    read = in_scope = used = 0
    with zipfile.ZipFile(zip_path) as z:
        name = "ChemExpo_bulk_composition_chemicals.csv"
        with z.open(name) as raw:
            reader = csv.DictReader(io.TextIOWrapper(raw, encoding="utf-8-sig", newline=""))
            for row in reader:
                read += 1
                general, family = row["PUC General Category"], row["PUC Product Family"]
                if not any(g == general and (f is None or f == family) for g, f in SCOPE):
                    continue
                in_scope += 1
                if row["Weight Fraction Type"].strip().lower() != "reported":
                    continue
                lt, ut, ct = (row[k].strip() for k in ("Lower Weight Fraction", "Upper Weight Fraction", "Central Weight Fraction"))
                if lt == "" and ut == "" and ct == "":
                    continue
                if row["Unit Type"].strip().lower() not in UNITS:
                    continue
                dtxsid = row["DTXSID"].strip()
                cas = first_cas(row["Curated CAS"].strip())
                if dtxsid == "" and cas is None:
                    continue
                lower = fraction(lt) if lt else None
                upper = fraction(ut) if ut else None
                central = fraction(ct) if ct else None
                if (lt and lower is None) or (ut and upper is None) or (ct and central is None):
                    continue
                if central is not None:
                    low = lower if lower is not None else central
                    high = upper if upper is not None else central
                    point = central
                elif lower is not None and upper is not None:
                    low, high, point = lower, upper, (lower + upper) / 2
                else:
                    continue
                if low > high or (low == 0 and high == 1):
                    continue
                used += 1
                if family == "":
                    continue
                substance = dtxsid if dtxsid else "CAS:" + cas
                ptype = row["PUC Product Type"].strip()
                for level, t in (("family", ""), ("type", ptype)):
                    if level == "type" and t == "":
                        continue
                    g = groups.setdefault((level, general, family, t, substance), ([], [], []))
                    g[0].append(low)
                    g[1].append(high)
                    g[2].append(point)

    expected = {}
    for key, (lows, highs, points) in groups.items():
        expected[key] = (len(points), min(lows) * 100, median(sorted(points)) * 100, max(highs) * 100)

    stored = {}
    with open(db_path, newline="", encoding="utf-8") as f:
        for r in csv.reader(f):
            level, general, family, ptype, substance, n, mn, md, mx = r
            stored[(level, general, family, ptype, substance)] = (int(n), Fraction(Decimal(mn)), Fraction(Decimal(md)), Fraction(Decimal(mx)))

    only_python = [k for k in expected if k not in stored]
    only_db = [k for k in stored if k not in expected]
    mismatches = [(k, [str(x) for x in expected[k]], [str(x) for x in stored[k]]) for k in expected if k in stored and expected[k] != stored[k]]
    report = {
        "csv_rows_read": read, "in_scope": in_scope, "records_used": used,
        "python_groups": len(expected), "stored_groups": len(stored),
        "identical_groups": len(expected) - len(only_python) - len(mismatches),
        "only_in_python": len(only_python), "only_in_db": len(only_db), "value_mismatches": len(mismatches),
        "examples": {"only_in_python": [list(k) for k in only_python[:5]], "only_in_db": [list(k) for k in only_db[:5]], "mismatches": mismatches[:5]},
    }
    with open(out_path, "w", encoding="utf-8") as f:
        json.dump(report, f, indent=2, ensure_ascii=False)
    print(json.dumps({k: v for k, v in report.items() if k != "examples"}))


if __name__ == "__main__":
    main(*sys.argv[1:4])
