"""Checks the CustomiesEntities resource pack without Pillow or a game client.

JSON validity, manifest, one client entity per entity ID in src/, texture/geometry/render controller references,
PNG sizes against geometry texture sizes, box UV layout (inside the texture, no shared texels), no coplanar faces
facing the same way (z-fighting), spawn egg icons and language entries.

    python3 tests/verify_pack.py
"""
from pathlib import Path
import json, re, struct, sys, uuid

BASE = Path(__file__).resolve().parents[1]
PACK = BASE / 'resource_pack'
errors = []


def need(condition, message):
    if not condition:
        errors.append(message)


def load(path):
    try:
        return json.loads(path.read_text(encoding='utf-8'))
    except (OSError, ValueError) as e:
        errors.append(f'{path.relative_to(BASE)}: {e}')
        return None


def png_size(path):
    data = path.read_bytes()[:24]
    if data[:8] != b'\x89PNG\r\n\x1a\n' or data[12:16] != b'IHDR':
        errors.append(f'{path.relative_to(BASE)} is not a PNG')
        return None
    return struct.unpack('>II', data[16:24])


def footprint(cube):
    (w, h, d), (u, v) = cube['size'], cube['uv']
    return (u, v, u + 2 * (w + d), v + d + h)


def rects(cube):
    """Face rectangles in the box UV layout, as (u0, v0, u1, v1); zero-area faces are skipped."""
    (w, h, d), (u, v) = cube['size'], cube['uv']
    faces = [(u + d, v, u + d + w, v + d), (u + d + w, v, u + d + 2 * w, v + d), (u, v + d, u + d, v + d + h),
             (u + d, v + d, u + d + w, v + d + h), (u + d + w, v + d, u + 2 * d + w, v + d + h), (u + 2 * d + w, v + d, u + 2 * d + 2 * w, v + d + h)]
    return [f for f in faces if f[2] > f[0] and f[3] > f[1]]


def overlap(a, b):
    return a[0] < b[2] and b[0] < a[2] and a[1] < b[3] and b[1] < a[3]


def faces3d(cube):
    """(axis, side, plane, rectangle in the other two axes) for each face."""
    (x, y, z), (w, h, d) = cube['origin'], cube['size']
    lo, hi = (x, y, z), (x + w, y + h, z + d)
    out = []
    for axis in range(3):
        others = [i for i in range(3) if i != axis]
        rect = (lo[others[0]], lo[others[1]], hi[others[0]], hi[others[1]])
        out.append((axis, -1, lo[axis], rect))
        out.append((axis, 1, hi[axis], rect))
    return out


# ---- Manifest ----
manifest = load(PACK / 'manifest.json')
if manifest:
    ids = [manifest['header']['uuid']] + [m['uuid'] for m in manifest['modules']]
    for value in ids:
        try:
            uuid.UUID(value)
        except ValueError:
            errors.append(f'manifest UUID {value} is invalid')
    need(len(set(ids)) == len(ids), 'manifest UUIDs must be distinct')
    need(manifest['format_version'] == 2 and manifest['modules'][0]['type'] == 'resources', 'manifest is a format 2 resource pack')
    need(len(manifest['header']['min_engine_version']) == 3, 'manifest min_engine_version')
    showcase = load(BASE.parent / 'CustomiesShowcase/resource_pack/manifest.json')
    if showcase:
        showcase_ids = {showcase['header']['uuid']} | {m['uuid'] for m in showcase['modules']}
        need(not set(ids) & showcase_ids, 'UUIDs differ from the Showcase pack')
for path in PACK.rglob('*.json'):
    load(path)

# ---- Entity IDs and spawn egg icons from the PHP sources ----
source = {path.name: path.read_text(encoding='utf-8') for path in (BASE / 'src').glob('*.php')}
entity_ids = sorted(m for text in source.values() for m in re.findall(r"public const ID = '([a-z_]+:[a-z_]+)';", text))
egg_icons = sorted(m for text in source.values() for m in re.findall(r"setSpawnEgg\('([a-z_]+)'", text))
need(len(entity_ids) == 11, f'expected 11 entity IDs in src/, found {len(entity_ids)}')
need(len(egg_icons) == len(entity_ids), 'every entity sets a spawn egg icon')

item_textures = (load(PACK / 'textures/item_texture.json') or {}).get('texture_data', {})
for key in egg_icons:
    need(key in item_textures, f'spawn egg icon {key} is missing from item_texture.json')
    if key in item_textures:
        path = PACK / (item_textures[key]['textures'] + '.png')
        need(path.is_file() and png_size(path) == (16, 16), f'{key} icon must be a 16x16 PNG')

lang = (PACK / 'texts/en_US.lang').read_text(encoding='utf-8').splitlines()
need(load(PACK / 'texts/languages.json') == ['en_US'], 'languages.json lists en_US')
need((PACK / 'pack_icon.png').is_file(), 'pack_icon.png')

