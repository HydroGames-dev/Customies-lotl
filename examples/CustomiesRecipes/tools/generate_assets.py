"""Draw the Moonstone Workshop textures and write the resource pack JSON. Deterministic; requires Pillow.

Run from anywhere: python3 tools/generate_assets.py
Every texture is drawn here from simple shapes; nothing is copied from other packs.
"""
from pathlib import Path
from PIL import Image, ImageDraw
import hashlib, json, random, re

BASE = Path(__file__).resolve().parents[1]
PACK = BASE / 'resource_pack'
HEADER_UUID = 'f04f5775-59db-4d96-87a1-e89b34e24ec3'
MODULE_UUID = 'f6005f9f-cd2c-49d6-b6e3-0f2c35d78864'
VERSION = [1, 0, 0]

# Palette
OUTLINE = (52, 60, 92, 255)
MOON = (196, 222, 244, 255)
MOON_LIGHT = (246, 251, 255, 255)
MOON_DARK = (126, 156, 198, 255)
GOLD = (230, 182, 64, 255)
GOLD_LIGHT = (255, 232, 146, 255)
GOLD_DARK = (164, 116, 34, 255)
WOOD = (150, 108, 68, 255)
WOOD_LIGHT = (184, 142, 94, 255)
WOOD_DARK = (96, 66, 40, 255)
DARK_WOOD = (92, 58, 44, 255)
DARK_WOOD_LIGHT = (122, 82, 60, 255)
DARK_WOOD_DEEP = (62, 38, 30, 255)
GLASS = (206, 232, 240, 255)
GLASS_FILL = (184, 222, 236, 120)
PAPER = (236, 226, 196, 255)
PAPER_DARK = (196, 180, 140, 255)
VELVET = (110, 52, 120, 255)
VELVET_LIGHT = (140, 76, 150, 255)
YELLOW = (236, 204, 70, 255)
IRON = (196, 196, 204, 255)
IRON_DARK = (120, 120, 132, 255)


def rng(name):
    return random.Random(int.from_bytes(hashlib.sha256(name.encode()).digest()[:8], 'big'))


def canvas(opaque=None):
    return Image.new('RGBA', (16, 16), opaque if opaque else (0, 0, 0, 0))


def gem(draw, cx, cy, r, base=MOON, light=MOON_LIGHT, dark=MOON_DARK, outline=OUTLINE):
    """A faceted gem: a diamond with a light upper-left facet and a dark lower-right facet."""
    draw.polygon([(cx, cy - r), (cx + r, cy), (cx, cy + r), (cx - r, cy)], fill=base, outline=outline)
    if r >= 3:
        draw.polygon([(cx, cy - r + 1), (cx - r + 2, cy), (cx, cy)], fill=light)
        draw.polygon([(cx + 1, cy + 1), (cx + r - 1, cy), (cx, cy + r - 1)], fill=dark)


def bottle(draw, liquid, glow=None):
    draw.rectangle((7, 1, 8, 1), fill=WOOD_DARK)                      # cork
    draw.rectangle((6, 2, 9, 4), fill=GLASS_FILL, outline=GLASS)        # neck
    draw.ellipse((3, 4, 12, 14), fill=GLASS_FILL, outline=GLASS)        # body
    draw.chord((4, 6, 11, 13), 0, 180, fill=liquid)                     # liquid
    if glow:
        draw.point([(6, 10), (9, 11), (7, 12)], fill=glow)
    draw.point([(5, 7), (5, 8)], fill=(255, 255, 255, 220))             # shine


def ring(draw, band, band_dark, stone=True, thick=False):
    draw.ellipse((3, 5, 12, 14), outline=band_dark, width=3 if thick else 2)
    draw.ellipse((3, 5, 12, 14), outline=band, width=1)
    if stone:
        gem(draw, 8, 4, 3)


def mushroom(draw, cap, cap_light, stem, stem_dark, spots):
    draw.rectangle((7, 8, 9, 14), fill=stem, outline=stem_dark)
    draw.pieslice((2, 2, 14, 14), 180, 360, fill=cap, outline=OUTLINE)
    draw.line((4, 6, 7, 4), fill=cap_light)
    for x, y in [(5, 6), (9, 4), (11, 6)]:
        draw.point((x, y), fill=spots)


def plank_pattern(img, base, light, dark, seam_rows=(3, 7, 11, 15)):
    draw = ImageDraw.Draw(img)
    for y in seam_rows:
        draw.line((0, y, 15, y), fill=dark)
    r = rng('planks' + str(base))
    for row, y in enumerate(seam_rows):
        x = 3 + 5 * row % 13
        draw.line((x, y - 3 if y >= 3 else 0, x, y - 1), fill=dark)
        for _ in range(3):
            gx, gy = r.randrange(16), r.randrange(max(0, y - 3), y)
            draw.point((gx, gy), fill=light)
    return img


