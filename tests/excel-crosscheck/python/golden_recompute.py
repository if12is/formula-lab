#!/usr/bin/env python3
"""
F-11 / T-03 independent re-computation of the extended golden cases.

This script does NOT import or call the engine. Every expected value below is computed here from the textbook formula
with Python `decimal.Decimal` (50 digits, ROUND_HALF_EVEN only where a rounding is part of the case) or `fractions.Fraction`,
on inputs chosen so the arithmetic can be redone on paper (the `arith` string of each case shows it). The output
(`packages/engine/tests/golden/extended-cases.json`) is then compared with `@fl/engine` by
`packages/engine/tests/golden/extended.test.ts`; `pnpm test:crosscheck` also re-runs this script and fails when the
committed JSON is stale.

Review status of every case here: `self_reviewed` (an AI agent, not a chemist or accountant; see docs/self-review.md).
Inputs are fictional round numbers (CLAUDE.md rule 5): no market price, spec limit or category percentage is used.

Usage:  python3 -I golden_recompute.py            -> writes the JSON file next to the engine golden tests
        python3 -I golden_recompute.py --stdout   -> prints the JSON (used by the staleness test)
"""
import json
import sys
from decimal import ROUND_HALF_EVEN, Decimal, getcontext
from fractions import Fraction
from pathlib import Path

getcontext().prec = 50
D = Decimal
CASES = []


def norm(x):
    """Plain decimal string without trailing zeros (the engine's Decimal.toFixed() shape)."""
    if isinstance(x, Fraction):
        x = D(x.numerator) / D(x.denominator)
    x = D(x)
    if x == 0:
        return "0"
    return format(x.normalize(), "f")


def add(area, fn, args, expect, arith):
    CASES.append({"id": f"{area}-{sum(1 for c in CASES if c['area'] == area) + 1:03d}", "area": area, "fn": fn, "args": args, "expect": expect, "arith": arith})


def places_of(step):
    return max(-D(step).as_tuple().exponent, 0)


def quant(v, step):
    """Half-even rounding of v to a multiple of step, fixed to the step's decimals."""
    s = D(step)
    q = (D(v) / s).quantize(D(1), rounding=ROUND_HALF_EVEN) * s
    return format(q, f".{places_of(step)}f")


# ---------------------------------------------------------------- rounding (half-even, once, at display)
for v, step, why in [
    ("0.125", "0.01", "12.5 hundredths: tie, 12 is even -> 0.12"),
    ("0.135", "0.01", "13.5 hundredths: tie, 14 is even -> 0.14"),
    ("0.145", "0.01", "14.5 hundredths: tie, 14 is even -> 0.14"),
    ("0.155", "0.01", "15.5 hundredths: tie, 16 is even -> 0.16"),
    ("12.345", "0.01", "1234.5 hundredths: tie, 1234 is even -> 12.34"),
    ("12.355", "0.01", "1235.5 hundredths: tie, 1236 is even -> 12.36"),
    ("2.5", "1", "tie, 2 is even -> 2"),
    ("3.5", "1", "tie, 4 is even -> 4"),
    ("0.5", "1", "tie, 0 is even -> 0"),
    ("1.5", "1", "tie, 2 is even -> 2"),
    ("-2.5", "1", "tie, -2 is even -> -2"),
    ("0.05", "0.1", "0.5 tenths: tie, 0 is even -> 0.0"),
    ("0.15", "0.1", "1.5 tenths: tie, 2 is even -> 0.2"),
    ("0.25", "0.1", "2.5 tenths: tie, 2 is even -> 0.2"),
    ("12.5", "5", "2.5 steps of 5: tie, 2 is even -> 10"),
    ("17.5", "5", "3.5 steps of 5: tie, 4 is even -> 20"),
    ("17.4999", "0.001", "below the tie: 17.5 steps? 17499.9 thousandths -> 17500 -> 17.500"),
    ("40.625", "0.01", "4062.5 hundredths: tie, 4062 is even -> 40.62"),
    ("99.9951", "0.01", "9999.51 hundredths is above the tie -> 10000 -> 100.00"),
    ("0.0049", "0.01", "0.49 hundredths is below the tie -> 0.00"),
    ("250", "0.1", "already on the grid -> 250.0"),
    ("1234.5678", "0.1", "12345.678 tenths -> 12346 -> 1234.6"),
]:
    add("rounding", "roundToStep", [v, step], quant(v, step), f"{v} / {step} = {D(v)/D(step):f} steps; half-even: {why}")

for v in ["1.005", "1.015", "2.675", "0.125", "99.995"]:
    add("rounding", "roundMoney", [v], quant(v, "0.01"), f"EGP {v} at step 0.01 half-even")
for v in ["12.3455", "12.3445", "33.3335", "0.0005", "100"]:
    add("rounding", "roundPercent", [v], quant(v, "0.001"), f"{v} % at step 0.001 half-even")
for v, unit, res, to_g in [("1.2345", "kg", "0.1", "1234.5"), ("250.25", "g", "0.1", "250.25"), ("12.5", "g", "1", "12.5"), ("0.0005", "kg", "0.1", "0.5")]:
    add("rounding", "roundMass", [v, unit, res], quant(to_g, res), f"{v} {unit} = {to_g} g, to a {res} g scale resolution")
