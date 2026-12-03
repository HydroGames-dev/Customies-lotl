"""Generate the CustomiesEntities resource pack: client entities, box geometry, textures, render controllers,
spawn egg icons, item_texture.json, language files, the pack icon and asset-preview.png.

Everything is original and deterministic: the same script produces byte-identical files. Requires Pillow.
manifest.json is kept by hand (its UUIDs must not change between runs).

    python3 tools/generate_assets.py
"""
from pathlib import Path
import json, random

from PIL import Image, ImageDraw

BASE = Path(__file__).resolve().parents[1]
PACK = BASE / 'resource_pack'
NS = 'menagerie'


def hex_rgb(value):
    value = value.lstrip('#')
    return tuple(int(value[i:i + 2], 16) for i in (0, 2, 4))


def shade(rgb, amount):
    return tuple(max(0, min(255, c + amount)) for c in rgb)


class Cube:
    def __init__(self, origin, size, colour=None):
        self.origin = origin
        self.size = size
        self.colour = colour  # overrides the bone colour key for this cube
        self.uv = None


class Bone:
    def __init__(self, name, pivot, cubes, parent=None):
        self.name = name
        self.pivot = pivot
        self.cubes = cubes
        self.parent = parent


def footprint(cube):
    w, h, d = cube.size
    return 2 * (w + d), d + h


def pack_uvs(bones, width, height):
    """Shelf-packs every cube's box UV footprint so no two cubes share texels."""
    cubes = [cube for bone in bones for cube in bone.cubes]
    order = sorted(range(len(cubes)), key=lambda i: (-footprint(cubes[i])[1], -footprint(cubes[i])[0], i))
    x = y = shelf = 0
    for i in order:
        fw, fh = footprint(cubes[i])
        if x + fw > width:
            x, y, shelf = 0, y + shelf, 0
        if y + fh > height or fw > width:
            raise SystemExit(f'UV layout does not fit {width}x{height}')
        cubes[i].uv = [x, y]
        x += fw
        shelf = max(shelf, fh)


def face_rects(cube):
    u, v = cube.uv
    w, h, d = cube.size
    return {
        'up': (u + d, v, u + d + w, v + d),
        'down': (u + d + w, v, u + d + 2 * w, v + d),
        'east': (u, v + d, u + d, v + d + h),
        'north': (u + d, v + d, u + d + w, v + d + h),
        'west': (u + d + w, v + d, u + 2 * d + w, v + d + h),
        'south': (u + 2 * d + w, v + d, u + 2 * d + 2 * w, v + d + h),
    }


FACE_SHADE = {'up': 18, 'down': -28, 'east': -8, 'west': -8, 'north': 0, 'south': -14}


def paint(bones, size, palette, seed, details=None):
    """Fills every face with its bone colour, face shading and a little noise, then runs the detail painter."""
    image = Image.new('RGBA', size, (0, 0, 0, 0))
    pixels = image.load()
    for bone in bones:
        for index, cube in enumerate(bone.cubes):
            key = cube.colour or bone.name
            if key not in palette:
                continue
            rng = random.Random(f'{seed}:{bone.name}:{index}')
            base = hex_rgb(palette[key])
            for face, (x0, y0, x1, y1) in face_rects(cube).items():
                for py in range(y0, y1):
                    for px in range(x0, x1):
                        noise = rng.randint(-7, 7)
                        pixels[px, py] = shade(base, FACE_SHADE[face] + noise) + (255,)
    if details:
        details(image, {bone.name: bone for bone in bones})
    return image


def face_pixel(image, cube, face, fx, fy, colour):
    """Sets one pixel on a face, in face coordinates (0, 0 = top left)."""
    x0, y0, x1, y1 = face_rects(cube)[face]
    if x0 + fx < x1 and y0 + fy < y1:
        image.putpixel((x0 + fx, y0 + fy), hex_rgb(colour) + (255,))


def eyes(image, cube, row, colour, inset=1, size=1):
    w = cube.size[0]
    for dy in range(size):
        for dx in range(size):
            face_pixel(image, cube, 'north', inset + dx, row + dy, colour)
            face_pixel(image, cube, 'north', w - 1 - inset - dx, row + dy, colour)


