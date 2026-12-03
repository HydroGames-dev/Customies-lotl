"""Packages the committed example: plugin phars, the resource pack and an install zip.

PHP with the Phar extension is needed; no Python packages are required.

    python3 tools/build.py [--php /path/to/php] [--output dist]
"""
from pathlib import Path
import argparse, hashlib, posixpath, re, subprocess, zipfile

BASE = Path(__file__).resolve().parents[1]
BRANCH_URL = 'https://github.com/HydroGames-dev/Customies-lotl/blob/feat/entity-support/'

parser = argparse.ArgumentParser()
parser.add_argument('--php', default='php')
parser.add_argument('--output', type=Path, default=BASE / 'dist')
args = parser.parse_args()
out = args.output.resolve()
out.mkdir(parents=True, exist_ok=True)
subprocess.run([args.php, '-dphar.readonly=0', str(BASE / 'tools/build.php'), str(out)], check=True)

pack = out / 'CustomiesEntities.mcpack'
with zipfile.ZipFile(pack, 'w', zipfile.ZIP_DEFLATED) as archive:
    for file in sorted((BASE / 'resource_pack').rglob('*')):
        if file.is_file():
            archive.write(file, file.relative_to(BASE / 'resource_pack').as_posix())

with zipfile.ZipFile(out / 'CustomiesEntities-install.zip', 'w', zipfile.ZIP_DEFLATED) as archive:
    for name in ['CustomiesEntities.phar', 'Customies-Axolotl.phar']:
        archive.write(out / name, 'plugins/' + name)
    archive.write(pack, 'resource_packs/' + pack.name)
    for name in ['README.md', 'LICENSE', 'asset-preview.png']:
        archive.write(BASE / name, name)
    # The entity guide, with its relative links pointing at the repository.
    guide = (BASE.parents[1] / 'docs/entities.md').read_text(encoding='utf-8')
    guide = re.sub(r'\]\((?!https?://|#)([^)]+)\)', lambda m: '](' + BRANCH_URL + posixpath.normpath('docs/' + m[1]) + ')', guide)
    archive.writestr('GUIDE.md', guide)
    archive.writestr('resource_packs/resource_packs.yml.example', 'force_resources: true\nresource_stack:\n  - CustomiesEntities.mcpack\n')

files = [out / name for name in ['CustomiesEntities.phar', 'Customies-Axolotl.phar', 'CustomiesEntities.mcpack', 'CustomiesEntities-install.zip']]
(out / 'SHA256SUMS.txt').write_text(''.join(hashlib.sha256(f.read_bytes()).hexdigest() + '  ' + f.name + '\n' for f in files), encoding='utf-8')
for f in files:
    print(f'{f.name}: {f.stat().st_size:,} bytes')
