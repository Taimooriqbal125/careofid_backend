"""Build separate public and private PHP directories without credentials or user data."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil
import tarfile
from datetime import datetime, timezone


def archive_permissions(info):
    info.uid = info.gid = 0
    info.uname = info.gname = ""
    info.mode = 0o755 if info.isdir() else 0o644
    return info


def prepare_migrations(directory, historical_checksums):
    """Preserve deployed migration bytes when Git changes only LF/CRLF endings."""
    files = {path.name: path for path in directory.glob("*.php")}
    missing = historical_checksums.keys() - files.keys()
    if missing:
        raise ValueError("Previously deployed migrations are missing: " + ", ".join(sorted(missing)))
    for name, path in files.items():
        original = path.read_bytes()
        lf = original.replace(b"\r\n", b"\n")
        expected = historical_checksums.get(name)
        if expected is None:
            path.write_bytes(lf)
            continue
        candidates = (original, lf, lf.replace(b"\n", b"\r\n"))
        match = next((data for data in candidates if hashlib.sha256(data).hexdigest() == expected), None)
        if match is None:
            raise ValueError("Previously deployed migration content changed: " + name)
        path.write_bytes(match)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--domain", required=True)
    parser.add_argument("--username", required=True)
    parser.add_argument("--commit", default="local")
    parser.add_argument("--output-directory", help="New output directory relative to the repository")
    args = parser.parse_args()
    root = Path(__file__).resolve().parent.parent
    stamp = datetime.now(timezone.utc).strftime("%Y%m%d_%H%M%S")
    if not re.fullmatch(r"[a-z0-9.-]+", args.domain) or not re.fullmatch(r"u[0-9]+", args.username):
        parser.error("Invalid Hostinger domain or account username")
    release = root / args.output_directory if args.output_directory else root / "releases" / ("hostinger_" + stamp)
    private = release / "private"
    public = release / "public"
    private.mkdir(parents=True)
    for name in ("app", "bootstrap", "database", "vendor"):
        shutil.copytree(root / name, private / name)
    historical = json.loads((root / ".hostinger/migration-checksums.json").read_text())
    prepare_migrations(private / "database/migrations", historical)
    (private / "bin").mkdir()
    for script in (root / "bin").glob("*.php"):
        shutil.copy2(script, private / "bin" / script.name)
    for name in ("composer.json", "composer.lock"):
        shutil.copy2(root / name, private / name)
    shutil.copytree(root / "public", public)
    (public / "index.php").write_text(
        "<?php\ndeclare(strict_types=1);\n"
        "use CareOfID\\Http\\Request;\n"
        "$kernel = require dirname(__DIR__) . '/careofid-app/bootstrap/app.php';\n"
        "$kernel->handle(Request::fromGlobals())->send();\n", encoding="utf-8"
    )
    ini = (public / ".user.ini").read_text()
    ini = "\n".join(line for line in ini.splitlines() if not line.startswith("error_log="))
    (public / ".user.ini").write_text(ini + "\n", encoding="utf-8")
    (public / "robots.txt").write_text("User-agent: *\nDisallow: /\n", encoding="utf-8")
    archive = release / "private.tar.gz"
    with tarfile.open(archive, "w:gz") as output:
        for child in private.iterdir():
            output.add(child, arcname=child.name, filter=archive_permissions)
    manifest = {
        "domain": args.domain,
        "username": args.username,
        "type": "php",
        "environment": "staging",
        "commit": args.commit,
        "private_path": f"/home/{args.username}/domains/{args.domain}/careofid-app",
        "public_path": f"/home/{args.username}/domains/{args.domain}/public_html",
        "migration_count": len(list((root / "database/migrations").glob("*.php"))),
        "private_sha256": hashlib.sha256(archive.read_bytes()).hexdigest(),
    }
    (release / "manifest.json").write_text(json.dumps(manifest, indent=2) + "\n")
    deployment = release / "deployment.tar.gz"
    with tarfile.open(deployment, "w:gz") as output:
        output.add(private, arcname="private", filter=archive_permissions)
        output.add(public, arcname="public", filter=archive_permissions)
    manifest["deployment_sha256"] = hashlib.sha256(deployment.read_bytes()).hexdigest()
    (release / "manifest.json").write_text(json.dumps(manifest, indent=2) + "\n")
    print(json.dumps({"release": str(release), **manifest}, indent=2))


if __name__ == "__main__":
    main()
