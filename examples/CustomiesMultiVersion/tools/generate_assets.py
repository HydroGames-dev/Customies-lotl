"""Writes the example resource pack: original Pillow textures, block models and the pack manifest.

Deterministic: running it again produces byte-identical files. Requires Pillow.
Collision boxes live in src/Shapes.php; the models below use the same voxel numbers and tests/content.php compares them.
"""
from pathlib import Path
from PIL import Image, ImageDraw
import json, re, uuid

BASE = Path(__file__).resolve().parents[1]
PACK = BASE / 'resource_pack'
MIN_ENGINE = [int(v) for v in re.search(r"PACK_MIN_ENGINE_VERSION = '([0-9.]+)'", (BASE / 'src/Content.php').read_text()).group(1).split('.')]
NAMESPACE = 'https://github.com/HydroGames-dev/Customies-lotl/examples/CustomiesMultiVersion/'


def write_json(path, value):
    target = PACK / path
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_text(json.dumps(value, indent=2) + '\n', encoding='utf-8')


def save_png(image, path):
    target = PACK / path
    target.parent.mkdir(parents=True, exist_ok=True)
    # No metadata chunks, so the bytes depend only on the pixels.
    image.save(target, format='PNG', optimize=False, compress_level=9)


# ---------------------------------------------------------------- textures (16x16, drawn pixel by pixel)

def shade(rgb, amount):
    return tuple(max(0, min(255, c + amount)) for c in rgb) + (255,)


def survey_marker():
    base = (118, 128, 140)
    img = Image.new('RGBA', (16, 16), shade(base, 0))
    d = ImageDraw.Draw(img)
    for y in range(16):
        for x in range(16):
            if (x * 7 + y * 3) % 11 == 0:
                d.point((x, y), shade(base, -18))
            elif (x * 5 + y * 9) % 13 == 0:
                d.point((x, y), shade(base, 14))
    d.rectangle((0, 0, 15, 15), outline=shade(base, -40))
    # A survey benchmark: crossed lines and a raised triangle.
    d.line((7, 1, 7, 14), fill=(222, 196, 92, 255))
    d.line((1, 7, 14, 7), fill=(222, 196, 92, 255))
    d.polygon([(7, 3), (11, 10), (3, 10)], outline=(250, 236, 170, 255))
    return img


def trellis_planter():
    img = Image.new('RGBA', (16, 16), (150, 84, 58, 255))
    d = ImageDraw.Draw(img)
    # Top rows: green lattice; middle: soil; bottom: fired clay with a rim.
    for y in range(0, 6):
        for x in range(16):
            lattice = (x + y) % 4 == 0 or (x - y) % 4 == 0
            img.putpixel((x, y), (86, 156, 70, 255) if lattice else (48, 92, 44, 255))
    d.rectangle((0, 6, 15, 7), fill=(74, 52, 38, 255))
    for x in range(0, 16, 3):
        img.putpixel((x, 7), (96, 70, 50, 255))
    for y in range(8, 16):
        for x in range(16):
            if (x * 3 + y * 5) % 7 == 0:
                img.putpixel((x, y), (168, 98, 68, 255))
    d.line((0, 8, 15, 8), fill=(186, 116, 82, 255))
    d.line((0, 15, 15, 15), fill=(112, 60, 42, 255))
    return img


def sluice_gate():
    img = Image.new('RGBA', (16, 16), (96, 70, 46, 255))
    d = ImageDraw.Draw(img)
    for x in range(16):
        board = x // 4
        tone = [(104, 76, 50), (92, 66, 42), (110, 82, 54), (88, 62, 40)][board]
        for y in range(16):
            grain = 8 if (y * 3 + x * 7 + board) % 9 == 0 else 0
            img.putpixel((x, y), shade(tone, grain))
        if x % 4 == 3:
            d.line((x, 0, x, 15), fill=(60, 42, 28, 255))
    for y in (2, 13):
        d.line((0, y, 15, y), fill=(72, 82, 90, 255))
        d.line((0, y + 1, 15, y + 1), fill=(52, 60, 66, 255))
        for x in (1, 6, 9, 14):
            img.putpixel((x, y), (150, 160, 168, 255))
    return img


