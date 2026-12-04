/**
 * Cross-language check helper (used by apps/api tests): reads `{ contents, publicKey, now, expectedTenant?, deviceId? }` from stdin and
 * prints the desktop verifier's answer as JSON. Run like cost-from-snapshot.ts.
 */
import { readFileSync } from 'node:fs';
import { verifyLicense } from '../src/license/verify';

const input = JSON.parse(readFileSync(0, 'utf8')) as { contents: string | null; publicKey: string | null; now: string; expectedTenant?: string | null; deviceId?: string | null };
const plans = (JSON.parse(readFileSync(new URL('../db/plans.json', import.meta.url), 'utf8')) as { plans: string[] }).plans;
process.stdout.write(JSON.stringify(verifyLicense({ contents: input.contents, publicKeyBase64: input.publicKey, now: new Date(input.now), knownPlans: plans, expectedTenant: input.expectedTenant ?? null, deviceId: input.deviceId ?? null })));
