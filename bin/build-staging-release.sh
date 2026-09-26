#!/usr/bin/env bash

set -euo pipefail

project_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
release_dir="${project_root}/releases"
release_name="careofid-staging-mvp-$(date -u +%Y%m%d-%H%M%S)"
archive="${release_dir}/${release_name}.tar.gz"

if [[ ! -d "${project_root}/vendor" ]]; then
    echo "vendor/ is missing; install the locked production dependencies before building." >&2
    exit 1
fi

mkdir -p "${release_dir}"

tar -C "${project_root}" -czf "${archive}" \
    --exclude='storage/cache/*' \
    --exclude='storage/logs/*' \
    --exclude='storage/uploads-private/*' \
    --exclude='public/.user.ini' \
    app bin bootstrap database public storage vendor composer.json composer.lock

(
    cd "${release_dir}"
    sha256sum "$(basename "${archive}")" > "$(basename "${archive}").sha256"
)

echo "Created ${archive}"
echo "Created ${archive}.sha256"