def terrace_ramp():
    img = Image.new('RGBA', (16, 16), (200, 172, 118, 255))
    for y in range(16):
        band = (200, 172, 118) if y % 2 == 0 else (184, 156, 104)
        for x in range(16):
            speck = -14 if (x * 11 + y * 7) % 17 == 0 else (10 if (x * 3 + y * 13) % 19 == 0 else 0)
            img.putpixel((x, y), shade(band, speck))
    ImageDraw.Draw(img).line((0, 0, 15, 0), fill=(222, 198, 146, 255))
    return img


def survey_staff():
    img = Image.new('RGBA', (16, 16), (0, 0, 0, 0))
    d = ImageDraw.Draw(img)
    d.line((2, 15, 10, 5), fill=(92, 62, 36, 255), width=2)
    d.line((3, 14, 10, 6), fill=(140, 98, 58, 255))
    d.ellipse((8, 0, 15, 7), fill=(64, 92, 104, 255), outline=(222, 196, 92, 255))
    d.line((11, 1, 11, 6), fill=(236, 240, 244, 255))
    d.line((9, 3, 14, 3), fill=(236, 240, 244, 255))
    img.putpixel((11, 2), (214, 72, 64, 255))
    d.rectangle((7, 7, 8, 8), fill=(222, 196, 92, 255))
    return img


def trail_ration():
    img = Image.new('RGBA', (16, 16), (0, 0, 0, 0))
    d = ImageDraw.Draw(img)
    d.rounded_rectangle((1, 4, 14, 11), radius=2, fill=(176, 138, 84, 255), outline=(110, 80, 46, 255))
    for x in range(3, 13, 2):
        d.point((x, 6), (204, 170, 112, 255))
        d.point((x + 1, 9), (150, 112, 66, 255))
    d.line((7, 3, 7, 12), fill=(196, 64, 52, 255))
    d.line((8, 3, 8, 12), fill=(150, 44, 38, 255))
    d.point((6, 2), (196, 64, 52, 255))
    d.point((9, 2), (196, 64, 52, 255))
    return img


BLOCK_TEXTURES = {'mvshow_survey_marker': survey_marker, 'mvshow_trellis_planter': trellis_planter,
                  'mvshow_sluice_gate': sluice_gate, 'mvshow_terrace_ramp': terrace_ramp}
ITEM_TEXTURES = {'mvshow_survey_staff': survey_staff, 'mvshow_trail_ration': trail_ration}

# ---------------------------------------------------------------- models

FACES = ['north', 'south', 'east', 'west', 'up', 'down']


def face_uv(face, origin, size):
    """Each face samples the texels under its position in the block: one texel per pixel, never stretched."""
    ox, oy, oz = origin
    sx, sy, sz = size
    v0, v1 = 16 - (oy + sy), 16 - oy
    if face == 'north':
        u0, u1 = ox + 8, ox + sx + 8
    elif face == 'south':
        u0, u1 = 8 - ox - sx, 8 - ox
    elif face == 'west':
        u0, u1 = oz + 8, oz + sz + 8
    elif face == 'east':
        u0, u1 = 8 - oz - sz, 8 - oz
    else:
        u0, u1 = 8 - ox - sx, 8 - ox
        v0, v1 = (oz + 8, oz + sz + 8) if face == 'up' else (8 - oz - sz, 8 - oz)
        return {'uv': [u1, v1], 'uv_size': [u0 - u1, v0 - v1]}
    return {'uv': [u0, v0], 'uv_size': [u1 - u0, v1 - v0]}


def cube(voxel):
    """Voxel min/max (X/Z 0-16, the wire format, X mirrored) to a geometry cube."""
    x0, y0, z0, x1, y1, z1 = voxel
    origin, size = [8 - x1, y0, z0 - 8], [x1 - x0, y1 - y0, z1 - z0]
    return {'origin': origin, 'size': size, 'uv': {f: face_uv(f, origin, size) for f in FACES}}


