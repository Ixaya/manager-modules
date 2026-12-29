# Ticket QR — one format, one verifier (Atenda v1)

**The mobile app (v3) and the web panel encode, print and verify exactly the bytes
below.** No second format, no per-client variant, no URL inside the QR.

## 1. Payload

```
AT1.<event_id>.<ticket_id>.<sig>
```

ASCII, uppercase, **27–60 characters**. `AT1` is the format version (only a `AT2`
may change the layout). `event_id` = `atenda_event.id`, `ticket_id` = the issued
ticket, both decimal without leading zeros (≤19 digits). `sig` = §2.

## 2. Signature

HMAC-SHA256 over the ASCII string `AT1.<event_id>.<ticket_id>` (the payload without
`.<sig>`), **truncated to its first 10 bytes (80 bit)**, encoded as **16 Crockford
base32 symbols** (`0-9 A-Z` without `I L O U`), MSB of the MAC first.

- **Key: one per tenant**, 32 random bytes, supplied by the environment — never in
  this repository, never in clear in the database, never in a log:
  `ATENDA_QR_KEY_<account_id>` (base64url). No key configured → the tenant cannot
  issue tickets (fail closed, never a default key).
- **Rotation:** the payload carries no key id, so rotating a key means reissuing
  the unredeemed tickets of that tenant; keep both keys installed during that
  window only. 80 bit of MAC is far beyond guessing (2^80) and keeps the QR small.

## 3. Size and error correction

Byte mode, **error correction level M (≈15 %)**. Measured with a standard encoder:
the typical 27-byte payload is **version 2 (25×25)** and the maximum 60-byte payload
of §1 is **version 3 (29×29)** — so the QR never exceeds **version 3 at level M** and
a client may hard-code a 29×29 grid. Printed at least **25 mm**, quiet zone
**4 modules**, module ≥0.6 mm, dark on light; on screen ≥240 px, no transparency.
One QR per ticket, never covered.

## 4. Validation and revocation

The signature proves **we issued it**, not that the bearer may enter. Entry is
decided by the ticket's state, and the state is the server's. Rejections:
`bad_signature` (does not verify), `wrong_event`, `not_issued` (no issued ticket),
`revoked` (pulled before check-in), `used` (already admitted; single use).

- **Offline mode** (venue wifi dies): the door holds a downloaded list of the
  event, `ticket_id → sig` plus the revoked ones; it compares the scanned `sig`,
  marks the ticket used locally and reconciles later. **The signing key never
  ships to a device** — a per-event list is enough, and a list can be truncated,
  a key cannot.
- **Revocation is authoritative, not cryptographic:** revoking does not invalidate
  the QR (it was signed once and stays signed); it removes the entry from the
  event's list and sets the ticket state. A validator that trusts only the
  signature admits revoked tickets — that is the bug this section prevents.

## 5. Test vector (documentation key, not a secret)

```
key (ascii)    atenda-qr-example-key-never-use-in-production
body           AT1.12.345
HMAC-SHA256    68f66b3ca28d20f2f608d11b4f386addbc39fdd03fd3dcc41ae85b367895bb14
sig            D3V6PF52HMGF5XG8
payload        AT1.12.345.D3V6PF52HMGF5XG8        (27 characters)
```

`tests/contract/qr.mjs` recomputes this vector from this file: change the
algorithm, the truncation or the alphabet here and the suite goes red.