for v, unit, to_ml in [("1.2345", "L", "1234.5"), ("250.5", "mL", "250.5"), ("0.0005", "L", "0.5")]:
    add("rounding", "roundVolume", [v, unit], quant(to_ml, "1"), f"{v} {unit} = {to_ml} mL, rounded to whole mL half-even")

for parts, total, step in [
    (["33.333", "33.333", "33.334"], "100", "0.01"),
    (["0.125", "0.125", "0.25"], "0.5", "0.01"),
    (["10.005", "10.015"], "20.02", "0.01"),
]:
    rp = [quant(p, step) for p in parts]
    s = sum(D(x) for x in rp)
    rt = quant(total, step)
    res = D(rt) - s
    add(
        "rounding", "roundingResidual", [parts, total, step],
        {"roundedParts": rp, "sumOfRoundedParts": format(s, f".{places_of(step)}f"), "roundedTotal": rt, "residual": format(res, f".{places_of(step)}f"), "hasResidual": res != 0},
        f"each part half-even at {step}: {rp}; sum {s}; total {rt}; residual {res}",
    )

# ---------------------------------------------------------------- unit conversion
FACT = {"kg": D(1000), "g": D(1), "mg": D("0.001"), "L": D(1000), "mL": D(1)}
for v, a, b in [
    ("1", "kg", "g"), ("2.5", "kg", "g"), ("250", "g", "kg"), ("500", "mg", "g"), ("1500", "mg", "kg"), ("0.75", "kg", "mg"),
    ("1", "L", "mL"), ("0.25", "L", "mL"), ("750", "mL", "L"), ("12.5", "L", "mL"), ("5", "g", "mg"), ("0.001", "kg", "g"),
    ("1000", "mL", "L"), ("3", "kg", "kg"),
]:
    r = D(v) * FACT[a] / FACT[b]
    add("convert", "convert", [v, a, b], norm(r), f"{v} {a} x {FACT[a]:f} / {FACT[b]:f} = {norm(r)} {b}")

for g, dens, to_unit in [("1000", "0.8", "mL"), ("500", "1.25", "mL"), ("90", "0.9", "mL"), ("1", "0.5", "L"), ("2", "0.8", "L"), ("375", "1.5", "mL")]:
    ml = D(g) / D(dens)
    out = ml if to_unit == "mL" else ml / 1000
    add("convert", "massToVolume", [g, "g", dens, "g/mL", to_unit], norm(out), f"{g} g / {dens} g/mL = {norm(ml)} mL" + ("" if to_unit == "mL" else f" = {norm(out)} L"))
for ml, dens, to_unit in [("2500", "1.04", "g"), ("100", "0.9", "g"), ("1", "1.2", "kg"), ("250", "0.8", "kg"), ("1500", "0.8", "g")]:
    g = D(ml) * D(dens)
    out = g if to_unit == "g" else g / 1000
    add("convert", "volumeToMass", [ml, "mL", dens, "g/mL", to_unit], norm(out), f"{ml} mL x {dens} g/mL = {norm(g)} g" + ("" if to_unit == "g" else f" = {norm(out)} kg"))
add("convert", "massToVolumeNoDensity", ["1000", "g"], {"missing": ["density"]}, "no density given: the conversion is missing, never assumed 1 g/mL")
add("convert", "massToVolumeNoDensity", ["1", "kg"], {"missing": ["density"]}, "no density given (kg input): missing")

# ---------------------------------------------------------------- percent from weight (dosage as % of the batch)
for amt, au, bat, bu in [
    ("250", "g", "2", "kg"), ("50", "g", "1", "kg"), ("1", "kg", "8", "kg"), ("37.5", "g", "250", "g"), ("5", "g", "20", "kg"), ("100", "mg", "50", "g"),
]:
    ag = D(amt) * FACT[au]
    bg = D(bat) * FACT[bu]
    p = ag * 100 / bg
    add("dosage", "percentFromWeight", [amt, au, bat, bu], norm(p), f"{amt} {au} = {norm(ag)} g; batch {bat} {bu} = {norm(bg)} g; {norm(ag)} x 100 / {norm(bg)} = {norm(p)} %")
add("dosage", "percentFromWeight", ["10", "g", "0", "kg"], {"missing": ["batchSize"]}, "a batch of 0 is refused (division by zero is never 0 %)")
add("dosage", "percentFromWeight", ["-1", "g", "1", "kg"], {"missing": ["amount"]}, "a negative amount is refused")

# ---------------------------------------------------------------- scale (percent -> mass) and normalisation checks
for pcts, bat, unit in [
    (["62.5", "37.5"], "8", "kg"), (["50", "30", "20"], "1000", "g"), (["33.3", "33.3", "33.4"], "300", "kg"), (["99", "1"], "2.5", "kg"),
    (["12.5", "12.5", "75"], "16", "kg"), (["0.5", "99.5"], "200", "g"),
]:
    masses = [D(p) * D(bat) / 100 for p in pcts]
    tot = sum(masses)
    add("normalise", "scaleFormula", [pcts, bat, unit], {"masses": [norm(m) for m in masses], "total": norm(tot), "residual": norm(D(bat) - tot)},
        "mass = batch x p / 100: " + "; ".join(f"{bat} x {p} / 100 = {norm(m)}" for p, m in zip(pcts, masses)))

