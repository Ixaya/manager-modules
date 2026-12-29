-- Contract fixture: one tenant with enough rows for the envelope, pagination and
-- "no credential ever leaves the server" cases. Plain SQL so the modules are never
-- used to write themselves. Run against a database already migrated by Manager.
--
-- The canary below is not a credential: it is a marker that must never appear in an
-- HTTP response. If a response carries it, the contract suite fails.
BEGIN;

TRUNCATE atenda_gateway, atenda_brand, atenda_notification, atenda_conversation,
         atenda_exhibitor, atenda_sponsor, atenda_membership_level,
         atenda_ticket_type, atenda_speaker, atenda_session, atenda_registration,
         atenda_person, atenda_event, atenda_event_series, atenda_account
  RESTART IDENTITY CASCADE;

INSERT INTO atenda_account (id, slug, name) VALUES (1, 'contract-tenant', 'Contract Tenant SL');

INSERT INTO atenda_event_series (id, account_id, slug, title)
VALUES (1, 1, 'contract-series', 'Contract Series');

-- Two events: pagination needs a second row to prove page 2 is a different row.
INSERT INTO atenda_event (id, account_id, series_id, slug, title, starts_at, ends_at)
VALUES (1, 1, 1, 'contract-2026', 'Contract 2026',
        '2026-11-12 09:00:00+00', '2026-11-13 18:00:00+00'),
       (2, 1, 1, 'contract-2027', 'Contract 2027',
        '2027-11-11 09:00:00+00', '2027-11-12 18:00:00+00');

INSERT INTO atenda_person (id, account_id, email, first_name, last_name)
VALUES (1, 1, 'contract.ana@example.test', 'Ana', 'Ávila'),
       (2, 1, 'contract.bruno@example.test', 'Bruno', 'Bermúdez');

INSERT INTO atenda_registration (id, account_id, event_id, person_id, registered_at)
VALUES (1, 1, 1, 1, '2026-10-01 10:00:00+00'),
       (2, 1, 1, 2, '2026-10-02 10:00:00+00'),
       (3, 1, 2, 1, '2026-10-03 10:00:00+00');

INSERT INTO atenda_session (id, event_id, slug, title, starts_at, ends_at)
VALUES (1, 1, 'contract-keynote', 'Contract keynote',
        '2026-11-12 09:30:00+00', '2026-11-12 10:30:00+00');

INSERT INTO atenda_speaker (id, account_id, slug, display_name)
VALUES (1, 1, 'contract-ana', 'Ana Ávila');

-- A paid type and a courtesy: the QR path is the same for both.
INSERT INTO atenda_ticket_type (id, account_id, event_id, slug, title, price, is_complimentary)
VALUES (1, 1, 1, 'contract-general', 'General', 120.00, 0),
       (2, 1, 1, 'contract-invitation', 'Invitación', 0.00, 1);

INSERT INTO atenda_membership_level (id, account_id, slug, title, rank, benefits)
VALUES (1, 1, 'contract-silver', 'Silver', 1, '{"seats": 2}'::jsonb);

INSERT INTO atenda_sponsor (id, account_id, event_id, name, slug, tier)
VALUES (1, 1, 1, 'Contract Sponsor', 'contract-sponsor', 'gold');

INSERT INTO atenda_exhibitor (id, account_id, event_id, name, slug)
VALUES (1, 1, 1, 'Contract Exhibitor', 'contract-exhibitor');

INSERT INTO atenda_conversation (id, account_id, event_id, person_low_id, person_high_id)
VALUES (1, 1, 1, 1, 2);

INSERT INTO atenda_notification (id, account_id, event_id, topic, title, body)
VALUES (1, 1, 1, 'contract-topic', 'Contract notice', 'Body of the contract notice.');

INSERT INTO atenda_brand (id, account_id) VALUES (1, 1);

INSERT INTO atenda_gateway (id, account_id, provider, mode, status, credentials_ciphertext)
VALUES (1, 1, 'stripe', 'test', 'disabled', 'CONTRACT-LEAK-CANARY-not-a-credential');

COMMIT;
