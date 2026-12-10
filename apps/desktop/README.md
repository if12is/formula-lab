# @fl/desktop

Formula Lab offline desktop app (S-09): Electron shell + SQLite mirror + outbox sync + the update channel (V-06).
Specs: `plan/02-specs/desktop-offline.md`. Release runbook: `docs/releasing.md`.

## Commands
- `pnpm --filter @fl/desktop test` / `typecheck`: Vitest / tsc.
- `pnpm --filter @fl/desktop start`: build and run Electron from `dist/`.
- `pnpm --filter @fl/desktop package [--win|--linux|--mac] [dir]`: build -> `stage/` -> electron-builder into `release/` (never publishes). `dir` = unpacked app only.
- `node scripts/apply-version.mjs app-v1.2.3`: CI sets the version from the git tag.

## Packaging (electron-builder 26.18.1, pinned)
`electron-builder.yml`: Windows NSIS x64 (per-user, silent update), Linux AppImage x64, macOS dmg + zip (x64, arm64, **unsigned**).
Output names `FormulaLab-<version>-<win|linux|mac>-<arch>.<ext>` plus `latest*.yml`. `stage/` holds `dist/` and a package.json whose only dependency is `highs`.
Windows signing: the certificate is read from `WIN_CSC_LINK` / `WIN_CSC_KEY_PASSWORD` when present; otherwise the build is unsigned (CI says so). No secret is in the repo.

## Updates
ONE mechanism: `src/update/service.ts` (user permission before any network call, no downgrade, sha512 + size verified before install, outbox warning, database backup).
Feed = the latest GitHub Release of `if12is/formula-lab`: `db/update-config.json` -> `<feed>/stable-<platform>-<arch>.json`, generated in CI by `scripts/make-update-manifest.mjs`.
`src/update/release-installer.ts` applies the verified file when the app quits (Windows setup `/S`, Linux AppImage replace); macOS is stage-only until the app is signed.
`electron-updater` is deliberately not used (it would download and verify a second time).
