import type { CapacitorConfig } from '@capacitor/cli';
import { buildCapacitorSettings } from './src/capacitor-settings.ts';

/**
 * S-10. The whole app is the server's web app in a WebView: set FL_SERVER_URL (https, or http for localhost) before `pnpm --filter @fl/mobile sync`.
 * Nothing secret goes here or into the APK.
 */
const config: CapacitorConfig = buildCapacitorSettings(process.env);

export default config;
