"""Publish Bedrock Dedicated Server snapshots written by tools/fetch-data on the website.

Every folder in tools/fetch-data/mc-versions that holds a snapshot (a summary.json written by the tool) is
copied to dist/data/bds/<label>/ unchanged, so its JSON, NBT and SNBT files can be opened and downloaded.
Each snapshot also gets explorer.json, a compact index the explorer page reads, a page that summarises it,
and search records for its items, blocks, entity properties and packets.
"""
from collections import Counter
from dataclasses import dataclass, field
from pathlib import Path
from urllib.parse import quote, urlencode
import json, re, shutil

DATA_URL = 'data/bds'
OVERVIEW = 'bedrock-data'
EXPLORER = 'bedrock-data-explorer'
TOOL_MARK = 'tools/fetch-data'
INDEX_FILES = [
    ('summary', 'summary.json', 'Where the snapshot came from, the protocol, counts per namespace and the files written'),
    ('start_game', 'start_game.json', 'The StartGame packet: world settings, game rules, movement settings, hashed block IDs'),
    ('items', 'items.json', 'Every item in the item registry: name, runtime ID, version, component-based, data file'),
    ('blocks', 'blocks.json', 'Every data-driven block definition and its file'),
    ('entity_properties', 'entity_properties.json', 'Every entity type with properties and its file'),
]
PACKETS = {
    'available_commands': 'Commands with their overloads, enums, suffixes and constraints',
    'biome_definition_list': 'Biome definitions and the string list they index',
    'camera_aim_assist_presets': 'Aim assist categories and presets',
    'camera_presets': 'Camera presets such as first person and free',
    'crafting_data': 'Shaped, shapeless, smithing and other recipes',
    'creative_content': 'Creative inventory groups and items',
    'jigsaw_structure_data': 'Jigsaw structure rules',
    'trim_data': 'Armor trim patterns and materials',
    'unlocked_recipes': 'Recipes unlocked for the player on joining',
    'voxel_shapes': 'Named voxel shapes of vanilla blocks',
}
PROPERTY_TYPES = {0: 'int', 1: 'float', 2: 'bool', 3: 'enum'}
FORM_EXT = {'json': 'json', 'nbt': 'nbt', 'snbt': 'snbt'}


@dataclass
class Snapshot:
    label: str
    path: Path
    summary: dict
    repo_path: str | None  # folder relative to the repository root when committed, for GitHub links
    items: list = field(default_factory=list)
    blocks: list = field(default_factory=list)
    entity_properties: list = field(default_factory=list)
    entities: list = field(default_factory=list)
    packets: list = field(default_factory=list)
    components: dict = field(default_factory=dict)  # data file -> top-level component keys
    sizes: dict = field(default_factory=dict)  # data file -> [json, nbt, snbt] bytes

    @property
    def version(self):
        return self.summary.get('bds_version') or self.label

    @property
    def slug(self):
        return re.sub(r'[^a-z0-9]+', '-', self.label.lower()).strip('-') or 'snapshot'

    @property
    def key(self):
        return 'bedrock-data-' + ('v-' + self.slug if self.slug in ('explorer',) else self.slug)

    @property
    def url(self):
        return f'{DATA_URL}/{quote(self.label)}/'

    def read(self, relative):
        return json.loads((self.path / relative).read_text(encoding='utf-8'))


def version_key(snapshot):
    numbers = [int(n) for n in re.findall(r'\d+', snapshot.version)]
    return (numbers, snapshot.label)


def is_snapshot(folder):
    summary = folder / 'summary.json'
    if not summary.is_file() or not (folder / 'items.json').is_file():
        return False
    try:
        return TOOL_MARK in json.loads(summary.read_text(encoding='utf-8')).get('tool', '')
    except (ValueError, AttributeError):
        return False


def find_snapshots(root, folders):
    """Snapshots in each folder (or the folder itself), newest Bedrock version first. Labels are unique."""
    found, labels = [], set()
    for folder in folders:
        folder = folder.resolve()
        if not folder.is_dir():
            continue
        candidates = [folder] if is_snapshot(folder) else sorted(p for p in folder.iterdir() if p.is_dir() and is_snapshot(p))
        for path in candidates:
            if path.name in labels:
                print(f'bds_data: skipping {path}: another snapshot is already called {path.name}')
                continue
            labels.add(path.name)
            try:
                repo_path = path.relative_to(root).as_posix()
            except ValueError:
                repo_path = None
            found.append(load(Snapshot(path.name, path, json.loads((path / 'summary.json').read_text(encoding='utf-8')), repo_path)))
    return sorted(found, key=version_key, reverse=True)


def with_data(s):
    return sum(1 for i in s.items if i.get('file'))


def size_of(path):
    return path.stat().st_size if path.is_file() else 0


