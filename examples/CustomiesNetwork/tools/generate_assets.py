"""Draws the CustomiesNetwork resource pack: original 16x16 textures, texture atlases, blocks.json, manifest and icon.

Deterministic: running it twice produces identical files. Requires Pillow. Usage: python3 tools/generate_assets.py
"""
from pathlib import Path
from PIL import Image, ImageDraw
import json, random, re, uuid

BASE = Path(__file__).resolve().parents[1]
PACK = BASE / 'resource_pack'
SOURCE = (BASE / 'src/ContentSets.php').read_text(encoding='utf-8')
BLOCKS = re.findall(r"'cnet:([a-z_]+)'\s*=>", re.search(r'const BLOCKS = \[(.*?)\];', SOURCE, re.S).group(1))
ITEMS = re.findall(r"'cnet:([a-z_]+)'\s*=>", re.search(r'const ITEMS = \[(.*?)\];', SOURCE, re.S).group(1))
# Blocks with more than one texture (see NetworkBlock): the arrow face, the lit lamp and the four score panel states.
BLOCK_TEXTURES = {'route_sign': ['route_sign', 'route_sign_front'], 'welcome_lamp': ['welcome_lamp', 'welcome_lamp_lit'],
                  'score_panel': [f'score_panel_{i}' for i in range(4)]}
NAMESPACE = uuid.UUID('6f1c1c55-1d36-4b8e-9a51-6f3c0e7d2a90')


def rng(name):
    return random.Random(name)


def shade(color, amount):
    return tuple(max(0, min(255, c + amount)) for c in color[:3]) + (255,)


def noise(image, name, base, spread):
    r = rng(name)
    for y in range(16):
        for x in range(16):
            image.putpixel((x, y), shade(base, r.randint(-spread, spread)))


def bevel(draw, box, light, dark):
    x0, y0, x1, y1 = box
    draw.line((x0, y0, x1, y0), fill=light)
    draw.line((x0, y0, x0, y1), fill=light)
    draw.line((x0, y1, x1, y1), fill=dark)
    draw.line((x1, y0, x1, y1), fill=dark)


