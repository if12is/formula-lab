/** Semver comparison (https://semver.org precedence rules), deterministic and dependency-free. Build metadata (+...) is ignored, as the spec says. */
export interface SemVer {
  major: number;
  minor: number;
  patch: number;
  prerelease: string[];
}

const SEMVER = /^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-((?:0|[1-9]\d*|\d*[A-Za-z-][0-9A-Za-z-]*)(?:\.(?:0|[1-9]\d*|\d*[A-Za-z-][0-9A-Za-z-]*))*))?(?:\+[0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*)?$/;

export function parseSemver(text: string): SemVer | null {
  const m = SEMVER.exec(text);
  if (m === null) {
    return null;
  }
  const parts = [Number(m[1]), Number(m[2]), Number(m[3])];
  if (!parts.every(Number.isSafeInteger)) {
    return null;
  }
  return { major: parts[0] as number, minor: parts[1] as number, patch: parts[2] as number, prerelease: m[4] === undefined ? [] : m[4].split('.') };
}

/** -1, 0 or 1. Throws on text that is not a semantic version (the caller decides what an invalid version means). */
export function compareSemver(a: string, b: string): -1 | 0 | 1 {
  const x = parseSemver(a);
  const y = parseSemver(b);
  if (x === null || y === null) {
    throw new Error(`invalid_version: ${x === null ? a : b}`);
  }
  for (const key of ['major', 'minor', 'patch'] as const) {
    if (x[key] !== y[key]) {
      return x[key] < y[key] ? -1 : 1;
    }
  }
  // a version WITHOUT a prerelease is greater than the same version with one
  if (x.prerelease.length === 0 || y.prerelease.length === 0) {
    return x.prerelease.length === y.prerelease.length ? 0 : x.prerelease.length === 0 ? 1 : -1;
  }
  const n = Math.max(x.prerelease.length, y.prerelease.length);
  for (let i = 0; i < n; i += 1) {
    const p = x.prerelease[i];
    const q = y.prerelease[i];
    if (p === undefined || q === undefined) {
      return p === undefined ? -1 : 1; // the shorter set of identifiers is lower
    }
    if (p === q) {
      continue;
    }
    const pn = /^\d+$/.test(p);
    const qn = /^\d+$/.test(q);
    if (pn && qn) {
      return Number(p) < Number(q) ? -1 : 1;
    }
    if (pn !== qn) {
      return pn ? -1 : 1; // numeric identifiers are lower than alphanumeric
    }
    return p < q ? -1 : 1;
  }
  return 0;
}
