BF-1 / BF-2 evidence (run on tag formula_lab_bf1, 2026-12-04)
- weighing-sheet-{light,dark}-{desktop,mobile}.pdf : browser print-to-PDF of the weighing sheet (core-journey.spec.ts); all four now hold 625 g, 1875 g and total 2500.
- pdftotext-weighing-sheet.txt : the matching lines read back with pdftotext -layout, for each viewport.
- weighing-sheet-light-mobile-1.png : page 1 of the 390px PDF rendered (both rows visible).
BF-1 reproduction: packages/optimizer/src/tiebreak.test.ts (describe "BF-1 ...").