# ---- Client entities, geometry, render controllers ----
controllers = (load(PACK / 'render_controllers/menagerie.render_controllers.json') or {}).get('render_controllers', {})
geometries = {}
for path in (PACK / 'models/entity').glob('*.geo.json'):
    for entry in (load(path) or {}).get('minecraft:geometry', []):
        geometries[entry['description']['identifier']] = (path, entry)

used_controllers = set()
for entity_id in entity_ids:
    short = entity_id.split(':')[1]
    need(any(line.startswith(f'entity.{entity_id}.name=') for line in lang), f'{entity_id} has no entity name in en_US.lang')
    need(any(line.startswith(f'item.spawn_egg.entity.{entity_id}.name=') for line in lang), f'{entity_id} has no spawn egg name in en_US.lang')
    client = load(PACK / f'entity/{short}.entity.json')
    if not client:
        continue
    description = client['minecraft:client_entity']['description']
    need(description['identifier'] == entity_id, f'{short}.entity.json identifier')
    for colour in description['spawn_egg'].values():
        need(re.fullmatch(r'#[0-9a-f]{6}', colour) is not None, f'{entity_id} spawn egg colour {colour}')
    texture_sizes = {}
    for name, texture in description['textures'].items():
        path = PACK / (texture + '.png')
        need(path.is_file(), f'{entity_id} texture {texture} is missing')
        if path.is_file():
            texture_sizes[name] = png_size(path)
    for name, geometry_id in description['geometry'].items():
        need(geometry_id in geometries, f'{entity_id} geometry {geometry_id} is missing')
        if geometry_id not in geometries:
            continue
        path, entry = geometries[geometry_id]
        size = (entry['description']['texture_width'], entry['description']['texture_height'])
        for texture, texture_size in texture_sizes.items():
            need(texture_size == size, f'{entity_id} texture {texture} is {texture_size}, geometry {geometry_id} expects {size}')
        cubes = [dict(cube, bone=bone['name']) for bone in entry['bones'] for cube in bone.get('cubes', [])]
        names = [bone['name'] for bone in entry['bones']]
        need(len(names) == len(set(names)), f'{geometry_id} has duplicate bone names')
        for bone in entry['bones']:
            need(bone.get('parent') in (None, *names), f'{geometry_id} bone {bone["name"]} has an unknown parent')
        for i, cube in enumerate(cubes):
            fp = footprint(cube)
            need(fp[2] <= size[0] and fp[3] <= size[1] and min(fp) >= 0, f'{geometry_id} cube {i} UV {fp} is outside {size}')
            for other in cubes[i + 1:]:
                need(not any(overlap(a, b) for a in rects(cube) for b in rects(other)), f'{geometry_id} cubes in {cube["bone"]} and {other["bone"]} share texels')
                for axis, side, plane, rect in faces3d(cube):
                    for axis2, side2, plane2, rect2 in faces3d(other):
                        if axis == axis2 and side == side2 and plane == plane2 and overlap(rect, rect2):
                            errors.append(f'{geometry_id}: {cube["bone"]} and {other["bone"]} have coplanar faces (axis {axis})')
    for controller_id in description['render_controllers']:
        used_controllers.add(controller_id)
        controller = controllers.get(controller_id)
        need(controller is not None, f'{entity_id} render controller {controller_id} is missing')
        if controller is None:
            continue
        arrays = {name: values for kind in controller.get('arrays', {}).values() for name, values in kind.items()}
        text = json.dumps(controller)
        for kind, keys in (('Texture', description['textures']), ('Geometry', description['geometry'])):
            for ref in re.findall(kind + r'\.([a-z0-9_]+)', text):
                need(ref in keys, f'{controller_id} references {kind}.{ref}, which {short}.entity.json does not define')
        for ref in re.findall(r'Array\.([a-z0-9_]+)', text):
            need(f'Array.{ref}' in arrays, f'{controller_id} uses undefined Array.{ref}')
need(used_controllers == set(controllers), f'unused render controllers: {sorted(set(controllers) - used_controllers)}')

# Properties read by render controllers must be client-synced (declared with clientSync: true).
declarations = re.findall(r"new (?:Int|Float|Bool|Enum)Property\('([a-z_]+:[a-z_]+)'([^\n]*)", ''.join(source.values()))
synced = {name for name, rest in declarations if 'clientSync: true' in rest}
need(len(declarations) >= 8 and synced, 'property declarations found in src/')
for controller_id, controller in controllers.items():
    for prop in re.findall(r"q\.property\('([a-z_]+:[a-z_]+)'\)", json.dumps(controller)):
        need(prop in synced, f'{controller_id} reads {prop}, which is not client-synced')

if errors:
    print('Resource pack problems:\n - ' + '\n - '.join(errors))
    sys.exit(1)
print(f'PASS resource pack: {len(entity_ids)} client entities, {len(geometries)} geometries, {len(controllers)} render controllers, {len(item_textures)} spawn egg icons')