def speckle(image, cube, faces, colour, count, seed, size=1):
    rng = random.Random(seed)
    for face in faces:
        x0, y0, x1, y1 = face_rects(cube)[face]
        for _ in range(count):
            fx = rng.randrange(0, max(1, x1 - x0 - size + 1))
            fy = rng.randrange(0, max(1, y1 - y0 - size + 1))
            for dy in range(size):
                for dx in range(size):
                    face_pixel(image, cube, face, fx + dx, fy + dy, colour)


def geometry_entry(identifier, bones, size, bounds):
    width, height, offset = bounds
    return {
        'description': {
            'identifier': identifier,
            'texture_width': size[0],
            'texture_height': size[1],
            'visible_bounds_width': width,
            'visible_bounds_height': height,
            'visible_bounds_offset': [0, offset, 0],
        },
        'bones': [
            {
                'name': bone.name,
                **({'parent': bone.parent} if bone.parent else {}),
                'pivot': bone.pivot,
                'cubes': [{'origin': cube.origin, 'size': cube.size, 'uv': cube.uv} for cube in bone.cubes],
            }
            for bone in bones
        ],
    }


# ---- Entity models -------------------------------------------------------------------------------------------

def mossling():
    bones = [
        Bone('body', [0, 6, 0], [Cube([-4, 3, -5], [8, 6, 10])]),
        Bone('head', [0, 7, -5], [Cube([-3, 4, -8], [6, 6, 4])], 'body'),
        Bone('leg_front_left', [-3, 3, -3], [Cube([-4, 0, -4], [2, 3, 2])], 'body'),
        Bone('leg_front_right', [3, 3, -3], [Cube([2, 0, -4], [2, 3, 2])], 'body'),
        Bone('leg_back_left', [-3, 3, 4], [Cube([-4, 0, 3], [2, 3, 2])], 'body'),
        Bone('leg_back_right', [3, 3, 4], [Cube([2, 0, 3], [2, 3, 2])], 'body'),
        Bone('moss', [0, 9, 0], [Cube([-5, 9, -6], [10, 2, 12])], 'body'),
    ]
    legs = {f'leg_{a}_{b}': '#4e3b27' for a in ('front', 'back') for b in ('left', 'right')}

    def details(bare):
        def run(image, by):
            head = by['head'].cubes[0]
            eyes(image, head, 2, '#1d1a14')
            face_pixel(image, head, 'north', 2, 4, '#3d2c1c')
            face_pixel(image, head, 'north', 3, 4, '#3d2c1c')
            speckle(image, by['moss'].cubes[0], ['up', 'north', 'south', 'east', 'west'], '#8fc45a', 40, 'moss')
            if bare:
                speckle(image, by['body'].cubes[0], ['up', 'east', 'west'], '#5f8f3a', 12, 'stubble')
        return run

    textures = {
        'mossy': ({'body': '#6b5236', 'head': '#7a5e3f', 'moss': '#5f8f3a', **legs}, details(False)),
        'bare': ({'body': '#8a6c49', 'head': '#7a5e3f', 'moss': '#5f8f3a', **legs}, details(True)),
    }
    return dict(
        name='Mossling', egg=('#6b5236', '#7fb24a'), size=(64, 64), bounds=(1.5, 1.5, 0.5),
        geometries={'default': bones}, textures=textures,
        controller={
            'arrays': {'textures': {'Array.coats': ['Texture.mossy', 'Texture.bare']}},
            'geometry': 'Geometry.default',
            'materials': [{'*': 'Material.default'}],
            'textures': ['Array.coats[q.is_sheared ? 1 : 0]'],
            'part_visibility': [{'*': True}, {'moss': "q.property('menagerie:moss') > 0.5"}],
        },
    )


