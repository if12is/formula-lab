#!/usr/bin/env python3
"""
T-03 self-review: independent Python recomputation of the Excel cross-check pilot sheets.

No engine import, no Excel: exact `fractions.Fraction` arithmetic, rounded HALF-EVEN ONCE at the display step of each key
(plan/02-specs/rounding-policy.md; decision 19: the engine's half-even rule is approved and the Excel formulas never use ROUND).
  - `specs` / `values`: pilot sheets P4 and P5 (inputs defined here, built into Excel by src/pilot-cases.ts).
  - `recheck`: P1, P2 and P3 recomputed from their (duplicated) inputs; the test requires them to equal the hand values
    typed in src/pilot-cases.ts, so a typo in either place fails.
Review status: self_reviewed (an AI agent, not a chemist or accountant). Fictional round inputs; no market data.

Usage: python3 -I pilot_recompute.py [--stdout]   (default: writes pilot-recompute.json next to this script)
"""
import json
import sys
from decimal import ROUND_HALF_EVEN, Decimal
from fractions import Fraction
from pathlib import Path

F = Fraction
PLACES = [("_pct", 3), ("mass_kg", 4), ("_g", 1), ("_ml", 0)]


def places(key):
    for suffix, p in PLACES:
        if key.endswith(suffix):
            return p
    return 2


def display(key, x):
    """Half-even once at the key's display step, as a fixed string."""
    p = places(key)
    q = round(x * (10 ** p))
    return format(Decimal(q) / (Decimal(10) ** p), f".{p}f")


def ladder(unit_cost, basis, fm, dist, wm, rm, vat):
    ap = (lambda x, m: x * (1 + F(m) / 100)) if basis == "markup_on_cost" else (lambda x, m: x / (1 - F(m) / 100))
    factory = ap(unit_cost, fm)
    wholesaler = factory + F(dist)
    retailer = ap(wholesaler, wm)
    ex = ap(retailer, rm)
    vat_amt = ex * F(vat) / 100
    return {
        "out.wf.factory_price": factory, "out.wf.wholesaler_purchase_price": wholesaler, "out.wf.retailer_purchase_price": retailer,
        "out.wf.price_ex_vat": ex, "out.wf.vat_amount": vat_amt, "out.wf.shelf_price": ex + vat_amt,
    }


def chain(spec):
    out = {}
    batch = F(str(spec["batch"]))
    mats = [(F(str(p)), F(str(pr))) for p, pr in spec["mats"]]
    out["out.formula_total_pct"] = sum(p for p, _ in mats)
    for i, (p, _) in enumerate(mats, 1):
        out[f"out.mat.{i}.mass_kg"] = batch * p / 100
    out["out.total_mass_kg"] = sum(batch * p / 100 for p, _ in mats)
    out["out.cost_per_kg"] = sum(p / 100 * pr for p, pr in mats)
    out["out.cost_per_net_kg"] = out["out.cost_per_kg"] / (1 - F(str(spec["wastage"])) / 100)
    fill = F(str(spec["fill"]))
    out["out.unit.product"] = fill * out["out.cost_per_net_kg"]
    out["out.unit.packaging"] = sum(F(str(pr)) * F(str(q)) / (1 - F(str(rej)) / 100) for _, pr, q, rej in spec["packs"])
    units = batch / fill
    conv = F(str(spec["labour"][0])) * F(str(spec["labour"][1])) / units
    if spec.get("energy"):
        conv += F(str(spec["energy"][0])) * F(str(spec["energy"][1]))
    out["out.unit.conversion"] = conv
    out["out.unit_cost"] = out["out.unit.product"] + out["out.unit.packaging"] + out["out.unit.conversion"]
    if spec.get("wf"):
        w = spec["wf"]
        out.update(ladder(out["out.unit_cost"], w["basis"], w["fm"], w["dist"], w["wm"], w["rm"], w["vat"]))
    return out