for others, qs_expect in [(["12.5", "3.25"], None), (["20", "5", "0.5"], None), (["45"], None), (["0.1"], None), (["10", "10", "10", "10"], None)]:
    bal = D(100) - sum(D(x) for x in others)
    add("normalise", "balanceQs", [others], norm(bal), f"q.s. = 100 - ({' + '.join(others)}) = {norm(bal)} %")
add("normalise", "balanceQs", [["60", "40"]], {"fail": ["QS_NON_POSITIVE_BALANCE"]}, "100 - 100 = 0: a q.s. line with nothing left is refused")
add("normalise", "balanceQs", [["70", "40"]], {"fail": ["QS_NON_POSITIVE_BALANCE"]}, "100 - 110 = -10: refused")

TOL = D("0.001")  # SUM_TOLERANCE of the engine contract (a tolerance on the percent sum, not chemistry data)
for pcts in [["33.3", "33.3", "33.4"], ["50", "49.9995"], ["50", "50.001"], ["50", "49.998"], ["50", "50.002"], ["25", "25", "25", "25"], ["99.9", "0.1"], ["60", "39"]]:
    s = sum(D(x) for x in pcts)
    dev = s - 100
    ok = abs(dev) <= TOL
    exp = {"ok": True, "sum": norm(s), "deviation": norm(dev)} if ok else {"ok": False, "codes": ["SUM_NOT_100"]}
    add("normalise", "validateFormula", [pcts], exp, f"sum {norm(s)}, deviation {norm(dev)}, tolerance +-0.001 -> {'accepted' if ok else 'rejected'}")

# ---------------------------------------------------------------- HLB (mixing rule opened at soapformulator.com/hlb-calculator)
for lines, why in [
    ([("30", "10"), ("20", "15")], ""), ([("50", "8"), ("50", "12")], ""), ([("10", "7"), ("30", "11")], ""), ([("25", "9"), ("25", "9")], ""), ([("40", "10")], ""),
]:
    num = sum(D(m) * D(r) for m, r in lines)
    den = sum(D(m) for m, r in lines)
    add("hlb", "requiredHLB", [[list(x) for x in lines]], norm(num / den), f"({' + '.join(f'{m} x {r}' for m, r in lines)}) / ({' + '.join(m for m, r in lines)}) = {norm(num)} / {norm(den)} = {norm(num/den)}")
for mh, m in [("40", "100"), ("25", "100"), ("10", "50"), ("30", "40"), ("5", "100")]:
    v = D(20) * D(mh) / D(m)
    add("hlb", "griffinHLB", [mh, m], norm(v), f"20 x {mh} / {m} = {norm(v)}")
for tgt, lo, hi, tot in [("10", "4", "14", "100"), ("12", "6", "14", "200"), ("8", "4", "12", "50"), ("9", "5", "13", "100"), ("10", "5", "15", "40")]:
    fh = (D(tgt) - D(lo)) / (D(hi) - D(lo))
    fl = 1 - fh
    add("hlb", "blendEmulsifiers", [tgt, lo, hi, tot],
        {"fractionHigh": norm(fh), "fractionLow": norm(fl), "highMass": norm(fh * D(tot)), "lowMass": norm(fl * D(tot))},
        f"f_high = ({tgt} - {lo}) / ({hi} - {lo}) = {norm(fh)}; high {norm(fh*D(tot))} g, low {norm(fl*D(tot))} g of {tot} g")
for groups in [[("2.4", "1"), ("1.9", "2")], [("3.0", "2")], [("1.5", "4"), ("0.5", "1")]]:
    sh = sum(D(h) * D(c) for h, c in groups)
    n = sum(D(c) for h, c in groups)
    v = D(7) + sh - D("0.475") * n
    add("hlb", "daviesHLB", [[list(g) for g in groups]], norm(v), f"7 + {norm(sh)} - 0.475 x {norm(n)} = {norm(v)}")
add("hlb", "blendOutsideRange", ["20", "4", "14", "100"], {"missing": ["targetHLB"]}, "target 20 is above the high emulsifier (14): no blend of the two can reach it, refused")
add("hlb", "blendOutsideRange", ["14", "4", "14", "100"], {"missing": ["targetHLB"]}, "target equal to the high emulsifier HLB is on the edge: engine contract needs low < target < high strictly (single-emulsifier case is not a blend), refused")
add("hlb", "blendOutsideRange", ["4", "4", "14", "100"], {"missing": ["targetHLB"]}, "target equal to the low emulsifier HLB: same strict-inequality contract, refused")

# ---------------------------------------------------------------- active matter and dilution
for lines in [
    [("300", "70"), ("50", "100"), ("650", "0")], [("500", "50"), ("500", "0")], [("200", "30"), ("100", "60"), ("700", "0")], [("1000", "25")], [("250", "80"), ("750", "20")],
]:
    am = sum(D(m) * D(a) / 100 for m, a in lines)
    tm = sum(D(m) for m, a in lines)
    pct = am * 100 / tm
    add("active", "activeMatterOfBlend", [[list(x) for x in lines]], {"activeMass": norm(am), "totalMass": norm(tm), "pct": norm(pct)},
        f"active = {' + '.join(f'{m} x {a}/100' for m, a in lines)} = {norm(am)} g; total {norm(tm)} g; {norm(am)} x 100 / {norm(tm)} = {norm(pct)} %")