def ember_wisp():
    bones = [
        Bone('core', [0, 9, 0], [Cube([-3, 6, -3], [6, 6, 6])]),
        Bone('flame', [0, 11, 0], [Cube([-2, 11, -2], [4, 4, 4]), Cube([-1, 14, -1], [2, 4, 2], 'tip')], 'core'),
        Bone('embers', [0, 9, 0], [Cube([4, 7, -1], [1, 1, 1], 'ember'), Cube([-5, 10, 0], [1, 1, 1], 'ember'), Cube([0, 4, 4], [1, 1, 1], 'ember')], 'core'),
    ]
    heats = [('#d9661f', '#f08a24', '#ffc240'), ('#ec7a22', '#ffa030', '#ffd060'), ('#ff9a2e', '#ffc04a', '#fff08a'), ('#ffd27a', '#fff0b0', '#ffffff')]

    def details(image, by):
        eyes(image, by['core'].cubes[0], 2, '#3a1205', inset=1)

    textures = {f'heat_{i}': ({'core': core, 'flame': flame, 'tip': tip, 'ember': '#ffdf70'}, details) for i, (core, flame, tip) in enumerate(heats)}
    return dict(
        name='Ember Wisp', egg=('#3a1d10', '#ff8a2a'), size=(64, 32), bounds=(1.5, 1.5, 0.6),
        geometries={'default': bones}, textures=textures,
        controller={
            'arrays': {'textures': {'Array.heat': [f'Texture.heat_{i}' for i in range(4)]}},
            'geometry': 'Geometry.default',
            'materials': [{'*': 'Material.default'}],
            'textures': ["Array.heat[q.property('menagerie:heat')]"],
            'part_visibility': [{'*': True}, {'embers': 'q.is_ignited'}],
        },
    )


