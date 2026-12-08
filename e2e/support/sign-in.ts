import { execSync } from 'node:child_process';
import type { BrowserContext, Page } from '@playwright/test';
import { E2E_OPERATOR_ROLE, E2E_OVERRIDE_ROLE } from './e2e-env';

/** TEST-FIXTURE password of the e2e user (not a secret: the e2e database is disposable). */
export const E2E_PASSWORD = 'e2e-password-123';

const tinker = (php: string): string => execSync(`php artisan tinker --execute='${php}'`, { cwd: 'apps/api', stdio: 'pipe', encoding: 'utf8' }).trim();

/**
 * The account that overrides decisions and approves production orders in the run: an owner named Quality (the app's default for both is the owner role).
 * Signed in with a fabricated session cookie (see signInAs), which replaces the owner state every spec starts from.
 */
export async function signInAsQualityManager(context: BrowserContext, run: string): Promise<string> {
  return signInAs(context, run, E2E_OVERRIDE_ROLE, 'Quality');
}

/** The operator of the weighing room: a user whose role sees weights only (no prices, no costs). */
export async function signInAsOperator(context: BrowserContext, run: string): Promise<string> {
  return signInAs(context, run, E2E_OPERATOR_ROLE, 'Operator');
}

/**
 * Signs in a user of any of the four roles (owner, chemist, production, accountant) WITHOUT the sign-in screen: creates the user (the role and the tenant are not mass assignable,
 * so they are forced: the Default tenant, the one the e2e owner belongs to), writes a database session for them and hands the browser the encrypted session cookie Laravel would have issued, replacing the owner cookie the
 * spec started with. The real screen is covered by u01-login.spec.ts; this is the fast path for the specs about something else. Only the disposable e2e database.
 */
export async function signInAs(context: BrowserContext, run: string, role: string, label: string): Promise<string> {
  const email = `e2e-${role}-${run}@example.test`;
  const id = tinker(`$u = new App\\Models\\User(["name" => "E2E ${label} ${run}", "email" => "${email}", "password" => "${E2E_PASSWORD}"]); $u->forceFill(["role" => "${role}", "tenant_id" => app(App\\Actions\\Tenancy\\EnsureDefaultTenantAction::class)()->id])->save(); echo $u->id;`);
  const cookie = tinker(
    `$sid = Illuminate\\Support\\Str::random(40); Illuminate\\Support\\Facades\\DB::table("sessions")->insert(["id" => $sid, "user_id" => ${id}, "ip_address" => "127.0.0.1", "user_agent" => "e2e", "payload" => base64_encode(serialize(["login_web_" . sha1(Illuminate\\Auth\\SessionGuard::class) => ${id}])), "last_activity" => time()]); ` +
      `echo config("session.cookie") . "=" . Illuminate\\Support\\Facades\\Crypt::encryptString(Illuminate\\Cookie\\CookieValuePrefix::create(config("session.cookie"), Illuminate\\Support\\Facades\\Crypt::getKey()) . $sid);`,
  );
  const [name, value] = [cookie.slice(0, cookie.indexOf('=')), cookie.slice(cookie.indexOf('=') + 1)];
  await context.addCookies([{ name, value, domain: '127.0.0.1', path: '/', httpOnly: true, sameSite: 'Lax' }]);

  return email;
}

/**
 * Every spec starts from the same owner login, so they share ONE browser session, and the assistant consent (P-10) belongs to the session: what an earlier spec allowed
 * would still be allowed. Specs about the consent prompt call this first to start from "nothing allowed", through the real withdraw endpoint.
 */
export async function withdrawAssistantConsent(page: Page): Promise<void> {
  await page.goto('/welcome');
  await page.goto('/');
  await page.evaluate(async () => {
    await (window as unknown as { axios: { delete: (url: string) => Promise<unknown> } }).axios.delete('/api/assistant/consent');
  });
}