for batch, tgt, raw in [("5000", "12", "60"), ("1000", "10", "50"), ("2000", "15", "30"), ("800", "5", "40"), ("1200", "25", "75")]:
    rm = D(batch) * D(tgt) / D(raw)
    add("active", "rawMassForTarget", [batch, tgt, raw], {"rawMass": norm(rm), "diluent": norm(D(batch) - rm)}, f"{batch} x {tgt} / {raw} = {norm(rm)} g raw; diluent {batch} - {norm(rm)} = {norm(D(batch)-rm)} g")
for ex, cur, tgt in [("2000", "30", "12"), ("1000", "26", "13"), ("500", "40", "10"), ("750", "20", "16"), ("300", "50", "25")]:
    w = D(ex) * (D(cur) / D(tgt) - 1)
    add("active", "waterToReachTarget", [ex, cur, tgt], {"water": norm(w), "final": norm(D(ex) + w)}, f"{ex} x ({cur}/{tgt} - 1) = {norm(w)} g water; final {norm(D(ex)+w)} g")
add("active", "rawMassTargetAboveRaw", ["100", "70", "60"], {"missing": ["active.target_exceeds_raw"]}, "target 70 % cannot be reached from a 60 % grade by dilution")
for batch, tgt, coa in [("3000", "3.6", "12"), ("1000", "5", "10"), ("2400", "2", "8")]:
    rm = D(batch) * D(tgt) / D(coa)
    add("active", "chlorineSameBasis", [batch, tgt, coa], {"rawMass": norm(rm), "diluent": norm(D(batch) - rm)}, f"{batch} x {tgt} / {coa} = {norm(rm)} g raw; diluent {norm(D(batch)-rm)} g")

# ---------------------------------------------------------------- saponification / SAP and neutralisation
for oils, sf, purity in [
    ([("1000", "0.14")], "5", "100"), ([("500", "0.14"), ("500", "0.128")], "0", "100"), ([("800", "0.135")], "10", "100"), ([("1000", "0.14")], "0", "50"),
    ([("250", "0.2"), ("750", "0.1")], "4", "100"), ([("400", "0.14")], "5", "95"), ([("1000", "0.14")], "50", "100"),
]:
    s = sum(D(m) * D(sap) for m, sap in oils)
    used = s * (1 - D(sf) / 100) / (D(purity) / 100)
    add("saponification", "soapLyeNaOH", [[list(o) for o in oils], sf, purity], norm(used),
        f"sum(m x SAP) = {norm(s)} g; x (1 - {sf}/100) = {norm(s*(1-D(sf)/100))}; / ({purity}/100) = {norm(used)} g NaOH")
for oils, sf in [([("800", "190")], "8"), ([("1000", "200")], "0"), ([("500", "250"), ("500", "180")], "5")]:
    s = sum(D(m) * D(sap) / 1000 for m, sap in oils)
    used = s * (1 - D(sf) / 100)
    add("saponification", "soapLyeKOH", [[list(o) for o in oils], sf, "100"], norm(used), f"sum(m x SAP/1000) = {norm(s)} g KOH; x (1 - {sf}/100) = {norm(used)}")
for m, av, strength in [("1000", "200", "80"), ("500", "150", "100"), ("2000", "40", "50"), ("250", "120", "80")]:
    pure = D(m) * D(av) / 1000
    reag = pure * 100 / D(strength)
    add("saponification", "neutralizeKOHsolid", [m, av, strength], {"pure": norm(pure), "reagent": norm(reag)}, f"{m} x {av}/1000 = {norm(pure)} g pure KOH; / {strength}% = {norm(reag)} g reagent")

# F-05: LABSA neutralisation with NaOH. 1 mol KOH neutralises the same acid as 1 mol NaOH, so the NaOH mass is the KOH mass x M_NaOH / M_KOH.
# Molar masses are the PubChem values (NaOH 39.997, KOH 56.106). The engine divides at 34 significant digits, so this block does too (same order of operations).
from decimal import localcontext

M_NAOH, M_KOH = "39.997", "56.106"
for m, av, strength, form in [("1000", "180", "99", "solid"), ("500", "250", "100", "solid"), ("2000", "200", "50", "solution"), ("250", "120", "32", "solution")]:
    with localcontext() as ctx:
        ctx.prec = 34
        factor = D(M_NAOH) / D(M_KOH)
        pure = D(m) * D(av) / D(1000) * factor
        reag = pure / D(strength) * D(100)
        water = reag - pure
    expect = {"pure": norm(pure), "reagent": norm(reag)}
    arith = f"{m} x {av}/1000 x ({M_NAOH}/{M_KOH}) = {norm(pure)} g pure NaOH; / {strength}% = {norm(reag)} g {form}"
    if form == "solution":
        expect["water"] = norm(water)
        arith += f"; water = {norm(reag)} - {norm(pure)} = {norm(water)} g"
    add("saponification", "neutralizeNaOH", [m, av, strength, form], expect, arith)
