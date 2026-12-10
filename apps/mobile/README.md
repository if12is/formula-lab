# @fl/mobile

Formula Lab Android shell (S-10): a Capacitor 7 WebView over the server's web app. No business logic and no costing on the device. Spec: `plan/02-specs/mobile.md`.

## Local
- `FL_SERVER_URL=https://... pnpm --filter @fl/mobile sync` then `cd android && ./gradlew assembleDebug` (needs JDK 21 and the Android SDK).
- `pnpm --filter @fl/mobile test` / `typecheck`.

## Release (GitHub Actions, `.github/workflows/release.yml`, tag `app-vX.Y.Z`)
- Version: `node scripts/android-version.mjs app-v1.4.2` -> `versionName 1.4.2`, `versionCode 1004002` (major*1e6 + minor*1e3 + patch); Gradle reads `-PversionName` / `-PversionCode`.
- Signing comes only from the environment (`ANDROID_KEYSTORE_FILE` decoded from the secret `ANDROID_KEYSTORE_BASE64`, plus `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD`).
  With all of them: `FormulaLab-<v>-android.apk` and `.aab`. Without: `FormulaLab-<v>-android-unsigned-debug.apk` (debug-signed), no AAB.
- The repository variable `FL_SERVER_URL` is required. Runbook: `docs/releasing.md`.
- The Gradle release config could not be run where it was written (no Android SDK, Google Maven blocked); the first CI run is its first real test.
