"""Upload a CI release and install it without transferring environment credentials."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import shlex
import subprocess
import urllib.request
import uuid


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--release", required=True)
    parser.add_argument("--commit", required=True)
    parser.add_argument("--key", required=True)
    parser.add_argument("--known-hosts", default=".hostinger/known_hosts")
    parser.add_argument("--preflight", action="store_true", help="Test server prerequisites and backup without changing the live application")
    args = parser.parse_args()
    root = Path(__file__).resolve().parent.parent
    config = json.loads((root / ".hostinger/site.json").read_text())
    release = Path(args.release).resolve()
    manifest = json.loads((release / "manifest.json").read_text())
    if not re.fullmatch(r"[0-9a-f]{40,64}", args.commit):
        parser.error("Expected a Git commit SHA")
    if not re.fullmatch(r"[a-z0-9.-]+", config["domain"]) or not re.fullmatch(r"u[0-9]+", config["username"]):
        parser.error("Invalid deployment target")
    for name in ("domain", "username"):
        if manifest[name] != config[name]:
            parser.error("Release target does not match .hostinger/site.json")
    if config["ssh_host"] != "srv1040.hstgr.io" or config["ssh_port"] != 65002:
        parser.error("SSH target does not match the pinned Hostinger server")
    if manifest["commit"] != args.commit:
        parser.error("Release commit does not match requested deployment")
    archive = release / "deployment.tar.gz"
    digest = hashlib.sha256(archive.read_bytes()).hexdigest()
    if digest != manifest["deployment_sha256"]:
        parser.error("Release archive checksum mismatch")

    identifier = args.commit[:12] + "-" + uuid.uuid4().hex[:12]
    parent = f'/home/{config["username"]}/domains/{config["domain"]}'
    incoming = parent + "/careofid-deploy/incoming/" + identifier
    host = config["username"] + "@" + config["ssh_host"]
    options = ["-i", str(Path(args.key).resolve()), "-o", "BatchMode=yes",
               "-o", "IdentitiesOnly=yes", "-o", "StrictHostKeyChecking=yes",
               "-o", "ConnectTimeout=20", "-o",
               "UserKnownHostsFile=" + str(Path(args.known_hosts).resolve())]
    ssh = ["ssh", *options, "-p", str(config["ssh_port"]), host]
    subprocess.run([*ssh, shlex.join(["mkdir", "-p", "-m", "700", incoming])], check=True)
    files = [archive, root / "bin/hostinger-install-release.sh", root / "bin/hostinger-db-options.php"]
    subprocess.run(["scp", *options, "-P", str(config["ssh_port"]),
                    *map(str, files), host + ":" + incoming + "/"], check=True)
    command = ["bash", incoming + "/hostinger-install-release.sh", config["domain"],
               config["username"], args.commit, digest, "preflight" if args.preflight else "deploy"]
    subprocess.run([*ssh, shlex.join(command)], check=True)
    url = "https://" + config["domain"] + "/health"
    with urllib.request.urlopen(url, timeout=30) as response:
        health = json.load(response)
    if health != {"status": "ok", "database": "ok"}:
        raise RuntimeError("Deployed application health check failed")
    action = "Preflight passed for" if args.preflight else "Deployed"
    print(f"{action} {args.commit} at https://{config['domain']}; application and database healthy.")


if __name__ == "__main__":
    main()
