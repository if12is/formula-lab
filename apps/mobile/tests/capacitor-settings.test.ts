import { describe, expect, it } from 'vitest';
import { buildCapacitorSettings, DEV_APP_ID } from '../src/capacitor-settings.ts';
import { renderOfflinePage } from '../src/offline-page.ts';
import ar from '../lang/ar.json';
import en from '../lang/en.json';

describe('Capacitor settings', () => {
  it('points the WebView at the configured server, with the offline page and a fenced navigation list', () => {
    const settings = buildCapacitorSettings({ FL_SERVER_URL: 'https://formula.example.com' });
    expect(settings.server).toEqual({ url: 'https://formula.example.com', cleartext: false, errorPath: 'offline.html', allowNavigation: ['formula.example.com'] });
    expect(settings.android).toEqual({ allowMixedContent: false, webContentsDebuggingEnabled: false, adjustMarginsForEdgeToEdge: 'auto' });
    expect(settings.appId).toBe(DEV_APP_ID);
  });

  it('uses FL_APP_ID when the owner sets it and turns on clear text only for a loopback http server', () => {
    const settings = buildCapacitorSettings({ FL_SERVER_URL: 'http://10.0.2.2:8000', FL_APP_ID: 'com.acme.formulas' });
    expect(settings.appId).toBe('com.acme.formulas');
    expect(settings.server.cleartext).toBe(true);
  });

  it('refuses to build without a safe server URL', () => {
    expect(() => buildCapacitorSettings({})).toThrow(/FL_SERVER_URL/);
    expect(() => buildCapacitorSettings({ FL_SERVER_URL: 'http://formula.example.com' })).toThrow(/https/);
  });

  it('carries no secret-looking setting', () => {
    const json = JSON.stringify(buildCapacitorSettings({ FL_SERVER_URL: 'https://formula.example.com' }));
    expect(json).not.toMatch(/token|secret|password|api[_-]?key|keystore/i);
  });
});

describe('offline page', () => {
  it('prints the lang strings, RTL, and escapes the server URL', () => {
    const html = renderOfflinePage(ar, 'https://formula.example.com', 'ar');
    expect(html).toContain('dir="rtl"');
    expect(html).toContain(ar['offline.title']);
    expect(html).toContain(ar['offline.retry']);
    expect(html).toContain('viewport-fit=cover');
    expect(html).toContain('min-height:48px');
    expect(renderOfflinePage(en, 'https://a.test"><script>x</script>', 'en')).not.toContain('<script>x</script>');
  });

  it('has the same keys in both languages', () => {
    expect(Object.keys(en).sort()).toEqual(Object.keys(ar).sort());
  });
});