add("saponification", "neutralizeNaOH", ["1000", None, "99", "solid"], {"missing": True}, "no acid value from the COA: refused, never read as 0")
add("saponification", "neutralizeNaOH", ["1000", "180", None, "solution"], {"missing": True}, "no reagent concentration: refused, never read as 100 %")

# ---------------------------------------------------------------- pH titration (linear interpolation on the measured curve)
CURVES = [
    ([("0", "9"), ("1", "8"), ("2", "7")], "7.5", "2000", "pctWW"),
    ([("0", "9"), ("1", "8"), ("2", "7")], "8.5", "1000", "pctWW"),
    ([("0", "10"), ("2", "8"), ("6", "6")], "7", "500", "pctWW"),
    ([("0", "10"), ("2", "8"), ("6", "6")], "9", "4000", "gPerKg"),
]
for pts, tgt, batch_g, unit in CURVES:
    # find the bracketing segment, interpolate added(pH) linearly (pH falls as reagent is added)
    pts = [(D(a), D(p)) for a, p in pts]
    t = D(tgt)
    added = None
    for (a1, p1), (a2, p2) in zip(pts, pts[1:]):
        if min(p1, p2) <= t <= max(p1, p2):
            added = a1 + (t - p1) * (a2 - a1) / (p2 - p1)
            break
    amount = added * D(batch_g) / 100 if unit == "pctWW" else added * D(batch_g) / 1000
    add("ph", "reagentForTargetPH", [[[norm(a), norm(p)] for a, p in pts], tgt, batch_g, unit], {"added": norm(added), "amountG": norm(amount)},
        f"added = a1 + (pH - p1)(a2 - a1)/(p2 - p1) = {norm(added)} ({'% w/w' if unit == 'pctWW' else 'g/kg'}); grams = {norm(amount)} for {batch_g} g")
add("ph", "reagentForTargetPH", [[["0", "9"], ["1", "8"], ["2", "7"]], "6", None, "pctWW"], {"missing": ["targetPH"]}, "pH 6 lies outside the measured 7..9: never extrapolated")

# ---------------------------------------------------------------- cost: per-kg, wastage, litre, pack
for pk, w in [("28.1", "20"), ("40", "20"), ("30", "25"), ("12", "50"), ("10", "0"), ("90", "10"), ("27", "10")]:
    v = D(pk) / (1 - D(w) / 100)
    add("cost", "costPerNetKg", [pk, w], norm(v), f"{pk} / (1 - {w}/100) = {pk} / {norm(1-D(w)/100)} = {norm(v)} EGP/kg net")
add("cost", "costPerNetKg", [["10", "100"]][0], {"missing": True}, "wastage 100 % leaves nothing to sell: refused, not a division by zero")
for pk, rho in [("12.5", "1.04"), ("35.125", "1.25"), ("20", "0.9"), ("8", "1.5")]:
    v = D(pk) * D(rho)
    add("cost", "costPerLitre", [pk, rho], norm(v), f"{pk} EGP/kg x {rho} kg/L = {norm(v)} EGP/L")
for pk, kg, pack in [("35.125", "0.4", "1.2"), ("20", "0.5", "3"), ("12", "1", "0"), ("8", "0.25", "1.5")]:
    v = D(pk) * D(kg) + D(pack)
    add("cost", "costPerPack", [pk, kg, pack], norm(v), f"{pk} x {kg} + {pack} = {norm(v)} EGP/pack")
for lines, prices in [
    ([("A", "50"), ("B", "30"), ("C", "20")], {"A": "20", "B": "60", "C": "0.5"}),
    ([("A", "70"), ("B", "30")], {"A": "8", "B": "80"}),
    ([("A", "100")], {"A": "12.5"}),
    ([("A", "25"), ("B", "75")], {"A": "40", "B": "4"}),
]:
    c = sum(D(p) / 100 * D(prices[m]) for m, p in lines)
    add("cost", "materialCostPerKg", [[list(x) for x in lines], prices], norm(c), f"sum(p/100 x price) = {' + '.join(f'{p}/100 x {prices[m]}' for m, p in lines)} = {norm(c)} EGP/kg")
add("cost", "materialCostPerKgGap", [[["A", "60"], ["B", "40"]], {"A": "10"}], {"missing": ["B"]}, "B has no price: the material cost is missing, not 6 EGP/kg")
for pk, w, p in [("20", "20", "20"), ("30", "25", "25"), ("15", "0", "50")]:
    v = D(pk) / (1 - D(p) / 100)
    add("cost", "priceByMargin", [pk, p], norm(v), f"{pk} / (1 - {p}/100) = {norm(v)}")
for c, m in [("45", "10"), ("40", "20"), ("30", "40"), ("36", "75"), ("9", "0")]:
    v = D(c) / (1 - D(m) / 100)
    add("cost", "priceByMargin", [c, m], norm(v), f"{c} / (1 - {m}/100) = {norm(v)}")
add("cost", "priceByMargin", ["10", "100"], {"missing": ["cost.margin_must_be_below_100"]}, "a 100 % margin on price has no finite price")
add("cost", "priceByMargin", ["10", "-5"], {"missing": ["cost.margin_must_be_non_negative"]}, "a negative margin is refused")

