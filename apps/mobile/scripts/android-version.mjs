#!/usr/bin/env node
/**
 * The ONE rule that turns a git tag into the Android version (build.gradle only reads -PversionName / -PversionCode).
 *   app-v1.4.2 -> versionName 1.4.2, versionCode 1004002  (major * 1_000_000 + minor * 1_000 + patch)
 * versionCode must only ever grow for Google Play: minor and patch stay below 1000, major below 2000 (Android's limit is 2_100_000_000).
 * A prerelease suffix is kept in versionName and does not change the code, so a 1.4.2-rc.1 and 1.4.2 share a code: ship only one of them to Play.
 * CLI: `node scripts/android-version.mjs app-v1.4.2` prints `versionName=... versionCode=...` (for `>> $GITHUB_OUTPUT`).
 */
import { pathToFileURL } from 'node:url';

const TAG = /^(?:app-)?v?(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(-[0-9A-Za-z.-]+)?$/;

/** @param {string} tag @returns {{ versionName: string, versionCode: number }} */
export function androidVersionFromTag(tag) {
  const m = TAG.exec(tag.trim());
  if (m === null) {
    throw new Error(`not a release tag (expected app-vMAJOR.MINOR.PATCH): "${tag}"`);
  }
  const [major, minor, patch] = [Number(m[1]), Number(m[2]), Number(m[3])];
  if (major >= 2000 || minor >= 1000 || patch >= 1000) {
    throw new Error(`version out of range for an Android versionCode: ${tag}`);
  }
  return { versionName: `${major}.${minor}.${patch}${m[4] ?? ''}`, versionCode: major * 1_000_000 + minor * 1_000 + patch };
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  try {
    const v = androidVersionFromTag(process.argv[2] ?? '');
    console.log(`versionName=${v.versionName}`);
    console.log(`versionCode=${v.versionCode}`);
  } catch (error) {
    console.error(error instanceof Error ? error.message : error);
    process.exit(2);
  }
}
