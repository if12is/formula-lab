# Third-party data licences and attribution (E-12 note for E-01, E-07, E-13)

Status: licence terms NOT verified. Nothing below is legal advice; the owner decides (see `orchestration/HUMAN-TODO.md`).

## CosIng (European Commission), Annexes II to VI

- Source: `https://api.tech.ec.europa.eu/cosing20/1.0/api/annexes/{II..VI}/export-csv`, retrieved 2026-12-04, document version "Last update: 13/11/2026".
- What was read on the CosIng site this session: "Please note that CosIng database has informative purpose and no legal value." and "CosIng is a non-legally binding information database ... Only Regulation (EC) No 1223/2009 and its Annexes establish whether, and under which conditions, substances may be used in cosmetic products."
- Reuse terms: NOT read. The Commission legal notice and reuse pages (commission.europa.eu) were blocked from the build environment. `config/reference_data.php` keeps `licence = null`, `verified = false`.
- Attribution used on the screen and in every import report: "Source: European Commission, CosIng database (Regulation (EC) No 1223/2009, Annexes II to VI)."
- Consequence for the product: the data is shown as reference, never as the legal text. Every row carries its source URL, retrieval date and version.

## IFRA Standards, 51st Amendment

- Source: IFRA Standards overview sheet (xlsx) and "Guidance for the use of IFRA Standards" (pdf), both on `d3t14p1xronwr0.cloudfront.net`, retrieved 2026-12-04. Limits were cross-checked against the 263 individual standard PDFs (3186 cells, 0 mismatches; `orchestration/evidence/E-01-E-07-E-13/crosscheck-ifra-pdfs.log`).
- What was read: the site footer "Copyright (c) 2026 IFRA", and in the overview sheet: "The information included in the individual IFRA Standards prevail over the information from this Excel file. IFRA cannot guarantee the correctness of the content and therefore recommends to verify the information with the individual Standards in case of doubts."
- Reuse terms: only a copyright line was found; no licence granting redistribution. `licence = null`, `verified = false`.
- Attribution used: "Source: IFRA Standards, 51st Amendment (International Fragrance Association), Copyright IFRA."
- Consequence for the product: the IFRA limits must be checked against the individual standard (the screen links each standard PDF). Do not ship the imported tables inside a distributed package until the owner has cleared the licence with IFRA.

## What the importers keep, per run

Raw file under `storage/app/private/reference-data/raw/<dataset>/<sha256>.<ext>`, a Markdown report under `reference-data/reports/<dataset>/`, and a `reference_imports` row (hash, source URL, version, counts, gaps, licence note). Live-run copies are in `orchestration/evidence/E-01-E-07-E-13/`.
