"""Package the example: plugin PHARs, the resource pack (.mcpack) and an install ZIP. Needs PHP with Phar."""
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

pack = out / 'CustomiesRecipes.mcpack'
with zipfile.ZipFile(pack, 'w', zipfile.ZIP_DEFLATED) as archive:
    for file in sorted((BASE / 'resource_pack').rglob('*')):
        if file.is_file():
            archive.write(file, file.relative_to(BASE / 'resource_pack').as_posix())

with zipfile.ZipFile(out / 'CustomiesRecipes-install.zip', 'w', zipfile.ZIP_DEFLATED) as archive:
    for name in ['CustomiesRecipes.phar', 'Customies-Axolotl.phar']:
        archive.write(out / name, 'plugins/' + name)
    archive.write(pack, 'resource_packs/' + pack.name)
    # Relative links in the README point into the repository; make them absolute for the ZIP.
    readme = (BASE / 'README.md').read_text(encoding='utf-8').replace('](../../', '](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/recipes/')
    archive.writestr('README.md', readme)
    archive.write(BASE / 'LICENSE', 'LICENSE')
    for file in sorted((BASE / 'resources/recipes').rglob('*.json')):
        archive.write(file, 'recipe-files/' + file.relative_to(BASE / 'resources/recipes').as_posix())
    archive.writestr('resource_packs/resource_packs.yml.example', 'force_resources: true\nresource_stack:\n  - CustomiesRecipes.mcpack\n')

files = [out / name for name in ['CustomiesRecipes.phar', 'Customies-Axolotl.phar', 'CustomiesRecipes.mcpack', 'CustomiesRecipes-install.zip']]
(out / 'SHA256SUMS.txt').write_text(''.join(hashlib.sha256(f.read_bytes()).hexdigest() + '  ' + f.name + '\n' for f in files), encoding='utf-8')
for f in files:
    print(f'{f.name}: {f.stat().st_size:,} bytes')
