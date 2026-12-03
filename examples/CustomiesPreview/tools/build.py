"""Package the committed plugin and resource pack: dist/CustomiesPreview.phar, Customies-Axolotl.phar,
CustomiesPreview.mcpack, an install ZIP and SHA256SUMS.txt. Needs PHP with Phar; no Python packages."""
from pathlib import Path
import argparse, hashlib, subprocess, zipfile

BASE = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser()
parser.add_argument('--php', default='php')
parser.add_argument('--output', type=Path, default=BASE/'dist')
args = parser.parse_args()
out = args.output.resolve()
out.mkdir(parents=True, exist_ok=True)
subprocess.run([args.php, '-dphar.readonly=0', str(BASE/'tools/build.php'), str(out)], check=True)
pack = out/'CustomiesPreview.mcpack'
with zipfile.ZipFile(pack, 'w', zipfile.ZIP_DEFLATED) as archive:
    for file in sorted((BASE/'resource_pack').rglob('*')):
        if file.is_file():
            archive.write(file, file.relative_to(BASE/'resource_pack').as_posix())
with zipfile.ZipFile(out/'CustomiesPreview-install.zip', 'w', zipfile.ZIP_DEFLATED) as archive:
    for name in ['CustomiesPreview.phar', 'Customies-Axolotl.phar']:
        archive.write(out/name, 'plugins/'+name)
    archive.write(pack, 'resource_packs/'+pack.name)
    for name in ['README.md', 'LICENSE']:
        archive.write(BASE/name, name)
    archive.writestr('resource_packs/resource_packs.yml.example', 'force_resources: true\nresource_stack:\n  - CustomiesPreview.mcpack\n')
files = [out/name for name in ['CustomiesPreview.phar', 'Customies-Axolotl.phar', 'CustomiesPreview.mcpack', 'CustomiesPreview-install.zip']]
(out/'SHA256SUMS.txt').write_text(''.join(hashlib.sha256(f.read_bytes()).hexdigest()+'  '+f.name+'\n' for f in files), encoding='utf-8')
for f in files:
    print(f'{f.name}: {f.stat().st_size:,} bytes')