def block(name):
    image = Image.new('RGBA', (16, 16))
    d = ImageDraw.Draw(image)
    if name == 'hub_stone':
        noise(image, name, (142, 149, 166), 6)
        for x0, y0 in ((0, 0), (8, 0), (0, 8), (8, 8)):
            bevel(d, (x0, y0, x0 + 7, y0 + 7), (178, 186, 202, 255), (96, 102, 118, 255))
        d.rectangle((7, 7, 8, 8), fill=(79, 124, 194, 255))
    elif name.startswith('route_sign'):
        noise(image, name, (54, 86, 140), 5)
        d.rectangle((0, 0, 15, 15), outline=(31, 49, 82, 255))
        d.rectangle((1, 1, 14, 14), outline=(98, 138, 204, 255))
        if name.endswith('front'):
            d.polygon([(8, 3), (12, 8), (9, 8), (9, 12), (7, 12), (7, 8), (4, 8)], fill=(236, 240, 247, 255))
        else:
            for y in (5, 8, 11):
                d.line((4, y, 11, y), fill=(76, 112, 172, 255))
    elif name.startswith('welcome_lamp'):
        lit = name.endswith('lit')
        glass = (255, 214, 102) if lit else (122, 104, 64)
        noise(image, name, glass, 10 if lit else 4)
        frame = (66, 52, 38, 255)
        d.rectangle((0, 0, 15, 15), outline=frame)
        d.line((0, 7, 15, 7), fill=frame)
        d.line((0, 8, 15, 8), fill=frame)
        d.line((7, 0, 7, 15), fill=frame)
        d.line((8, 0, 8, 15), fill=frame)
        if lit:
            for x, y in ((3, 3), (12, 3), (3, 12), (12, 12)):
                d.rectangle((x - 1, y - 1, x, y), fill=(255, 249, 220, 255))
    elif name == 'amber_ore':
        noise(image, name, (112, 104, 96), 8)
        r = rng(name + 'clusters')
        for _ in range(5):
            x, y = r.randint(1, 12), r.randint(1, 12)
            d.polygon([(x, y + 1), (x + 1, y), (x + 3, y + 1), (x + 2, y + 3), (x, y + 3)], fill=(232, 142, 38, 255))
            d.point((x + 1, y + 1), fill=(255, 213, 128, 255))
    elif name == 'moss_brick':
        noise(image, name, (92, 84, 70), 5)
        mortar = (58, 52, 44, 255)
        for y in (3, 7, 11, 15):
            d.line((0, y, 15, y), fill=mortar)
        for row, offset in enumerate((0, 4, 0, 4)):
            for x in range(offset, 16, 8):
                d.line((x, row * 4, x, row * 4 + 2), fill=mortar)
        r = rng(name + 'moss')
        for _ in range(26):
            x, y = r.randint(0, 15), r.randint(0, 6)
            d.point((x, y), fill=(95 + r.randint(0, 30), 143 + r.randint(0, 30), 78, 255))
    elif name.startswith('score_panel'):
        score = int(name[-1])
        noise(image, 'score_panel', (44, 52, 64), 3)
        d.rectangle((0, 0, 15, 15), outline=(24, 28, 35, 255))
        for i, x in enumerate((2, 6, 10)):
            on = i < score
            d.rectangle((x, 6, x + 3, 9), fill=(94, 224, 120, 255) if on else (30, 36, 44, 255), outline=(16, 20, 26, 255))
            if on:
                d.point((x + 1, 7), fill=(200, 255, 210, 255))
        d.line((2, 12, 13, 12), fill=(70, 80, 96, 255))
    elif name == 'arena_barrier':
        for y in range(16):
            for x in range(16):
                image.putpixel((x, y), (184, 68, 74, 255) if (x + y) // 4 % 2 == 0 else (232, 226, 218, 255))
        bevel(d, (0, 0, 15, 15), (240, 200, 200, 255), (90, 30, 34, 255))
    else:
        raise SystemExit(f'No texture drawing for block texture {name}; add one to tools/generate_assets.py')
    return image


def item(name):
    image = Image.new('RGBA', (16, 16), (0, 0, 0, 0))
    d = ImageDraw.Draw(image)
    if name == 'travel_ticket':
        d.rectangle((1, 4, 14, 11), fill=(240, 228, 196, 255), outline=(150, 120, 74, 255))
        d.rectangle((2, 5, 4, 10), fill=(79, 124, 194, 255))
        for y in range(5, 11, 2):
            d.point((10, y), fill=(150, 120, 74, 255))
        d.line((6, 6, 8, 6), fill=(120, 96, 60, 255))
        d.line((6, 8, 8, 8), fill=(120, 96, 60, 255))
    elif name == 'network_compass':
        d.ellipse((1, 1, 14, 14), fill=(46, 58, 82, 255), outline=(196, 204, 220, 255))
        nodes = [(7, 4), (4, 10), (11, 10)]
        for a in nodes:
            for b in nodes:
                d.line(a + b, fill=(98, 138, 204, 255))
        for x, y in nodes:
            d.rectangle((x - 1, y - 1, x, y), fill=(255, 214, 102, 255))
    elif name == 'confetti':
        d.polygon([(4, 15), (8, 6), (12, 15)], fill=(122, 74, 160, 255), outline=(70, 40, 96, 255))
        r = rng(name)
        colors = [(255, 96, 96), (96, 200, 255), (255, 214, 102), (120, 230, 140), (240, 130, 220)]
        for _ in range(14):
            d.point((r.randint(1, 14), r.randint(0, 6)), fill=r.choice(colors) + (255,))
    elif name == 'lobby_badge':
        d.polygon([(8, 1), (14, 4), (13, 10), (8, 14), (3, 10), (2, 4)], fill=(79, 124, 194, 255), outline=(220, 228, 244, 255))
        d.rectangle((6, 5, 9, 10), fill=(255, 214, 102, 255))
        d.point((8, 8), fill=(66, 52, 38, 255))
    elif name == 'amber_shard':
        d.polygon([(7, 1), (11, 5), (10, 13), (6, 15), (4, 8)], fill=(222, 132, 34, 255), outline=(140, 72, 16, 255))
        d.line((7, 3, 6, 11), fill=(255, 213, 128, 255))
    elif name == 'camp_ration':
        d.rectangle((2, 5, 13, 13), fill=(156, 118, 76, 255), outline=(96, 70, 42, 255))
        d.line((2, 9, 13, 9), fill=(214, 196, 150, 255))
        d.line((7, 5, 7, 13), fill=(214, 196, 150, 255))
        d.polygon([(5, 2), (7, 5), (9, 2)], outline=(214, 196, 150, 255))
    elif name == 'team_flag':
        d.line((3, 1, 3, 15), fill=(120, 96, 66, 255), width=2)
        d.polygon([(5, 2), (14, 4), (5, 8)], fill=(184, 68, 74, 255), outline=(110, 36, 40, 255))
        d.point((7, 4), fill=(240, 236, 228, 255))
    else:
        raise SystemExit(f'No icon drawing for item {name}; add one to tools/generate_assets.py')
    return image


def write_json(path, value):
    target = PACK / path
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_text(json.dumps(value, indent=2) + '\n', encoding='utf-8')


block_textures = [t for name in BLOCKS for t in BLOCK_TEXTURES.get(name, [name])]
for folder in ('textures/blocks', 'textures/items'):
    (PACK / folder).mkdir(parents=True, exist_ok=True)
    for stale in (PACK / folder).glob('*.png'):
        stale.unlink()
for name in block_textures:
    block(name).save(PACK / f'textures/blocks/cnet_{name}.png')
for name in ITEMS:
    item(name).save(PACK / f'textures/items/cnet_{name}.png')

write_json('textures/terrain_texture.json', {
    'resource_pack_name': 'CustomiesNetwork', 'texture_name': 'atlas.terrain', 'padding': 8, 'num_mip_levels': 4,
    'texture_data': {f'cnet_{n}': {'textures': f'textures/blocks/cnet_{n}'} for n in block_textures}})
write_json('textures/item_texture.json', {
    'resource_pack_name': 'CustomiesNetwork', 'texture_name': 'atlas.items',
    'texture_data': {f'cnet_{n}': {'textures': f'textures/items/cnet_{n}'} for n in ITEMS}})
write_json('blocks.json', {'format_version': [1, 1, 0], **{f'cnet:{n}': {'sound': 'stone'} for n in BLOCKS}})
write_json('manifest.json', {
    'format_version': 2,
    'header': {'name': 'Customies Network example', 'description': 'Blocks and items of the lobby, survival and minigames example servers.',
               'uuid': str(uuid.uuid5(NAMESPACE, 'header')), 'version': [1, 0, 0], 'min_engine_version': [1, 26, 60]},
    'modules': [{'type': 'resources', 'uuid': str(uuid.uuid5(NAMESPACE, 'resources')), 'version': [1, 0, 0]}],
    'metadata': {'authors': ['HydroGames-dev'], 'license': 'MIT'}})

# Pack icon: three servers joined through one proxy node.
icon = Image.new('RGBA', (128, 128), (20, 26, 38, 255))
d = ImageDraw.Draw(icon)
d.rounded_rectangle((6, 6, 121, 121), radius=16, fill=(34, 46, 68, 255), outline=(98, 138, 204, 255), width=3)
hub, servers = (64, 52), [(30, 96), (64, 100), (98, 96)]
for server in servers:
    d.line(hub + server, fill=(196, 204, 220, 255), width=4)
d.ellipse((46, 34, 82, 70), fill=(255, 214, 102, 255), outline=(66, 52, 38, 255), width=3)
for (x, y), color in zip(servers, [(79, 124, 194), (95, 143, 78), (184, 68, 74)]):
    d.rectangle((x - 12, y - 10, x + 12, y + 10), fill=color + (255,), outline=(236, 240, 247, 255), width=2)
icon.save(PACK / 'pack_icon.png')

# Contact sheet for review, scaled with nearest-neighbour sampling.
names = [('blocks', n) for n in block_textures] + [('items', n) for n in ITEMS]
sheet = Image.new('RGBA', (len(names) * 72 + 8, 80), (20, 26, 38, 255))
for i, (folder, n) in enumerate(names):
    tile = Image.open(PACK / f'textures/{folder}/cnet_{n}.png').resize((64, 64), Image.Resampling.NEAREST)
    sheet.alpha_composite(tile, (8 + i * 72, 8))
sheet.save(BASE / 'asset-preview.png')
print(f'Generated {len(block_textures)} block textures for {len(BLOCKS)} blocks and {len(ITEMS)} item icons.')
