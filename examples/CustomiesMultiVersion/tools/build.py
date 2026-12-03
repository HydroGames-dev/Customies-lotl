"""Packages the plugin PHARs and the resource pack. Needs PHP with Phar; no Python packages."""
from pathlib import Path
import argparse, subprocess, zipfile

BASE = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser()
parser.add_argument('--php', default='php')
parser.add_argument('--output', type=Path, default=BASE / 'dist')
args = parser.parse_args()
out = args.output.resolve()
out.mkdir(parents=True, exist_ok=True)
subprocess.run([args.php, '-dphar.readonly=0', str(BASE / 'tools/build.php'), str(out)], check=True)
pack = out / 'CustomiesMultiVersion.mcpack'
with zipfile.ZipFile(pack, 'w', zipfile.ZIP_DEFLATED) as archive:
    for file in sorted((BASE / 'resource_pack').rglob('*')):
        if file.is_file():
            archive.write(file, file.relative_to(BASE / 'resource_pack').as_posix())
for name in ['CustomiesMultiVersion.phar', 'Customies-Axolotl.phar', pack.name]:
    print(f'{name}: {(out / name).stat().st_size:,} bytes')
