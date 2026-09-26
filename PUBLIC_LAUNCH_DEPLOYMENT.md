# CareOfID public production launch

This release ends invitation-only registration at `https://careofid.com`. Public visitors can create accounts, verify email, create COIDs, search visible profiles, and purchase CareOfID Plus. Eligible profiles are discoverable through `sitemap.xml` and the public crawler policy.

## Approval gates before deployment

Record explicit approval for each item. Technical completion does not substitute for professional review.

- Terms, Privacy Policy, COID Identifier Policy, rights/impersonation process, account-deletion disclosures, pricing/tax wording, refund policy, and contact details have received final legal/business approval.
- Any required DMCA-agent registration and published notice information are complete or counsel has approved launch without them.
- Stripe live product, annual price, tax behavior, statement descriptor, refund process, webhook destination, and customer-support workflow have been reviewed.
- Production backup and isolated restoration drill are complete.
- Staff accounts are reviewed; unused Viewer/Admin accounts are suspended.
- SMTP capacity, worker schedules, disk/database capacity, monitoring ownership, incident contacts, and rollback authority are confirmed.
- The intentionally postponed real refund-approval test is accepted as a documented residual launch risk.

## Required production setting

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://careofid.com
PILOT_INVITATION_ONLY=false
```

Do not copy `.env.production.example` over the production `.env`. Change only the reviewed setting in the existing protected file and preserve all database, SMTP, Stripe, analytics, MFA, and log secrets.

## Deployment order

1. Announce the launch window, enable maintenance mode, and prevent web writes.
2. Take and verify a production database backup and record the rollback archive/configuration.
3. Upload the public-launch archive and checksum and run `sha256sum -c` from their directory.
4. Extract into a temporary directory, then deploy without overwriting `.env`, private uploads, logs, or the active maintenance `.htaccess`.
5. Change `PILOT_INVITATION_ONLY=false` in the protected production `.env`.
6. Install the release `public/.htaccess` last when ready to remove maintenance mode.
7. Run:

   ```bash
   php bin/check-production-config.php
   php bin/check-production-security.php
   php bin/migration-status.php
   php bin/migrate.php
   php bin/migration-status.php
   curl --fail --silent --show-error 'https://careofid.com/health?check=1'
   ```

8. Confirm all 21 migrations remain valid and the final migration is `202609050001_linkedin_destination_paths`.
9. Confirm `/robots.txt` allows public crawling, lists private paths, and references `https://careofid.com/sitemap.xml`.
10. Confirm `/sitemap.xml` contains only Home, About, and visible active COID profiles.

## Public-launch smoke test

- `/signup` without an invitation displays the normal registration form.
- A new controlled email can register, verify, sign in, create a COID, add destinations, and appear in public search/profile/sitemap.
- Invalid, masked, inactive, and deleted COIDs remain absent from search and sitemap.
- Login, signup, account, dashboard, claim, and administrator responses retain `Cache-Control: no-store` and no sensitive data is indexed.
- User and administrator password recovery, MFA, recovery-code regeneration, contact tickets, COID changes/claims, and role boundaries still work.
- One controlled live Checkout activates Plus; do not repeat the postponed real refund approval unless separately authorized.
- Outbox, payment, and entitlement workers continue with `failed=0`.

## Rollback

Immediately restore maintenance mode for authentication, authorization, ownership, payment, email, migration, public-data, or indexing failures. Restore the previous maintenance archive and its protected configuration. If public registration must be stopped without a code rollback, set `PILOT_INVITATION_ONLY=true`, restore the restrictive pilot `robots.txt`, verify the no-index response header, and investigate before reopening.

## First 14 days

Review signup and verification failures, SMTP delivery, abuse/rate limits, public search/profile exposure, Stripe webhook/payment events, worker failures, PHP errors, disk/database growth, contact requests, rights complaints, and account deletion daily. Keep a named person responsible for each alert and incident decision.

## Restore staging as the future pre-production gate

The private pilot at `careofid.com` became the effective pre-production environment, and its later changes were not all deployed to `staging.careofid.com`. The current staging installation is therefore stale. After stabilizing the public launch, create and deploy a staging-specific build from the current code baseline, apply all 21 migrations, and repeat staging regression testing.

Keep staging isolated: `APP_ENV=staging`, `APP_DEBUG=false`, staging URL, global no-index policy, Directory Privacy, Stripe test mode, staging webhook secret, approved-recipient email restriction, staging-only database, and staging-only workers. Do not clone the production `.env`, live Stripe configuration, or identifiable production data into staging.