def load(s):
    formats = s.summary.get('formats') or ['json']
    def note(file):
        s.sizes[file] = [size_of(s.path / form / f'{file}.{FORM_EXT[form]}') if form in formats else 0 for form in ('json', 'nbt', 'snbt')]
        data = s.path / 'json' / f'{file}.json'
        if data.is_file():
            value = json.loads(data.read_text(encoding='utf-8'))
            s.components[file] = sorted(value.get('components', {})) if isinstance(value, dict) else []
    s.items = s.read('items.json')
    for item in s.items:
        if item.get('file'):
            note(item['file'])
    s.blocks = s.read('blocks.json') if (s.path / 'blocks.json').is_file() else []
    for block in s.blocks:
        note(block['file'])
    s.entity_properties = s.read('entity_properties.json') if (s.path / 'entity_properties.json').is_file() else []
    for entry in s.entity_properties:
        note(entry['file'])
    identifiers = s.path / 'json/entities/identifiers.json'
    s.entities = json.loads(identifiers.read_text(encoding='utf-8')).get('idlist', []) if identifiers.is_file() else []
    if identifiers.is_file():
        note('entities/identifiers')
    known = {entity.get('id') for entity in s.entities}
    s.entities += [{'id': e['name'], 'rid': None, 'hasspawnegg': None, 'summonable': None, 'bid': ''} for e in s.entity_properties if e['name'] not in known]
    s.entities.sort(key=lambda e: e.get('id', ''))
    for name in s.summary.get('packets', []):
        path = s.path / 'json/packets' / f'{name}.json'
        if not path.is_file():
            continue
        value = json.loads(path.read_text(encoding='utf-8'))
        counts = [(key, len(v)) for key, v in value.items() if isinstance(v, (list, dict))] if isinstance(value, dict) else []
        s.packets.append({'name': name, 'bytes': path.stat().st_size, 'counts': counts})
    s.packets.sort(key=lambda p: p['name'])
    return s


def explorer_index(s, repo, ref):
    props = {e['name']: e['file'] for e in s.entity_properties}
    counts = lambda p: ' · '.join(f'{key} {n:,}' for key, n in p['counts'] if n)
    documents = [[name, path, size_of(s.path / path), description] for name, path, description in INDEX_FILES if (s.path / path).is_file()]
    if (s.path / 'json/entities/identifiers.json').is_file():
        documents.append(['entity identifiers', 'json/entities/identifiers.json', size_of(s.path / 'json/entities/identifiers.json'), 'The entity list (idlist) as the AvailableActorIdentifiers packet sent it'])
    return {
        'label': s.label,
        'version': s.version,
        'source': f'{repo}/blob/{ref}/{s.repo_path}/' if s.repo_path else None,
        'summary': s.summary,
        'formats': s.summary.get('formats') or ['json'],
        'items': [[i['name'], i.get('runtime_id'), i.get('version'), int(bool(i.get('component_based'))), i.get('file', ''), ' '.join(s.components.get(i.get('file', ''), []))] for i in s.items],
        'blocks': [[b['name'], b['file'], ' '.join(s.components.get(b['file'], []))] for b in s.blocks],
        'entities': [[e.get('id', ''), e.get('rid'), e.get('hasspawnegg'), e.get('summonable'), e.get('bid', ''), props.get(e.get('id'), '')] for e in s.entities],
        'packets': [[p['name'], p['bytes'], counts(p), PACKETS.get(p['name'], '')] for p in s.packets],
        'documents': documents,
        'sizes': s.sizes,
    }


def publish(snapshots, out, repo, ref):
    """Copy every snapshot to dist/data/bds/<label>/ and write its explorer.json."""
    target = out / DATA_URL
    shutil.rmtree(target, ignore_errors=True)
    target.mkdir(parents=True)
    for s in snapshots:
        shutil.copytree(s.path, target / s.label)
        (target / s.label / 'explorer.json').write_text(json.dumps(explorer_index(s, repo, ref), separators=(',', ':'), ensure_ascii=False), encoding='utf-8')
    (target / 'versions.json').write_text(json.dumps([{'label': s.label, 'version': s.version, 'protocol': s.summary.get('protocol'), 'protocol_version': s.summary.get('protocol_version'), 'fetched_at': s.summary.get('fetched_at'), 'page': s.key + '.html'} for s in snapshots], indent=1), encoding='utf-8')


# Pages --------------------------------------------------------------------------------------------------

def cell(value):
    return str(value).replace('|', '\\|').replace('\n', ' ')


def explorer_link(s, kind=None, entry=None):
    query = {'v': s.label}
    if kind:
        query['kind'] = kind
    if entry:
        query['id'] = entry
    return f'{EXPLORER}.html?{urlencode(query)}'


def human(n):
    return f'{n / 1048576:.1f} MB' if n >= 1048576 else f'{n / 1024:.0f} KB' if n >= 1024 else f'{n} B'


def wrappers(api):
    """Native component name -> (kind, Customies key) from the exported wrapper API."""
    found = {}
    for kind in ('item', 'block'):
        for key, entry in api[kind].items():
            found[(kind, entry['name'])] = key
    return found


