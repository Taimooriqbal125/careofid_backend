# CareOfID production security and operations gate

Complete this gate after deploying to the protected production directory and before public DNS or traffic is switched to CareOfID. Record dates and evidence without copying secrets, tokens, private user data, or complete logs into this document.

## 1. Server and document root

- Set the domain document root to `/home/pakregistry/careofid.com/public` (adjust only if cPanel shows a different account path).
- Keep `.env`, `app`, `bin`, `bootstrap`, `database`, `storage`, project documents, backups, and release archives above the document root.
- Use `600` for `.env`, `755` for application/runtime directories, and `644` for ordinary application files. Private upload and log directories must be writable by the PHP account, never `777`.
- Copy `public/.user.ini.production.example` to `public/.user.ini`, replace only the account path if necessary, and keep it `644`.
- Remove temporary diagnostics such as `php-settings-check.php`, database exports, archive files, and test scripts from `public`.
- Disable directory listing. The supplied `.htaccess` does this and denies hidden and sensitive file extensions.

Run:

```bash
php bin/check-production-config.php
php bin/check-production-security.php
php bin/migration-status.php
```

All migrations must be valid and both production checks must report `OK`.

## 2. TLS, headers, robots, and DNS

- Install a valid certificate covering `careofid.com` and `www.careofid.com`; redirect HTTP to HTTPS and choose one canonical hostname.
- The application sends CSP, anti-framing, content-type, referrer, permissions, and production HSTS headers. Confirm them after deployment.
- Keep staging protected by cPanel Directory Privacy. Staging automatically sends `X-Robots-Tag: noindex` and retains its restrictive `robots.txt`.
- At a public production cutover, replace `public/robots.txt` with `public/robots.production.txt`. During the private invitation-only pilot, retain the restrictive `public/robots.txt`; pilot mode also sends an `X-Robots-Tag` no-index header.
- Do not add `preload` to HSTS until every required subdomain is confirmed HTTPS-compatible and the permanence of preload is understood.
- Confirm registrar lock, MFA, recovery contacts, and least-privilege DNS access.

Example header checks:

```bash
curl -I https://careofid.com/
curl -I https://careofid.com/admin/login
curl -I https://careofid.com/.env
```

Expected: HTTPS succeeds; CSP and HSTS are present; admin responses include `Cache-Control: no-store`; `/.env` is denied or not found.

## 3. Accounts, secrets, and administrator access

- Generate unique production `APP_ANALYTICS_SALT` and `ADMIN_MFA_KEY`; never reuse local or staging secrets.
- Rotate every database, mailbox, cPanel, registrar, backup, and administrator credential that has appeared in screenshots or chat.
- Superadmin, Admin, and Viewer accounts must each use unique passwords and individual MFA enrollment. Do not share an administrator identity.
- Store MFA recovery codes offline in an encrypted password manager. Test one recovery path with a controlled account, then regenerate consumed test codes if supported.
- Review the staff directory before launch and disable unused accounts. Superadmin remains the only role permitted to manage staff, permanently delete user accounts, or change global destination policy.
- Never put production secrets in release archives, source control, browser autofill screenshots, tickets, or chat.

## 4. Database, uploads, and backups

- Use a production-only least-privilege database user. Do not connect production to staging or local databases.
- Take an encrypted pre-cutover database and private-upload backup; record checksum, timestamp, schema status, and storage location.
- Keep backups outside the web root and, where possible, in a separate failure domain with MFA-protected access.
- Apply the schedule in `DATA_RETENTION_POLICY.md`: 35 daily copies, 12 monthly copies, and seven-year annual financial exports—not indefinite full production backups.
- Complete an isolated restoration drill before launch. Verify login, ownership, handles, profile images, admin access, migrations, and deletion suppression after restore.
- Provisional targets are RPO 24 hours and RTO 4 hours until the hosting restoration drill proves otherwise.

## 5. Jobs, logs, and monitoring

- Install exactly one locked production outbox cron from `PRODUCTION_EMAIL_READINESS.md`.
- Retention cleanup, payment/webhook work, and future scheduled jobs require their own lock and job evidence; never overlap an unsafe job.
- Check availability, TLS expiry, HTTP 5xx, database access, disk space, last successful backup, outbox queue age/failures, cron freshness, suspicious authentication, administrator changes, ownership changes, and payment reconciliation.
- Logs remain outside `public`, with errors displayed off. Log correlation IDs and minimized error summaries; never passwords, MFA secrets, reset/verification tokens, card data, or full sensitive request bodies.
- Review launch signals at least daily for the first two weeks, then use the routine schedule in `CareOfID_Operations_Backup_and_Incident_Response_Manual.md`.

## 6. Security verification

Before launch:

1. Run the complete automated test suite against the release build.
2. Run signup, verification, login/logout, user/admin password resets, MFA, COID creation/search/profile/QR/forwarding, claim submission/decision, account deletion, contact, and role-boundary tests.
3. Test unauthorized direct access to Superadmin, Admin, Viewer, user, private-image, and ownership-changing routes.
4. Test CSRF rejection, session expiry, account lock/rate limiting, malformed uploads, unsafe provider URLs, duplicate submissions, and generic error pages.
5. Confirm staging and production contain no debug utilities, test accounts presented as real users, Mailpit configuration, local URLs, or staging allowlists.
6. Run dependency and secret scanning and resolve all critical/high findings before launch.
7. Confirm Privacy, Terms, COID Policy, infringement reporting, Account Deletion, Contact, retention, and corporate identity pages are reachable.
8. Confirm Stripe uses live keys from one account, the live product/price/coupons exist, webhook signatures validate, payment workers are locked, and test-mode identifiers are absent from production.

A staging pass is evidence, not automatic production authorization. Record the release archive checksum, migration list, tests, known issues, backup identifier, rollback point, and explicit owner approval.

## 7. Incident and rollback readiness

Maintain a private contact sheet for cPanel/hosting, registrar/DNS, mailbox, payment provider, backup provider, legal counsel, and the product owner. Do not store passwords in the contact sheet.

For suspected takeover, secret exposure, wrong ownership, payment corruption, or data loss: preserve evidence, restrict access, rotate/revoke affected credentials and sessions, pause unsafe jobs, assess scope, and invoke the incident procedure. Do not delete evidence or improvise database changes.

Rollback immediately for migration failure, authentication/authorization failure, wrong COID ownership, payment-state corruption, sustained server errors, or unrecoverable database/file mismatch. Restore only from a verified point, reconcile queued/external events, reapply deletion suppression, run smoke/integrity checks, and obtain approval before reopening.

## 8. Production authorization record

Production may open only after these are recorded:

| Evidence | Required result |
| --- | --- |
| Release archive and checksum | Identified and verified |
| Configuration/security checks | Both `OK` |
| Migration status | Every migration valid |
| Automated and manual release tests | Passed; exceptions explicitly accepted |
| Email and DNS authentication | Passed per production email gate |
| Backup and restoration | Backup verified; restoration rehearsed |
| Monitoring and cron | Enabled and observed |
| Security/dependency/secret review | No unresolved critical/high finding |
| Rollback point and operator | Identified |
| Product-owner authorization | Explicitly recorded with date/time |
