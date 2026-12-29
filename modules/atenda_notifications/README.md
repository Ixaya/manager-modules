# ixaya/manager-module-atenda_notifications

Notification campaigns, their per-person deliveries and series subscriptions —
plus the outbound **email pipeline** the attendee actually receives.

| | |
|---|---|
| module | `atenda_notifications` |
| package | `ixaya/manager-module-atenda_notifications`, `type: ixaya-manager-module` |
| framework | `manager: ^2.5` |
| migrations | `20261229120900_Atenda_notifications.php` (campaigns), `20261229140000_Atenda_notification_email.php` (queue, senders, trail, suppression) |
| v1 scope | email only. Push and in-app are v3 and are not implemented here. |

## The four emails of v1

| kind | essential | when |
|---|---|---|
| `registration_confirmation` | yes | the attendee's registration is confirmed |
| `ticket_delivery` | yes | the ticket is issued: code, link and the **QR** the door scans |
| `agenda_change` | no | a session in the attendee's agenda moved |
| `event_reminder` | no | the event starts soon (window in hours, default 24) |

The rendered HTML and plain text are stored **at enqueue time**, so a retry sends
the bytes that were planned, not a re-render against data that may have changed.

## Tables

| table | what it holds |
|---|---|
| `atenda_notification` | a campaign: what is said, to which audience, and when |
| `atenda_notification_delivery` | one row per person and campaign |
| `atenda_notification_subscription` | the person's opt-out per topic (`topic='all'`, `series_id=0`, `channel='email'`) |
| `atenda_email_sender` | one sender identity per tenant: domain, From, Reply-To, DKIM selector, DNS verdict |
| `atenda_email_message` | the queue: one row per (tenant, person, event, kind, context) |
| `atenda_email_log` | append-only trail: attempt, sent, retry, bounce_hard, bounce_soft, failed |
| `atenda_email_suppression` | addresses this tenant must not write to, and why |

Cross-module ids (`person_id`, `event_id`, `notification_id`, `series_id`) are
indexed integers, not constraints: the migration runner visits modules in
alphabetical order, not dependency order (`ARCHITECTURE-ATENDA-V1.md`,
D-ATENDA-3).

## Idempotency: nobody gets the same email twice

`atenda_email_message.idempotency_key` is `sha256(account | person | event |
kind | context)` with a **unique index**. `Email_queue::enqueue()` looks the key up
first and inserts second; a racing caller loses to the unique index and gets
`duplicate: true`. The consequence an operator can rely on: a cron that fires
twice, a double click or a retried request queues **one** email, and
`tools/reminders` / `tools/tickets` are safe to run as often as you like.

`context` is what makes a *legitimate* second email possible: a reissued ticket
uses the new ticket code, an agenda change uses the session and the new time.

## Delivery, retries and bounces

* `Email_queue::work($limit)` takes the rows that are due, one attempt each, with
  a compare-and-set on `attempts`, so two workers cannot send the same row.
* A temporary failure (4xx, transport) sets `status = failed` and
  `next_attempt_at = now + 60|300|900 s`; after `max_attempts` (3) the message
  stays `failed` with `last_error`.
* A permanent refusal (5xx) sets `status = bounced`, writes `bounce_hard` to the
  trail and suppresses the address for that tenant.
* A `sending` row whose worker died is taken again after 10 minutes.
* Asynchronous verdicts from the provider (SES → SNS → HTTP) arrive at
  `POST /atenda_notifications/bounce_feedback` with an `X-Atenda-Token` header
  (`ATENDA_BOUNCE_TOKEN`): a `Bounce` with `bounceType: Permanent` or a
  `Complaint` marks the message `bounced`, records `bounce_hard` and suppresses
  the address; a transient bounce records `bounce_soft` and nothing else.

## Sender per tenant, and proving the domain

The **relay** is platform-wide (credentials in the environment); the **sender is
the tenant's**. `atenda_email_sender` holds `domain`, `from_email`, `from_name`,
`reply_to` and `dkim_selector`, and every queued message copies the From it was
approved with: no default of ours is ever used.

```
bin/cli_run.sh atenda_notifications/tools/check         # every tenant
bin/cli_run.sh atenda_notifications/tools/check 1       # one tenant
```

