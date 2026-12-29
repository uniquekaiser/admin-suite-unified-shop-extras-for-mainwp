"""Test final distribution ZIPs. No source overlays, provider traffic or published ports."""
import argparse
import hashlib
from pathlib import Path
import re
import shutil
import stat
import subprocess
import tempfile
import uuid
import zipfile

HERE = Path(__file__).resolve().parent
ADDON = "admin-suite-unified-shop-extras-for-mainwp"
PRODUCTS = {"admin-suite": "admin-suite-mainwp-contract.php",
            "unified-shop-extras": "mainwp-product-contract.php"}
DB = "mariadb@sha256:1292844148b311e4ed4300022a996d39083f415a963e970cf47cad1b3b18e3a6"
WP = "wordpress@sha256:4abf7a450ee477dde967584f8174d7e03221d224c4971a0c38d84e7254426e64"
CLI = "wordpress@sha256:36243da432a0f0a3b56dc3240ecee9b159108d71305e7c064d987a20a465bfde"
PLUGINS = {
    "mainwp.6.5": "d9303f897ce3263e973914905ae1b52ae4c94875025a3a2ce7d249a824640674",
    "mainwp-child.6.5": "4c413d94940a688fb2c19115b28840f4b779b6258a0ef1b50b4857f112f0cf1d",
    "woocommerce.10.5.2": "6d2959d5b300e150acc7467ee07f00543ac5e83cb7112aea3ed2550b8e468473",
}


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def inspect(path, slug, product=None):
    root = slug + "/"
    with zipfile.ZipFile(path) as archive:
        names = set()
        for entry in archive.infolist():
            name = entry.filename
            if (not name.startswith(root) or "\\" in name or ".." in name.split("/")
                    or stat.S_ISLNK(entry.external_attr >> 16) or name.casefold() in names):
                raise ValueError(f"{slug}: invalid ZIP path or duplicate")
            names.add(name.casefold())
        if archive.testzip():
            raise ValueError(f"{slug}: corrupt ZIP")
        main = archive.read(root + slug + ".php").decode("utf-8")
        version = re.search(r"(?m)^\s*\*\s*Version:\s*([0-9.]+)\s*$", main)
        if not version or path.name != f"{slug}-{version[1]}.zip":
            raise ValueError(f"{slug}: header/asset mismatch")
        if product:
            if root + "includes/" + PRODUCTS[product] not in names:
                raise ValueError(f"{slug}: missing MainWP Child handler")
            for file in ("mainwp-activation.php", "mainwp-setting.php"):
                if (root + "includes/" + file in names) != (slug == product):
                    raise ValueError(f"{slug}: wrong edition of {file}")
    print(path.name, digest(path), flush=True)
    return version[1]


def docker(*args, **opts):
    return subprocess.run(["docker", *args], check=True, **opts)


def exercise(work, cases, require_modules):
    name = "mainwp-test-" + uuid.uuid4().hex[:12]
    # Share only this isolated DB's loopback. The fixture has no external network.
    try:
        docker("create", "--name", name+"-cli", "--network", "none", CLI)
        docker("cp", name+"-cli:/usr/local/bin/wp", str(work/"wp.phar"))
        docker("run", "--rm", "-d", "--name", name, "--network", "none",
               "-e", "MARIADB_DATABASE=fixture", "-e", "MARIADB_USER=fixture",
               "-e", "MARIADB_PASSWORD=fixture", "-e", "MARIADB_RANDOM_ROOT_PASSWORD=1", DB)
        docker("exec", name, "sh", "-ec",
               "for i in $(seq 60); do healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1 && exit 0; sleep 1; done; exit 1")
        docker("run", "--rm", "--name", name+"-runtime", "--network", "container:"+name,
               *(["-e", "MAINWP_REQUIRE_MODULES=1"] if require_modules else []),
               "-v", f"{work}:/inputs:ro", "--entrypoint", "bash", WP,
               "/inputs/run.sh", *cases, timeout=850)
    finally:
        for suffix in ("-runtime", "-cli", ""):
            subprocess.run(["docker", "rm", "-fv", name+suffix], stdout=subprocess.DEVNULL,
                           stderr=subprocess.DEVNULL)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--connector", type=Path, required=True)
    parser.add_argument("--packages", type=Path, required=True)
    parser.add_argument("--product", choices=PRODUCTS, help="Default requires both products")
    parser.add_argument("--cache", type=Path, help="Optional directory of checksum-pinned WP plugins")
    parser.add_argument('--require-modules', action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix="mainwp-check-") as temp:
        work = Path(temp).resolve()
        cases = []
        inspect(args.connector, ADDON)
        shutil.copyfile(args.connector, work/"connector.zip")
        errors = []
        for product in [args.product] if args.product else PRODUCTS:
            versions = set()
            for slug in (product+"-lite", product):
                paths = list(args.packages.glob(slug+"-[0-9]*.zip"))
                if len(paths) != 1:
                    raise ValueError(f"Expected one final ZIP for {slug}")
                try:
                    version = inspect(paths[0], slug, product)
                except ValueError as exc:
                    errors.append(str(exc))
                    continue
                versions.add(version)
                shutil.copyfile(paths[0], work/(slug+".zip"))
                cases.append(slug+":"+version)
            if len(versions) > 1:
                errors.append(f"{product}: mixed release versions")
        if errors:
            raise SystemExit("\n".join(errors))
        for package, sha in PLUGINS.items():
            target = work/(package+".zip")
            if args.cache:
                shutil.copyfile(args.cache/target.name, target)
            else:
                subprocess.run(["curl", "-fsSL", "--retry", "2", "-o", str(target),
                                "https://downloads.wordpress.org/plugin/"+target.name], check=True)
            if digest(target) != sha:
                raise SystemExit("Unexpected dependency digest: "+package)
        for name in ("run.sh", "child.php", "provider.php", "verify.php", "source.php"):
            (work/name).write_bytes((HERE/name).read_bytes().replace(b"\r\n", b"\n"))
        exercise(work, cases, args.require_modules)
        print("MainWP package compatibility passed:", *cases)


if __name__ == "__main__":
    main()
