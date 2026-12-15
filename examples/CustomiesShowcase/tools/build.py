"""Package committed assets; PHP with Phar is needed, no Python packages required. The output is
reproducible, so a release can be checked against a local build: the same sources give the same phars on
any machine, and the same zips wherever the same zlib compresses them (tests/reproducible.py checks this)."""
from pathlib import Path
import argparse, hashlib, json, subprocess, zipfile, re, posixpath
BASE=Path(__file__).resolve().parents[1]
parser=argparse.ArgumentParser()
parser.add_argument('--php',default='php')
parser.add_argument('--output',type=Path,default=BASE/'dist')
args=parser.parse_args()
out=args.output.resolve();out.mkdir(parents=True,exist_ok=True)
subprocess.run([args.php,'-dphar.readonly=0',str(BASE/'tools/build.php'),str(out)],check=True)
pack=out/'CustomiesShowcase.mcpack'
def put(archive,name,data):
    """Store with a fixed date and mode, so the same sources always give the same archive bytes."""
    info=zipfile.ZipInfo(name,date_time=(1980,1,1,0,0,0))
    info.compress_type=zipfile.ZIP_DEFLATED
    info.external_attr=0o644<<16
    archive.writestr(info,data)
with zipfile.ZipFile(pack,'w') as archive:
    for file in sorted((BASE/'resource_pack').rglob('*')):
        if file.is_file():put(archive,file.relative_to(BASE/'resource_pack').as_posix(),file.read_bytes())
with zipfile.ZipFile(out/'CustomiesShowcase-install.zip','w') as archive:
    for name in ['CustomiesShowcase.phar','Customies-Axolotl.phar']:put(archive,'plugins/'+name,(out/name).read_bytes())
    put(archive,'resource_packs/'+pack.name,pack.read_bytes())
    for name in ['README.md','component-coverage.json','asset-preview.png','model-preview.png','LICENSE','VALIDATION.md']:
        put(archive,name,(BASE/name).read_bytes())
    guide=(BASE.parents[1]/'docs/customies-guide.md').read_text(encoding='utf-8')
    guide=re.sub(r'\]\((?!https?://|#)([^)]+)\)',lambda m:'](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/'+posixpath.normpath('docs/'+m[1])+')',guide)
    put(archive,'GUIDE.md',guide)
    put(archive,'benchmark-sample.json',(BASE/'benchmark-sample.json').read_bytes())
    put(archive,'resource_packs/resource_packs.yml.example','force_resources: true\nresource_stack:\n  - CustomiesShowcase.mcpack\n')
files=[out/name for name in ['CustomiesShowcase.phar','Customies-Axolotl.phar','CustomiesShowcase.mcpack','CustomiesShowcase-install.zip']]
(out/'SHA256SUMS.txt').write_text(''.join(hashlib.sha256(f.read_bytes()).hexdigest()+'  '+f.name+'\n' for f in files),encoding='utf-8')
for f in files:print(f'{f.name}: {f.stat().st_size:,} bytes')
