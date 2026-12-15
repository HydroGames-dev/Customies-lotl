"""Check that the Showcase build is reproducible: python3 examples/CustomiesShowcase/tests/reproducible.py [--php PHP]

Builds the phars, the resource pack and the install zip twice: from this checkout, and from a copy of the sources
written in shuffled order, with mode 0664 (umask 002) and random file times. A phar stores its files' order, modes
and times, and a zip its entries' times, so any of these leaking into the output makes the two builds differ. The
second build starts at least a second after the first, because some PHP builds give phar entries the current time.
"""
from pathlib import Path
import argparse, os, random, re, shutil, struct, subprocess, sys, tempfile, time

ROOT = Path(__file__).resolve().parents[3]
SHOWCASE = 'examples/CustomiesShowcase'
# Everything tools/build.php and tools/build.py read.
SOURCES = ['plugin.yml', 'LICENSE', 'src', 'resources', 'docs/customies-guide.md'] + [f'{SHOWCASE}/{name}' for name in (
    'plugin.yml', 'LICENSE', 'src', 'resources', 'resource_pack', 'tools/build.php', 'tools/build.py', 'README.md',
    'component-coverage.json', 'asset-preview.png', 'model-preview.png', 'VALIDATION.md', 'benchmark-sample.json')]

parser = argparse.ArgumentParser()
parser.add_argument('--php', default='php')
args = parser.parse_args()


def build(root, out):
    subprocess.run([sys.executable, str(root / SHOWCASE / 'tools/build.py'), '--php', args.php, '--output', str(out)],
                   check=True, stdout=subprocess.DEVNULL)
    return (out / 'SHA256SUMS.txt').read_text(encoding='utf-8')


def manifest(path):
    """Name -> (size, time, CRC32, flags) of each entry in a phar."""
    data = path.read_bytes()
    pos = re.search(rb'__HALT_COMPILER\(\);(?: \?>)?\r?\n', data).end()
    uint = lambda at: struct.unpack_from('<I', data, at)[0]
    count = uint(pos + 4)
    pos += 14
    pos += 4 + uint(pos)
    pos += 4 + uint(pos)
    entries = {}
    for _ in range(count):
        name = data[pos + 4:pos + 4 + uint(pos)].decode()
        pos += 4 + uint(pos)
        size, when, _, crc, flags = struct.unpack_from('<5I', data, pos)
        entries[name] = (size, when, crc, flags)
        pos += 20
        pos += 4 + uint(pos)
    return entries


with tempfile.TemporaryDirectory() as tmp:
    tmp = Path(tmp)
    files = []
    for name in SOURCES:
        path = ROOT / name
        if path.is_file():
            files.append(name)
        elif path.is_dir():
            files += [p.relative_to(ROOT).as_posix() for p in path.rglob('*') if p.is_file()]
    shuffled = random.Random(len(files)).sample(files, len(files))
    copy = tmp / 'copy'
    for name in shuffled:
        target = copy / name
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(ROOT / name, target)
        os.chmod(target, 0o664)
        when = random.Random(name).randint(946684800, 1893456000)
        os.utime(target, (when, when))
    first = build(ROOT, tmp / 'a')
    time.sleep(1.1)
    second = build(copy, tmp / 'b')
    if first != second:
        print('FAIL: the same sources gave different files.\nFrom the checkout:\n' + first + 'From the shuffled copy:\n' + second)
        for phar in ('CustomiesShowcase.phar', 'Customies-Axolotl.phar'):
            a, b = manifest(tmp / 'a' / phar), manifest(tmp / 'b' / phar)
            if list(a) != list(b):
                print(f'{phar}: the entries are in another order or differ in name')
            changed = [f'  {name}: (size, time, CRC32, flags) {a[name]} and {b[name]}' for name in a if name in b and a[name] != b[name]]
            print(f'{phar}: {len(changed)} entries differ', *changed[:5], sep='\n')
        sys.exit(1)
print(f'PASS: reproducible Showcase build: {len(files)} source files copied in another order, with other modes and '
      f'times, give the same {len(first.splitlines())} files.')
