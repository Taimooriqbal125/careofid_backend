#!/usr/bin/env bash
set -euo pipefail

project_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
timestamp="$(date -u +%Y%m%d-%H%M%S)"
package_prefix="${1:-careofid-complete-migration-deck}"
if [[ ! "${package_prefix}" =~ ^[a-z0-9-]+$ ]]; then
    echo "Package prefix must contain only lowercase letters, numbers, and hyphens." >&2
    exit 1
fi
package_name="${package_prefix}-${timestamp}"
output_directory="${project_root}/backups"
archive="${output_directory}/${package_name}.zip"
temporary_directory="$(mktemp -d /tmp/careofid-migration-deck.XXXXXX)"
staged_project="${temporary_directory}/careofid"
deck_directory="${staged_project}/MIGRATION_DECK"

cleanup() {
    rm -rf "${temporary_directory}"
}
trap cleanup EXIT

mkdir -p "${output_directory}" "${staged_project}" "${deck_directory}" "${staged_project}/releases"

# Copy the complete usable working tree while excluding secrets, private/runtime
# data, redundant historical recovery packages, Git object storage, and crash dumps.
tar -C "${project_root}" -cf - \
    --exclude='./.git' \
    --exclude='./.env' \
    --exclude='./backups' \
    --exclude='./recovery' \
    --exclude='./releases' \
    --exclude='./storage/cache/*' \
    --exclude='./storage/logs/*' \
    --exclude='./storage/uploads-private/*' \
    --exclude='./hs_err_pid*.log' \
    . | tar -C "${staged_project}" -xf -

# Preserve the latest deployment baselines and flow/reference documents needed
# for continuity; older release archives are superseded and unnecessarily large.
pilot_releases=("${project_root}"/releases/careofid-production-pilot-maintenance-*.tar.gz)
public_releases=("${project_root}"/releases/careofid-public-launch-*.tar.gz)
latest_pilot="${pilot_releases[${#pilot_releases[@]}-1]}"
latest_public="${public_releases[${#public_releases[@]}-1]}"
cp "${latest_pilot}" "${latest_pilot}.sha256" "${staged_project}/releases/"
cp "${latest_public}" "${latest_public}.sha256" "${staged_project}/releases/"
cp "${project_root}"/releases/mermaid*.md "${staged_project}/releases/"

cp "${project_root}/recovery/MigrationDeck20260901/README_FIRST.md" "${deck_directory}/"
cp "${project_root}/recovery/MigrationDeck20260901/RESTORE_ON_NEW_UBUNTU.md" "${deck_directory}/"
cp "${project_root}/recovery/MigrationDeck20260901/PROJECT_HANDOFF.md" "${deck_directory}/"
cp "${project_root}/recovery/MigrationDeck20260901/ESSENTIAL_CHAT_AND_TEST_HISTORY.md" "${deck_directory}/"
cp "${project_root}/recovery/MigrationDeck20260901/NEW_CODEX_CONTINUATION_PROMPT.md" "${deck_directory}/"
cp "${project_root}/recovery/MigrationDeck20260901/SECRET_AND_EXTERNAL_STATE_CHECKLIST.md" "${deck_directory}/"

git -C "${project_root}" status --short > "${deck_directory}/WORKTREE_STATUS.txt"
git -C "${project_root}" log --oneline --decorate --all -50 > "${deck_directory}/RECENT_GIT_HISTORY.txt"
git -C "${project_root}" diff --binary > "${deck_directory}/UNCOMMITTED_TRACKED_CHANGES.patch"
git -C "${project_root}" bundle create "${deck_directory}/careofid-git-history.bundle" --all
git -C "${project_root}" bundle verify "${deck_directory}/careofid-git-history.bundle" > "${deck_directory}/GIT_BUNDLE_VERIFICATION.txt" 2>&1

