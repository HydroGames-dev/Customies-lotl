"""Writes the CustomiesPreview resource pack and block definitions. Deterministic; needs Pillow only.

Outputs:
  resource_pack/  textures, block models, atlases, manifest and icon (all original pixel art)
  definitions/    the format 1.26.70 and 1.26.60 block JSON that tools/convert.cjs turns into PHP

The rime dome tier formula is repeated in src/RimeDome.php; tests/verify.php checks that both agree.
"""
from pathlib import Path
from PIL import Image, ImageDraw
import json, math, random, re, uuid

BASE = Path(__file__).resolve().parents[1]
PACK = BASE / 'resource_pack'
DEFINITIONS = BASE / 'definitions'
NAMESPACE = uuid.UUID('6b1b3b6e-3c51-5d43-9c2b-6d3e0f4a7c10')

SNOW = (240, 248, 252, 255)
MORTAR = (170, 200, 220, 255)
ICE = (163, 216, 240, 255)
ICE_LIGHT = (214, 240, 252, 255)
ICE_DARK = (82, 150, 196, 255)
NAVY = (36, 65, 94, 255)
NAVY_LIGHT = (58, 96, 130, 255)
AMBER = (224, 166, 75, 255)
CLEAR = (0, 0, 0, 0)


def write_json(path, value):
    path.parent.mkdir(parents=True, exist_ok=True)
    text = json.dumps(value, indent=2)
    # Blockbench-style layout: one line per number array.
    text = re.sub(r'\[\s+([-\d.e+,\s]*?)\s+\]', lambda m: '[' + ', '.join(part.strip() for part in m.group(1).split(',')) + ']', text)
    path.write_text(text + '\n', encoding='utf-8')


def rng(name):
    return random.Random(int.from_bytes(name.encode('utf-8'), 'big') % (2 ** 61 - 1))


def shade(color, amount):
    return tuple(max(0, min(255, c + amount)) for c in color[:3]) + (color[3],)


# ---------------------------------------------------------------- shapes

def dome_widths(tiers):
    """Half-widths in pixels of each dome tier, rounded to half pixels. Same formula as RimeDome::halfWidths()."""
    widths = []
    for i in range(tiers):
        w = 8 * math.sqrt(1 - (i / tiers) ** 2)
        widths.append(max(0.5, math.floor(w * 2 + 0.5) / 2))
    return widths


def dome_boxes(tiers):
    """Voxel min/max boxes (X/Z 0-16, Y 0-16), bottom tier first."""
    height = 16 / tiers
    return [([8 - w, i * height, 8 - w], [8 + w, (i + 1) * height, 8 + w]) for i, w in enumerate(dome_widths(tiers))]


# Hoarfrost crystals: base corner X/Z, base width and height, in voxel pixels. Footprints keep a 1 px gap.
CRYSTALS = [(1, 1, 4, 12), (6, 1, 4, 8), (11, 1, 4, 16), (1, 6, 4, 8), (6, 6, 4, 16), (11, 7, 4, 12), (1, 11, 4, 12), (6, 11, 4, 8)]


def spike_boxes(tiers_per_crystal):
    """Each crystal is a stack of tiers that narrow upwards: 8 crystals x 4 tiers = 32 boxes, x 2 tiers = 16."""
    boxes = []
    for x, z, w, h in CRYSTALS:
        cx, cz, step = x + w / 2, z + w / 2, h / tiers_per_crystal
        for k in range(tiers_per_crystal):
            half = w * (tiers_per_crystal - k) / tiers_per_crystal / 2
            boxes.append(([cx - half, k * step, cz - half], [cx + half, (k + 1) * step, cz + half]))
    return boxes


def number(v):
    return int(v) if float(v).is_integer() else v


def to_geometry(box):
    """Voxel min/max to geometry origin/size. Geometry X is mirrored: voxel X = 8 - geometry X."""
    (x0, y0, z0), (x1, y1, z1) = box
    return [number(8 - x1), number(y0), number(z0 - 8)], [number(x1 - x0), number(y1 - y0), number(z1 - z0)]


def face_uvs(box, skip=()):
    """One texel per pixel: each face samples the texture where it sits in the block, so patterns line up."""
    (x0, y0, z0), (x1, y1, z1) = box
    faces = {
        'north': ([16 - x1, 16 - y1], [x1 - x0, y1 - y0]),
        'south': ([x0, 16 - y1], [x1 - x0, y1 - y0]),
        'east': ([16 - z1, 16 - y1], [z1 - z0, y1 - y0]),
        'west': ([z0, 16 - y1], [z1 - z0, y1 - y0]),
        'up': ([x0, z0], [x1 - x0, z1 - z0]),
        'down': ([x0, 16 - z1], [x1 - x0, z1 - z0]),
    }
    return {face: {'uv': [number(v) for v in uv], 'uv_size': [number(v) for v in size]} for face, (uv, size) in faces.items() if face not in skip}


