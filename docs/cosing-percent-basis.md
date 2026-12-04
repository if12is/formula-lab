# CosIng percent basis: what the official sources say (N-03 follow-up, 2026-12-04)

Question: do the "maximum concentration in ready for use preparation" values of Annexes III, V and VI of Regulation (EC) No 1223/2009 mean
% w/w (or % v/v, or something else)? The compliance engine refuses to compare 61 CosIng limits while this is unknown
(`COMPLIANCE_COSING_PERCENT_BASIS` unset).

## Result: NOT stated. The setting stays unset (`null`).

No general statement of the basis was found in any source that could be opened. Nothing here was decided from memory.

## What was opened and read (all fetched 2026-12-04)

1. Regulation (EC) No 1223/2009, whole text, legislation.gov.uk (the version in force in Great Britain, "U.K. LIST ..." headings; retained EU law):
   `https://www.legislation.gov.uk/eur/2009/1223/data.htm` (2.4 MB, 559,011 characters of text), plus the Annex III and Annex V pages
   `https://www.legislation.gov.uk/eur/2009/1223/annex/III`, `.../annex/V`.
   Searched for: w/w, w/v, v/v, by weight, by mass, per cent, percentage, expressed as, calculated as, ready for use.
   - The Articles (Article 1 to 40) contain no rule on how a concentration is expressed. "weight" occurs only in `weight-of-evidence`, and
     `nominal content ... given by weight or by volume` (Article 19 labelling of the net content, unrelated to ingredient limits).
   - The column header of Annexes III, V and VI is quoted verbatim, with no unit definition: "Maximum concentration in ready for use preparation"
     (Annex III header row; Annex V header row; Annex VI header row, `data.htm`).
   - Annex III footnote a: "These substances may be used singly or in combination provided that the sum of the ratios of the levels of each of
     them in the cosmetic product expressed with reference to the maximum level authorised for each of them does not exceed 1."
   - Annex III footnotes e/f: "The quantity of sodium, potassium or lithium hydroxide is expressed as weight of sodium hydroxide."
   - Annex V preamble (para 1, 2) defines "Salts" and "Esters" and the formaldehyde warning; no basis. Annex VI has footnotes only about sums and nano forms.
   - `w/w` appears 291 times, but in Annex II as the content of an impurity of a listed substance (e.g. entry 464 "Isobutane, if it contains
     >= 0,1 % w/w Butadiene"), and in single entries of Annexes III/V/VI (e.g. Annex V entry 51: "...is >= 0,1 % w/w"; entry 52: "20 % AgCl (w/w) on TiO2").
     These say what the individual entry means; they do not say what the plain column means. Individual entries state other bases of their
     own: "0,14 % (as acid)", "0,007 % (of Hg)", "calculated as thioglycolic acid" (Annex III entry 2a/2b).
2. CosIng landing page, European Commission: `https://single-market-economy.ec.europa.eu/sectors/cosmetics/cosmetic-ingredient-database_en`
   (the "Important notice" text). It says CosIng "has informative purpose and no legal value" and "Only Regulation (EC) No 1223/2009 and its
   Annexes establish whether, and under which conditions, substances may be used". No definition of the percent column.
3. Commission pages `.../cosmetics/legislation_en`, `.../cosmetic-products-specific-topics_en` and `.../preservatives_en`: link lists only.
   `https://ec.europa.eu/growth/tools-databases/cosing/` is an empty redirect shell (51 characters of text).

## What could NOT be opened

- `eur-lex.europa.eu` (the EU's own consolidated text, HTML and PDF, CELEX 32009R1223 and 02009R1223-20250501): HTTP 202 with an empty body
  (the site's challenge page) for every request, so the EU version could not be read. The GB version above was read instead; it is a
  different legal text (amended by UK statutory instruments, e.g. S.I. 2026/23), so it is not a proof of what the EU text says.
- `ec.europa.eu/docsroom` (Commission FAQs on preservatives, SCCS Notes of Guidance): the proxy refused the connection (403).
- No CosIng help or user-guide page that defines the column was found on the pages above.

## Consequence

The 61 limits (Annex III 21, Annex V 22, Annex VI 18) stay "cannot evaluate: percent basis unknown". The owner decision stays open in
`orchestration/HUMAN-TODO.md` (N-03). To close it from a source, someone with access must read the EU consolidated text (eur-lex) or the
SCCS Notes of Guidance and quote the sentence; then set `COMPLIANCE_COSING_PERCENT_BASIS` and `COMPLIANCE_COSING_PERCENT_BASIS_REFERENCE`
(the confidence stays L4 for these rows).