# ---------------------------------------------------------------- price ladder (forward / backward / margin helpers)
def apply_margin(c, pct, basis):
    m = D(pct) / 100
    return c * (1 + m) if basis == "markup_on_cost" else c / (1 - m)


def remove_margin(s, pct, basis):
    m = D(pct) / 100
    return s / (1 + m) if basis == "markup_on_cost" else s * (1 - m)


LADDERS = [
    ("40", "markup_on_cost", "25", "4", "10", "20", "14"),
    ("24", "margin_on_price", "20", "3", "25", "20", "14"),
    ("100", "markup_on_cost", "10", "0", "10", "10", "14"),
    ("50", "markup_on_cost", "20", "5", "20", "25", "14"),
    ("30", "margin_on_price", "25", "2", "20", "20", "14"),
    ("8", "markup_on_cost", "50", "1", "20", "30", "14"),
    ("60", "markup_on_cost", "25", "0", "10", "20", None),
    ("20", "margin_on_price", "50", "2", "20", "50", None),
]
for cost, basis, fm, dist, wm, rm, vat in LADDERS:
    f = apply_margin(D(cost), fm, basis)
    w = f + D(dist)
    wp = apply_margin(w, wm, basis)
    rp = apply_margin(wp, rm, basis)
    vv = rp * D(vat) / 100 if vat else None
    shelf = rp + vv if vat else None
    add("pricing", "forwardWaterfall", [cost, basis, fm, dist, wm, rm, vat],
        {"factory": norm(f), "wholesaler": norm(w), "retailer": norm(wp), "exVat": norm(rp), "vat": norm(vv) if vat else None, "shelf": norm(shelf) if vat else None},
        f"{basis}: factory {norm(f)}; +dist {dist} = {norm(w)}; wholesaler margin -> {norm(wp)}; retailer margin -> {norm(rp)}" + (f"; VAT {vat}% = {norm(vv)}; shelf {norm(shelf)}" if vat else "; no VAT"))
for cost, basis, fm, dist, wm, rm, vat in LADDERS:
    if not vat:
        continue
    f = apply_margin(D(cost), fm, basis)
    wp = apply_margin(f + D(dist), wm, basis)
    rp = apply_margin(wp, rm, basis)
    shelf = rp * (1 + D(vat) / 100)
    for fill_kg, nonf in [("0.5", "3")]:
        ex = shelf / (1 + D(vat) / 100)
        ret = remove_margin(ex, rm, basis)
        who = remove_margin(ret, wm, basis)
        fac = who - D(dist)
        mu = remove_margin(fac, fm, basis)
        mpk = mu / D(fill_kg)
        mfpk = (mu - D(nonf)) / D(fill_kg)
        add("pricing", "backwardWaterfall", [norm(shelf), vat, rm, wm, dist, fm, basis, fill_kg, nonf],
            {"exVat": norm(ex), "retailer": norm(ret), "wholesaler": norm(who), "factory": norm(fac), "maxUnit": norm(mu), "maxPerKg": norm(mpk), "maxFormulaPerKg": norm(mfpk)},
            f"shelf {norm(shelf)} / (1+{vat}/100) = {norm(ex)}; undo retailer -> {norm(ret)}; undo wholesaler -> {norm(who)}; - dist {dist} = {norm(fac)}; undo factory -> max unit cost {norm(mu)} (round trip of cost {cost})")
for c, pct, basis in [("40", "25", "markup_on_cost"), ("40", "20", "margin_on_price"), ("100", "10", "markup_on_cost"), ("90", "25", "margin_on_price"), ("12", "50", "margin_on_price"), ("200", "0", "markup_on_cost")]:
    a = apply_margin(D(c), pct, basis)
    add("pricing", "applyMargin", [c, pct, basis], norm(a), f"{basis}: {c} with {pct}% -> {norm(a)}")
    r = remove_margin(a, pct, basis)
    add("pricing", "removeMargin", [norm(a), pct, basis], norm(r), f"{basis}: {norm(a)} without {pct}% -> {norm(r)} (back to {c})")

# ---------------------------------------------------------------- landed-cost style allocation (largest remainder, exact)
def allocate(total, weights, places=2):
    unit = 10**places
    units = int(D(total) * unit)
    w = [Fraction(x) for x in weights]
    s = sum(w)
    floors, rem = [], []
    for x in w:
        q = Fraction(units) * x / s
        fl = q.numerator // q.denominator
        floors.append(fl)
        rem.append(q - fl)
    left = units - sum(floors)
    order = sorted(range(len(w)), key=lambda i: (-rem[i], i))
    bonus = set(order[:left])
    return [format(D(floors[i] + (1 if i in bonus else 0)) / unit, f".{places}f") for i in range(len(w))]


for total, weights, places in [
    ("100", ["1", "1", "1"], 2), ("10", ["1", "1", "1"], 2), ("1000", ["500", "300", "200"], 2), ("0.05", ["1", "1"], 2), ("100", ["2", "1"], 2),
    ("7", ["1", "1", "1", "1"], 2), ("1", ["3", "3", "3"], 3), ("500", ["120", "80", "300"], 0), ("12.34", ["10"], 2), ("100", ["0", "1"], 2),
]:
    res = allocate(total, weights, places)
    assert sum(D(x) for x in res) == D(total), (total, weights, res)
    add("allocate", "allocateExact", [total, weights, places], res, f"largest-remainder split of {total} by weights {weights} at {places} dp -> {res}; the parts add back to exactly {total}")
