"""Resolve and verify immutable ZIP bytes for the opposite side of a release."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess

from check import ADDON, PRODUCTS


def fetch(repository, destination):
    repo = "uniquekaiser/" + repository
    release = json.loads(subprocess.check_output(["gh", "api", f"repos/{repo}/releases/latest"]))
    match = re.fullmatch(r"v([0-9]+\.[0-9]+\.[0-9]+)", release["tag_name"])
    if not match or release["draft"] or release["prerelease"]:
        raise SystemExit(f"No stable release for {repository}")
    slugs = [repository] if repository == ADDON else [repository, repository+"-lite"]
    for slug in slugs:
        name = slug+"-"+match[1]+".zip"
        assets = [asset for asset in release["assets"] if asset["name"] == name]
        if len(assets) != 1 or not assets[0].get("digest"):
            raise SystemExit(f"Missing verified release asset: {name}")
        asset = assets[0]
        path = destination/name
        with path.open("xb") as out:
            subprocess.run(["gh", "api", "-H", "Accept: application/octet-stream",
                            f"repos/{repo}/releases/assets/{int(asset['id'])}"], stdout=out, check=True)
        actual = "sha256:" + hashlib.sha256(path.read_bytes()).hexdigest()
        if actual != asset["digest"] or path.stat().st_size != asset["size"]:
            path.unlink()
            raise SystemExit(f"Asset mismatch: {name}")
        print(repo, release["tag_name"], name, actual)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("side", choices=["connector", "products"])
    parser.add_argument("destination", type=Path)
    args = parser.parse_args()
    args.destination.mkdir(parents=True, exist_ok=False)
    for repo in [ADDON] if args.side == "connector" else PRODUCTS:
        fetch(repo, args.destination)