SPECS = {
    # 400 kg detergent-style batch, no wastage, margin-on-price ladder with 14 % VAT (all fictional round numbers)
    "P4-detergent-margin": {
        "sheet": "P4-detergent-margin", "name": "P4 detergent: zero wastage, margin on price, VAT 14 %",
        "batch": 400, "mats": [[10, 40], [20, 25], [70, 0.1]], "wastage": 0, "fill": 1,
        "packs": [["جركن", 6, 1, 20], ["غطاء", 0.5, 1, 0], ["ليبل", 0.4, 1, 10]], "labour": [0.5, 200],
        "wf": {"basis": "margin_on_price", "fm": 20, "dist": 0.5, "wm": 20, "rm": 25, "vat": 14},
    },
    # small perfume-style batch with fractional percentages, wastage, energy and a markup ladder
    "P5-concentrate-markup": {
        "sheet": "P5-concentrate-markup", "name": "P5 high-value concentrate: fractional percentages, energy, markup ladder",
        "batch": 10, "mats": [[15, 900], [5.5, 300], [0.5, 2000], [79, 12]], "wastage": 4, "fill": 0.05,
        "packs": [["زجاجة", 12, 1, 5], ["بخاخ", 3.5, 1, 10], ["علبة", 2.4, 1, 0], ["ليبل", 0.3, 1, 20]], "labour": [0.6, 100], "energy": [2, 0.05],
        "wf": {"basis": "markup_on_cost", "fm": 40, "dist": 3, "wm": 15, "rm": 30, "vat": 14},
    },
}

# P1..P3 inputs duplicated from src/pilot-cases.ts on purpose (two independent typings must agree).
RECHECK_SPECS = {
    "P1-lotion-economy": {
        "batch": 200, "mats": [[72.5, 0.2], [20, 30], [5, 60], [2.5, 120]], "wastage": 2.5, "fill": 0.5,
        "packs": [["b", 4, 1, 20], ["c", 1, 1, 0]], "labour": [0.5, 240], "energy": [2, 0.05],
        "wf": {"basis": "markup_on_cost", "fm": 20, "dist": 1.5, "wm": 10, "rm": 25, "vat": 14},
    },
    "P3-cream-fractional": {
        "batch": 80, "mats": [[60.5, 8.4], [39.25, 14], [0.25, 200]], "wastage": 1.5, "fill": 0.25,
        "packs": [["j", 3.9, 1, 5], ["c", 0.8, 1, 0], ["l", 0.35, 1, 2]], "labour": [0.4, 96],
    },
}


def p2():
    out = ladder(F(18), "margin_on_price", 25, 2, 20, 20, 14)
    out["out.pm.price"] = F(18) / (1 - F(25) / 100)
    mass, vol, rho = F("0.45"), F("2.5"), F("0.96")
    out["out.conv.mass_g"] = mass * 1000
    out["out.conv.volume_ml"] = vol * 1000
    out["out.conv.volume_from_mass_ml"] = mass * 1000 / rho
    out["out.conv.mass_from_volume_g"] = vol * 1000 * rho
    return out


def shown(vals):
    return {k: display(k, v) for k, v in vals.items()}


def build():
    return {
        "generator": "tests/excel-crosscheck/python/pilot_recompute.py",
        "reviewStatus": "self_reviewed",
        "specs": SPECS,
        "values": {sheet: shown(chain(spec)) for sheet, spec in SPECS.items()},
        "recheck": {**{sheet: shown(chain(spec)) for sheet, spec in RECHECK_SPECS.items()}, "P2-margin-on-price": shown(p2())},
    }


if __name__ == "__main__":
    text = json.dumps(build(), indent=1, ensure_ascii=False) + "\n"
    if "--stdout" in sys.argv:
        sys.stdout.write(text)
    else:
        target = Path(__file__).resolve().parent / "pilot-recompute.json"
        target.write_text(text, encoding="utf-8")
        print(f"wrote {target}")
