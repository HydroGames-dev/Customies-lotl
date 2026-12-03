"""Checks the resource pack without Pillow: manifest, atlases, PNG sizes and texture-safe models.

Model rules: every face samples a UV area the size of the face (one texel per pixel), UVs stay inside the 16x16
texture, and no two same-facing faces overlap in one plane (they would flicker).
"""
from pathlib import Path
import json, re, struct, uuid

BASE = Path(__file__).resolve().parents[1]
PACK = BASE / 'resource_pack'


def check(ok, message):
    if not ok:
        raise AssertionError(message)


def png_size(path):
    raw = path.read_bytes()
    check(raw[:8] == b'\x89PNG\r\n\x1a\n', f'{path.name} is not a PNG')
    return struct.unpack('>II', raw[16:24])


for path in PACK.rglob('*.json'):
    json.loads(path.read_text(encoding='utf-8'))
manifest = json.loads((PACK / 'manifest.json').read_text())
check(manifest['format_version'] == 2, 'Manifest format 2')
check(uuid.UUID(manifest['header']['uuid']) != uuid.UUID(manifest['modules'][0]['uuid']), 'Pack and module UUIDs differ')
declared = re.search(r"PACK_MIN_ENGINE_VERSION = '([0-9.]+)'", (BASE / 'src/Content.php').read_text()).group(1)
check('.'.join(map(str, manifest['header']['min_engine_version'])) == declared, 'min_engine_version matches Content::PACK_MIN_ENGINE_VERSION')
check(png_size(PACK / 'pack_icon.png') == (64, 64), 'pack_icon.png is 64x64')
textures = 0
for atlas in ['terrain_texture', 'item_texture']:
    for key, value in json.loads((PACK / 'textures' / f'{atlas}.json').read_text())['texture_data'].items():
        path = PACK / (value['textures'] + '.png')
        check(path.is_file() and png_size(path) == (16, 16), f'{key}: 16x16 PNG at {path}')
        textures += 1

FACE_DIMS = {'north': (0, 1), 'south': (0, 1), 'east': (2, 1), 'west': (2, 1), 'up': (0, 2), 'down': (0, 2)}
FACE_AXES = {'north': (2, -1), 'south': (2, 1), 'west': (0, -1), 'east': (0, 1), 'down': (1, -1), 'up': (1, 1)}
faces = 0
models = 0
for path in sorted((PACK / 'models/blocks').glob('*.geo.json')):
    geometry = json.loads(path.read_text())['minecraft:geometry'][0]
    check((geometry['description']['texture_width'], geometry['description']['texture_height']) == (16, 16), f'{path.name}: 16x16 texture space')
    cubes = []
    for bone in geometry['bones']:
        for c in bone['cubes']:
            lo = [c['origin'][i] for i in range(3)]
            hi = [c['origin'][i] + c['size'][i] for i in range(3)]
            for face, uv in c['uv'].items():
                faces += 1
                a, b = FACE_DIMS[face]
                check([abs(v) for v in uv['uv_size']] == [c['size'][a], c['size'][b]], f'{path.name}: {face} UV {uv["uv_size"]} stretches a face of {c["size"]}')
                for start, size in zip(uv['uv'], uv['uv_size']):
                    check(0 <= min(start, start + size) and max(start, start + size) <= 16, f'{path.name}: {face} UV leaves the texture')
            cubes.append((lo, hi, c))
    for i, (lo, hi, c) in enumerate(cubes):
        for lo2, hi2, c2 in cubes[i + 1:]:
            for face, (axis, sign) in FACE_AXES.items():
                if (hi[axis] if sign > 0 else lo[axis]) != (hi2[axis] if sign > 0 else lo2[axis]):
                    continue
                overlap = all(min(hi[k], hi2[k]) - max(lo[k], lo2[k]) > 0 for k in range(3) if k != axis)
                check(not overlap, f'{path.name}: coplanar {face} faces overlap and would flicker')
    models += 1
print(f'PASS: manifest (min_engine_version {declared}), {textures} textures, {models} models with {faces} faces at one texel per pixel and no coplanar overlaps.')