def model(identifier, boxes, hide_lower_bottoms):
    cubes = []
    for i, box in enumerate(boxes):
        origin, size = to_geometry(box)
        # A tier's bottom face lies inside the tier below it; only faces that can be seen are kept.
        skip = ('down',) if hide_lower_bottoms and box[0][1] > 0 else ()
        cubes.append({'origin': origin, 'size': size, 'uv': face_uvs(box, skip)})
    return {
        'format_version': '1.12.0',
        'minecraft:geometry': [{
            'description': {'identifier': identifier, 'texture_width': 16, 'texture_height': 16, 'visible_bounds_width': 2, 'visible_bounds_height': 2, 'visible_bounds_offset': [0, 0.5, 0]},
            'bones': [{'name': 'root', 'pivot': [0, 0, 0], 'cubes': cubes}]
        }]
    }


# ---------------------------------------------------------------- textures

def snow_bricks():
    image = Image.new('RGBA', (16, 16), SNOW)
    draw = ImageDraw.Draw(image)
    r = rng('rime_dome')
    for row in range(4):
        y = row * 4
        draw.line((0, y + 3, 15, y + 3), fill=MORTAR)
        offset = 0 if row % 2 == 0 else 4
        for x in range(offset, 16 + offset, 8):
            draw.line((x % 16, y, x % 16, y + 2), fill=MORTAR)
        for _ in range(3):
            image.putpixel((r.randrange(16), y + r.randrange(3)), ICE_LIGHT)
    for _ in range(5):
        image.putpixel((r.randrange(16), r.randrange(16)), (255, 255, 255, 255))
    return image


def packed_bricks():
    image = Image.new('RGBA', (16, 16), ICE)
    draw = ImageDraw.Draw(image)
    for row in range(4):
        y = row * 4
        offset = 0 if row % 2 == 0 else 4
        for x in range(offset - 8, 16, 8):
            draw.line((x, y + 3, x + 7, y + 3), fill=ICE_DARK)
            draw.line((x + 7, y, x + 7, y + 3), fill=ICE_DARK)
            draw.line((x, y, x + 6, y), fill=ICE_LIGHT)
    r = rng('rime_bricks')
    for _ in range(6):
        image.putpixel((r.randrange(16), r.randrange(16)), (232, 248, 255, 255))
    return image


def powder():
    image = Image.new('RGBA', (16, 16))
    r = rng('powder_drift')
    for y in range(16):
        for x in range(16):
            tone = 236 + r.randrange(20)
            image.putpixel((x, y), (tone - 6, tone - 2, 255, 150 + r.randrange(60)))
    return image


def hoarfrost():
    image = Image.new('RGBA', (16, 16))
    r = rng('hoarfrost')
    for y in range(16):
        base = shade(ICE_LIGHT, -y * 6)
        for x in range(16):
            image.putpixel((x, y), shade(base, r.randrange(-8, 9)))
    draw = ImageDraw.Draw(image)
    for x in (2, 7, 11, 14):
        draw.line((x, 0, x, 15), fill=shade(ICE_LIGHT, 20))
    return image


def locker(face):
    image = Image.new('RGBA', (16, 16), NAVY)
    draw = ImageDraw.Draw(image)
    if face == 'top':
        draw.rectangle((0, 0, 15, 15), outline=ICE)
        draw.rectangle((3, 3, 12, 12), outline=NAVY_LIGHT)
        draw.rectangle((6, 6, 9, 9), fill=ICE_LIGHT)
        return image
    for y in (4, 8, 12):
        draw.line((1, y, 14, y), fill=NAVY_LIGHT)
    draw.rectangle((0, 0, 15, 15), outline=ICE)
    draw.line((1, 1, 14, 1), fill=ICE_LIGHT)
    if face == 'front':
        draw.rectangle((4, 4, 11, 11), fill=NAVY, outline=ICE)
        for dx, dy in [(0, -2), (0, 2), (-2, 0), (2, 0), (-1, -1), (1, 1), (-1, 1), (1, -1)]:
            image.putpixel((8 + dx, 8 + dy), ICE_LIGHT)
        image.putpixel((8, 8), (255, 255, 255, 255))
        draw.rectangle((7, 12, 8, 13), fill=AMBER)
    return image


