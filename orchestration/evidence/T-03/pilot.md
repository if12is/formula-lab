# Excel cross-check: pilot

Result: **PASS** | compared 40 | equal 40 | different/error 0 | problems 0

Rule: Excel cached double normalised to 12 dp; engine decimal and Excel rounded half-even to the key display step; PASS = equal after rounding.

## /home/user/formula-lab/orchestration/evidence/T-03/workbooks/pilot.xlsx

Values from: libreoffice | cases: P1-lotion-economy, P2-margin-on-price, P3-cream-fractional

| case | key | excel (raw) | engine (raw) | dp | excel rounded | engine rounded | diff | status | note |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| P1-lotion-economy | `out.formula_total_pct` | 100 | 100 | 3 | 100.000 | 100.000 | 0 | OK | percent 0.001 |
| P1-lotion-economy | `out.mat.1.mass_kg` | 145 | 145 | 4 | 145.0000 | 145.0000 | 0 | OK | mass in kg 0.0001 (= 0.1 g) |
| P1-lotion-economy | `out.mat.2.mass_kg` | 40 | 40 | 4 | 40.0000 | 40.0000 | 0 | OK | mass in kg 0.0001 (= 0.1 g) |
| P1-lotion-economy | `out.mat.3.mass_kg` | 10 | 10 | 4 | 10.0000 | 10.0000 | 0 | OK | mass in kg 0.0001 (= 0.1 g) |
| P1-lotion-economy | `out.mat.4.mass_kg` | 5 | 5 | 4 | 5.0000 | 5.0000 | 0 | OK | mass in kg 0.0001 (= 0.1 g) |
| P1-lotion-economy | `out.total_mass_kg` | 200 | 200 | 4 | 200.0000 | 200.0000 | 0 | OK | mass in kg 0.0001 (= 0.1 g) |
| P1-lotion-economy | `out.cost_per_kg` | 12.145 | 12.145 | 2 | 12.14 | 12.14 | 0 | OK | money 0.01; near a rounding tie |
| P1-lotion-economy | `out.cost_per_net_kg` | 12.45641025641 | 12.45641025641025641025641025641026 | 2 | 12.46 | 12.46 | 0 | OK | money 0.01 |
| P1-lotion-economy | `out.unit.product` | 6.228205128205 | 6.228205128205 | 2 | 6.23 | 6.23 | 0 | OK | money 0.01 |
| P1-lotion-economy | `out.unit.packaging` | 6 | 6 | 2 | 6.00 | 6.00 | 0 | OK | money 0.01 |
| P1-lotion-economy | `out.unit.conversion` | 0.4 | 0.4 | 2 | 0.40 | 0.40 | 0 | OK | money 0.01 |
| P1-lotion-economy | `out.unit_cost` | 12.628205128205 | 12.628205128205 | 2 | 12.63 | 12.63 | 0 | OK | money 0.01 |
| P1-lotion-economy | `out.wf.factory_price` | 15.153846153846 | 15.153846153846 | 2 | 15.15 | 15.15 | 0 | OK | money 0.01 |
| P1-lotion-economy | `out.wf.wholesaler_purchase_price` | 16.653846153846 | 16.653846153846 | 2 | 16.65 | 16.65 | 0 | OK | money 0.01 |
| P1-lotion-economy | `out.wf.retailer_purchase_price` | 18.319230769231 | 18.3192307692306 | 2 | 18.32 | 18.32 | 0 | OK | money 0.01 |
| P1-lotion-economy | `out.wf.price_ex_vat` | 22.899038461538 | 22.89903846153825 | 2 | 22.90 | 22.90 | 0 | OK | money 0.01 |
| P1-lotion-economy | `out.wf.vat_amount` | 3.205865384615 | 3.205865384615355 | 2 | 3.21 | 3.21 | 0 | OK | money 0.01 |
| P1-lotion-economy | `out.wf.shelf_price` | 26.104903846154 | 26.104903846153605 | 2 | 26.10 | 26.10 | 0 | OK | money 0.01 |
| P2-margin-on-price | `out.wf.factory_price` | 24 | 24 | 2 | 24.00 | 24.00 | 0 | OK | money 0.01 |
| P2-margin-on-price | `out.wf.wholesaler_purchase_price` | 26 | 26 | 2 | 26.00 | 26.00 | 0 | OK | money 0.01 |
| P2-margin-on-price | `out.wf.retailer_purchase_price` | 32.5 | 32.5 | 2 | 32.50 | 32.50 | 0 | OK | money 0.01 |
| P2-margin-on-price | `out.wf.price_ex_vat` | 40.625 | 40.625 | 2 | 40.62 | 40.62 | 0 | OK | money 0.01; near a rounding tie |
| P2-margin-on-price | `out.wf.vat_amount` | 5.6875 | 5.6875 | 2 | 5.69 | 5.69 | 0 | OK | money 0.01 |
| P2-margin-on-price | `out.wf.shelf_price` | 46.3125 | 46.3125 | 2 | 46.31 | 46.31 | 0 | OK | money 0.01 |
| P2-margin-on-price | `out.pm.price` | 24 | 24 | 2 | 24.00 | 24.00 | 0 | OK | money 0.01 |
| P2-margin-on-price | `out.conv.mass_g` | 450 | 450 | 1 | 450.0 | 450.0 | 0 | OK | mass in g 0.1 |
| P2-margin-on-price | `out.conv.volume_ml` | 2500 | 2500 | 0 | 2500 | 2500 | 0 | OK | volume mL 1 |
| P2-margin-on-price | `out.conv.volume_from_mass_ml` | 468.75 | 468.75 | 0 | 469 | 469 | 0 | OK | volume mL 1 |
| P2-margin-on-price | `out.conv.mass_from_volume_g` | 2400 | 2400 | 1 | 2400.0 | 2400.0 | 0 | OK | mass in g 0.1 |
| P3-cream-fractional | `out.formula_total_pct` | 100 | 100 | 3 | 100.000 | 100.000 | 0 | OK | percent 0.001 |
| P3-cream-fractional | `out.mat.1.mass_kg` | 48.4 | 48.4 | 4 | 48.4000 | 48.4000 | 0 | OK | mass in kg 0.0001 (= 0.1 g) |
| P3-cream-fractional | `out.mat.2.mass_kg` | 31.4 | 31.4 | 4 | 31.4000 | 31.4000 | 0 | OK | mass in kg 0.0001 (= 0.1 g) |
| P3-cream-fractional | `out.mat.3.mass_kg` | 0.2 | 0.2 | 4 | 0.2000 | 0.2000 | 0 | OK | mass in kg 0.0001 (= 0.1 g) |
| P3-cream-fractional | `out.total_mass_kg` | 80 | 80 | 4 | 80.0000 | 80.0000 | 0 | OK | mass in kg 0.0001 (= 0.1 g) |
| P3-cream-fractional | `out.cost_per_kg` | 11.077 | 11.077 | 2 | 11.08 | 11.08 | 0 | OK | money 0.01 |
| P3-cream-fractional | `out.cost_per_net_kg` | 11.245685279188 | 11.24568527918781725888324873096447 | 2 | 11.25 | 11.25 | 0 | OK | money 0.01 |
| P3-cream-fractional | `out.unit.product` | 2.811421319797 | 2.811421319797 | 2 | 2.81 | 2.81 | 0 | OK | money 0.01 |
| P3-cream-fractional | `out.unit.packaging` | 5.262406015038 | 5.262406015037593984962406015037594 | 2 | 5.26 | 5.26 | 0 | OK | money 0.01 |
| P3-cream-fractional | `out.unit.conversion` | 0.12 | 0.12 | 2 | 0.12 | 0.12 | 0 | OK | money 0.01 |
| P3-cream-fractional | `out.unit_cost` | 8.193827334835 | 8.193827334834593984962406015037594 | 2 | 8.19 | 8.19 | 0 | OK | money 0.01 |