def component_table(s, kind, rows, api_map):
    usage = {}
    for name, file in rows:
        for component in s.components.get(file, []):
            usage.setdefault(component, []).append(name)
    if not usage:
        return 'BDS sent no component data for this kind.\n'
    lines = ['| Component | ' + ('Items' if kind == 'item' else 'Blocks') + ' | Customies wrapper | Examples |', '| --- | --- | --- | --- |']
    for component, names in sorted(usage.items(), key=lambda kv: (-len(kv[1]), kv[0])):
        key = api_map.get((kind, component))
        if key:
            wrapper = f'[`{key}`]({kind}-component-{key}.html)'
        elif component in ('item_properties', 'item_tags'):
            wrapper = 'Written by Customies (`CustomiesItemFactory`)'
        else:
            wrapper = 'Not wrapped'
        examples = ', '.join(f'[`{n.split(":", 1)[-1]}`]({explorer_link(s, kind + "s", n)})' for n in names[:3])
        lines.append(f'| `{component}` | {len(names)} | {wrapper} | {examples}{" …" if len(names) > 3 else ""} |')
    return '\n'.join(lines) + '\n'


def facts(s):
    m = s.summary
    values = [f'BDS {s.version}', f'Protocol {m.get("protocol")} ({m.get("protocol_version")})', f'Fetched {str(m.get("fetched_at", ""))[:10]}',
              f'Transport {m.get("transport")}', 'Hashed block IDs' if m.get('block_network_ids_are_hashes') else 'Block ID offsets',
              f'NBT {m.get("nbt_encoding")}-endian' if m.get('nbt_encoding') in ('little', 'big') else f'NBT {m.get("nbt_encoding")}',
              'Signed in' if m.get('signed_in') else 'No sign-in']
    if m.get('experiments'):
        values.append('Experiments: ' + ', '.join(map(str, m['experiments'])))
    return '<div class="quick-facts">' + ''.join(f'<span>{v}</span>' for v in values) + '</div>'


def contents_table(s):
    c = s.summary.get('counts', {})
    with_props = sum(1 for e in s.entities if any(p['name'] == e.get('id') for p in s.entity_properties))
    rows = [
        ('Items', f'{c.get("items", len(s.items)):,} ({c.get("items_with_data", with_data(s)):,} with component data)', 'items.json, items/', explorer_link(s, 'items')),
        ('Blocks', f'{c.get("blocks", len(s.blocks)):,} data-driven block definitions', 'blocks.json, blocks/', explorer_link(s, 'blocks')),
        ('Entities', f'{c.get("entities", len(s.entities)):,} identifiers, {with_props} with properties', 'entities/identifiers, entity_properties.json, entities/properties/', explorer_link(s, 'entities')),
        ('Packets', f'{len(s.packets)} content packets', 'json/packets/', explorer_link(s, 'packets')),
        ('Snapshot files', f'{len(INDEX_FILES)} index files', 'summary.json, start_game.json, …', explorer_link(s, 'files')),
    ]
    out = ['| Data | What BDS sent | Files | Browse |', '| --- | --- | --- | --- |']
    out += [f'| {a} | {b} | `{cell(c_)}` | [Open in the explorer →]({d}) |' for a, b, c_, d in rows]
    return '\n'.join(out) + '\n'


def snippet(s):
    """The first vanilla component of a sample item in SNBT and JSON."""
    item = next((i for i in s.items if i['name'] == 'minecraft:apple' and i.get('file')), None) or next((i for i in s.items if i.get('file')), None)
    if not item:
        return None
    file = item['file']
    value = s.read(f'json/{file}.json')
    candidates = {k: v for k, v in value.get('components', {}).items() if k.startswith('minecraft:') and isinstance(v, dict) and v}
    component = 'minecraft:food' if 'minecraft:food' in candidates else max(candidates, key=lambda k: len(candidates[k]), default=None)
    snbt_path = s.path / 'snbt' / f'{file}.snbt'
    if not component or not snbt_path.is_file():
        return None
    lines = snbt_path.read_text(encoding='utf-8').splitlines()
    start = next((n for n, line in enumerate(lines) if line.lstrip().startswith(f'"{component}": {{')), None)
    if start is None:
        return None
    indent = len(lines[start]) - len(lines[start].lstrip())
    end = next((n for n in range(start + 1, len(lines)) if len(lines[n]) - len(lines[n].lstrip()) == indent and lines[n].lstrip().startswith('}')), start)
    snbt = '\n'.join(line[indent:] for line in lines[start:end + 1])
    json_text = f'"{component}": ' + json.dumps(value['components'][component], indent=2, ensure_ascii=False)
    return item['name'], file, component, snbt, json_text