def chime(kind):
    image = Image.new('RGBA', (16, 16), NAVY if kind == 'echo' else ICE_DARK)
    draw = ImageDraw.Draw(image)
    if kind == 'rime':
        for i in range(-16, 16, 4):
            draw.line((i, 0, i + 15, 15), fill=shade(ICE_DARK, 22))
            draw.line((i + 15, 0, i, 15), fill=shade(ICE_DARK, 12))
        draw.polygon([(6, 3), (9, 3), (10, 5), (10, 9), (12, 11), (3, 11), (5, 9), (5, 5)], fill=ICE_LIGHT, outline=SNOW)
        draw.rectangle((7, 12, 8, 13), fill=SNOW)
    else:
        for radius, color in [(7, NAVY_LIGHT), (5, ICE_DARK), (3, ICE), (1, ICE_LIGHT)]:
            draw.ellipse((8 - radius, 8 - radius, 7 + radius, 7 + radius), outline=color)
    draw.rectangle((0, 0, 15, 15), outline=SNOW if kind == 'rime' else ICE)
    return image


def ice_ball():
    image = Image.new('RGBA', (16, 16), CLEAR)
    draw = ImageDraw.Draw(image)
    draw.ellipse((3, 3, 12, 12), fill=ICE, outline=ICE_DARK)
    draw.ellipse((5, 5, 8, 8), fill=ICE_LIGHT)
    image.putpixel((6, 6), (255, 255, 255, 255))
    draw.line((9, 11, 11, 9), fill=shade(ICE_DARK, -10))
    return image


def icebreaker():
    image = Image.new('RGBA', (16, 16), CLEAR)
    draw = ImageDraw.Draw(image)
    draw.line((3, 13, 10, 6), fill=(120, 84, 52, 255), width=2)
    draw.line((3, 12, 9, 6), fill=(158, 116, 74, 255))
    draw.polygon([(8, 2), (14, 4), (12, 6), (10, 4), (7, 6)], fill=ICE, outline=ICE_DARK)
    draw.line((9, 3, 13, 4), fill=ICE_LIGHT)
    return image


def whistle():
    image = Image.new('RGBA', (16, 16), CLEAR)
    draw = ImageDraw.Draw(image)
    draw.rounded_rectangle((2, 6, 12, 11), radius=2, fill=ICE, outline=ICE_DARK)
    draw.rectangle((11, 7, 14, 9), fill=ICE_LIGHT, outline=ICE_DARK)
    draw.rectangle((4, 7, 6, 8), fill=NAVY)
    draw.ellipse((1, 2, 5, 6), outline=AMBER)
    return image


def pack_icon():
    small = Image.new('RGBA', (32, 32), NAVY)
    draw = ImageDraw.Draw(small)
    for (x0, y0, z0), (x1, y1, z1) in dome_boxes(16):
        draw.rectangle((4 + x0 * 1.5, 28 - y1 * 1.5, 4 + x1 * 1.5 - 1, 28 - y0 * 1.5 - 1), fill=shade(SNOW, -int(y0 * 3)))
    for i in range(6):
        small.putpixel((4 + i * 5, 3 + (i % 2) * 2), ICE_LIGHT)
    return small.resize((128, 128), Image.NEAREST)


BLOCK_TEXTURES = {
    'preview_rime_dome': snow_bricks, 'preview_rime_bricks': packed_bricks, 'preview_powder_drift': powder, 'preview_hoarfrost': hoarfrost,
    'preview_frost_locker_side': lambda: locker('side'), 'preview_frost_locker_front': lambda: locker('front'), 'preview_frost_locker_top': lambda: locker('top'),
    'preview_rime_chime': lambda: chime('rime'), 'preview_echo_chime': lambda: chime('echo'),
}
ITEM_TEXTURES = {'preview_ice_ball': ice_ball, 'preview_icebreaker': icebreaker, 'preview_frostbite_whistle': whistle}


# ---------------------------------------------------------------- definitions

def definition(format_version, identifier, components):
    return {'format_version': format_version, 'minecraft:block': {'description': {'identifier': identifier}, 'components': components}}


def mined(components):
    # Format 1.26.70 name. The converter passes the number through unchanged and gives the PHP class
    # BlockBreakInfo(1.0), so 1.0 keeps the client value and the server hardness the same number.
    return {**components, 'minecraft:destructible_by_mining': {'base_time_to_destroy': 1.0}}


def spikes(geometry, boxes, mining):
    return {'minecraft:display_name': 'Hoarfrost Spikes', 'minecraft:geometry': geometry, 'minecraft:material_instances': {'*': {'texture': 'preview_hoarfrost'}},
            'minecraft:collision_box': boxes, 'minecraft:selection_box': True, 'minecraft:destructible_by_mining': mining, 'minecraft:light_dampening': 0, 'minecraft:map_color': '#bfe6f7'}


