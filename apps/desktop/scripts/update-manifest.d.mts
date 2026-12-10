export function buildManifests(input: {
  version: string;
  channel: 'stable' | 'beta';
  baseUrl: string;
  releasedAt: string;
  minSupportedVersion: string;
  mirrorSchemaVersion?: number | null;
  files: { name: string; sha512: string; size: number }[];
}): Record<string, Record<string, unknown>>;
