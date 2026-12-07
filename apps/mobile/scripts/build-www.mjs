#!/usr/bin/env node
/**
 * Builds apps/mobile/www/: the only local files the Android shell carries. The app itself is the server's web app (Capacitor `server.url`), so
 * www holds just the offline screen (`server.errorPath`) and a bare index that sends to the server. Strings come from apps/mobile/lang/ar.json.
 *   FL_SERVER_URL=https://formula.example.com node scripts/build-www.mjs
 */
import { mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { OFFLINE_PAGE } from '../src/capacitor-settings.ts';
import { renderOfflinePage } from '../src/offline-page.ts';
import { resolveServerUrl } from '../src/server-url.ts';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const www = join(root, 'www');
const server = resolveServerUrl(process.env.FL_SERVER_URL);
const strings = JSON.parse(readFileSync(join(root, 'lang/ar.json'), 'utf8'));

rmSync(www, { recursive: true, force: true });
mkdirSync(www, { recursive: true });
writeFileSync(join(www, OFFLINE_PAGE), renderOfflinePage(strings, server.url, 'ar'));
// Capacitor requires an index.html in webDir; with server.url set it is never shown, but if it were it goes to the server.
writeFileSync(join(www, 'index.html'), `<!doctype html><meta charset="utf-8"><meta http-equiv="refresh" content="0;url=${server.url}">\n`);
console.log(`www built for ${server.url}`);
