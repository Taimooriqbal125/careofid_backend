# CareOfID private production pilot

This release keeps `https://careofid.com` invitation-only for new accounts. Existing users can sign in normally. Public indexing is suppressed while pilot mode is enabled.

## Required production setting

Set this in the production `.env` file:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://careofid.com
PILOT_INVITATION_ONLY=true
```

Keep the remaining database, SMTP, Stripe live-mode, log, analytics-salt, and administrator-MFA settings from `.env.production.example`. Never place secrets in an archive or chat.

## Deployment order

1. Put the site into maintenance mode or otherwise prevent writes.
2. Take and verify a production database backup and record the rollback point.
3. Upload the production-pilot archive and its `.sha256` file.
4. Run `sha256sum -c <checksum-file>` before extraction.
5. Extract the application archive without overwriting the production `.env`, private uploads, or logs.
6. Run:

   ```bash
   php bin/check-production-config.php
   php bin/check-production-security.php
   php bin/migration-status.php
   php bin/migrate.php
   php bin/migration-status.php
   ```

7. Confirm all 19 migrations are valid and the final migration is `202608300001_pilot_invitations`.
8. Keep the restrictive `public/robots.txt` supplied in this pilot archive. Do not replace it with `robots.production.txt` until the public launch is approved.
9. Confirm the existing locked outbox and payment workers are running, then test `/health`.
10. Sign in as Superadmin, open **Pilot invitations**, and send an invitation to a controlled test email.

## Maintenance release verification

The 2026-09-01 maintenance release does not add a database migration; the expected count remains 19 and the final migration remains `202608300001_pilot_invitations`.

After deploying it:

1. Confirm a public profile header shows Home, Create account, and Sign in when signed out, and Sign out when signed in.
2. Confirm the login page has a Home link and pilot invitation cards do not overlap.
3. Submit and decide controlled COID-change and claim requests. Confirm timestamps/history and decision emails.
4. Submit an unchanged resolved contact ticket and confirm “No ticket changes were needed.”
5. Open a pending refund request and confirm live Stripe payment context appears. Do not approve unless Stripe shows a completed full refund for the same payment.
6. As a temporary administrator, regenerate MFA recovery codes and confirm an old code fails and a new code works once. Regenerating the production Superadmin codes immediately revokes every earlier code, so save the new set before leaving the page.
7. Run the production configuration/security checks, health check, and worker-log checks again.

## Invitation behavior to verify

- Opening `/signup` without a valid invitation shows “Private CareOfID pilot” and no registration form.
- Each emailed invitation is bound to one email address, expires after the selected period, and works once.
- The signup email is read-only and must match the invitation.
- Expired, revoked, altered, reused, and email-mismatched invitations fail.
- Creating a replacement invitation revokes any older unused invitation for that email.
- Successful signup consumes the invitation in the same transaction that creates the pending user.
- Viewer and Admin roles cannot access `/admin/pilot-invitations`; only Superadmin can create or revoke invitations.
- Creation and revocation are password-confirmed and audited.

## Controlled pilot operation

- Invite only known participants and tell them this is a controlled pilot.
- Use live Stripe only if testers understand that charges are real. Refund test purchases according to the approved refund process.
- Monitor failed email, signup, authentication, payment, and worker events daily.
- Keep search-engine indexing disabled throughout the pilot.
- Roll back immediately for authentication, authorization, ownership, payment-state, migration, or data-integrity failures.

## Ending the private pilot

Do not merely change the environment setting. Before public signup, complete legal review, public-launch testing, indexing review, capacity/monitoring review, and a new release whose production checker intentionally accepts `PILOT_INVITATION_ONLY=false`.