def model(name, parts):
    bones = [{'name': f'part_{i}', 'pivot': [0, 0, 0], 'cubes': [cube(p)]} for i, p in enumerate(parts)]
    write_json(f'models/blocks/{name}.geo.json', {'format_version': '1.12.0', 'minecraft:geometry': [{
        'description': {'identifier': 'geometry.mvshow.' + name, 'texture_width': 16, 'texture_height': 16,
                        'visible_bounds_width': 2, 'visible_bounds_height': 2, 'visible_bounds_offset': [0, 0.5, 0]},
        'bones': bones}]})


SLUICE_POSTS = [[0, 0, 5, 3, 16, 11], [13, 0, 5, 16, 16, 11]]
MODELS = {
    'survey_marker': [[0, 0, 0, 16, 8, 16], [7, 8, 7, 9, 12, 9]],  # slab (collision) and a pin (visual only)
    'trellis_planter': [[0, 0, 0, 16, 6, 8], [0, 0, 8, 16, 10, 16], [0, 10, 14, 16, 16, 16]],  # trellis collision rises to 24
    'sluice_gate_closed': SLUICE_POSTS + [[3, 0, 7, 13, 16, 9]],
    'sluice_gate_open': SLUICE_POSTS + [[3, 0, 7, 13, 1, 9]],
    'terrace_ramp': [[0, 0, i, 16, i + 1, i + 1] for i in range(16)],  # 16 visual steps; collision has 16 or 32
}


def main():
    for name, draw in BLOCK_TEXTURES.items():
        save_png(draw(), f'textures/blocks/{name}.png')
    for name, draw in ITEM_TEXTURES.items():
        save_png(draw(), f'textures/items/{name}.png')
    icon = Image.new('RGBA', (64, 64), (34, 40, 48, 255))
    for i, draw in enumerate(BLOCK_TEXTURES.values()):
        icon.paste(draw().resize((28, 28), Image.NEAREST), (4 + (i % 2) * 28, 4 + (i // 2) * 28))
    save_png(icon, 'pack_icon.png')
    for name, parts in MODELS.items():
        model(name, parts)
    write_json('manifest.json', {
        'format_version': 2,
        'header': {'name': 'Customies Multi-Version Example',
                   'description': 'Original textures and models for the CustomiesMultiVersion example plugin.',
                   'uuid': str(uuid.uuid5(uuid.NAMESPACE_URL, NAMESPACE + 'pack')), 'version': [1, 0, 0],
                   'min_engine_version': MIN_ENGINE},
        'modules': [{'type': 'resources', 'uuid': str(uuid.uuid5(uuid.NAMESPACE_URL, NAMESPACE + 'resources')), 'version': [1, 0, 0]}],
        'metadata': {'authors': ['HydroGames-dev'], 'license': 'MIT'}})
    write_json('textures/terrain_texture.json', {'resource_pack_name': 'CustomiesMultiVersion', 'texture_name': 'atlas.terrain', 'padding': 8,
                                                 'num_mip_levels': 4, 'texture_data': {n: {'textures': 'textures/blocks/' + n} for n in BLOCK_TEXTURES}})
    write_json('textures/item_texture.json', {'resource_pack_name': 'CustomiesMultiVersion', 'texture_name': 'atlas.items',
                                              'texture_data': {n: {'textures': 'textures/items/' + n} for n in ITEM_TEXTURES}})
    write_json('blocks.json', {'format_version': [1, 1, 0], **{'mvshow:' + n[len('mvshow_'):]: {'sound': 'wood' if 'gate' in n else 'stone', 'textures': n} for n in BLOCK_TEXTURES}})
    print(f'Wrote {len(BLOCK_TEXTURES)} block and {len(ITEM_TEXTURES)} item textures, {len(MODELS)} models; min_engine_version {MIN_ENGINE}')


if __name__ == '__main__':
    main()