`check` resolves the tenant's DNS and stores the verdict on the sender row:

| record | where | what must be there |
|---|---|---|
| SPF | `TXT <domain>` | `v=spf1 include:<relay> …` — the relay's sending IPs are authorised |
| DKIM | `TXT <selector>._domainkey.<domain>` (often a CNAME) | the relay's public key for the tenant domain |
| DMARC | `TXT _dmarc.<domain>` | `v=DMARC1; p=quarantine; adkim=r; aspf=r` |

Alignment matters: relaxed DKIM alignment (`adkim=r`) and relaxed SPF alignment
(`aspf=r`) accept a subdomain, and the envelope domain (the relay's MAIL FROM
domain, e.g. `mail.<tenant>`) must itself publish SPF. A tenant whose domain does
not resolve the three records is **not verified**, and nothing sends a default
domain in its place.

## Opt-out

`List-Unsubscribe` is set only on non-essential kinds. The link is
`/atenda_notifications/unsubscribe/index?token=…`, an HMAC over `account|person`
signed with `ATENDA_EMAIL_SECRET` (falling back to `CF_ENCRYPTION_KEY`): no
table, no expiry, not guessable; a tampered token answers 400.

Clicking it writes `status = unsubscribed` on
`atenda_notification_subscription(topic='all')`. From then on `enqueue()` returns
`skipped: unsubscribed` for reminders and agenda notices — and **never** for the
ticket or the registration confirmation, which are the boleto itself. A hard
bounce is different: it silences the address for everything, because nothing can
arrive there.

## The QR in the ticket email

`Atenda_qr` builds the code without a package: byte mode, error-correction level
M, versions 1-10 (up to 213 bytes), best-of-eight mask by penalty score, PNG
through GD. It travels as an inline `image/png` part referenced by `cid:`, at
180 px, because many clients refuse `data:` images.

## Environment

| variable | meaning |
|---|---|
| `ATENDA_MAIL_SMTP_HOST` / `_PORT` / `_CRYPTO` | the relay (`tls` on 587 by default); falls back to `LIB_MAIL_CF_DEFAULT_*` |
| `ATENDA_MAIL_SMTP_USER` / `_PASS` | relay credentials |
| `ATENDA_EMAIL_SECRET` | signs opt-out links; falls back to `CF_ENCRYPTION_KEY` |
| `ATENDA_BOUNCE_TOKEN` | shared token the provider's feedback call must send |
| `ATENDA_PUBLIC_URL` | base URL for links inside emails; falls back to `base_url` |

## Endpoints and commands

```
GET  /atenda_notifications/api/notifications        campaigns (LEVEL_MEMBER)
GET  /atenda_notifications/api/emails               the queue (?status=)
GET  /atenda_notifications/api/emails/bounces       suppressions + hard bounces
GET  /atenda_notifications/api/emails/senders       sender identity + DNS verdict
POST /atenda_notifications/api/emails/queue         queue one email (LEVEL_ADMIN)
POST /atenda_notifications/bounce_feedback          provider verdicts (X-Atenda-Token)
GET  /atenda_notifications/unsubscribe/index        the opt-out page

bin/cli_run.sh atenda_notifications/tools/work 20       send what is due
bin/cli_run.sh atenda_notifications/tools/reminders 24  queue reminders
bin/cli_run.sh atenda_notifications/tools/tickets 50    queue ticket deliveries
bin/cli_run.sh atenda_notifications/tools/check         verify SPF/DKIM/DMARC
```

The queue row as the API shows it never carries `body_html`, `body_text` or the
QR payload: `Emails::public_message()` names its columns.

## Where the triggers wire in

The queue is the seam: the flows that create a registration and issue a ticket
call `Email_queue::enqueue()`; the two jobs here cover the scheduled and the
re-delivery cases. `Email_source` reads the rows those modules own (explicit
column lists, read-only) instead of duplicating their models.

## Tests

```
MGR_PROJECT_ROOT=<consumer project> vendor/bin/phpunit -c modules/atenda_notifications/phpunit.xml
```

The suite covers the composer's copy and the QR encoder's contract without a
database, and the queue's idempotency, opt-out rules and token signature against
the migrated schema.

## Licence

MIT — see [LICENSE](LICENSE). Copyright (c) 2026 Ixaya.
