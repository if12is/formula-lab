import { createHmac } from 'node:crypto';

const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

/** RFC 4648 base32 to bytes (the setup key an authenticator app is given). */
function base32Decode(encoded: string): Buffer {
  let bits = '';
  for (const char of encoded.replace(/[\s=-]/g, '').toUpperCase()) {
    bits += ALPHABET.indexOf(char).toString(2).padStart(5, '0');
  }
  const bytes: number[] = [];
  for (let i = 0; i + 8 <= bits.length; i += 8) {
    bytes.push(parseInt(bits.slice(i, i + 8), 2));
  }

  return Buffer.from(bytes);
}

/**
 * The six-digit TOTP code (RFC 6238: HMAC-SHA1, 30 s steps) of a base32 secret, `stepOffset` steps from now. The e2e run plays the authenticator app with it: it is an
 * independent implementation of the one in apps/api/app/Support/Auth/Totp.php, so a mistake in either shows up as a code the other refuses.
 */
export function totpCode(secret: string, stepOffset = 0, nowMs = Date.now()): string {
  const counter = Math.floor(nowMs / 1000 / 30) + stepOffset;
  const message = Buffer.alloc(8);
  message.writeBigUInt64BE(BigInt(counter));
  const hash = createHmac('sha1', base32Decode(secret)).update(message).digest();
  const offset = hash[hash.length - 1] & 0x0f;
  const binary = ((hash[offset] & 0x7f) << 24) | (hash[offset + 1] << 16) | (hash[offset + 2] << 8) | hash[offset + 3];

  return String(binary % 1_000_000).padStart(6, '0');
}