ITEMS = {}
BLOCKS = {}


def item(fn):
    ITEMS[fn.__name__] = fn
    return fn


def block(fn):
    BLOCKS[fn.__name__] = fn
    return fn


@item
def raw_moonstone():
    img = canvas(); d = ImageDraw.Draw(img)
    d.polygon([(3, 6), (7, 2), (12, 4), (14, 9), (10, 14), (4, 12)], fill=(128, 132, 146, 255), outline=(70, 72, 84, 255))
    d.polygon([(5, 7), (8, 4), (10, 6), (8, 9)], fill=MOON_DARK)
    d.point([(7, 5), (11, 9), (6, 10)], fill=MOON_LIGHT)
    d.point([(10, 11), (12, 7)], fill=MOON)
    return img


@item
def moonstone():
    img = canvas(); d = ImageDraw.Draw(img)
    gem(d, 8, 8, 6)
    d.point((6, 5), fill=(255, 255, 255, 255))
    return img


@item
def moonstone_dust():
    img = canvas(); d = ImageDraw.Draw(img)
    d.pieslice((2, 7, 14, 17), 180, 360, fill=MOON, outline=MOON_DARK)
    r = rng('dust')
    for _ in range(14):
        d.point((r.randrange(4, 13), r.randrange(9, 12)), fill=r.choice([MOON_LIGHT, MOON_DARK]))
    d.point([(4, 5), (11, 4), (8, 3)], fill=MOON_LIGHT)
    return img


@item
def glowcap():
    img = canvas(); d = ImageDraw.Draw(img)
    mushroom(d, (58, 196, 178, 255), (170, 255, 230, 255), (226, 216, 190, 255), (160, 146, 120, 255), (230, 255, 248, 255))
    return img


@item
def roasted_glowcap():
    img = canvas(); d = ImageDraw.Draw(img)
    mushroom(d, (148, 92, 48, 255), (196, 136, 78, 255), (204, 170, 120, 255), (130, 100, 64, 255), (82, 52, 30, 255))
    return img


@item
def cloud_pollen():
    img = canvas(); d = ImageDraw.Draw(img)
    for box, fill in [((2, 6, 9, 13), (214, 200, 240, 255)), ((6, 3, 13, 10), (236, 228, 252, 255)), ((7, 8, 14, 14), (200, 186, 236, 255))]:
        d.ellipse(box, fill=fill, outline=(150, 132, 196, 255))
    d.point([(8, 5), (4, 9), (10, 11)], fill=(255, 255, 255, 255))
    return img


@item
def driftwood_plank():
    img = canvas(); d = ImageDraw.Draw(img)
    d.polygon([(1, 10), (11, 2), (15, 6), (5, 14)], fill=(166, 150, 128, 255), outline=(104, 94, 82, 255))
    d.line((4, 10, 11, 4), fill=(204, 192, 170, 255))
    d.line((6, 12, 13, 6), fill=(124, 112, 98, 255))
    d.point([(8, 8), (10, 6)], fill=(124, 112, 98, 255))
    return img


@item
def murky_tonic():
    img = canvas(); d = ImageDraw.Draw(img)
    bottle(d, (78, 110, 58, 255))
    d.point([(6, 11), (9, 10)], fill=(52, 76, 40, 255))
    return img


@item
def moonlight_tonic():
    img = canvas(); d = ImageDraw.Draw(img)
    bottle(d, (150, 204, 255, 255), glow=MOON_LIGHT)
    return img


@item
def moonstone_ring():
    img = canvas(); d = ImageDraw.Draw(img)
    ring(d, GOLD_LIGHT, GOLD_DARK)
    return img


@item
def gilded_ring():
    img = canvas(); d = ImageDraw.Draw(img)
    ring(d, GOLD_LIGHT, GOLD, thick=True)
    d.point([(3, 9), (12, 9)], fill=GOLD_LIGHT)
    return img


@item
def moonstone_amulet():
    img = canvas(); d = ImageDraw.Draw(img)
    d.arc((2, 0, 13, 11), 200, 340, fill=GOLD, width=1)
    d.line((3, 4, 7, 9), fill=GOLD_DARK); d.line((12, 4, 8, 9), fill=GOLD_DARK)
    d.ellipse((5, 8, 11, 15), fill=GOLD, outline=GOLD_DARK)
    gem(d, 8, 11, 2)
    return img


@item
def moonstone_lens():
    img = canvas(); d = ImageDraw.Draw(img)
    d.line((10, 10, 14, 14), fill=WOOD_DARK, width=2)
    d.ellipse((1, 1, 11, 11), fill=(190, 222, 246, 160), outline=GOLD_DARK, width=2)
    d.point([(4, 4), (5, 4), (4, 5)], fill=(255, 255, 255, 230))
    return img


