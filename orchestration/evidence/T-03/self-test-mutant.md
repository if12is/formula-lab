# Excel cross-check: self-test-mutant

Result: **FAIL** | compared 11 | equal 9 | different/error 2 | problems 0

Rule: Excel cached double normalised to 12 dp; engine decimal and Excel rounded half-even to the key display step; PASS = equal after rounding.

## /home/user/formula-lab/orchestration/evidence/T-03/workbooks/mutant-formula.xlsx

Values from: libreoffice | cases: mutant

| case | key | excel (raw) | engine (raw) | dp | excel rounded | engine rounded | diff | status | note |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| mutant | `out.formula_total_pct` | 100 | 100 | 3 | 100.000 | 100.000 | 0 | OK | percent 0.001 |
| mutant | `out.mat.1.mass_kg` | 48.4 | 48.4 | 4 | 48.4000 | 48.4000 | 0 | OK | mass in kg 0.0001 (= 0.1 g) |
| mutant | `out.mat.2.mass_kg` | 31.4 | 31.4 | 4 | 31.4000 | 31.4000 | 0 | OK | mass in kg 0.0001 (= 0.1 g) |
| mutant | `out.mat.3.mass_kg` | 0.2 | 0.2 | 4 | 0.2000 | 0.2000 | 0 | OK | mass in kg 0.0001 (= 0.1 g) |
| mutant | `out.total_mass_kg` | 80 | 80 | 4 | 80.0000 | 80.0000 | 0 | OK | mass in kg 0.0001 (= 0.1 g) |
| mutant | `out.cost_per_kg` | 11.077 | 11.077 | 2 | 11.08 | 11.08 | 0 | OK | money 0.01 |
| mutant | `out.cost_per_net_kg` | 11.245685279188 | 11.24568527918781725888324873096447 | 2 | 11.25 | 11.25 | 0 | OK | money 0.01 |
| mutant | `out.unit.product` | 2.811421319797 | 2.811421319797 | 2 | 2.81 | 2.81 | 0 | OK | money 0.01 |
| mutant | `out.unit.packaging` | 5.05 | 5.262406015037593984962406015037594 | 2 | 5.05 | 5.26 | 0.21 | DIFF | money 0.01; strict(9dp) diff 0.212406015 |
| mutant | `out.unit.conversion` | 0.12 | 0.12 | 2 | 0.12 | 0.12 | 0 | OK | money 0.01 |
| mutant | `out.unit_cost` | 7.981421319797 | 8.193827334834593984962406015037594 | 2 | 7.98 | 8.19 | 0.21 | DIFF | money 0.01; strict(9dp) diff 0.212406015 |
