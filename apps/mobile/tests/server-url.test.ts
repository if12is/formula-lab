import { describe, expect, it } from 'vitest';
import { resolveServerUrl, ServerUrlError } from '../src/server-url.ts';

const codeOf = (raw: string | undefined): string | undefined => {
  try {
    resolveServerUrl(raw);
  } catch (e) {
    return (e as ServerUrlError).code;
  }
  return undefined;
};

describe('server URL rules', () => {
  it('accepts https and drops the trailing slash', () => {
    expect(resolveServerUrl('https://formula.example.com/')).toEqual({ url: 'https://formula.example.com', hostname: 'formula.example.com', cleartext: false });
    expect(resolveServerUrl(' https://formula.example.com/app/ ').url).toBe('https://formula.example.com/app');
  });

  it('allows clear-text http for loopback hosts only', () => {
    expect(resolveServerUrl('http://localhost:8000')).toMatchObject({ url: 'http://localhost:8000', cleartext: true });
    expect(resolveServerUrl('http://127.0.0.1:8310').cleartext).toBe(true);
    expect(resolveServerUrl('http://10.0.2.2:8000').cleartext).toBe(true);
    expect(codeOf('http://formula.example.com')).toBe('insecure');
    expect(codeOf('http://192.168.1.20:8000')).toBe('insecure');
    // a host that merely starts with "localhost" is not loopback
    expect(codeOf('http://localhost.evil.test')).toBe('insecure');
  });

  it('refuses missing, malformed and non-http values', () => {
    expect(codeOf(undefined)).toBe('missing');
    expect(codeOf('  ')).toBe('missing');
    expect(codeOf('not a url')).toBe('invalid');
    expect(codeOf('file:///etc/passwd')).toBe('invalid');
    expect(codeOf('javascript:alert(1)')).toBe('invalid');
  });

  it('keeps secrets out of the bundle: no credentials, query or fragment', () => {
    expect(codeOf('https://user:pass@formula.example.com')).toBe('credentials');
    expect(codeOf('https://formula.example.com/?token=abc')).toBe('query');
    expect(codeOf('https://formula.example.com/#x')).toBe('query');
  });
});