@item
def jewel_case():
    img = canvas(); d = ImageDraw.Draw(img)
    d.rectangle((1, 7, 14, 14), fill=DARK_WOOD, outline=DARK_WOOD_DEEP)
    d.polygon([(1, 7), (3, 2), (12, 2), (14, 7)], fill=DARK_WOOD_LIGHT, outline=DARK_WOOD_DEEP)
    d.rectangle((3, 8, 12, 12), fill=YELLOW)
    gem(d, 8, 10, 2)
    d.point((7, 13), fill=GOLD)
    return img


@item
def prospector_charm():
    img = canvas(); d = ImageDraw.Draw(img)
    d.line((2, 1, 7, 6), fill=YELLOW, width=2)
    d.line((13, 1, 8, 6), fill=YELLOW, width=2)
    d.line((5, 14, 11, 8), fill=WOOD, width=2)
    d.arc((3, 5, 14, 14), 200, 330, fill=IRON, width=2)
    d.point([(4, 9), (13, 11)], fill=IRON_DARK)
    gem(d, 8, 7, 2)
    return img


@item
def star_chart():
    img = canvas(); d = ImageDraw.Draw(img)
    d.rectangle((2, 2, 13, 13), fill=(36, 48, 92, 255), outline=PAPER_DARK)
    d.rectangle((1, 1, 14, 2), fill=PAPER); d.rectangle((1, 13, 14, 14), fill=PAPER)
    stars = [(4, 5), (7, 4), (10, 6), (12, 9), (8, 9), (5, 11)]
    d.line(stars[:4], fill=(120, 140, 200, 255))
    for x, y in stars:
        d.point((x, y), fill=MOON_LIGHT)
    return img


@block
def moonstone_block():
    img = canvas(MOON); d = ImageDraw.Draw(img)
    d.rectangle((0, 0, 15, 15), outline=MOON_DARK)
    for x0 in (0, 8):
        for y0 in (0, 8):
            d.polygon([(x0 + 4, y0 + 1), (x0 + 7, y0 + 4), (x0 + 4, y0 + 7), (x0 + 1, y0 + 4)], outline=MOON_DARK)
            d.point((x0 + 3, y0 + 3), fill=MOON_LIGHT)
    return img


@block
def moonstone_bricks():
    img = canvas(MOON); d = ImageDraw.Draw(img)
    for y in (3, 7, 11, 15):
        d.line((0, y, 15, y), fill=MOON_DARK)
    for row, y in enumerate((0, 4, 8, 12)):
        for x in ((7, 15) if row % 2 == 0 else (3, 11)):
            d.line((x, y, x, y + 2), fill=MOON_DARK)
        d.line((0 if row % 2 == 0 else 4, y, 5 if row % 2 == 0 else 9, y), fill=MOON_LIGHT)
    return img


@block
def alchemy_bench_top():
    img = plank_pattern(canvas(WOOD), WOOD, WOOD_LIGHT, WOOD_DARK)
    d = ImageDraw.Draw(img)
    d.rectangle((0, 0, 15, 15), outline=WOOD_DARK)
    d.ellipse((2, 2, 7, 7), fill=(78, 150, 96, 255), outline=GLASS)        # flask of green tonic
    d.ellipse((9, 8, 14, 13), fill=(150, 204, 255, 255), outline=GLASS)    # flask of blue tonic
    d.ellipse((2, 10, 6, 14), fill=(120, 120, 128, 255), outline=(70, 70, 80, 255))  # mortar
    d.point((4, 12), fill=MOON_LIGHT)
    return img


@block
def alchemy_bench_side():
    img = plank_pattern(canvas(WOOD), WOOD, WOOD_LIGHT, WOOD_DARK, seam_rows=(15,))
    d = ImageDraw.Draw(img)
    d.rectangle((0, 0, 15, 2), fill=WOOD_DARK)
    d.rectangle((1, 9, 14, 10), fill=WOOD_DARK)                               # shelf
    for x, colour in [(2, (78, 150, 96, 255)), (7, (150, 204, 255, 255)), (11, (200, 120, 180, 255))]:
        d.rectangle((x, 5, x + 2, 8), fill=colour, outline=GLASS)
    d.rectangle((1, 11, 2, 15), fill=WOOD_DARK); d.rectangle((13, 11, 14, 15), fill=WOOD_DARK)  # legs
    return img


@block
def alchemy_bench_bottom():
    return plank_pattern(canvas(WOOD_DARK), WOOD_DARK, WOOD, (70, 48, 30, 255))