{
    uname -a
    printf '\nUbuntu release:\n'
    sed -n '1,20p' /etc/os-release
    printf '\nGit:\n'
    git --version
    printf '\nDocker:\n'
    docker --version
    docker compose version
    printf '\nCompose services and images:\n'
    docker compose -f "${project_root}/compose.yaml" ps
    docker compose -f "${project_root}/compose.yaml" images
} > "${deck_directory}/SYSTEM_INVENTORY.txt"

docker compose -f "${project_root}/compose.yaml" exec -T mysql sh -c \
    'exec mysqldump --no-data --no-tablespaces --routines --triggers --single-transaction -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' \
    > "${deck_directory}/CURRENT_SCHEMA_NO_DATA.sql"

docker compose -f "${project_root}/compose.yaml" exec -T mysql sh -c \
    'exec mysqldump --no-tablespaces --routines --triggers --single-transaction -uroot -p"$MYSQL_ROOT_PASSWORD" --databases "$MYSQL_DATABASE" "${MYSQL_DATABASE}_test"' \
    > "${deck_directory}/LOCAL_DATABASES.sql"

docker compose -f "${project_root}/compose.yaml" exec -T --user root app \
    tar -C /var/www/html/storage -czf - uploads-private \
    > "${deck_directory}/LOCAL_PRIVATE_UPLOADS.tar.gz"

docker compose -f "${project_root}/compose.yaml" run --rm app sh -lc \
    'php bin/test.php && printf "\nMigration status:\n" && php bin/migration-status.php' \
    > "${deck_directory}/LAST_TEST_AND_MIGRATION_RESULTS.txt" 2>&1

{
    printf '# CareOfID migration-deck package manifest\n\n'
    printf -- '- Created (UTC): `%s`\n' "$(date -u --iso-8601=seconds)"
    printf -- '- Source root: `%s`\n' "${project_root}"
    printf -- '- Git branch/commit: `%s` / `%s`\n' "$(git -C "${project_root}" branch --show-current)" "$(git -C "${project_root}" rev-parse HEAD)"
    printf -- '- Database content: current schema plus local development/test snapshot; no production-host database\n'
    printf -- '- Active environment file: excluded\n'
    printf -- '- Raw runtime logs, caches, Mailpit messages, production data, and production uploads: excluded\n'
    printf -- '- Local private uploads: included in a protected tar snapshot\n'
    printf -- '- Included releases: latest pilot maintenance baseline and latest accepted public production release\n'
    printf -- '- Exact raw Codex transcript: unavailable; reconstructed essential history included\n'
    printf '\n## Core continuity files\n\n'
    printf -- '- Complete secret-free source and documentation working tree\n'
    printf -- '- Locked Composer dependencies and included `vendor/`\n'
    printf -- '- All 21 migrations, current no-data schema export, and restorable local development/test database dump\n'
    printf -- '- Local private-upload snapshot (production-host uploads remain external)\n'
    printf -- '- Complete automated tests and captured passing results\n'
    printf -- '- Git bundle, recent history, status, and tracked binary patch\n'
    printf -- '- Restore, handoff, chat/decision history, continuation prompt, and secret checklist\n'
    printf -- '- Internal per-file SHA-256 manifest and external ZIP checksum\n'
} > "${deck_directory}/PACKAGE_MANIFEST.md"

(
    cd "${staged_project}"
    find . -type f ! -path './MIGRATION_DECK/SOURCE_FILE_CHECKSUMS.sha256' -print0 \
        | sort -z \
        | xargs -0 sha256sum > "MIGRATION_DECK/SOURCE_FILE_CHECKSUMS.sha256"
)

(
    cd "${temporary_directory}"
    zip -q -r "${archive}" careofid
)

(
    cd "${output_directory}"
    sha256sum "$(basename "${archive}")" > "$(basename "${archive}").sha256"
)

printf 'Created %s\n' "${archive}"
printf 'Created %s.sha256\n' "${archive}"
