# CareOfID on Hostinger

Deployed on 2026-12-29 using the existing Business plan. No new hosting subscription or domain was purchased.

| Item | Value |
| --- | --- |
| Website | https://favored-lightblue-ram-68.hostingersite.com |
| API base URL | https://favored-lightblue-ram-68.hostingersite.com/api/v1 |
| Health | https://favored-lightblue-ram-68.hostingersite.com/health |
| Administrator sign-in | https://favored-lightblue-ram-68.hostingersite.com/admin/login |
| Environment | `staging`, debug disabled, search engines excluded |
| PHP | 8.3; Sodium enabled for administrator MFA |
| MySQL database/user | `u475313638_careofid` |
| Application DB host | `127.0.0.1:3306` on Hostinger |
| Database initialization | Fresh database; all 27 migrations applied; local records/uploads not copied |
| SMTP | Existing authenticated Hostinger mailbox; TLS connection and login verified |
| Payments | Existing Stripe test product/price, with a dedicated test webhook for this URL |

The local `.env` remains your local development configuration. The deployed app uses its own private `.env` and Hostinger database. The Hostinger database is not exposed for external connections.

## Server layout and secrets

The hosting account is `u475313638`. Its website directory is:

```text
/home/u475313638/domains/favored-lightblue-ram-68.hostingersite.com/
  careofid-app/          private code, vendor dependencies, CLI commands
    .env                private configuration, mode 600
    storage/cache/      worker lock
    storage/logs/       PHP error log
    storage/uploads-private/
  public_html/          public front controller, assets, .htaccess, .user.ini
```

The private application directory and runtime directories have mode 700. The public front controller loads the private application. Credentials, logs, source directories, and uploaded profile images are outside the public document root.

The initial superadministrator uses `temooriqbal@kivrosolutions.com`. Its generated password is saved only in the ignored local file `releases/hostinger-private/ADMIN-ACCESS.txt`. Complete authenticator enrollment at first login. No administrator bootstrap API key is enabled.

Deployment keys, database password, local copies of the server environment, and initial administrator credentials are under `releases/hostinger-private/`, which is excluded by `.gitignore`. Do not publish or commit that directory. Server configuration has independent analytics and MFA secrets rather than copies of the local development keys.

SSH was enabled and the key named `careofid-codex-deploy` authorized with explicit user permission. SSH endpoint: `srv1040.hstgr.io:65002`. The private key stays on this computer.

The separate `careofid-github-actions` key was subsequently authorized with explicit user approval and its SSH login verified. Its private key remains in the ignored `releases/hostinger-private/github_actions_ed25519` file until you add it to the GitHub Actions repository secret.

## Background workers

Hostinger cron `ODSugT3q80` runs `bin/hostinger-workers.php` every minute. It processes email, Stripe events, and entitlement expiry, using a nonblocking file lock to avoid overlap. Its private output log is `/home/u475313638/careofid-workers.log`. Automatic scheduled execution was verified with zero failures.

Retention deletion is not enabled automatically. Review retention requirements before scheduling `bin/enforce-retention.php --apply`.

The Stripe webhook URL is:

```text
https://favored-lightblue-ram-68.hostingersite.com/webhooks/stripe
```

The endpoint subscribes to checkout completion, paid/failed invoices, subscription updates/deletion, and refunded charges. Its signing secret was installed directly in the server's private `.env`. No live payments were made.

## Application clients

Set mobile clients to the API base URL above. For Postman, import `careofid.hostinger.postman_environment.json` alongside the existing collection. Authentication tokens remain empty until you sign in.

## Verification

From the private application directory on the server:

```sh
php bin/check-hostinger.php
php bin/database-migrations.php status
php bin/hostinger-workers.php
```

Verified: health/database response, seeded providers, empty public search, unauthorized user/admin API access, signup and administrator pages, private-file protection, administrator credential login, SMTP authentication without sending email, and Stripe test product/price/webhook configuration. The available administrator destination test passed against temporary tables on Hostinger. All PHP source files passed syntax checks.

The general `bin/test.php` runner cannot run in this checkout because it references missing test files such as `tests/FoundationTest.php`. Actual email delivery and a complete Stripe Checkout/PaymentSheet purchase were not exercised.

## Subsequent releases

GitHub Actions deployment for `main` is configured in `.github/workflows/hostinger.yml`. The dedicated Hostinger key is authorized. The repository secret and push setup are documented in [GITHUB_CICD_SETUP.md](GITHUB_CICD_SETUP.md); check the repository's Actions page for each deployment result.

The target and server paths are recorded in `.hostinger/site.json`. Build a release from the current local files, including uncommitted changes:

```powershell
python bin/build-hostinger-release.py --domain favored-lightblue-ram-68.hostingersite.com --username u475313638
```

The result is a timestamped ignored directory under `releases/` containing public files, private and combined deployment archives without credentials or user data, and a SHA-256 manifest. Historical migration copies preserve their original deployed checksums across Windows/Linux line endings. The CI installer backs up the application/database and preserves `.env` and `storage/` before applying pending migrations. Never deploy the repository root as the public website.

The local deployment helper at `releases/hostinger-private/install.py` was used for the initial private installation. It loads the local deployment secrets and SMTP/Stripe configuration, so inspect its configuration before reusing it. Preserve the dedicated webhook secret when deploying again.

The existing production/staging checkers and older release documents describe the original `careofid.com` installation; use `bin/check-hostinger.php` for this temporary deployment. Moving to a final domain requires updating `APP_URL`, the webhook URL/signing secret, client base URLs, robots policy, and the intended payment/email environment.
