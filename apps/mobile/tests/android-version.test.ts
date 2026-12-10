import { describe, expect, it } from 'vitest';
import { androidVersionFromTag } from '../scripts/android-version.mjs';

describe('Android version from the git tag (hand-computed)', () => {
  it('app-v1.4.2 -> 1*1000000 + 4*1000 + 2 = 1004002', () => {
    expect(androidVersionFromTag('app-v1.4.2')).toEqual({ versionName: '1.4.2', versionCode: 1004002 });
  });
  it('0.1.0 -> 1000 and 12.30.7 -> 12030007; a leading v or app-v is optional', () => {
    expect(androidVersionFromTag('v0.1.0').versionCode).toBe(1000);
    expect(androidVersionFromTag('12.30.7').versionCode).toBe(12030007);
  });
  it('keeps a prerelease in the name without changing the code, and codes grow with the version', () => {
    expect(androidVersionFromTag('app-v2.0.0-rc.1')).toEqual({ versionName: '2.0.0-rc.1', versionCode: 2000000 });
    expect(androidVersionFromTag('app-v1.10.0').versionCode).toBeGreaterThan(androidVersionFromTag('app-v1.9.999').versionCode);
  });
  it('refuses a non-version tag and out-of-range numbers', () => {
    for (const bad of ['app-v1.2', 'release', 'app-v1.2.3.4', 'app-v1.1000.0', 'app-v1.0.1000', 'app-v2000.0.0', '']) {
      expect(() => androidVersionFromTag(bad)).toThrow();
    }
  });
});
