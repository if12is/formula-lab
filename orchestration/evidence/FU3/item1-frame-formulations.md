# E-03: UK frame formulations (FU3 item 1)

No raw page and no real value from the service is committed (its Terms: "you may not reproduce any of the data the Service contains without first obtaining our permission"). This file holds counts and hashes only.

## Live import (formula_lab_fu3, 2026-12-04)
- Command: `php artisan etl:frame-formulations` (log: `item1-etl-frame-formulations-run.log`).
- Index lists 141 formulations; categories 1, 2, 8, 10 were read: 16 + 16 + 4 + 8 = 44 formulations.
- Snapshot SHA-256: `3ccb6d9b20ff...` (the `<main>` element of each page, so it is stable between requests; the second run printed "identical to the last import, nothing changed").
- 489 rows: 453 numeric maximum, 35 "to 100" (balance), 1 unreadable (printed `11,`, kept as printed, `max_percent` null).
- Basis: every read page's column header says "(% w/w)", so all 489 rows store `w/w`. A header without a stated basis stores null (covered by a synthetic test).
- Coverage: 44 of 141 listed formulations read; the unread ones are in categories that were not requested.

## Licence (E-12)
`licence: null`, `verified: false`, `ships_data: false`. The statement quotes the Terms section "Our material on the Service" and the footer "© Crown copyright". Permission from OPSS is an open item in HUMAN-TODO.

## M-04
Not rewritten. It gains a stored reference (`frame_formulation_limits`) and a coverage panel; nothing enforces from it.

## Screenshots
`screens/frame-{light,dark}-{desktop,mobile}.png` (synthetic demo rows, Arabic RTL).