@block
def jewellers_table_top():
    img = canvas(DARK_WOOD); d = ImageDraw.Draw(img)
    d.rectangle((0, 0, 15, 15), outline=DARK_WOOD_DEEP)
    d.rectangle((2, 2, 13, 13), fill=VELVET, outline=DARK_WOOD_LIGHT)
    d.line((3, 3, 12, 3), fill=VELVET_LIGHT)
    d.ellipse((3, 8, 8, 13), outline=GOLD, width=1)                          # ring
    gem(d, 10, 6, 2)                                                         # loose stone
    d.line((9, 11, 12, 9), fill=IRON)                                        # tweezers
    return img


@block
def jewellers_table_side():
    img = canvas(DARK_WOOD); d = ImageDraw.Draw(img)
    d.rectangle((0, 0, 15, 2), fill=DARK_WOOD_DEEP)
    d.rectangle((2, 4, 13, 9), fill=DARK_WOOD_LIGHT, outline=DARK_WOOD_DEEP)  # drawer
    d.rectangle((7, 6, 8, 7), fill=GOLD)                                      # knob
    d.rectangle((1, 10, 2, 15), fill=DARK_WOOD_DEEP); d.rectangle((13, 10, 14, 15), fill=DARK_WOOD_DEEP)
    return img


@block
def jewellers_table_bottom():
    return plank_pattern(canvas(DARK_WOOD_DEEP), DARK_WOOD_DEEP, DARK_WOOD, (44, 26, 20, 255))


def pack_icon():
    img = Image.new('RGBA', (64, 64), (30, 38, 70, 255))
    d = ImageDraw.Draw(img)
    d.rectangle((0, 0, 63, 63), outline=(90, 110, 170, 255), width=2)
    gemstone = moonstone().resize((48, 48), Image.NEAREST)
    img.alpha_composite(gemstone, (8, 8))
    return img


def php_keys(const):
    """Item or block keys declared in src/Workshop.php, so the textures cannot drift from the plugin."""
    source = (BASE / 'src/Workshop.php').read_text(encoding='utf-8')
    body = re.search(r'public const ' + const + r' = \[(.*?)\n\t\];', source, re.S).group(1)
    return re.findall(r"^\t\t'([a-z_]+)' => \[", body, re.M)


def write_json(path, value):
    target = PACK / path
    target.parent.mkdir(parents=True, exist_ok=True)
    target.write_text(json.dumps(value, indent=2) + '\n', encoding='utf-8')


def main():
    item_keys = php_keys('ITEMS')
    block_keys = php_keys('BLOCKS')
    if sorted(item_keys) != sorted(ITEMS):
        raise SystemExit(f'Item drawings do not match Workshop::ITEMS: {sorted(set(item_keys) ^ set(ITEMS))}')
    drawn_blocks = {name.rsplit('_', 1)[0] if name.endswith(('_top', '_side', '_bottom')) else name for name in BLOCKS}
    if sorted(block_keys) != sorted(drawn_blocks):
        raise SystemExit(f'Block drawings do not match Workshop::BLOCKS: {sorted(set(block_keys) ^ drawn_blocks)}')
    for folder in ('textures/items', 'textures/blocks'):
        (PACK / folder).mkdir(parents=True, exist_ok=True)
        for old in (PACK / folder).glob('*.png'):
            old.unlink()
    item_data, terrain_data = {}, {}
    for name in item_keys:
        texture = 'recipes_' + name
        ITEMS[name]().save(PACK / 'textures/items' / (texture + '.png'))
        item_data[texture] = {'textures': 'textures/items/' + texture}
    for name, draw in BLOCKS.items():
        texture = 'recipes_' + name
        draw().save(PACK / 'textures/blocks' / (texture + '.png'))
        terrain_data[texture] = {'textures': 'textures/blocks/' + texture}
    write_json('textures/item_texture.json', {'resource_pack_name': 'CustomiesRecipes', 'texture_name': 'atlas.items', 'texture_data': item_data})
    write_json('textures/terrain_texture.json', {'resource_pack_name': 'CustomiesRecipes', 'texture_name': 'atlas.terrain', 'padding': 8, 'num_mip_levels': 4, 'texture_data': terrain_data})
    write_json('manifest.json', {
        'format_version': 2,
        'header': {
            'name': 'Customies Recipes - Moonstone Workshop',
            'description': 'Original textures for the CustomiesRecipes example plugin.',
            'uuid': HEADER_UUID,
            'version': VERSION,
            'min_engine_version': [1, 26, 60],
        },
        'modules': [{'type': 'resources', 'uuid': MODULE_UUID, 'version': VERSION}],
        'metadata': {'authors': ['HydroGames-dev'], 'license': 'MIT'},
    })
    pack_icon().save(PACK / 'pack_icon.png')
    print(f'Wrote {len(item_data)} item textures, {len(terrain_data)} block textures, manifest and pack icon to {PACK}')


if __name__ == '__main__':
    main()
