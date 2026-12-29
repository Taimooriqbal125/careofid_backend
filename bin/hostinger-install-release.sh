#!/usr/bin/env bash
set -Eeuo pipefail
umask 077

DOMAIN=${1:?Domain is required}
ACCOUNT=${2:?Account is required}
COMMIT=${3:?Commit is required}
DIGEST=${4:?Archive checksum is required}
MODE=${5:-deploy}
[[ "$DOMAIN" =~ ^[a-z0-9.-]+$ && "$ACCOUNT" =~ ^u[0-9]+$ ]]
[[ "$COMMIT" =~ ^[0-9a-f]{40,64}$ && "$DIGEST" =~ ^[0-9a-f]{64}$ ]]
[[ "$MODE" == deploy || "$MODE" == preflight ]]

INCOMING=$(cd -- "$(dirname -- "$0")" && pwd -P)
BASE="/home/$ACCOUNT/domains/$DOMAIN"
APP="$BASE/careofid-app"
PUBLIC="$BASE/public_html"
CONTROL="$BASE/careofid-deploy"
[[ "$INCOMING" == "$CONTROL/incoming/"* ]]
test -f "$APP/.env"
test -f "$PUBLIC/.htaccess"
for utility in rsync tar gzip flock php curl; do command -v "$utility" >/dev/null; done
DUMP=$(command -v mariadb-dump || command -v mysqldump)

# A server lock also serializes deployments launched outside GitHub Actions.
exec 8>"$CONTROL/deploy.lock"
flock -w 120 8
cd "$INCOMING"
printf '%s  deployment.tar.gz\n' "$DIGEST" | sha256sum -c -
tar -tzf deployment.tar.gz > archive-files.txt
if grep -Eq '(^/|(^|/)\.\.(/|$))' archive-files.txt; then
    echo 'Unsafe release archive path.' >&2
    exit 1
fi
tar --no-same-owner --same-permissions -xzf deployment.tar.gz
for path in private/bootstrap/autoload.php private/bin/database-migrations.php public/index.php public/.htaccess; do
    test -f "$path"
done
test ! -e private/.env
test ! -e private/storage

BACKUP="$CONTROL/backups/$(basename -- "$INCOMING")"
mkdir -p "$BACKUP/app" "$BACKUP/public"
chmod 700 "$CONTROL" "$BACKUP" "$BACKUP/app" "$BACKUP/public"
OPTIONS="$INCOMING/mysql-options.cnf"
trap 'rm -f -- "$OPTIONS"' EXIT
DB_NAME=$(php "$INCOMING/hostinger-db-options.php" "$APP" "$OPTIONS")

if [[ "$MODE" == preflight ]]; then
    php "$APP/bin/check-hostinger.php"
    "$DUMP" --defaults-extra-file="$OPTIONS" --single-transaction --quick \
        --skip-lock-tables --no-tablespaces --routines --triggers "$DB_NAME" \
        | gzip > "$INCOMING/database-preflight.sql.gz"
    gzip -t "$INCOMING/database-preflight.sql.gz"
    test -s "$INCOMING/database-preflight.sql.gz"
    rsync -an --delete --exclude='/.env' --exclude='/storage/' \
        --exclude='/stripe-deployment.json' "$INCOMING/private/" "$APP/" > "$INCOMING/rsync-preflight.txt"
    echo 'Preflight passed: checksum, archive, PHP/database, private SQL backup, and rsync; live application unchanged.'
    exit 0
fi

# Wait for the active background batch and hold its existing lock through migration.
exec 9>"$APP/storage/cache/hostinger-workers.lock"
flock -w 120 9
rsync -a --exclude='/.env' --exclude='/storage/' "$APP/" "$BACKUP/app/"
rsync -a "$PUBLIC/" "$BACKUP/public/"
cat > "$INCOMING/maintenance.htaccess" <<'MAINTENANCE'
ErrorDocument 503 /maintenance.html
RewriteEngine On
RewriteCond %{REQUEST_URI} !^/maintenance\.html$
RewriteRule ^ - [R=503,L]
MAINTENANCE

failed_deploy() {
    local status=$?
    trap - ERR
    install -m 644 "$INCOMING/maintenance.htaccess" "$PUBLIC/.htaccess"
    echo "Deployment failed; maintenance remains enabled. Backup: $BACKUP" >&2
    echo 'Inspect the error and backup before restoring code or database; schema rollback is not automatic.' >&2
    exit "$status"
}
trap failed_deploy ERR
install -m 644 "$INCOMING/maintenance.htaccess" "$PUBLIC/.htaccess"

# No password is placed in command arguments or output. DDL runs only after a backup.
"$DUMP" --defaults-extra-file="$OPTIONS" --single-transaction --quick \
    --skip-lock-tables --no-tablespaces --routines --triggers "$DB_NAME" \
    | gzip > "$BACKUP/database.sql.gz"
gzip -t "$BACKUP/database.sql.gz"
test -s "$BACKUP/database.sql.gz"
echo "Database and code backup complete: $BACKUP"

rsync -a --delete --exclude='/.env' --exclude='/storage/' \
    --exclude='/stripe-deployment.json' "$INCOMING/private/" "$APP/"
chmod 700 "$APP"
php "$APP/bin/database-migrations.php" apply
php "$APP/bin/check-hostinger.php"

# Preserve the maintenance rule until all public files and checks are ready.
rsync -a --delete --exclude='/.htaccess' "$INCOMING/public/" "$PUBLIC/"
touch "$PUBLIC/.lsphp_restart.txt"
install -m 644 "$INCOMING/public/.htaccess" "$PUBLIC/.htaccess"
HEALTH=$(curl --fail --silent --show-error --retry 3 --retry-delay 2 \
    --max-time 30 "https://$DOMAIN/health?deployment=$COMMIT")
printf '%s' "$HEALTH" | php -r '
    $health=json_decode(stream_get_contents(STDIN),true);
    exit(($health["status"]??null)==="ok" && ($health["database"]??null)==="ok" ? 0 : 1);
'
printf '{"commit":"%s","deployed_at":"%s"}\n' "$COMMIT" "$(date -u +%FT%TZ)" > "$APP/deployment.json"
trap - ERR
echo "Deployment complete: $COMMIT"
echo 'Existing environment configuration, private uploads, accounts, and worker schedule preserved.'