def overview_page(snapshots, repo, ref):
    newest = snapshots[0] if snapshots else None
    text = '''The Bedrock data section publishes what a vanilla Bedrock Dedicated Server (BDS) sends to a client
while it joins: every item's components, the data-driven block definitions, the entity list and entity
properties, recipes, the creative inventory, biomes and more. The files are written by
[tools/fetch-data](''' + f'{repo}/blob/{ref}/tools/fetch-data/README.md' + ''') and committed to
[`tools/fetch-data/mc-versions`](''' + f'{repo}/tree/{ref}/tools/fetch-data/mc-versions' + '''); this site copies
them unchanged. Use them to see exactly what vanilla sends for a component before you configure the
matching Customies wrapper, and to compare Bedrock versions.

'''
    if not newest:
        return text + 'No snapshot is committed yet. [Add one](#add-a-bedrock-version).\n' + ADD_VERSION
    text += f'<p><a class="button primary" href="{explorer_link(newest)}">Open the explorer →</a> <a class="button secondary" href="{newest.key}.html">BDS {newest.version} summary</a></p>\n\n'
    text += '## Snapshots\n\n| Snapshot | Protocol | Fetched | Contents | Browse |\n| --- | --- | --- | --- | --- |\n'
    for i, s in enumerate(snapshots):
        c = s.summary.get('counts', {})
        changes = f' · [Changes]({s.key}.html#{CHANGES})' if i + 1 < len(snapshots) else ''
        files = sum(1 for p in s.path.rglob('*') if p.is_file())
        source = f' · [GitHub]({repo}/tree/{ref}/{s.repo_path})' if s.repo_path else ''
        text += (f'| [BDS {s.version}]({s.key}.html) | {s.summary.get("protocol")} ({s.summary.get("protocol_version")}) | {str(s.summary.get("fetched_at", ""))[:10]} '
                 f'| {c.get("items", len(s.items)):,} items ({c.get("items_with_data", with_data(s)):,} with data), {c.get("blocks", len(s.blocks)):,} blocks, '
                 f'{c.get("entities", len(s.entities)):,} entities, {len(s.packets)} packets; {files:,} files | [Explorer]({explorer_link(s)}){changes}{source} |\n')
    text += '''
## What a snapshot holds

| Folder or file | Contents |
| --- | --- |
| `json/` | The NBT values as JSON, laid out like behavior-pack JSON, with Molang kept readable |
| `nbt/` | Binary NBT exactly as the server sent it, little-endian (Bedrock's file format) |
| `snbt/` | NBT as text with the type of every value: `nutrition: 4, // Int`. It reads back to the identical NBT |
| `json/packets/` | Recipes, creative content, biomes, voxel shapes, commands, cameras, trims and jigsaw structures, as JSON only |
| `summary.json`, `items.json`, `blocks.json`, `entity_properties.json`, `start_game.json` | The index files: source and counts, every item with its runtime ID, every block and entity property file, and the StartGame packet |

JSON cannot tell Byte, Short and Int apart; the SNBT form keeps every type. To edit a value and write it
back exactly, edit the `.snbt` file and convert it with `composer nbt:convert`.
'''
    sample = snippet(newest)
    if sample:
        name, file, component, snbt, json_text = sample
        text += f'''
## Read the three forms

`{component}` of `{name}` from BDS {newest.version}, as SNBT and as JSON. The SNBT comment after each value
names its NBT tag type.

```text
{snbt}
```

```json
{json_text}
```

[Open `{name}` in the explorer]({explorer_link(newest, 'items', name)}) to see the whole file, or download it as
[JSON]({newest.url}json/{quote(file)}.json), [NBT]({newest.url}nbt/{quote(file)}.nbt) or [SNBT]({newest.url}snbt/{quote(file)}.snbt).
'''
    text += '''
## Use the data with Customies

- **Before wrapping a component:** open the vanilla item or block that uses it and copy its field names
  and value types. The version pages list every component BDS sent with the Customies wrapper that
  writes it.
- **Check your own server:** run `composer bds:fetch -- --address 127.0.0.1:19132 --label my-server --namespace customies`
  against your Axolotl server with Customies. It writes the same layout for your custom items and blocks,
  so you can `diff -r` your definitions against a vanilla one of the same kind.
- **Compare Bedrock versions:** each version page lists what changed since the snapshot before it:
  added and removed items, blocks, entities and components, changed definitions, packet list sizes and
  game rules. `diff -r tools/fetch-data/mc-versions/OLD tools/fetch-data/mc-versions/NEW` shows every
  changed value file by file.
''' + ADD_VERSION
    return text


ADD_VERSION = '''
## Add a Bedrock version

Run these from the repository root. Setup downloads BDS (Mojang's software, which stays git-ignored) and
asks you to accept the Minecraft EULA; fetch starts it, logs in, saves the data and stops it.

```bash
composer bds:setup -- --accept-eula --version latest
```

```bash
composer bds:fetch -- --out tools/fetch-data/mc-versions --label VERSION
```

Use the BDS version as `VERSION` (for example `1.26.70.3`), then commit the new folder. The site lists
every folder in `tools/fetch-data/mc-versions` that the tool wrote, newest version first, with no other
change. A fetch replaces an existing folder only if the tool wrote it. To preview other snapshots
locally without committing them, build with `python website/build.py --bds-data tools/fetch-data/data`.
'''


# Comparison with the previous snapshot -------------------------------------------------------------------

CHANGES = 'changes-since-the-previous-snapshot'
# StartGame values that belong to the BDS test world or the session, not to the game's content.
WORLD_FIELDS = {'WorldName', 'LevelID', 'WorldSeed', 'WorldSpawn', 'PlayerPosition', 'Pitch', 'Yaw', 'EntityUniqueID', 'EntityRuntimeID', 'Time', 'DayCycleLockTime'}


def short(value, limit=48):
    """The value as compact JSON when it is short enough to show in a table, else None."""
    text = json.dumps(value, ensure_ascii=False, separators=(',', ':'))
    return text if len(text) <= limit else None


