# Item 2: usage statistics (min / median / max) now come only from packages/engine

## Before
`FractionScale::median/toPercent` and `UsageRangeAggregator` computed min/median/max in PHP (1e-17 integer units), while the engine had
`summariseUsage` for the same thing: two implementations, against the "every number comes from packages/engine" rule.

## After
- Engine: `summariseScaledUsage` (packages/engine/src/starting-points/usage-stats.ts) takes integer-scaled weight fractions
  (`low`, `high`, `central|null`, integer strings, `scale` = 17) and answers percent as exact decimal text; `summariseUsage` and the scaled
  function share one `summarise` core (one algorithm). `Decimal#toFixed()` is used so tiny values never come out in exponent form.
- Engine CLI mode: `packages/engine/scripts/usage-stats.ts`, NDJSON on stdin (one group per line), NDJSON on stdout (same order); a bad value
  is reported in `missing[]` (never a zero); a line that is not JSON exits 2.
- PHP: `EngineRunner::runLines()` (one process per batch). `UsageRangeAggregator` now only groups: each used record is appended to one of 64
  temporary bucket files chosen by its group (a group is never split), one bucket is read back at a time and groups go to the engine in
  batches of at most 2000 groups / 200,000 values (config `usage_ranges.stats`). The mid-point of a range-only record moved to the engine
  (`central = null`). The PHP median/percent/mid-point code is deleted; `FractionScale` keeps only `parse()` (source text -> whole units).
- ArchitectureTest: `test_usage_range_code_computes_no_statistic_in_php` fails if min/max/intdiv/array_sum/round/bc* appear in the usage-range code.

## Tests
- Vitest `usage-stats.test.ts`: the five original hand-computed cases plus the same cases as integer-scaled input, a value above 2^53, the exact
  mid-point of an odd number of units, order independence, and the refusals (no record, non-integer, low above high, bad scale).
- PHPUnit `UsageRangeStatsTest` (real engine script): the same hand-computed cases through the aggregator, ten groups across 3 buckets and
  batches of 4 groups / 7 values, and the engine refusing a reversed range (import stops).

## Parity on the REAL ChemExpo download (reachable on 2026-12-04, comptox.epa.gov)
- Downloaded again: 63,166,256 bytes, SHA-256 671e8f1aeeda8e32620b578fc75e0c50b6bd7681126da6e3ae246ff788bef6b0 (identical to the file of the first E-06 run).
- `php -d memory_limit=256M artisan etl:cpdat --file=...` on an empty DB (`etl-cpdat-real-engine-run.log`): 3,574,049 rows read, 2,154,467 in scope,
  59,728 used, **14,213 groups**; 46 s; PHP peak RSS 118,704 kB (about 116 MB) with a 256 MB limit.
- `cpdat_parity.py` (standard library only, `fractions.Fraction`, nothing shared with PHP or TypeScript) re-reads the CSV with the documented
  filters and compares every stored group: `parity-real-chemexpo.json`: **14,213 of 14,213 identical** (count, min, median, max), 0 only in Python,
  0 only in DB, 0 mismatches. Sanity: the same script on an export with one median changed reports 1 mismatch.
- Note: only 59,728 records are used, so even the old all-in-memory approach was small; the bucket spool bounds memory regardless of the file size.