def prism_beetle():
    bones = [
        Bone('shell', [0, 4, 0], [Cube([-5, 2, -5], [10, 4, 11])]),
        Bone('head', [0, 3, -5], [Cube([-3, 1, -8], [6, 3, 4]), Cube([-1, 3, -10], [2, 2, 3], 'horn')], 'shell'),
        Bone('legs', [0, 2, 0], [Cube([x, 0, z], [1, 3, 1], 'leg') for x in (-6, 5) for z in (-3, 0, 3)], 'shell'),
    ]
    shells = ['#2f7f7a', '#6a3fa0', '#b8862b', '#1e2a4a']
    textures = {}
    for index, colour in enumerate(shells):
        for mark in (0, 1):
            def details(image, by, mark=mark, index=index):
                shell = by['shell'].cubes[0]
                head = by['head'].cubes[0]
                eyes(image, head, 0, '#e8f0ff')
                # A seam down the middle of the back.
                for fz in range(shell.size[2]):
                    face_pixel(image, shell, 'up', shell.size[0] // 2, fz, '#101418')
                if index == 3:
                    speckle(image, shell, ['up', 'east', 'west'], '#dfe8ff', 6, 'stars')
                if mark == 1:
                    speckle(image, shell, ['up'], '#f4e9b8', 6, f'spots{index}', size=2)
            textures[f'shell_{index}_mark_{mark}'] = ({'shell': colour, 'head': '#20242a', 'horn': '#2c3138', 'leg': '#191c20'}, details)
    return dict(
        name='Prism Beetle', egg=('#2f7f7a', '#e4c75a'), size=(64, 32), bounds=(1.5, 1.0, 0.3),
        geometries={'default': bones}, textures=textures,
        controller={
            'arrays': {'textures': {'Array.shells': [f'Texture.shell_{i}_mark_{m}' for i in range(4) for m in (0, 1)]}},
            'geometry': 'Geometry.default',
            'materials': [{'*': 'Material.default'}],
            'textures': ['Array.shells[q.variant * 2 + q.mark_variant]'],
            # The paint (minecraft:color) is mirrored in an enum property; tint the shell from it.
            'overlay_color': {
                'r': "q.property('menagerie:paint') == 'crimson' ? 0.85 : (q.property('menagerie:paint') == 'amber' ? 0.95 : 0.1)",
                'g': "q.property('menagerie:paint') == 'verdant' ? 0.75 : (q.property('menagerie:paint') == 'amber' ? 0.6 : 0.15)",
                'b': "q.property('menagerie:paint') == 'azure' ? 0.9 : 0.1",
                'a': "q.property('menagerie:paint') == 'natural' ? 0.0 : 0.45",
            },
        },
    )


def sprout():
    bones = [
        Bone('stem', [0, 0, 0], [Cube([-1, 0, -1], [2, 6, 2])]),
        Bone('leaves', [0, 5, 0], [Cube([-5, 4, -1], [4, 1, 2], 'leaf'), Cube([1, 5, -1], [4, 1, 2], 'leaf')], 'stem'),
        Bone('head', [0, 6, 0], [Cube([-2, 6, -2], [4, 4, 4])], 'stem'),
        Bone('bud', [0, 10, 0], [Cube([-1, 10, -1], [2, 2, 2])], 'head'),
        Bone('petals', [0, 8, 0], [Cube([-4, 8, -4], [8, 1, 8])], 'head'),
    ]
    stages = {
        'seedling': {'stem': '#8fc46a', 'leaf': '#a3d67a', 'head': '#a9d77d', 'bud': '#a9d77d', 'petals': '#a9d77d'},
        'bud': {'stem': '#6fae4e', 'leaf': '#7fc25a', 'head': '#8ccf63', 'bud': '#d86a9a', 'petals': '#8ccf63'},
        'bloom': {'stem': '#5e9b41', 'leaf': '#6fb24b', 'head': '#79b956', 'bud': '#f5d04a', 'petals': '#f2a3c8'},
    }

    def details(image, by):
        eyes(image, by['head'].cubes[0], 1, '#20301a')

    textures = {stage: (palette, details) for stage, palette in stages.items()}
    stage_index = "(q.property('menagerie:stage') == 'bloom' ? 2 : (q.property('menagerie:stage') == 'bud' ? 1 : 0))"
    return dict(
        name='Sprout', egg=('#7dbb55', '#f2a3c8'), size=(64, 32), bounds=(1.0, 1.5, 0.5),
        geometries={'default': bones}, textures=textures,
        controller={
            'arrays': {'textures': {'Array.stages': ['Texture.seedling', 'Texture.bud', 'Texture.bloom']}},
            'geometry': 'Geometry.default',
            'materials': [{'*': 'Material.default'}],
            'textures': [f'Array.stages[{stage_index}]'],
            'part_visibility': [
                {'*': True},
                {'bud': "q.property('menagerie:stage') != 'seedling'"},
                {'petals': "q.property('menagerie:stage') == 'bloom'"},
            ],
        },
    )


def puffcap():
    bones = [
        Bone('stalk', [0, 0, 0], [Cube([-3, 0, -3], [6, 7, 6])]),
        Bone('cap', [0, 7, 0], [Cube([-6, 7, -6], [12, 5, 12])], 'stalk'),
        Bone('spores', [0, 12, 0], [Cube([-3, 12, -2], [2, 1, 2]), Cube([1, 12, 1], [2, 1, 2]), Cube([2, 12, -4], [1, 1, 1])], 'cap'),
    ]

    def details(puffed):
        def run(image, by):
            stalk = by['stalk'].cubes[0]
            eyes(image, stalk, 2, '#2a1a12')
            if puffed:
                face_pixel(image, stalk, 'north', 0, 4, '#f08a8a')
                face_pixel(image, stalk, 'north', 5, 4, '#f08a8a')
            speckle(image, by['cap'].cubes[0], ['up', 'north', 'south', 'east', 'west'], '#f4efe2', 14 if puffed else 9, 'cap', size=2)
        return run

    textures = {
        'calm': ({'stalk': '#e8dcc4', 'cap': '#b5462f', 'spores': '#d8e9a0'}, details(False)),
        'puffed': ({'stalk': '#f0e6d2', 'cap': '#e0624a', 'spores': '#e6f5b0'}, details(True)),
    }
    return dict(
        name='Puffcap', egg=('#b5462f', '#efe6d2'), size=(64, 64), bounds=(1.5, 1.5, 0.5),
        geometries={'default': bones}, textures=textures,
        controller={
            'arrays': {'textures': {'Array.moods': ['Texture.calm', 'Texture.puffed']}},
            'geometry': 'Geometry.default',
            'materials': [{'*': 'Material.default'}],
            'textures': ["Array.moods[q.property('menagerie:puffed') ? 1 : 0]"],
            'part_visibility': [{'*': True}, {'spores': "q.property('menagerie:spores')"}],
            'overlay_color': {'r': 1.0, 'g': 0.95, 'b': 0.6, 'a': 'q.is_powered ? 0.15 : 0.0'},
        },
    )


def dusk_stalker():
    bones = [
        Bone('body', [0, 24, 0], [Cube([-4, 12, -2], [8, 12, 4])]),
        Bone('head', [0, 24, 0], [Cube([-4, 24, -4], [8, 8, 8])], 'body'),
        Bone('crest', [0, 32, 0], [Cube([-1, 32, -3], [2, 3, 6])], 'head'),
        Bone('arm_left', [-5, 22, 0], [Cube([-6, 12, -1], [2, 12, 2], 'limb')], 'body'),
        Bone('arm_right', [5, 22, 0], [Cube([4, 12, -1], [2, 12, 2], 'limb')], 'body'),
        Bone('leg_left', [-2, 12, 0], [Cube([-3, 0, -1], [2, 12, 2], 'limb')], 'body'),
        Bone('leg_right', [2, 12, 0], [Cube([1, 0, -1], [2, 12, 2], 'limb')], 'body'),
    ]

    def details(eye):
        def run(image, by):
            head = by['head'].cubes[0]
            eyes(image, head, 3, eye, inset=1, size=2)
            speckle(image, by['body'].cubes[0], ['north', 'south'], '#1c1830', 10, 'cloak')
        return run

    textures = {
        'lurking': ({'body': '#2b2540', 'head': '#3a3157', 'limb': '#241f36', 'crest': '#8c2f39'}, details('#6a5acd')),
        'prowling': ({'body': '#2b2540', 'head': '#3a3157', 'limb': '#241f36', 'crest': '#b8323f'}, details('#ff4d6d')),
    }
    return dict(
        name='Dusk Stalker', egg=('#2b2540', '#ff4d6d'), size=(64, 64), bounds=(1.5, 2.5, 1.0),
        geometries={'default': bones}, textures=textures,
        controller={
            'arrays': {'textures': {'Array.skins': ['Texture.lurking', 'Texture.prowling']}},
            'geometry': 'Geometry.default',
            'materials': [{'*': 'Material.default'}],
            'textures': ['Array.skins[q.variant]'],
            'part_visibility': [{'*': True}, {'crest': 'q.is_illager_captain'}],
        },
    )


def trundle():
    bones = [
        Bone('body', [0, 15, 0], [Cube([-7, 10, -10], [14, 10, 20])]),
        Bone('head', [0, 18, -9], [Cube([-4, 14, -16], [8, 8, 7])], 'body'),
        Bone('collar', [0, 16, -9], [Cube([-5, 15, -11], [10, 2, 3])], 'head'),
        Bone('saddle', [0, 20, 0], [Cube([-6, 20, -4], [12, 1, 8])], 'body'),
        Bone('packs', [0, 15, 0], [Cube([-10, 12, 0], [3, 6, 6], 'pack'), Cube([7, 12, 0], [3, 6, 6], 'pack')], 'body'),
        Bone('legs', [0, 10, 0], [Cube([x, 0, z], [4, 10, 4], 'leg') for x in (-6, 2) for z in (-8, 4)], 'body'),
    ]
    coats = [('#8b6a43', '#6b5032'), ('#5b5f66', '#45484e'), ('#d8cfc0', '#b3a996')]
    textures = {}
    for index, (coat, leg) in enumerate(coats):
        def details(image, by):
            head = by['head'].cubes[0]
            eyes(image, head, 2, '#141210', inset=1)
            face_pixel(image, head, 'north', 3, 6, '#2a211a')
            face_pixel(image, head, 'north', 4, 6, '#2a211a')
            for pack in by['packs'].cubes:
                for fy in (1, 4):
                    for fx in range(6):
                        face_pixel(image, pack, 'west', fx, fy, '#4a3018')
                        face_pixel(image, pack, 'east', fx, fy, '#4a3018')
        textures[f'coat_{index}'] = ({'body': coat, 'head': coat, 'leg': leg, 'collar': '#c23b3b', 'saddle': '#6b3b1f', 'pack': '#9c6b30'}, details)
    return dict(
        name='Trundle', egg=('#8b6a43', '#c23b3b'), size=(128, 64), bounds=(2.5, 2.0, 0.8),
        geometries={'default': bones}, textures=textures,
        controller={
            'arrays': {'textures': {'Array.coats': [f'Texture.coat_{i}' for i in range(3)]}},
            'geometry': 'Geometry.default',
            'materials': [{'*': 'Material.default'}],
            'textures': ['Array.coats[q.skin_id]'],
            'part_visibility': [
                {'*': True},
                {'collar': "q.property('menagerie:tame')"},
                {'saddle': 'q.is_saddled'},
                {'packs': 'q.is_chested'},
            ],
        },
    )


def scuttler():
    bones = [
        Bone('body', [0, 4, 0], [Cube([-5, 2, -4], [10, 4, 8])]),
        Bone('claws', [0, 4, -4], [Cube([-8, 3, -7], [3, 2, 3], 'claw'), Cube([5, 3, -7], [3, 2, 3], 'claw')], 'body'),
        Bone('legs', [0, 2, 0], [Cube([x, 0, z], [2, 2, 1], 'leg') for x in (-7, 5) for z in (-2, 1)], 'body'),
        Bone('eyes', [0, 6, -4], [Cube([-3, 6, -4], [1, 2, 1], 'stalk'), Cube([2, 6, -4], [1, 2, 1], 'stalk')], 'body'),
    ]

    def details(stunned):
        def run(image, by):
            for stalk in by['eyes'].cubes:
                face_pixel(image, stalk, 'north', 0, 0, '#ffffff' if stunned else '#1a1a1a')
                face_pixel(image, stalk, 'up', 0, 0, '#ffffff' if stunned else '#1a1a1a')
            body = by['body'].cubes[0]
            for fx in range(1, body.size[0] - 1, 2):
                face_pixel(image, body, 'north', fx, 3, '#8a3a1c')
            if stunned:
                speckle(image, body, ['up'], '#ffe7a0', 5, 'dizzy')
        return run

    textures = {
        'normal': ({'body': '#c4572e', 'claw': '#e07a4a', 'leg': '#a8461f', 'stalk': '#d9b48a'}, details(False)),
        'flipped': ({'body': '#c4572e', 'claw': '#e07a4a', 'leg': '#a8461f', 'stalk': '#d9b48a'}, details(True)),
    }
    return dict(
        name='Scuttler', egg=('#c4572e', '#f0d6a8'), size=(64, 32), bounds=(1.5, 1.0, 0.3),
        geometries={'default': bones}, textures=textures,
        controller={
            'arrays': {'textures': {'Array.moods': ['Texture.normal', 'Texture.flipped']}},
            'geometry': 'Geometry.default',
            'materials': [{'*': 'Material.default'}],
            'textures': ["Array.moods[q.property('menagerie:flipped') ? 1 : 0]"],
            'part_visibility': [{'*': True}, {'eyes': '!q.is_stunned || math.mod(q.life_time * 4, 2) < 1'}],
        },
    )


def plinth_statue():
    common = [
        Bone('plinth', [0, 0, 0], [Cube([-6, 0, -6], [12, 4, 12])]),
        Bone('legs', [0, 4, 0], [Cube([-3, 4, -1], [2, 10, 2], 'figure'), Cube([1, 4, -1], [2, 10, 2], 'figure')], 'plinth'),
        Bone('torso', [0, 14, 0], [Cube([-4, 14, -2], [8, 9, 4], 'figure')], 'plinth'),
        Bone('head', [0, 23, 0], [Cube([-3, 23, -3], [6, 6, 6], 'figure')], 'torso'),
    ]
    poses = [
        Bone('arms', [0, 22, 0], [Cube([-6, 14, -1], [2, 9, 2], 'figure'), Cube([4, 14, -1], [2, 9, 2], 'figure')], 'torso'),
        Bone('arms', [0, 22, 0], [Cube([-6, 23, -1], [2, 9, 2], 'figure'), Cube([4, 23, -1], [2, 9, 2], 'figure')], 'torso'),
        Bone('arms', [0, 22, 0], [Cube([-6, 18, -9], [2, 2, 8], 'figure'), Cube([4, 18, -9], [2, 2, 8], 'figure')], 'torso'),
        Bone('arms', [0, 22, 0], [Cube([-12, 20, -2], [8, 2, 2], 'figure'), Cube([4, 20, -2], [8, 2, 2], 'figure')], 'torso'),
    ]
    # One shared UV layout for all four poses, so every texture fits every pose geometry.
    finishes = {'stone': ('#9a9a94', '#7a7a74'), 'gilded': ('#d4af37', '#8a7a5a'), 'jade': ('#4fa37a', '#6f7f74')}

    def details(image, by):
        head = by['head'].cubes[0]
        for fx in (1, 4):
            face_pixel(image, head, 'north', fx, 2, '#3a3a36')

    textures = {name: ({'plinth': plinth, 'figure': figure}, details) for name, (figure, plinth) in finishes.items()}
    finish_index = "(q.property('menagerie:finish') == 'jade' ? 2 : (q.property('menagerie:finish') == 'gilded' ? 1 : 0))"
    return dict(
        name='Plinth Statue', egg=('#9a9a94', '#d4af37'), size=(64, 64), bounds=(2.0, 2.5, 1.0),
        geometries={f'pose_{i}': common + [arms] for i, arms in enumerate(poses)}, textures=textures,
        controller={
            'arrays': {
                'textures': {'Array.finishes': ['Texture.stone', 'Texture.gilded', 'Texture.jade']},
                'geometries': {'Array.poses': [f'Geometry.pose_{i}' for i in range(4)]},
            },
            'geometry': "Array.poses[q.property('menagerie:pose')]",
            'materials': [{'*': 'Material.default'}],
            'textures': [f'Array.finishes[{finish_index}]'],
        },
    )


def waypoint():
    bones = [
        Bone('crystal', [0, 6, 0], [Cube([-2, 2, -2], [4, 8, 4])]),
        Bone('ring', [0, 5, 0], [Cube([-4, 5, -4], [8, 1, 8])], 'crystal'),
    ]

    def details(image, by):
        speckle(image, by['crystal'].cubes[0], ['north', 'south', 'east', 'west'], '#e6fbff', 6, 'shine')

    return dict(
        name='Waypoint', egg=('#1f3b57', '#7fe0ff'), size=(64, 32), bounds=(1.0, 1.0, 0.4),
        geometries={'default': bones}, textures={'default': ({'crystal': '#7fe0ff', 'ring': '#fff6b0'}, details)},
        controller={
            'geometry': 'Geometry.default',
            'materials': [{'*': 'Material.default'}],
            'textures': ['Texture.default'],
            'overlay_color': {'r': 1.0, 'g': 1.0, 'b': 0.85, 'a': "q.property('menagerie:glow') * 0.5"},
        },
    )


def flicker():
    bones = [Bone('spark', [0, 1, 0], [Cube([-1, 0, -1], [2, 2, 2])])]
    return dict(
        name='Flicker', egg=('#fff3a0', '#9be37a'), size=(16, 16), bounds=(0.5, 0.5, 0.1),
        geometries={'default': bones}, textures={'default': ({'spark': '#fffbd0'}, None)},
        controller={
            'geometry': 'Geometry.default',
            'materials': [{'*': 'Material.default'}],
            'textures': ['Texture.default'],
        },
    )


MODELS = {
    'mossling': mossling, 'ember_wisp': ember_wisp, 'prism_beetle': prism_beetle, 'sprout': sprout,
    'puffcap': puffcap, 'dusk_stalker': dusk_stalker, 'trundle': trundle, 'scuttler': scuttler,
    'plinth_statue': plinth_statue, 'waypoint': waypoint, 'flicker': flicker,
}


def egg_icon(base, overlay, seed):
    """A 16x16 egg: outline, base colour, highlight and overlay-colour spots."""
    image = Image.new('RGBA', (16, 16), (0, 0, 0, 0))
    draw = ImageDraw.Draw(image)
    draw.ellipse([3, 1, 12, 14], fill=hex_rgb(base) + (255,), outline=shade(hex_rgb(base), -60) + (255,))
    rng = random.Random(seed)
    for _ in range(5):
        x, y = rng.randint(5, 10), rng.randint(4, 12)
        draw.rectangle([x, y, x + 1, y], fill=hex_rgb(overlay) + (255,))
    draw.point([(5, 4), (6, 3)], fill=shade(hex_rgb(base), 70) + (255,))
    return image


def write_json(path, data):
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(json.dumps(data, indent=2) + '\n', encoding='utf-8')


def save_png(image, path):
    path.parent.mkdir(parents=True, exist_ok=True)
    image.save(path, optimize=True)


def main():
    controllers = {}
    item_textures = {}
    lang = []
    previews = []
    for key, build in MODELS.items():
        model = build()
        identifier = f'{NS}:{key}'
        width, height = model['size']
        all_bones = []
        for bones in model['geometries'].values():
            for bone in bones:
                if bone not in all_bones:
                    all_bones.append(bone)
        pack_uvs(all_bones, width, height)
        geometry_ids = {}
        entries = []
        for name, bones in model['geometries'].items():
            geometry_id = f'geometry.{NS}.{key}' + ('' if name == 'default' else f'.{name}')
            geometry_ids[name] = geometry_id
            entries.append(geometry_entry(geometry_id, bones, model['size'], model['bounds']))
        write_json(PACK / f'models/entity/{key}.geo.json', {'format_version': '1.12.0', 'minecraft:geometry': entries})
        texture_paths = {}
        for name, (palette, details) in model['textures'].items():
            image = paint(all_bones, model['size'], palette, f'{key}:{name}', details)
            file_name = key if name == 'default' else f'{key}_{name}'
            save_png(image, PACK / f'textures/entity/{NS}/{file_name}.png')
            texture_paths[name] = f'textures/entity/{NS}/{file_name}'
            previews.append((f'{key}:{name}', image))
        controller_id = f'controller.render.{NS}.{key}'
        controllers[controller_id] = model['controller']
        base, overlay = model['egg']
        write_json(PACK / f'entity/{key}.entity.json', {
            'format_version': '1.10.0',
            'minecraft:client_entity': {
                'description': {
                    'identifier': identifier,
                    'materials': {'default': 'entity_alphatest'},
                    'textures': texture_paths,
                    'geometry': geometry_ids,
                    'render_controllers': [controller_id],
                    'spawn_egg': {'base_color': base, 'overlay_color': overlay},
                },
            },
        })
        egg_key = f'{NS}_{key}_egg'
        save_png(egg_icon(base, overlay, egg_key), PACK / f'textures/items/{NS}/{key}_egg.png')
        item_textures[egg_key] = {'textures': f'textures/items/{NS}/{key}_egg'}
        lang.append(f"entity.{identifier}.name={model['name']}")
        lang.append(f"item.spawn_egg.entity.{identifier}.name=Spawn {model['name']}")
        lang.append(f"item.{identifier}_spawn_egg.name=Spawn {model['name']}")
    write_json(PACK / 'render_controllers/menagerie.render_controllers.json', {'format_version': '1.8.0', 'render_controllers': controllers})
    write_json(PACK / 'textures/item_texture.json', {'resource_pack_name': 'CustomiesEntities', 'texture_name': 'atlas.items', 'texture_data': item_textures})
    (PACK / 'texts').mkdir(parents=True, exist_ok=True)
    (PACK / 'texts/en_US.lang').write_text('\n'.join(lang) + '\n', encoding='utf-8')
    write_json(PACK / 'texts/languages.json', ['en_US'])

    icon = Image.new('RGBA', (64, 64), hex_rgb('#1b2430') + (255,))
    for index, key in enumerate(MODELS):
        egg = egg_icon(*MODELS[key]()['egg'], f'{NS}_{key}_egg')
        icon.alpha_composite(egg, ((index % 4) * 16, (index // 4) * 16 + 8))
    save_png(icon, PACK / 'pack_icon.png')

    # Contact sheet of every entity texture, four times enlarged.
    scale, columns, cell = 4, 4, 128 * 4 // 2
    rows = (len(previews) + columns - 1) // columns
    sheet = Image.new('RGBA', (columns * (cell + 8) + 8, rows * (cell + 24) + 8), hex_rgb('#20262e') + (255,))
    draw = ImageDraw.Draw(sheet)
    for index, (label, image) in enumerate(previews):
        x = 8 + (index % columns) * (cell + 8)
        y = 8 + (index // columns) * (cell + 24)
        factor = min(scale, cell // image.width, cell // image.height)
        sheet.alpha_composite(image.resize((image.width * factor, image.height * factor), Image.NEAREST), (x, y))
        draw.text((x, y + cell + 4), label, fill=(230, 230, 230, 255))
    save_png(sheet, BASE / 'asset-preview.png')
    print(f'Generated {len(MODELS)} entities, {len(previews)} textures and {len(item_textures)} spawn egg icons')


if __name__ == '__main__':
    main()