def json_changes(old, new, path=''):
    """Describe where two JSON values differ, one string per added, removed or changed path."""
    if isinstance(old, dict) and isinstance(new, dict):
        found = []
        for key in sorted(set(old) | set(new)):
            where = f'{path}.{key}' if path else key
            if key not in old:
                found.append(f'`{where}` added' + (f' (`{short(new[key])}`)' if short(new[key]) else ''))
            elif key not in new:
                found.append(f'`{where}` removed' + (f' (was `{short(old[key])}`)' if short(old[key]) else ''))
            else:
                found += json_changes(old[key], new[key], where)
        return found
    # Python counts 1, 1.0 and true as equal; JSON does not, so equal values are also compared as JSON text.
    if old == new and json.dumps(old, sort_keys=True) == json.dumps(new, sort_keys=True):
        return []
    scalar = (str, int, float, bool)
    if isinstance(old, list) and isinstance(new, list) and all(isinstance(v, scalar) for v in old + new) and (old or new):
        # Compare as multisets keyed by type too, so a dropped duplicate or 1 becoming true counts as a change.
        before, after = Counter((type(v).__name__, v) for v in old), Counter((type(v).__name__, v) for v in new)
        added = [v for _, v in (after - before).elements()]
        removed = [v for _, v in (before - after).elements()]
        if added or removed:
            listed = lambda values: ', '.join(f'`{json.dumps(v, ensure_ascii=False)}`' for v in values[:8]) + (f' and {len(values) - 8:,} more' if len(values) > 8 else '')
            return [f'`{path}`: ' + '; '.join(part for part in (added and 'added ' + listed(added), removed and 'removed ' + listed(removed)) if part)]
        return [f'`{path}`: same values in another order']
    if isinstance(old, list) and isinstance(new, list) and len(old) == len(new):
        return [change for i, (a, b) in enumerate(zip(old, new)) for change in json_changes(a, b, f'{path}[{i}]')]
    a, b = short(old), short(new)
    where = f'`{path}`' if path else 'the value'
    if a and b:
        return [f'{where}: `{a}` → `{b}`']
    if isinstance(old, list) and isinstance(new, list):
        return [f'{where}: {len(old):,} → {len(new):,} entries']
    return [f'{where} changed']


def compare_entries(older, newer, entries):
    """Added, removed and changed names of items, blocks or entity property sets; changed as (name, changes)."""
    old = {e['name']: e for e in getattr(older, entries)}
    new = {e['name']: e for e in getattr(newer, entries)}
    changed = []
    for name in sorted(set(old) & set(new)):
        a, b = old[name].get('file'), new[name].get('file')
        if a and b:
            if not ((older.path / 'json' / f'{a}.json').is_file() and (newer.path / 'json' / f'{b}.json').is_file()):
                continue  # A snapshot fetched without the JSON form (--formats nbt) cannot be compared value by value
            found = json_changes(older.read(f'json/{a}.json'), newer.read(f'json/{b}.json'))
        else:
            found = ['component data added'] if b else ['component data removed'] if a else []
        if found:
            changed.append((name, found))
    return sorted(set(new) - set(old)), sorted(set(old) - set(new)), changed


def component_users(s, entries):
    used = {}
    for e in getattr(s, entries):
        for component in s.components.get(e.get('file', ''), []):
            used.setdefault(component, []).append(e['name'])
    return used


def compare(older, newer):
    """Everything that differs between two snapshots, leaving out values of the test world and session."""
    result = {name: compare_entries(older, newer, name) for name in ('items', 'blocks', 'entity_properties')}
    old_ids, new_ids = {e.get('id') for e in older.entities}, {e.get('id') for e in newer.entities}
    result['entities'] = (sorted(new_ids - old_ids), sorted(old_ids - new_ids), [])
    for entries in ('items', 'blocks'):
        a, b = component_users(older, entries), component_users(newer, entries)
        result[entries + '_keys'] = ({k: b[k] for k in sorted(set(b) - set(a))}, {k: a[k] for k in sorted(set(a) - set(b))})
    old_packets = {p['name']: dict(p['counts']) for p in older.packets}
    result['packets'] = []
    for p in newer.packets:
        before = old_packets.get(p['name'])
        if before is None:
            result['packets'].append((p['name'], None, None, None))
            continue
        for key, n in p['counts']:
            if before.get(key, 0) != n:
                result['packets'].append((p['name'], key, before.get(key, 0), n))
    result['packets'] += [(name, None, 'removed', None) for name in sorted(set(old_packets) - {p['name'] for p in newer.packets})]
    games = [s.read('start_game.json') if (s.path / 'start_game.json').is_file() else {} for s in (older, newer)]
    rules = [{r.get('Name'): r for r in g.get('GameRules') or []} for g in games]
    result['rules'] = (
        [(name, rules[1][name].get('Value')) for name in sorted(set(rules[1]) - set(rules[0]))],
        sorted(set(rules[0]) - set(rules[1])),
        [(name, rules[0][name].get('Value'), rules[1][name].get('Value')) for name in sorted(set(rules[0]) & set(rules[1])) if rules[0][name] != rules[1][name]],
    )
    a, b = games
    result['fields'] = (
        sorted(set(b) - set(a)),
        sorted(set(a) - set(b)),
        [(k, json_changes(a[k], b[k], k)) for k in a if k in b and k not in WORLD_FIELDS and k != 'GameRules' and a[k] != b[k]],
    )
    return result


