# GitHub Actions deployment for CareOfID

Repository: https://github.com/Taimooriqbal125/careofid_backend  
Automatic deployment branch: `main`  
Target: https://favored-lightblue-ram-68.hostingersite.com

The dedicated `careofid-github-actions` public key is authorized on Hostinger with explicit user approval, and login with its matching private key was verified. The workflow runs automatically when these files are pushed to `main`; its deployment step requires the `HOSTINGER_SSH_KEY` repository secret. Check the Actions run for the actual deployment result.

## 1. Add the public key to Hostinger

**Completed:** `careofid-github-actions` is authorized for `u475313638`, and SSH login was verified. The instructions below are retained for reference; adding it again is unnecessary.

In hPanel, open **Websites → Manage site** for this temporary website, search for **SSH Access**, and add an SSH key named `careofid-github-actions`. Use the public key from:

```text
releases/hostinger-private/github_actions_ed25519.pub
```

To copy it in PowerShell from this project directory:

```powershell
Get-Content -Raw releases/hostinger-private/github_actions_ed25519.pub | Set-Clipboard
```

SSH is already enabled for account `u475313638`; do not change its password. The key grants the GitHub workflow access to the hosting account for deployment. [Hostinger's public-key instructions](https://www.hostinger.com/support/5634532-how-to-generate-ssh-keys-and-add-them-to-hostinger-dashboard/) explain the SSH Access screen.

## 2. Add the matching private key as a GitHub secret

Open the repository's [Actions secrets settings](https://github.com/Taimooriqbal125/careofid_backend/settings/secrets/actions), choose **New repository secret**, and set:

| Field | Value |
| --- | --- |
| Name | `HOSTINGER_SSH_KEY` |
| Secret | Entire contents of `releases/hostinger-private/HOSTINGER_SSH_KEY.txt` |

Copy the private-key contents with:

```powershell
Get-Content -Raw releases/hostinger-private/HOSTINGER_SSH_KEY.txt | Set-Clipboard
```

Include the `BEGIN OPENSSH PRIVATE KEY` and `END OPENSSH PRIVATE KEY` lines. The private file is excluded from Git under `releases/`; only its public counterpart belongs in Hostinger. No database, SMTP, Stripe, or GitHub token secrets are needed in the workflow. [GitHub's repository-secret instructions](https://docs.github.com/en/actions/how-tos/write-workflows/choose-what-workflows-do/use-secrets) cover adding this secret.

## 3. Commit and push the prepared files

Run these commands from `F:\backend\careofid_backend` using your own Git installation:

```powershell
git add -- .github/workflows/hostinger.yml .hostinger .gitattributes .gitignore bin/build-hostinger-release.py bin/deploy-hostinger.py bin/hostinger-install-release.sh bin/hostinger-db-options.php bin/check-hostinger.php bin/hostinger-workers.php tests/test_hostinger_release.py tests/AdminDestinationReadTest.php GITHUB_CICD_SETUP.md HOSTINGER_DEPLOYMENT.md
git diff --cached --stat
git commit -m "Configure Hostinger CI/CD for main"
git push origin main
```

The first push containing the workflow starts the first GitHub Actions run. View it under [Actions](https://github.com/Taimooriqbal125/careofid_backend/actions). Afterward, each push to `main` runs the same process. Pull requests to `main` run the checks and build without deploying. **Run workflow** on the `main` branch can repeat a deployment without another code change.

## What happens on a main push

1. Check out the triggering commit and install PHP 8.3 and locked Composer dependencies.
2. Validate Composer configuration, PHP/Python/Bash syntax, and migration release tests.
3. Apply all migrations to a fresh disposable MySQL 8 test database and run the available administrator-destination test.
4. Build separate public/private artifacts containing no `.env`, runtime logs, or user uploads.
5. Connect using the dedicated SSH key and pinned server host key.
6. Verify the uploaded artifact checksum and acquire deployment/worker locks.
7. Back up the active application/public files, enable maintenance, and create and verify a compressed SQL backup before any migration.
8. Update application code, apply only pending migrations, and validate the Hostinger configuration.
9. Update public files, remove maintenance, and check that both the application and database are healthy.

Server `.env`, `storage/`, existing users/admins, database credentials, SMTP/Stripe settings, and the cron schedule are preserved. The workflow never resets the database or runs down migrations. Existing paid/test configuration is not changed; this temporary site continues using staging and Stripe test mode.

Backups are stored privately under:

```text
/home/u475313638/domains/favored-lightblue-ram-68.hostingersite.com/careofid-deploy/backups/<release-id>/
  app/                 previous code; .env and storage excluded
  public/              previous public files
  database.sql.gz      database backup taken before migrations
```

The database/password option file used for the backup is mode 600 and removed when the installer exits. If installation or its health check fails after maintenance begins, maintenance stays enabled and the run reports the backup path. Database changes are not automatically reversed; inspect the failure before choosing a code/database restoration. Retain and review backups according to your operating needs.

## Existing migration checksum compatibility

The original Windows upload recorded some migrations with CRLF endings and others with LF endings. A Linux GitHub checkout uses LF. `.hostinger/migration-checksums.json` records the exact checksums already verified against all 27 Hostinger ledger entries. The release builder restores the matching original line endings for these historical migrations while rejecting content changes or deletion. New migrations use LF consistently.

No database ledger values or migration SQL were rewritten. Three release tests cover both checkout styles, rejection of real migration edits/deletion, and consistent new-migration endings.

## Validation completed before handoff

- GitHub workflow passed `actionlint`; Composer validation passed.
- PHP/Python syntax and server Bash syntax passed.
- All three migration-release tests passed.
- Built archive checksum, Unix permissions, public/private layout, and credential/runtime exclusions passed inspection.
- An SSH preflight using the existing local deployment key verified server tools, package extraction, private database-option generation, an actual compressed SQL backup, a dry-run file update, and healthy application/database responses. The live application was unchanged.
- All 27 legacy migration checksums match the live Hostinger ledger.

The GitHub Actions job exercises the complete check-and-deploy process after steps 2–3. The old `bin/test.php` references absent test files, so CI explicitly runs the available database test instead of that incomplete runner.

## Troubleshooting the first run

| Failure | Check |
| --- | --- |
| Missing `HOSTINGER_SSH_KEY` | Add the exact repository secret name in step 2. |
| `Permission denied (publickey)` | Add the matching `.pub` key to the correct Hostinger account and use its matching private key in GitHub. |
| Host-key verification failed | Verify the server fingerprint in Hostinger before updating `.hostinger/known_hosts`. |
| Previously deployed migration changed/missing | Restore that historical migration and express the schema change in a new migration file. |
| Failure after maintenance begins | Read the Actions log and its private backup path before restoring or retrying. |