def definitions():
    modern = [{'min': [number(v) for v in lo], 'max': [number(v) for v in hi]} for lo, hi in spike_boxes(4)]
    legacy = []
    for box in spike_boxes(2):
        origin, size = to_geometry(box)
        legacy.append({'origin': origin, 'size': size})
    return {
        # Format 1.26.70: 32 min/max boxes. The converted class needs a host that allows 32 boxes.
        'hoarfrost_spikes.block.json': definition('1.26.70', 'preview:hoarfrost_spikes', spikes('geometry.preview.hoarfrost_spikes_32', modern, {'base_time_to_destroy': 1.0})),
        # Format 1.26.60: the same crystals in 16 origin/size boxes, registered on 26.60 hosts instead.
        'hoarfrost_spikes_legacy.block.json': definition('1.26.60', 'preview:hoarfrost_spikes', spikes('geometry.preview.hoarfrost_spikes_16', legacy, {'seconds_to_destroy': 1.0})),
        'rime_bricks.block.json': definition('1.26.70', 'preview:rime_bricks', mined({
            'minecraft:display_name': 'Rime Bricks', 'minecraft:geometry': 'minecraft:geometry.full_block', 'minecraft:material_instances': {'*': {'texture': 'preview_rime_bricks'}},
            'minecraft:collision_box': 'minecraft:unit_cube', 'minecraft:destructible_by_explosion': {'explosion_resistance': 6}, 'minecraft:map_color': '#a3d8f0'})),
        'powder_drift.block.json': definition('1.26.70', 'preview:powder_drift', mined({
            'minecraft:display_name': 'Powder Drift', 'minecraft:geometry': 'minecraft:geometry.full_block', 'minecraft:material_instances': {'*': {'texture': 'preview_powder_drift', 'render_method': 'blend'}},
            'minecraft:collision_box': 'minecraft:empty', 'minecraft:selection_box': True, 'minecraft:light_dampening': 1, 'minecraft:replaceable': {}, 'minecraft:map_color': '#f0f8fc'})),
    }


# ---------------------------------------------------------------- pack

def main():
    for name, paint in BLOCK_TEXTURES.items():
        target = PACK / 'textures/blocks' / (name + '.png')
        target.parent.mkdir(parents=True, exist_ok=True)
        paint().save(target, optimize=True)
    for name, paint in ITEM_TEXTURES.items():
        target = PACK / 'textures/items' / (name + '.png')
        target.parent.mkdir(parents=True, exist_ok=True)
        paint().save(target, optimize=True)
    pack_icon().save(PACK / 'pack_icon.png', optimize=True)
    for tiers in (16, 32):
        write_json(PACK / f'models/blocks/rime_dome_{tiers}.geo.json', model(f'geometry.preview.rime_dome_{tiers}', dome_boxes(tiers), True))
        write_json(PACK / f'models/blocks/hoarfrost_spikes_{tiers}.geo.json', model(f'geometry.preview.hoarfrost_spikes_{tiers}', spike_boxes(tiers // 8), True))
    write_json(PACK / 'textures/terrain_texture.json', {'resource_pack_name': 'CustomiesPreview', 'texture_name': 'atlas.terrain', 'padding': 8, 'num_mip_levels': 4,
        'texture_data': {name: {'textures': 'textures/blocks/' + name} for name in BLOCK_TEXTURES}})
    write_json(PACK / 'textures/item_texture.json', {'resource_pack_name': 'CustomiesPreview', 'texture_name': 'atlas.items',
        'texture_data': {name: {'textures': 'textures/items/' + name} for name in ITEM_TEXTURES}})
    sounds = {'rime_dome': 'snow', 'frost_locker': 'wood', 'rime_chime': 'glass', 'echo_chime': 'glass', 'hoarfrost_spikes': 'glass', 'rime_bricks': 'stone', 'powder_drift': 'snow'}
    write_json(PACK / 'blocks.json', {'format_version': [1, 1, 0], **{'preview:' + block: {'sound': sound} for block, sound in sounds.items()}})
    write_json(PACK / 'manifest.json', {
        'format_version': 2,
        'header': {'name': 'Customies Preview - Frost Specimens', 'description': 'Original textures and models for the Bedrock 1.26.70 preview specimens.',
                   'uuid': str(uuid.uuid5(NAMESPACE, 'header')), 'version': [1, 0, 0], 'min_engine_version': [1, 26, 60]},
        'modules': [{'type': 'resources', 'uuid': str(uuid.uuid5(NAMESPACE, 'resources')), 'version': [1, 0, 0]}],
        'metadata': {'authors': ['HydroGames-dev'], 'license': 'MIT'}
    })
    for name, value in definitions().items():
        write_json(DEFINITIONS / name, value)
    print('Wrote', len(BLOCK_TEXTURES), 'block textures,', len(ITEM_TEXTURES), 'item textures, 4 models and', len(definitions()), 'block definitions')


if __name__ == '__main__':
    main()