def name_list(s, kind, names, limit=40):
    shown = ', '.join(f'[`{n.removeprefix("minecraft:")}`]({explorer_link(s, kind, n)})' for n in names[:limit])
    return shown + (f', and {len(names) - limit:,} more' if len(names) > limit else '')


def grouped_changes(s, kind, changed):
    """A list of changes, with entries that changed the same way under one bullet."""
    groups = {}
    for name, found in changed:
        groups.setdefault(tuple(found), []).append(name)
    noun = {'items': ('item', 'items'), 'blocks': ('block', 'blocks'), 'entities': ('entity', 'entities')}[kind]
    text = ''
    for found, names in sorted(groups.items(), key=lambda kv: (-len(kv[1]), kv[1][0])):
        text += f'- **{len(names):,} {noun[len(names) != 1]}:** {name_list(s, kind, names, 12)}\n'
        text += ''.join(f'    - {f}\n' for f in found[:6]) + (f'    - and {len(found) - 6:,} more changes\n' if len(found) > 6 else '')
    return text + '\n'


def changes_section(older, newer, api_map):
    c = compare(older, newer)
    text = f'''
## Changes since the previous snapshot

What BDS {newer.version} sends differently from [BDS {older.version}]({older.key}.html). Changed values that
belong to the BDS test world or the session (seed, spawn, time, entity IDs, recipe UUIDs) are left out, and
runtime IDs are not compared, since they shift whenever an item is added: every changed value listed is a
change in the data itself. New and removed StartGame fields are listed whatever they hold. `diff -r tools/fetch-data/mc-versions/{older.label} tools/fetch-data/mc-versions/{newer.label}`
shows the same changes file by file.

| Data | Added | Removed | Changed |
| --- | --- | --- | --- |
'''
    for label, key in (('Items', 'items'), ('Blocks', 'blocks'), ('Entity property sets', 'entity_properties')):
        added, removed, changed = c[key]
        text += f'| {label} | {len(added):,} | {len(removed):,} | {len(changed):,} |\n'
    added, removed, _ = c['entities']
    text += f'| Entities | {len(added):,} | {len(removed):,} | — |\n'
    for label, key in (('Item components', 'items_keys'), ('Block components', 'blocks_keys')):
        added, removed = c[key]
        text += f'| {label} | {len(added):,} | {len(removed):,} | — |\n'
    text += f'| Game rules | {len(c["rules"][0]):,} | {len(c["rules"][1]):,} | {len(c["rules"][2]):,} |\n'
    text += f'| Packet lists | — | — | {len(c["packets"]):,} |\n'
    for title, key, kind in (('Items', 'items', 'items'), ('Blocks', 'blocks', 'blocks'), ('Entities', 'entities', 'entities'), ('Entity properties', 'entity_properties', 'entities')):
        added, removed, changed = c[key]
        if not (added or removed or changed):
            continue
        text += f'\n### {title}\n\n'
        if added:
            text += f'**Added ({len(added):,}):** {name_list(newer, kind, added)}\n\n'
        if removed:
            text += f'**Removed ({len(removed):,}):** {name_list(older, kind, removed)}\n\n'
        if changed:
            text += f'**Changed ({len(changed):,}):**\n\n' + grouped_changes(newer, kind, changed)
    keys = [(kind, label, c[kind + 's_keys']) for kind, label in (('item', 'Item'), ('block', 'Block'))]
    if any(a or r for _, _, (a, r) in keys):
        text += '\n### Components\n\n'
        for kind, label, (added, removed) in keys:
            for change, where, found, s in ((f'BDS {older.version} sent it for no {kind}', 'Now in', added, newer), (f'BDS {newer.version} sends it for no {kind}', 'Was in', removed, older)):
                for component, names in found.items():
                    key = api_map.get((kind, component))
                    wrapper = f'Customies wrapper: [`{key}`]({kind}-component-{key}.html)' if key else 'Customies has no wrapper for it'
                    text += f'- **`{component}`** ({label.lower()} component): {change}. {where} {len(names):,}: {name_list(s, kind + "s", names, 8)}. {wrapper}\n'
        text += '\n'
    if c['packets']:
        text += f'\n### Packets\n\n| Packet | List | BDS {older.version} | BDS {newer.version} | Change |\n| --- | --- | --- | --- | --- |\n'
        for name, key, before, after in c['packets']:
            if key is None:
                new_packet = before is None
                text += f'| `{name}` | — | {"—" if new_packet else "sent"} | {"sent" if new_packet else "—"} | {"new packet" if new_packet else "no longer sent"} |\n'
            else:
                text += f'| [`{name}`]({explorer_link(newer, "packets", name)}) | `{key}` | {before:,} | {after:,} | {after - before:+,} |\n'
    rules_added, rules_removed, rules_changed = c['rules']
    fields_added, fields_removed, fields_changed = c['fields']
    if rules_added or rules_removed or rules_changed or fields_added or fields_removed or fields_changed:
        text += '\n### Start game\n\n'
        for name, value in rules_added:
            text += f'- Game rule `{name}` added, default `{json.dumps(value)}`.\n'
        for name in rules_removed:
            text += f'- Game rule `{name}` removed.\n'
        for name, before, after in rules_changed:
            text += f'- Game rule `{name}`: `{json.dumps(before)}` → `{json.dumps(after)}`.\n'
        for name, found in fields_changed:
            note = ' (a hash of every block state, so it changes whenever blocks do)' if name == 'ServerBlockStateChecksum' else ''
            text += '- ' + '; '.join(found) + note + '.\n'
        if fields_added:
            text += '- New fields: ' + ', '.join(f'`{f}`' for f in fields_added) + '. A field can also be new because the newer snapshot was fetched with a newer gophertunnel that reads it.\n'
        if fields_removed:
            text += '- Fields no longer in the snapshot: ' + ', '.join(f'`{f}`' for f in fields_removed) + '.\n'
    return text


