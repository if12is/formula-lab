# Item 3: ReferenceImportTest:132 (CosIng removed_at) failed intermittently in the full run

Reproduced on the first full PHPUnit run on formula_lab_fu3 (1 failed, 2048 passed, 420 s):
`ReferenceImportTest::test_a_removed_entry_that_comes_back_is_cleared_and_reported`, line 132 `assertNull(gamma->removed_at)`.

## Cause
`ReferenceImportRunner` decides "is this file identical to the last import?" with
`ReferenceImport::where(dataset)->latest('created_at')->first()`. `reference_imports.created_at` is `timestamps()` = second precision.
The test imports v1, v2, v1 within one second, so all three rows tie on `created_at`; with a tie PostgreSQL returns any of them
(order depends on the plan and on physical tuple order, which differs between a fresh test DB alone and the long full run).
When "the last import" came back as the first v1 row, the third import (v1 again) was treated as byte-identical => "unchanged",
nothing was written, and the entry removed by v2 stayed removed.
This is a production bug too (two imports inside one second, e.g. `--force` right after a run), not only a test problem.
No shared state between test classes was involved (RefreshDatabase, own Clock), and no seeded rows.

## Demonstration (psql, formula_lab_fu3, rolled back)
Three rows with the same `created_at`, `order by created_at desc limit 1` with the seq scan plan returned the OLDEST row (n=1);
after rewriting two tuples (physical order changes) it returned n=3. Same query, same data, different answer.

## Fix
Migration 2026_12_04_800000 adds a monotonic identity column `seq` (unique) to `reference_imports` and `usage_range_imports`
(existing rows numbered in created_at order). `ReferenceImport::newestFirst()` / `UsageRangeImport::newestFirst()` order by `seq`; every
"latest import" lookup (runner, quality report, sources panel, licence register, IFRA export, CPDat importer/page/starting points) and the
tests use it. New test: `test_imports_made_in_the_same_instant_are_still_compared_with_the_newest_one` (time frozen so created_at ties by construction).

## CoaExtractionTest
Not reproduced: 1 full run (passed), 8 isolated runs (all passed). Its queries order by `position` / `id` or use a single row;
no `created_at` tie or clock dependency was found by reading it. Reported as "not reproduced, no cause found" rather than claimed fixed.
