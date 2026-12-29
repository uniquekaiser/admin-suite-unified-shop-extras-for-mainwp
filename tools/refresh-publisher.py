"""Sign and independently check the latest stable product pair without publishing."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import sys
from tempfile import TemporaryDirectory
from zipfile import ZipFile

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / 'tests' / 'compatibility'))
from fetch import PRODUCTS, fetch


def cli(*args):
    subprocess.run(['php', ROOT / 'tools/publisher-catalog.php', *map(str, args)], check=True)


def generate(work, args):
    config = {'revision': args.revision, 'products': {}}
    for product in PRODUCTS:
        fetch(product, work)
        packages = {}
        for edition in ('pro', 'lite'):
            slug = product if edition == 'pro' else product + '-lite'
            path, = (p for p in work.glob(slug + '-*.zip')
                     if re.fullmatch(re.escape(slug) + r'-\d+\.\d+\.\d+\.zip', p.name))
            version = path.stem[len(slug) + 1:]
            digest = hashlib.sha256(path.read_bytes()).hexdigest()
            cli('inspect', product, edition, version, path, digest)
            packages[edition] = (version, path, digest)
        version, path, digest = packages['pro']
        if packages['lite'][0] != version:
            raise ValueError('Editions have different versions')
        # Public Lite distribution awaits the WordPress.org launch.
        config['products'][product] = {
            'lite_version': None,
            'releases': {version: {'pro': {'file': path.name, 'sha256': digest}}}
        }
        with ZipFile(path) as archive:
            archive.extractall(work / 'trees')
    source = work / 'approved.json'
    candidate = work / 'candidate.json'
    source.write_text(json.dumps(config), encoding='utf-8')
    cli('build', source, args.seed, candidate)
    cli('verify', candidate, args.public_key, args.revision)
    for product, record in config['products'].items():
        version, = record['releases']
        cli('verify-tree', candidate, args.public_key, product, version,
            work / 'trees' / product, args.revision)
    # Link the complete verified document atomically without replacing an existing file.
    os.link(candidate, args.output)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--seed', required=True, type=Path)
    parser.add_argument('--public-key', required=True, type=Path)
    parser.add_argument('--revision', required=True, type=int)
    parser.add_argument('--minimum-revision', required=True, type=int,
                        help='Last approved revision, zero for initial issuance')
    parser.add_argument('--output', required=True, type=Path)
    args = parser.parse_args()
    if not 0 <= args.minimum_revision < args.revision:
        parser.error('Revision must advance the trusted floor')
    if args.output.exists() or args.seed.resolve().is_relative_to(ROOT):
        parser.error('Choose a new output file and an external seed')
    with TemporaryDirectory(dir=args.output.resolve().parent) as temp:
        generate(Path(temp), args)


if __name__ == '__main__':
    main()