def version_page(s, api, repo, ref, older=None):
    api_map = wrappers(api)
    text = facts(s) + '\n\n'
    text += f'<p><a class="button primary" href="{explorer_link(s)}">Browse every file →</a>' + (f' <a class="button secondary" href="{repo}/tree/{ref}/{s.repo_path}">Files on GitHub ↗</a>' if s.repo_path else '') + '</p>\n\n'
    text += '## Contents\n\n' + contents_table(s)
    text += f'\nNamespaces: ' + ', '.join(f'`{ns}` ({v.get("items", 0):,} items, {v.get("blocks", 0):,} blocks)' for ns, v in sorted(s.summary.get('namespaces', {}).items())) + '.\n'
    text += f'''
## Item components

The components BDS sent for its {with_data(s):,} items with component data, how many items use each,
and the Customies wrapper that writes it. Items without component data are defined by the client.

''' + component_table(s, 'item', [(i['name'], i['file']) for i in s.items if i.get('file')], api_map)
    text += '''
## Block components

Vanilla blocks with data-driven definitions. Most vanilla blocks are still defined by the client, so this
list holds only the blocks BDS describes over the network.

''' + component_table(s, 'block', [(b['name'], b['file']) for b in s.blocks], api_map)
    if s.entity_properties:
        text += '\n## Entity properties\n\n| Entity | Property | Type | Values |\n| --- | --- | --- | --- |\n'
        for entry in sorted(s.entity_properties, key=lambda e: e['name']):
            value = s.read(f'json/{entry["file"]}.json')
            for prop in value.get('properties', []):
                kind = PROPERTY_TYPES.get(prop.get('type'), str(prop.get('type')))
                values = ', '.join(f'`{v}`' for v in prop.get('enum', [])) if 'enum' in prop else (f'{prop.get("min")} to {prop.get("max")}' if 'min' in prop else '')
                text += f'| [`{entry["name"]}`]({explorer_link(s, "entities", entry["name"])}) | `{prop.get("name")}` | {kind} | {values} |\n'
    if s.packets:
        text += '\n## Packets\n\n| Packet | Contents | Size | Browse |\n| --- | --- | --- | --- |\n'
        for p in s.packets:
            counts = ', '.join(f'{key} {n:,}' for key, n in p['counts'] if n) or '—'
            text += f'| `{p["name"]}` | {PACKETS.get(p["name"], "")}. {counts} | {human(p["bytes"])} | [explore]({explorer_link(s, "packets", p["name"])}) · [JSON]({s.url}json/packets/{p["name"]}.json) |\n'
    start = s.path / 'start_game.json'
    if start.is_file():
        game = s.read('start_game.json')
        text += f'\n## Start game\n\nThe StartGame packet BDS sent to the tool. The world and spawn values come from the BDS test world. [Open start_game.json]({explorer_link(s, "files", "start_game")}) for every nested value.\n\n<details><summary>Fields of the StartGame packet (' + str(len(game)) + ')</summary>\n\n| Field | Value |\n| --- | --- |\n'
        for key, value in game.items():
            if isinstance(value, (list, dict)):
                shown = f'{len(value)} entries' if value else 'empty'
            else:
                shown = f'`{json.dumps(value)}`'
            text += f'| `{key}` | {shown} |\n'
        text += '\n</details>\n'
        rules = game.get('GameRules') or []
        if rules:
            text += '\n<details><summary>Default game rules (' + str(len(rules)) + ')</summary>\n\n| Game rule | Value | Players can change |\n| --- | --- | --- |\n'
            text += ''.join(f'| `{r.get("Name")}` | `{json.dumps(r.get("Value"))}` | {"yes" if r.get("CanBeModifiedByPlayer") else "no"} |\n' for r in rules)
            text += '\n</details>\n'
    if older:
        text += changes_section(older, s, api_map)
    text += '\n## Download\n\n| File | Size |\n| --- | --- |\n'
    for name, path, description in INDEX_FILES:
        if (s.path / path).is_file():
            text += f'| [`{path}`]({s.url}{path}) · {description} | {human(size_of(s.path / path))} |\n'
    text += f'\nThe snapshot holds {sum(1 for p in s.path.rglob("*") if p.is_file()):,} files ({human(sum(p.stat().st_size for p in s.path.rglob("*") if p.is_file()))}). Every file opens in the [explorer]({explorer_link(s)}) and can be downloaded from there.\n'
    return text


