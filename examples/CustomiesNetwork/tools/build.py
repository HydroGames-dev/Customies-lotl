"""Builds dist/CustomiesNetwork.phar, dist/Customies-Axolotl.phar and dist/CustomiesNetwork.mcpack.

Usage: python3 tools/build.py [--php php] [--output dist]. Needs PHP with Phar; no Python packages.
"""
from pathlib import Path
import argparse, hashlib, subprocess, zipfile

BASE = Path(__file__).resolve().parents[1]
parser = argparse.ArgumentParser()
parser.add_argument('--php', default='php')
parser.add_argument('--output', type=Path, default=BASE / 'dist')
args = parser.parse_args()
out = args.output.resolve()
out.mkdir(parents=True, exist_ok=True)
subprocess.run([args.php, '-dphar.readonly=0', str(BASE / 'tools/build.php'), str(out)], check=True)
pack = out / 'CustomiesNetwork.mcpack'
with zipfile.ZipFile(pack, 'w', zipfile.ZIP_DEFLATED) as archive:
    for file in sorted((BASE / 'resource_pack').rglob('*')):
        if file.is_file():
            # Fixed timestamps keep the pack byte-identical between builds.
            info = zipfile.ZipInfo(file.relative_to(BASE / 'resource_pack').as_posix(), (2026, 1, 1, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            archive.writestr(info, file.read_bytes())
files = [out / name for name in ('CustomiesNetwork.phar', 'Customies-Axolotl.phar', 'CustomiesNetwork.mcpack')]
(out / 'SHA256SUMS.txt').write_text(''.join(hashlib.sha256(f.read_bytes()).hexdigest() + '  ' + f.name + '\n' for f in files), encoding='utf-8')
for f in files:
    print(f'{f.name}: {f.stat().st_size:,} bytes')