add("allocate", "allocateExact", ["100", ["0", "0"], 2], {"missing": ["landed.allocation_basis_zero"]}, "all-zero weights: no basis to allocate on, refused")
add("allocate", "allocateExact", ["0.005", ["1", "1"], 2], {"missing": ["landed.charge_amount_precision"]}, "a charge finer than one cent is refused, not silently rounded")

# ---------------------------------------------------------------- pieces / cartons / pallets
for fn, v, cfg in [
    ("piecesToCartons", "1000", {"unitsPerCarton": "12"}), ("piecesToCartons", "24", {"unitsPerCarton": "12"}), ("piecesToCartons", "11", {"unitsPerCarton": "12"}),
    ("cartonsToPieces", "7", {"unitsPerCarton": "12"}), ("cartonsToPallets", "47", {"cartonsPerPallet": "20"}), ("palletsToCartons", "3", {"cartonsPerPallet": "20"}),
    ("piecesToPallets", "1000", {"unitsPerCarton": "12", "cartonsPerPallet": "20"}), ("piecesToPallets", "480", {"unitsPerCarton": "12", "cartonsPerPallet": "20"}),
    ("palletsToPieces", "2", {"unitsPerCarton": "6", "cartonsPerPallet": "50"}),
]:
    n = int(v)
    if fn == "piecesToCartons":
        per = int(cfg["unitsPerCarton"]); exp = {"whole": str(n // per), "remainder": str(n % per)}; ar = f"{n} = {n//per} x {per} + {n%per}"
    elif fn == "cartonsToPieces":
        per = int(cfg["unitsPerCarton"]); exp = str(n * per); ar = f"{n} x {per} = {n*per}"
    elif fn == "cartonsToPallets":
        per = int(cfg["cartonsPerPallet"]); exp = {"whole": str(n // per), "remainder": str(n % per)}; ar = f"{n} = {n//per} x {per} + {n%per}"
    elif fn == "palletsToCartons":
        per = int(cfg["cartonsPerPallet"]); exp = str(n * per); ar = f"{n} x {per} = {n*per}"
    elif fn == "piecesToPallets":
        per = int(cfg["unitsPerCarton"]) * int(cfg["cartonsPerPallet"]); exp = {"whole": str(n // per), "remainder": str(n % per)}; ar = f"per pallet {per}; {n} = {n//per} x {per} + {n%per}"
    else:
        per = int(cfg["unitsPerCarton"]) * int(cfg["cartonsPerPallet"]); exp = str(n * per); ar = f"{n} x {per} = {n*per}"
    add("count", fn, [v, cfg], exp, ar)
add("count", "piecesToCartons", ["100", {}], {"missing": ["unitsPerCarton"]}, "no pieces-per-carton configured: missing, never assumed")
add("count", "piecesToPallets", ["100", {"unitsPerCarton": "12"}], {"missing": ["cartonsPerPallet"]}, "no cartons-per-pallet configured: missing")

# ---------------------------------------------------------------- packaging fill and BOM
for nom, unit, ov in [("500", "mL", "2"), ("250", "g", "4"), ("1", "kg", "0"), ("750", "mL", "1.5"), ("100", "g", "10")]:
    act = D(nom) + D(nom) * D(ov) / 100
    add("fill", "actualFill", [nom, unit, ov], norm(act), f"{nom} + {nom} x {ov}/100 = {norm(act)} {unit}")
add("fill", "actualFill", ["500", "mL", None], {"missing": ["overfillPct"]}, "no overfill percentage given: missing, not 0 %")
for fn, v, rho in [("fillMassFromVolume", "500", "0.9"), ("fillMassFromVolume", "250", "1.2"), ("volumeFromMass", "450", "0.9"), ("volumeFromMass", "120", "1.2")]:
    out = D(v) * D(rho) if fn == "fillMassFromVolume" else D(v) / D(rho)
    add("fill", fn, [v, rho], norm(out), f"{v} {'mL x' if fn=='fillMassFromVolume' else 'g /'} {rho} = {norm(out)} {'g' if fn=='fillMassFromVolume' else 'mL'}")

for items, packing in [
    ([("bottle", "4", "1", "20", "unit")], None),
    ([("jar", "3", "1", "25", "unit")], None),
    ([("cap", "1", "1", "0", "unit"), ("label", "0.45", "1", "10", "unit")], None),
    ([("sprayer", "5", "2", "0", "unit")], None),
    ([("bottle", "4", "1", "20", "unit"), ("carton", "12", "1", "0", "carton")], {"unitsPerCarton": "12"}),
    ([("box", "6", "1", "0", "carton"), ("pallet", "300", "1", "0", "pallet")], {"unitsPerCarton": "12", "cartonsPerPallet": "25"}),
]:
    lines = []
    for iid, price, q, rej, level in items:
        c = D(price) * D(q)
        if level == "carton":
            c = c / D(packing["unitsPerCarton"])
        elif level == "pallet":
            c = c / (D(packing["unitsPerCarton"]) * D(packing["cartonsPerPallet"]))
        lines.append(c / (1 - D(rej) / 100))
    add("packaging", "packagingCostPerUnit", [[list(i) for i in items], packing], {"lines": [norm(x) for x in lines], "total": norm(sum(lines))},
        "each item: price x qty (/ pieces per level) / (1 - reject/100) = " + ", ".join(norm(x) for x in lines) + f"; total {norm(sum(lines))}")
add("packaging", "packagingCostPerUnit", [[["bottle", "4", "1", "100", "unit"]], None], {"missing": ["packaging.reject_out_of_range"]}, "a 100 % reject rate has no finite cost: refused")


# ---------------------------------------------------------------- optimizer sanity (LP solved by vertex enumeration with Fractions)
OPT_CASES = []


def lp_one_active(materials, active_min, forbidden=(), active_max=None):
    """min cost of 100 kg-percent: water (price w) balances; exactly one active material enters at a vertex."""
    water = next(m for m in materials if m[2] == "0")
    best = None
    for mid, price, act in materials:
        if act == "0" or mid in forbidden:
            continue
        x = Fraction(active_min) * 100 / Fraction(act)  # x% of material gives x*act/100 = active_min  ->  x = active_min*100/act
        if x > 100 or (active_max is not None and Fraction(x) * Fraction(act) / 100 > Fraction(active_max)):
            continue
        cost = x * Fraction(price) / 100 + (100 - x) * Fraction(water[1]) / 100
        if best is None or cost < best[0]:
            best = (cost, mid, x)
    if best is None:
        return None
    cost, mid, x = best
    return {"formula": {water[0]: format(D((100 - x).numerator) / D((100 - x).denominator), ".3f"), mid: format(D(x.numerator) / D(x.denominator), ".3f")}, "cost": norm(D(cost.numerator) / D(cost.denominator))}


for mats, amin, forb, why in [
    ([("AAA", "60", "40"), ("WATER", "1", "0")], "20", (), "A 40 % active: x = 20 x 100 / 40 = 50 %; cost = 50 x 60/100 + 50 x 1/100"),
    ([("AAA", "200", "80"), ("WATER", "1", "0")], "8", (), "A 80 % active: x = 8 x 100 / 80 = 10 %; cost = 10 x 200/100 + 90 x 1/100"),
    ([("S1", "80", "40"), ("S2", "30", "20"), ("WATER", "1", "0")], "10", (), "per active-kg S1 = 80/0.4 = 200, S2 = 30/0.2 = 150: S2 is cheaper, x = 10 x 100 / 20 = 50 %"),
    ([("S1", "80", "40"), ("S2", "30", "20"), ("WATER", "1", "0")], "10", ("S2",), "S2 forbidden: S1 only, x = 10 x 100 / 40 = 25 %; cost = 25 x 80/100 + 75 x 1/100"),
    ([("AAA", "100", "50"), ("WATER", "1", "0")], "5", (), "A 50 % active: x = 5 x 100 / 50 = 10 %; cost = 10 x 100/100 + 90 x 1/100"),
    ([("S1", "80", "40"), ("S2", "20", "20"), ("WATER", "1", "0")], "6", (), "per active-kg S1 200, S2 100 -> S2: x = 6 x 100 / 20 = 30 %; cost = 30 x 20/100 + 70 x 1/100"),
]:
    sol = lp_one_active(mats, amin, forb)
    OPT_CASES.append({"id": f"opt-{len(OPT_CASES)+1:03d}", "materials": [list(m) for m in mats], "activeMin": amin, "forbidden": list(forb), "expect": sol, "arith": why + f" = {sol['cost']} EGP/kg"})
OPT_CASES.append({"id": f"opt-{len(OPT_CASES)+1:03d}", "materials": [["AAA", "100", "50"], ["WATER", "1", "0"]], "activeMin": "60", "forbidden": [], "expect": None, "arith": "50 % is the most active matter 100 kg of the only active grade can give; 60 % is infeasible, the optimizer must say so, not return a formula"})

if __name__ == "__main__":
    out = json.dumps({"generator": "tests/excel-crosscheck/python/golden_recompute.py", "reviewStatus": "self_reviewed", "cases": CASES}, indent=1, ensure_ascii=False) + "\n"
    if "--stdout" in sys.argv:
        sys.stdout.write(out)
    elif "--stdout-optimizer" in sys.argv:
        sys.stdout.write(json.dumps({"generator": "tests/excel-crosscheck/python/golden_recompute.py", "reviewStatus": "self_reviewed", "cases": OPT_CASES}, indent=1) + "\n")
    else:
        target = Path(__file__).resolve().parents[3] / "packages" / "engine" / "tests" / "golden" / "extended-cases.json"
        target.write_text(out, encoding="utf-8")
        print(f"wrote {len(CASES)} cases to {target}")
        opt = Path(__file__).resolve().parents[3] / "packages" / "optimizer" / "tests" / "golden" / "optimizer-cases.json"
        opt.parent.mkdir(parents=True, exist_ok=True)
        opt.write_text(json.dumps({"generator": "tests/excel-crosscheck/python/golden_recompute.py", "reviewStatus": "self_reviewed", "cases": OPT_CASES}, indent=1) + "\n", encoding="utf-8")
        print(f"wrote {len(OPT_CASES)} optimizer cases to {opt}")