def explorer_body(snapshots, esc):
    if not snapshots:
        return '<p>No snapshot is committed yet. See <a href="bedrock-data.html#add-a-bedrock-version">Add a Bedrock version</a>.</p>'
    newest = snapshots[0]
    options = ''.join(f'<option value="{esc(s.label)}">BDS {esc(s.version)} · protocol {esc(s.summary.get("protocol"))}</option>' for s in snapshots)
    kinds = [('items', 'Items'), ('blocks', 'Blocks'), ('entities', 'Entities'), ('packets', 'Packets'), ('files', 'Snapshot files')]
    buttons = ''.join(f'<button type="button" data-kind="{k}" aria-pressed="{str(k == "items").lower()}">{label} <small data-count="{k}"></small></button>' for k, label in kinds)
    fallback = ''.join(f'<li><a href="{esc(newest.url + path)}">{esc(path)}</a></li>' for _, path, _ in INDEX_FILES if (newest.path / path).is_file())
    return f'''<p>Browse every file of a snapshot. Choose an item, block, entity, packet or index file to read it as a collapsible tree, as the JSON file, as SNBT with the type of every value, or as the bytes of the NBT file, and download any form. Everything is loaded from this site; nothing is sent anywhere.</p>
<div class="bds-explorer" data-bds-explorer data-base="{DATA_URL}/">
<div class="bds-toolbar"><label>Snapshot<select data-bds-version>{options}</select></label><label class="bds-filter">Filter<input type="search" data-bds-filter placeholder="Name or component, e.g. food" autocomplete="off"></label><label class="bds-check"><input type="checkbox" data-bds-with-data checked> Only items with component data</label></div>
<div class="bds-kinds" role="group" aria-label="What to browse">{buttons}</div>
<p class="bds-status" role="status" data-bds-status>Loading the snapshot…</p>
<div class="bds-panes"><nav class="bds-list-pane" aria-label="Entries"><ul class="bds-list" data-bds-list></ul><button type="button" class="button secondary bds-more" data-bds-more hidden>Show all</button></nav>
<section class="bds-viewer" data-bds-viewer aria-label="File viewer"><p class="bds-empty">Choose an entry to see the data BDS sent.</p></section></div>
</div>
<noscript><p>The explorer needs JavaScript. The index files of BDS {esc(newest.version)} can be opened directly:</p><ul>{fallback}</ul></noscript>'''


def build(snapshots, *, api, repo, ref, esc):
    """Page tuples (key, title, category, description, markdown or None, html or None) and search records."""
    pages = [(OVERVIEW, 'Bedrock data', 'Bedrock data', 'What vanilla Bedrock Dedicated Server sends: items, blocks, entities and packets as JSON, NBT and SNBT.', overview_page(snapshots, repo, ref), None)]
    if snapshots:
        pages.append((EXPLORER, 'Data explorer', 'Bedrock data', 'Open every file of a BDS snapshot as a tree, JSON, typed SNBT or NBT bytes.', None, explorer_body(snapshots, esc)))
    for i, s in enumerate(snapshots):
        c = s.summary.get('counts', {})
        pages.append((s.key, f'BDS {s.version}', 'Snapshots', f'Protocol {s.summary.get("protocol")}: {c.get("items", len(s.items)):,} items, {c.get("blocks", len(s.blocks)):,} blocks, {c.get("entities", len(s.entities)):,} entities and {len(s.packets)} packets.', version_page(s, api, repo, ref, snapshots[i + 1] if i + 1 < len(snapshots) else None), None))
    search = []
    if snapshots:
        s = snapshots[0]
        tag = f'BDS {s.version}'
        for item in s.items:
            if item.get('file'):
                search.append({'title': f'{item["name"]} · item data', 'url': explorer_link(s, 'items', item['name']), 'text': f'{tag} item {item["name"]} runtime ID {item.get("runtime_id")} components ' + ' '.join(s.components.get(item['file'], []))})
        for block in s.blocks:
            search.append({'title': f'{block["name"]} · block definition', 'url': explorer_link(s, 'blocks', block['name']), 'text': f'{tag} block {block["name"]} components ' + ' '.join(s.components.get(block['file'], []))})
        for entry in s.entity_properties:
            search.append({'title': f'{entry["name"]} · entity properties', 'url': explorer_link(s, 'entities', entry['name']), 'text': f'{tag} entity {entry["name"]} properties'})
        if len(snapshots) > 1:
            c = compare(snapshots[1], s)
            names = c['items'][0] + c['blocks'][0] + c['entities'][0] + list(c['blocks_keys'][0]) + list(c['items_keys'][0]) + [r for r, _ in c['rules'][0]]
            search.append({'title': f'BDS {s.version} · changes since {snapshots[1].version}', 'url': f'{s.key}.html#{CHANGES}', 'text': f'{tag} changes added removed changed compare diff ' + ' '.join(names)})
        for packet in s.packets:
            search.append({'title': f'{packet["name"]} · packet', 'url': explorer_link(s, 'packets', packet['name']), 'text': f'{tag} packet {packet["name"]} ' + PACKETS.get(packet['name'], '')})
    return pages, search
