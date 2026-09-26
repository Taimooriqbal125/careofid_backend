# CareOfID Data Retention and Disposal Policy

**Owner:** CareOfID  
**Approved:** August 9, 2026  
**Version:** 2026-08-09  
**Review:** At least annually and before adding a materially new data category or processor

## 1. Purpose and scope

This policy defines how long CareOfID records are kept and how they are deleted, de-identified, restricted, or preserved. It applies to production systems, administration tools, logs, messages, uploaded files, exports, backups, and records held by service providers on behalf of CareOfID.

The periods below are operational defaults, not permission to retain every field for the entire period. CareOfID keeps only what remains necessary for the stated purpose. A documented legal obligation, active dispute, fraud investigation, security incident, tax requirement, or legal hold may require longer restricted retention.

## 2. Approved schedule

| Record category | Retention period | End-of-period action |
| --- | --- | --- |
| Active account, COID, profile, image, and destinations | While active | Delete or de-identify following verified account deletion, subject to the exceptions below. |
| Deleted account data in the live service | Public removal immediately; deletion/de-identification as part of the confirmed deletion operation | Preserve only the minimal restricted records required by this policy. |
| Email-verification and password-reset challenges | 30 days after use or expiry | Securely delete. |
| Outbox message content and delivered-email operational records | 90 days after final delivery state | Delete message content and unnecessary recipient data; retain only aggregate delivery statistics. |
| General application and PHP error logs | 90 days | Delete, unless classified as security or incident evidence. |
| Login, rate-limit, and routine security events | 12 months | Delete or aggregate without user-identifying data. |
| Confirmed security incident evidence | 7 years after incident closure | Delete or de-identify unless a legal hold remains. |
| Administrator audit activity | 7 years after the event | Delete or de-identify fields no longer required for accountability. |
| Ordinary contact and support messages | 2 years after resolution | Delete or de-identify. |
| Privacy, access, and account-deletion request evidence | 7 years after completion | Retain only proof needed to demonstrate handling; remove unnecessary submitted material. |
| COID ownership claims and decisions | 7 years after final closure | Delete evidence and personal data; a minimal de-identified ownership/decision history may remain indefinitely. |
| Rights, impersonation, and other formal complaints | 7 years after final closure | Delete evidence and personal data; a minimal de-identified decision record may remain indefinitely. |
| Terms and policy acceptance records | Account lifetime plus 7 years | Delete or de-identify unless needed for an unresolved matter. |
| Payment, invoice, refund, tax, dispute, and chargeback records | 7 years after the transaction, account closure, or final resolution, whichever is later | Delete personal payment metadata; de-identified accounting totals may remain indefinitely. |
| Raw pseudonymous analytics events | 13 months | Delete or convert to truly anonymous aggregate statistics. |
| Truly anonymous aggregate statistics | Indefinite | Retain only while they cannot reasonably be linked back to a person. |
| Daily encrypted production backups | 35 days | Automatically and securely expire. |
| Monthly encrypted production backups | 12 months | Automatically and securely expire. |
| Annual financial exports | 7 years | Securely delete after finance/legal confirmation. These are not full production backups. |
| Release packages, schema migrations, and non-secret configuration manifests | Indefinite | Must not contain production personal data or secrets. |

## 3. Complaints and ownership history

CareOfID does not keep complete complaint files forever. While a complaint is open, relevant records are retained. After closure, complaint evidence and correspondence are retained for seven years to support appeals, repeat-abuse analysis, and legal defence.

After seven years, personal information and evidence are deleted unless a legal hold applies. CareOfID may keep an indefinite minimal decision record containing the COID, complaint category, dates, outcome, applicable policy version, and a non-reversible evidence checksum or internal reference. It must not contain identity documents, private correspondence, email addresses, street addresses, or unnecessary personal information.

## 4. Payment records

CareOfID must use a PCI-compliant payment provider and must not store full payment-card numbers, magnetic-stripe or chip track data, CVV/CVC values, PINs, or PIN blocks. Payment-provider identifiers, invoices, amounts, currency, tax, refunds, disputes, and entitlement history may be retained for seven years as specified above.

Indefinite financial retention is limited to de-identified ledger totals or other records that CareOfID's accountant or counsel confirms must be retained. It does not authorize indefinite retention of a customer's complete payment history or contact information.

## 5. Legal holds

Only the Superadmin acting on written instruction from CareOfID's authorized legal or executive decision-maker may place or release a legal hold. The hold record must identify its scope, reason, authority, start date, review date, and affected systems or records without exposing evidence more broadly than necessary.

A legal hold suspends ordinary deletion only for records within its documented scope. Held records must be access-restricted and reviewed at least every six months. When the hold is released, the normal retention period resumes; records already older than that period are deleted during the next approved disposal run.

## 6. Backups and restored data

Backups are encrypted, access-restricted, kept outside the public web root, and automatically expired according to the schedule. Routine account deletion does not require modifying immutable backup media. Deleted data may remain inaccessible in backups until the applicable backup expires, for no longer than 12 months under this schedule.

If a backup is restored, operations must reapply the deletion/suppression register before reopening the service. A restored backup must not make a deleted account or profile public again.

## 7. Disposal, verification, and exceptions

Automated disposal jobs must be bounded, logged, idempotent, and tested on staging. Disposal logs record category, cutoff, number of affected records, outcome, and operator/job reference—not the deleted content. Operations reviews retention execution monthly and tests backup expiration and restore controls quarterly.

### Implemented disposal command

The application provides `php bin/enforce-retention.php`, which is a dry run unless the operator explicitly supplies `--apply`. Each category is bounded to 1,000 records per run by default (maximum 5,000), and every run records its mode, cutoffs, selected/deleted counts, held-category count, result, and job reference in `retention_disposal_runs`.

The automated categories are expired authentication challenges (30 days), finalized outbox records (90 days), routine login and rate-limit events (12 months), and raw analytics events (13 months). Payments, refunds, claims, complaints, terms acceptance, administrator audits, and account-deletion evidence are intentionally excluded from automated deletion.

An unreleased `legal_holds` entry scoped to `all` or a disposal category suspends that complete category conservatively. No `--apply` cron may be installed until staging dry-run output has been reviewed and approved.

An exception must state the category, reason, approving authority, start date, review date, and revised disposal date. “Keep forever” is not a valid exception reason. Changes to this policy require product-owner approval and privacy/legal review appropriate to the affected jurisdictions.
