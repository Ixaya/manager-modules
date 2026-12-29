/**
 * The QR specification is executable: this recomputes the test vector published in
 * docs/api/atenda-v1/qr-boleto.md from the algorithm the same page describes. If the
 * document and the algorithm disagree, the contract suite goes red.
 *
 * It also asserts the two statements the page exists for: that the mobile app and
 * the web panel share this one format, and that the payload stays inside the size
 * window the QR versions in §3 can carry.
 */
import { createHmac } from 'node:crypto';
import { readFileSync } from 'node:fs';

const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ'; // Crockford base32, uppercase

/** 10 bytes (80 bit) -> 16 symbols, most significant bit first. */
export function crockford10(mac) {
  let bits = 0n;
  for (const byte of mac.subarray(0, 10)) {
    bits = (bits << 8n) | BigInt(byte);
  }
  let out = '';
  for (let shift = 75n; shift >= 0n; shift -= 5n) {
    out += ALPHABET[Number((bits >> shift) & 31n)];
  }
  return out;
}

export function sign(key, body) {
  return crockford10(createHmac('sha256', key).update(body, 'ascii').digest());
}

function field(text, label, pattern = '\\S+') {
  const match = text.match(new RegExp(`^${label}\\s+(${pattern})`, 'm'));
  if (!match) {
    throw new Error(`the specification has no "${label}" line`);
  }
  return match[1];
}

export function checkQrSpec(path) {
  const problems = [];
  const text = readFileSync(path, 'utf8');

  const key = field(text, 'key \\(ascii\\)');
  const body = field(text, 'body', 'AT1\\.\\S+');
  const documentedSig = field(text, 'sig', '[0-9A-HJKMNP-TV-Z]{16}');
  const documentedPayload = field(text, 'payload', 'AT1\\.\\S+');
  const documentedMac = field(text, 'HMAC-SHA256', '[0-9a-f]{64}');

  const mac = createHmac('sha256', key).update(body, 'ascii').digest();
  const sig = crockford10(mac);

  if (mac.toString('hex') !== documentedMac) {
    problems.push(`HMAC-SHA256 of ${body} is ${mac.toString('hex')}, the page says ${documentedMac}`);
  }
  if (sig !== documentedSig) {
    problems.push(`signature is ${sig}, the page says ${documentedSig}`);
  }
  if (documentedPayload !== `${body}.${documentedSig}`) {
    problems.push(`payload ${documentedPayload} is not body plus signature`);
  }
  if (!/^AT1\.\d{1,19}\.\d{1,19}\.[0-9A-HJKMNP-TV-Z]{16}$/.test(documentedPayload)) {
    problems.push(`payload ${documentedPayload} does not match AT1.<event>.<ticket>.<sig>`);
  }
  if (documentedPayload.length < 27 || documentedPayload.length > 60) {
    problems.push(`payload of ${documentedPayload.length} characters is outside the 27..60 window`);
  }
  const tooLong = `AT1.${'9'.repeat(19)}.${'9'.repeat(19)}.${'Z'.repeat(16)}`;
  if (tooLong.length > 60) {
    problems.push(`the worst-case payload is ${tooLong.length} bytes, beyond the 60-byte window §1 and §3 share`);
  }
  if (!/mobile app/i.test(text) || !/web panel/i.test(text)) {
    problems.push('the page must state that the mobile app and the web panel share this format');
  }
  if (text.match(/^# /gm)?.length !== 1 || text.split('\n').length > 80) {
    problems.push(`the specification must fit on one page (${text.split('\n').length} lines, ${text.match(/^# /gm)?.length} title)`);
  }

  return { problems, payload: documentedPayload };
}
