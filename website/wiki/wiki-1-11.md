<!-- title: 1.11.0: Hashed block IDs and texture fixes | description: Customies 1.11.0 supports Axolotl 5.52.0 hashed block network IDs, prepares for Bedrock 1.26.70, fixes Showcase textures and adds a model texture checker. -->
Customies 1.11.0 (2026-12-03) makes custom blocks work on Axolotl 5.52.0 with
`network.block-network-ids-are-hashes` enabled, adds version-gated Bedrock 1.26.70 fields, fixes
stretched and flickering textures in the Showcase pack, and publishes a browser tool that finds the
same texture problems in any `.geo.json` model. The work was done on the 1.11.0 working branch
(commits `8fa5053` to `8540d64`) and is part of `feat/ai-made`.

## Summary

| Commit | Change |
| --- | --- |
| `8fa5053` | Hashed block network IDs in `BlockPalette`; `RuntimeCompatibility::blockNetworkIdMode()`; `tests/hashed-ids.php` |
| `67647e1` | Showcase 1.6.0: position-based UVs, z-fighting removed, flower planes, gear UVs; `verify_assets.py` texture checks |
| `e90b9f7` | `collision_box_shape` gate and `CollisionBoxComponent::getValueFor()`; `ItemVisualComponent` material flags; `ProjectileComponent::NO_CRITICAL_HITS`; protocol 2259 profile; CI host matrix |
| `a234a79` | Showcase gear and armor no longer z-fight; gear models in the coplanar check |
| `c8e13e0` | `tests/restart-server.py --hashed-ids`; the probe checks every async worker; probe split into one class per file |
| `8540d64` | Model texture checker page and `checkModel()`/`faceUv()` in `website/authoring-lib.js`; 1.11.0 documentation |

The target stays Axolotl API 5.51.0 / protocol 2225 (Minecraft 26.60). Existing content needs no
code changes.

## Hashed block network IDs

### Two ways to number block states

The client and the server must agree on a number for every block state; chunks and block updates
carry only that number. Bedrock has two schemes, chosen by the server in `StartGamePacket`
(`$blockNetworkIdsAreHashes`):

| Scheme | Network ID of a state | Effect of adding a custom block |
| --- | --- | --- |
| Offsets (default) | Its position in the palette. Block names are sorted by the FNV-1 64-bit hash of the name; states of one block stay together | Every state that sorts after the new block moves up |
| Hashes | FNV-1a 32-bit hash of the little-endian NBT `{name, states}` with states sorted by name, read as a signed 32-bit integer; `minecraft:unknown` is -2 | Nothing moves; the client computes the same hash for the custom state itself |

Axolotl 5.52.0 added the hashed scheme as an option. It is off by default:

```yaml
network:
  #Use canonical block state hashes for network block IDs instead of sequential palette offsets.
  #Leave this disabled unless block hash IDs are required by your setup.
  block-network-ids-are-hashes: false
```

With the option on, `Server::__construct()` replaces the type converter before plugins load
(`TypeConverter::setInstance(new TypeConverter($this->useBlockNetworkIdsHashes()))`) and adds an async
worker start hook that submits `TypeConverterSetupTask(true)`, so worker threads, which encode chunks,
use the same scheme. The dictionary reports the mode through `useBlockNetworkIdsHashes()`, and each
`BlockStateDictionaryEntry` gains `getNetworkIdHash()`.

### What was wrong

Up to 1.10.0, `BlockPalette` always renumbered the palette as offsets when it inserted custom states.
On a hashed host the client then received offsets where it expected hashes: custom blocks, and every
vanilla block sorted after them, showed as the wrong block.

### What Customies does now

`BlockPalette::insertStates()` builds the new dictionary in a private `rebuildWith()`:

1. Group the existing states and the new states by block name and sort the names with
   `BlockPaletteBuilder::sortNames()` (the FNV-1 64 order). Both modes iterate in this order.
2. Assign each state an ID: `self::hashNetworkId($state)` in hashed mode, the next offset otherwise.
3. If an ID is already taken, throw `RuntimeException` before anything is written.
4. Only when every ID is assigned, write the states, the state-data lookup, the fallback state
   (`minecraft:info_update`) and clear the translator's cached network IDs and the
   `idMetaToStateIdLookupCache`.

A hash collision therefore stops registration with both state names and leaves the palette as it
was. Vanilla states keep their hashes, so in hashed mode no vanilla network ID changes when custom
blocks register.

Async workers register custom blocks through the worker start hook that Customies adds on the first
tick (`CustomiesBlockFactory::addWorkerInitHook()`, which submits `AsyncRegisterBlocksTask`). Axolotl's
`TypeConverterSetupTask` hook is added at server start, before it, so a worker switches to hashed mode
and then inserts the custom states with the same code path.

### API

[`src/block/BlockPalette.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/src/block/BlockPalette.php),
`final class BlockPalette` (singleton).

| Member | Signature | Behavior |
| --- | --- | --- |
| `usesHashedNetworkIds` | `public static function usesHashedNetworkIds(?BlockStateDictionary $dictionary = null): bool` | New. True when the dictionary (default: the current type converter's) has `useBlockNetworkIdsHashes()` and it returns true. Hosts before 5.52.0 always give false |
| `hashNetworkId` | `public static function hashNetworkId(BlockStateDictionaryEntry $state): int` | New. Returns `$state->getNetworkIdHash()`. Throws `RuntimeException` "This host does not support hashed block network IDs" when the method does not exist |
| `getStates` | `public function getStates(): array` | All states keyed by network ID (hashes in hashed mode) |
| `getCustomStates` | `public function getCustomStates(): array` | The inserted custom states |
| `insertState` | `public function insertState(CompoundTag $state, int $meta = 0): void` | Inserts one state (`name` and `states` tags required) |
| `insertStates` | `public function insertStates(array $states): void` | `array<array{CompoundTag, int}>`. Throws `RuntimeException` "Block states require name and states tags" or, on a hash collision, "Block state ... has the same network ID hash (<id>) as <name>. Rename the block or one of its states." |

[`src/network/RuntimeCompatibility.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/src/network/RuntimeCompatibility.php):

| Member | Signature | Behavior |
| --- | --- | --- |
| `blockNetworkIdMode` | `public static function blockNetworkIdMode(): string` | New. `'hashed'` or `'offsets'` for the current type converter |
| `describe` | `public static function describe(): array` | New key `block_network_ids` with the mode; also in `Diagnostics::report()` and `tools/doctor.php` |
| `getContractErrors` | `public static function getContractErrors(): array` | New error "Host supports hashed block network IDs but BlockStateDictionaryEntry::getNetworkIdHash() is missing" for a host that has the setting but not the hash method |

### Checking the mode

The mode is decided by the running server's `pocketmine.yml`. Inside the server, a plugin can read
it with `RuntimeCompatibility::blockNetworkIdMode()` or `Diagnostics::report()['block_network_ids']`.

`tools/doctor.php` runs outside a server. In the 1.11.0 release it never read a `pocketmine.yml`, so
it always used the default type converter and reported `"block_network_ids": "offsets"`, even for a
server configured with hashes, and the upgrade note's "check that `tools/doctor.php` reports
`"block_network_ids": "hashed"`" could not be followed. The current `feat/ai-made` code adds a
`--server` option:

```bash
php tools/doctor.php /path/to/axolotl --server=/path/to/server
```

Doctor then reads `network.block-network-ids-are-hashes` from that folder's `pocketmine.yml` and,
when it is set, installs a hashing type converter the way `Server::__construct()` does before
plugins load. The report gains a `server_config` entry with the path and the setting, and
`block_network_ids` reads `hashed`. On a host older than Axolotl 5.52.0 with the setting on, doctor
prints that the host does not support hashed IDs and exits with 1. Without `--server` it still
reports the host default, `offsets`.

## Bedrock 1.26.70 readiness

Axolotl's unreleased `bedrock-1.26.70` branch (protocol 2259, Minecraft 1.26.70) was used to compare
the networked vanilla definitions with 26.60. According to the changelog only the collision fields,
`light_dampening` and the removal of two vibration flags from `vanilla_block_data` differ (this page
re-checked the collision fields only, through `tests/versions.php` and `tests/mc2660.php`). Customies
follows the collision change behind a gate:

| Member | Signature | Behavior |
| --- | --- | --- |
| `BedrockVersion::FEATURES` | `public const FEATURES` | Adds `'collision_box_shape' => '1.26.70'` |
| `CollisionBoxComponent::getValueFor` | `public function getValueFor(string $version): array` | New. The networked value for clients on `$version`: `boxes` and `enabled`, plus `shape` (`""`) and `useVoxelShapes` (`false`, sent as a byte) when `collision_box_shape` is supported |
| `CollisionBoxComponent::getValue` | `public function getValue(): array` | Now returns `getValueFor(BedrockVersion::host())` |
| `ProjectileComponent::NO_CRITICAL_HITS` | `public const NO_CRITICAL_HITS = -1.0;` | Any negative `minimumCriticalPower` disables critical hits. The value is always sent, so the 1.26.70 change of the item format default (0 to -1) does not change existing items |
| `RuntimeCompatibility::getProfile` | `public static function getProfile(int $protocol): string` | Protocol 2259 gives `26.70 (Axolotl bedrock-1.26.70 development branch; codec and fixtures checked, not a release target)` |

`tests/protocol.php` accepts the 1.26.70 `ResourcePackStackPacket`, where the bool
`useVanillaEditorPacks` became an int `editorPackTypes` bitmask.

## ItemVisualComponent material flags

`ItemVisualComponent` builds a `materialInstancesDescription` for the held block item. Up to 1.10.0
each material's `packed_bools` was always `Material::FACE_DIMMING`, so `face_dimming: false` and
`isotropic: true` were ignored. Now:

```php
"packed_bools" => new ByteTag($material->getBitSet() & (Material::FACE_DIMMING | Material::RANDOMIZE_UV_ROTATION))
```

`Material` bits are `FACE_DIMMING` = 1, `RANDOMIZE_UV_ROTATION` = 2 (the `isotropic` argument) and
`SUPPORTS_TEXTURE_VARIATION` = 4. A default material has bit set 5; the held item ignores texture
variation, so it still sends 1. The constructor in
[`ItemVisualComponent.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/src/block/component/ItemVisualComponent.php)
is unchanged:

```php
public function __construct(
	private readonly GeometryComponent $geometry,
	private readonly array $materials = []
)
```

## Showcase texture fixes (Showcase 1.6.0)

The Showcase models are generated by
[`tools/generate_assets.py`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/examples/CustomiesShowcase/tools/generate_assets.py).
Up to 1.5.0 every block face mapped the whole 16×16 texture whatever its size: 1,910 of 2,220 faces
stretched or squashed their texels, and 36 models had coplanar faces that z-fought (flickered as the
camera moved), for example where cable arms overlapped the post.

| Problem | Fix |
| --- | --- |
| Partial faces stretched the full texture | `face_uv(face, origin, size)` gives each face the part of the 16×16 texture where it sits in the block, as Blockbench's relative auto-UV exports it for Bedrock. One texel per 1/16 block; neighbouring cubes continue the pattern; full cubes keep the full texture |
| Coplanar same-facing faces z-fought | `remove_hidden_faces(bones)` drops faces covered by another cube's face in an identically rotated bone; cable arms and the rotor arrow end where the next cube starts; the telescope body starts behind its collar. `assert_no_coplanar_overlap(name, bones)` refuses any model that still has an overlap |
| The glow flower's 0.2-thick boxes smeared a texel column | Crossed zero-thickness planes with one face each (`alpha_test` renders both sides) |
| Held and armor rigs squeezed a 16×16 cell onto every face | One texel per model pixel (`generate_gear.py`) |
| Staff gear, frost blade guard, leggings, boots and chestplate shoulder pads z-fought (`a234a79`) | Cubes meet at edges or differ in depth; the spinning gear's bars differ in depth from the handle at every angle |

Textures are unchanged; only models and the manifest changed (resource pack and Showcase 1.6.0).
The unused prototype helmet geometry and render controller were removed.

[`tests/verify_assets.py`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/examples/CustomiesShowcase/tests/verify_assets.py)
now fails on stretched UVs (`uv_size` must equal the face size), UVs outside the texture, coplanar
overlaps in block and gear models (at the rest pose, respecting rotated ancestor bones) and geometry
texture sizes that differ from the PNG. On the current pack its last line is:

```text
PASS: 2193 block faces and 192 gear faces keep one texel per pixel inside their texture; no coplanar overlaps.
```

On the 1.5.0 pack it stops at the first stretched face:

```text
AssertionError: astral_beacon_0.geo.json: north UV [16, 16] stretches a [10, 16] face
```

## Model texture checker

The [model texture checker](https://hydrogames-dev.github.io/Customies-lotl/tool-model-checker.html)
applies the same rules to any model in the browser. The logic is in
[`website/authoring-lib.js`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/website/authoring-lib.js)
and can be used from Node:

```javascript
const A = require('./website/authoring-lib.js');
A.faceUv(face, origin, size);       // {uv: [u, v], uv_size: [w, h]}
A.checkModel(source, options);      // {report, files, boxes}
```

`faceUv(face, origin, size)` returns the position-based UV of one face (`'north'`, `'south'`,
`'east'`, `'west'`, `'up'` or `'down'`) of a cube with the given origin and size in pixels. Up and down
faces are written flipped, as Blockbench writes them.

`checkModel(source, options = {})` takes the JSON text (or a parsed object) of a `.geo.json` file:

| Option | Default | Meaning |
| --- | --- | --- |
| `mode` | `'block'` | `'block'` for 16×16 block textures, `'entity'` for items, attachables and entities |
| `uv` | `'problems'` | `'problems'` rewrites only faces with a UV finding, `'all'` rewrites every face from its position, `'none'` keeps UVs |
| `duplicates` | `true` | Remove covered duplicate faces and the back faces of flat cubes |
| `zero` | `true` | Remove zero-area faces |
| `buried` | `false` | Also remove faces inside other cubes (helps `alpha_test` and `blend`) |
| `repair` | (on) | `false` reports only |
| `fileName` | `'model.geo.json'` | Name used for the repaired file |

It returns `report` (`mode`, `stats`, `before` and `after` summaries with error, warning and info
counts, `findings`, `remaining`, `changes`), `files` (`model-report.json`, and
`fixed/<name>.geo.json` when something was changed) and `boxes` for the preview. Text input is
parsed with limits of 1024 KiB and 400,000 values; the web page accepts files up to 1 MiB.

Checks include: box UVs outside the texture, zero-area faces, missing `uv_size`, UVs outside the
texture (error), `uv_size` different from the face size (warning in block mode), block faces larger
than 16 pixels (info), flat cubes with both opposite faces (warning), coplanar same-facing faces
(warning when one contains the other, error for a partial overlap), faces inside other cubes (info),
and for block models a size over 30 pixels, parts beyond the allowed range and no overlap with the
base block (errors).

## CI host matrix

`.github/workflows/compatibility.yml` now runs PHP 8.4 against six hosts:

| Matrix entry | Host commit | Notes |
| --- | --- | --- |
| `release-5.51.0` | `f5e6a67` | |
| `release-5.51.3` | `155f720` | |
| `release-5.52.0` | `f104ac0` | `hashed: true` |
| `stable-26.60` | `938ab53` | `hashed: true` |
| `protocol-master-26.60` | `7831952` | with `axolotl-pm/bedrock-protocol` `dev-master#64eae48` |
| `bedrock-1.26.70-preview` | `d520d54` | `experimental: true`, allowed to fail |

Hashed entries also run `tests/restart-server.py --cycles 2 --hashed-ids`; every entry runs
`tests/hashed-ids.php`, which skips on hosts before 5.52.0. The full step list is on
[Tools and tests](wiki-tools.html).

## Tools and tests

| Command | Checks |
| --- | --- |
| `php tests/hashed-ids.php /path/to/host` | New. Prints `SKIP: host has no hashed block network ID support (added in Axolotl 5.52.0)` and exits 0 on older hosts. Otherwise switches to hashed mode and checks the fallback state, 17 custom states against an independently computed client hash, unchanged vanilla IDs, lookups and round trips, a stateless block, that a collision names the hash and leaves the palette unchanged, and the diagnostics mode |
| `php tests/versions.php /path/to/host` | Extended. The 26.60 collision envelope is unchanged; 1.26.70 adds `shape` and `useVoxelShapes` (a byte), also for disabled collision; item visual flags; `NO_CRITICAL_HITS` |
| `python3 tests/restart-server.py /path/to/host --cycles 2 --hashed-ids` | Real 5.52.0 servers with hashed IDs; every async worker must translate the placed custom block to the main thread's network ID. Uses port 19265 |
| `python3 examples/CustomiesShowcase/tests/verify_assets.py` | Texture rules above |
| `node website/authoring.test.cjs` | Includes the model checker |

`tests/hashed-ids.php` passed on Axolotl 5.52.0 and stable 5.51.4 (both have the option) and skipped
on 5.51.3 and the 2259 branch, which lacks hashed IDs.

The restart probe moved from `tests/restart-server-probe.php` to `tests/restart-probe/`
(`RestartProbe.php`, `ProbeBlock.php`, `WorkerNetworkIdProbe.php`). Async workers autoload the block
class when they register custom blocks, so it must be in its own file. The old single-file probe
never started a worker and did not notice. `WorkerNetworkIdProbe` is an `AsyncTask` that returns the
worker's `internalIdToNetworkId()` for the placed state and `BlockPalette::usesHashedNetworkIds()`; the
probe submits it to every worker and logs `RESTART PASS <cycle>: ... hashed network IDs on every async
worker` (or `offset`).

## Worked examples

### Hashed and offset IDs side by side

This script ran with PHP 8.4 against Axolotl 5.52.0 and the `feat/ai-made` sources, using the
bootstrap from the [1.9.1 example](wiki-1-9-1.html#worked-example). With the argument `hashed` it does
what the server does when `pocketmine.yml` enables hashes, as `tests/hashed-ids.php` does.

```php
if($hashedMode){
	// What Server::__construct() does when pocketmine.yml has network.block-network-ids-are-hashes: true.
	TypeConverter::setInstance(new TypeConverter(true));
}
$translator = TypeConverter::getInstance()->getBlockTranslator();
show('BlockPalette::usesHashedNetworkIds()', BlockPalette::usesHashedNetworkIds());
show('RuntimeCompatibility::blockNetworkIdMode()', RuntimeCompatibility::blockNetworkIdMode());

$vanilla = VanillaBlocks::getAll();
$before = [];
foreach($vanilla as $block){ $before[$block->getStateId()] = $translator->internalIdToNetworkId($block->getStateId()); }

final class DemoLamp extends TraitBlock {
	public function __construct(int $id){
		$this->addTrait(PlacementDirectionTrait::cardinal());
		parent::__construct(new BlockIdentifier($id), 'Demo lamp', new BlockTypeInfo(BlockBreakInfo::instant()));
	}
}
$id = BlockTypeIds::newId();
CustomiesBlockFactory::getInstance()->registerBlock(static fn() => new DemoLamp($id), 'demo:lamp');
$moved = 0;
foreach($vanilla as $block){ if($translator->internalIdToNetworkId($block->getStateId()) !== $before[$block->getStateId()]){ ++$moved; } }
show('vanilla blocks whose network ID moved', $moved . ' of ' . count($vanilla));

$lamp = CustomiesBlockFactory::getInstance()->get('demo:lamp');
$lamp->getState(PlacementDirectionTrait::CARDINAL_DIRECTION)->setCurrentValue('east');
$networkId = $translator->internalIdToNetworkId($lamp->getStateId());
show('demo:lamp (east) network ID', $networkId);

// The client's computation, written out: FNV-1a 32-bit over little-endian NBT {name, states (sorted)}.
$nbt = CompoundTag::create()->setString(BlockStateData::TAG_NAME, 'demo:lamp')
	->setTag(BlockStateData::TAG_STATES, CompoundTag::create()->setTag(PlacementDirectionTrait::CARDINAL_DIRECTION, new StringTag('east')));
$clientHash = Binary::readInt(hash('fnv1a32', (new LittleEndianNbtSerializer())->write(new TreeRoot($nbt)), true));
show('independent FNV-1a 32-bit hash', $clientHash);
$entry = BlockPalette::getInstance()->getStates()[$networkId];
show('palette entry under that ID', $entry->getStateName() . ' ' . json_encode(array_map(static fn($t) => $t->getValue(), $entry->generateStateData()->getStates())));
if($hashedMode){
	show('BlockPalette::hashNetworkId($entry)', BlockPalette::hashNetworkId($entry));
	// Inserting a state that is already present collides with itself: the palette is not modified.
	$count = count(BlockPalette::getInstance()->getStates());
	try{
		BlockPalette::getInstance()->insertState(clone $nbt);
	}catch(RuntimeException $e){
		show('duplicate state', str_contains($e->getMessage(), 'has the same network ID hash (' . $networkId . ') as demo:lamp') ? 'RuntimeException: ... has the same network ID hash (' . $networkId . ') as demo:lamp ...' : 'unexpected');
	}
	show('palette size unchanged', count(BlockPalette::getInstance()->getStates()) === $count);
}
show('Diagnostics::report()[block_network_ids]', Diagnostics::report()['block_network_ids']);
```

Hashed mode:

```text
BlockPalette::usesHashedNetworkIds()         true
RuntimeCompatibility::blockNetworkIdMode()   hashed
vanilla blocks whose network ID moved        0 of 849
demo:lamp (east) network ID                  -280641888
independent FNV-1a 32-bit hash               -280641888
palette entry under that ID                  demo:lamp {"minecraft:cardinal_direction":"east"}
BlockPalette::hashNetworkId($entry)          -280641888
duplicate state                              RuntimeException: ... has the same network ID hash (-280641888) as demo:lamp ...
palette size unchanged                       true
Diagnostics::report()[block_network_ids]     hashed
```

The same host without the argument (offsets):

```text
BlockPalette::usesHashedNetworkIds()         false
RuntimeCompatibility::blockNetworkIdMode()   offsets
vanilla blocks whose network ID moved        730 of 849
demo:lamp (east) network ID                  3552
independent FNV-1a 32-bit hash               -280641888
```

Step by step:

1. In hashed mode, registering a block with four states moves no vanilla ID. In offset mode 730 of
   the 849 vanilla blocks move, because the FNV-1 64 hash of `demo:lamp` sorts before the names of
   most of them.
   (On the 2259 host in offset mode: 714 of 830.)
2. The custom state's network ID equals the hash written out by hand from the client's rule, so a
   client computes the same number without being told.
3. `getStates()` is keyed by that hash and returns the custom state with its value.
4. Inserting the same state again collides with itself. The exception is thrown before any write,
   so the palette keeps its size. (The script checks the message instead of printing it; see the
   limits below.)

### 1.26.70 fields and the other additions

The second half of the same script:

```php
$collision = (new CollisionBoxComponent())->addBox(Box::defaultBox());
show('CollisionBox getValueFor("1.26.60") keys', array_keys($collision->getValueFor('1.26.60')));
$v = $collision->getValueFor('1.26.70');
show('CollisionBox getValueFor("1.26.70") extra', ['shape' => $v['shape'], 'useVoxelShapes' => $v['useVoxelShapes']]);
show('getValue() keys on this host', array_keys($collision->getValue()));
$bits = static fn(Material $m): int => (new ItemVisualComponent(new GeometryComponent(), [$m]))->getValue()['materialInstancesDescription']['materials'][$m->getTarget()]['packed_bools']->getValue();
show('item_visual packed_bools default/no-dim/iso', [$bits(new Material(Material::TARGET_ALL, 'stone')), $bits(new Material(Material::TARGET_ALL, 'stone', face_dimming: false)), $bits(new Material(Material::TARGET_ALL, 'stone', isotropic: true))]);
show('Material::getBitSet() default', (new Material(Material::TARGET_ALL, 'stone'))->getBitSet());
show('ProjectileComponent NO_CRITICAL_HITS value', (new ProjectileComponent(ProjectileComponent::NO_CRITICAL_HITS, ProjectileComponent::ENTITY_ARROW))->getValue());
show('getProfile(2259)', RuntimeCompatibility::getProfile(2259));
```

```text
CollisionBox getValueFor("1.26.60") keys     ["boxes","enabled"]
CollisionBox getValueFor("1.26.70") extra    {"shape":"","useVoxelShapes":false}
getValue() keys on this host                 ["boxes","enabled"]
item_visual packed_bools default/no-dim/iso  [1,0,3]
Material::getBitSet() default                5
ProjectileComponent NO_CRITICAL_HITS value   {"minimum_critical_power":-1,"projectile_entity":"minecraft:arrow<>"}
getProfile(2259)                             26.70 (Axolotl bedrock-1.26.70 development branch; codec and fixtures checked, not a release target)
```

On the 2259 host `getValue()` returns `["boxes","enabled","shape","useVoxelShapes"]`. The item visual
bits are 1 by default (face dimming), 0 with `face_dimming: false` and 3 with `isotropic: true`.

### Checking a model

A pillar whose six faces each map the full 16×16 texture onto a 10×16×10 cube (Node, current
sources):

```javascript
const faces = ['north', 'south', 'east', 'west', 'up', 'down'];
const pillar = {format_version: '1.12.0', 'minecraft:geometry': [{description: {identifier: 'geometry.demo.pillar', texture_width: 16, texture_height: 16},
  bones: [{name: 'root', pivot: [0, 0, 0], cubes: [{origin: [-5, 0, -5], size: [10, 16, 10], uv: Object.fromEntries(faces.map(f => [f, {uv: [0, 0], uv_size: [16, 16]}]))}]}]}]};
const out = A.checkModel(JSON.stringify(pillar), {fileName: 'pillar.geo.json'});
console.log('summary before:', JSON.stringify(out.report.before), 'after:', JSON.stringify(out.report.after));
console.log('first finding:', JSON.stringify(out.report.findings[0]));
console.log('files:', Object.keys(out.files).join(', '));
console.log('fixed north face:', JSON.stringify(JSON.parse(out.files['fixed/pillar.geo.json'])['minecraft:geometry'][0].bones[0].cubes[0].uv.north));
```

```text
summary before: {"errors":0,"warnings":6,"info":0} after: {"errors":0,"warnings":0,"info":0}
first finding: {"level":"warning","where":"geometry.demo.pillar › root › cube 1 › north","message":"UV area 16×16 on a 10×16 face (expected 10×16): texels are 1.6× squeezed horizontally, 1:1 vertically.","fix":"uv"}
files: model-report.json, fixed/pillar.geo.json
fixed north face: {"uv":[3,0],"uv_size":[10,16]}
```

`faceUv('north', [-5, 0, -5], [10, 8, 10])` gives `{"uv":[3,8],"uv_size":[10,8]}` and the up face of
a full cube gives `{"uv":[16,16],"uv_size":[-16,-16]}` (flipped).

Run over the 197 block models of the 1.5.0 Showcase pack, 182 have findings. For the 178 models whose
cubes were not changed by hand in 1.6.0, the repaired UVs equal the hand-fixed 1.6.0 UVs on every face
with `uv: 'all'`. With the default `uv: 'problems'` 61 of them match: faces that already mapped a full
16×16 texture onto a full-size face are not rewritten, while the 1.6.0 generator rewrote them in the
flipped Blockbench layout. The changelog's statement that the repairs match the hand fixes holds for
the `'all'` setting.

## Upgrading from 1.10.0

- Replace the Customies PHAR and restart. No code changes are needed.
- Before enabling `network.block-network-ids-are-hashes` on Axolotl 5.52.0, update to 1.11.0. Confirm
  the mode on the configured server with `RuntimeCompatibility::blockNetworkIdMode()` from a plugin,
  or with `tools/doctor.php HOST --server=SERVER_DATA` from the 1.11.1 fixes. If registration reports
  a hash collision, rename the block or the state.
- Code that compares a `CollisionBoxComponent` value with exactly `boxes` and `enabled` must accept
  `shape` and `useVoxelShapes` on 1.26.70 hosts. Use `getValueFor($version)` to get a fixed form.
- `ItemVisualComponent` now honors `face_dimming: false` and `isotropic`. Held items of blocks that set
  either look different from 1.10.0, as intended.
- Showcase users: install Showcase 1.6.0 with resource pack 1.6.0 and reconnect. Run your own models
  through the model texture checker.

## Limits and what was not verified

- No Bedrock client was connected. Hashed IDs, the 1.26.70 collision fields and the texture fixes are
  checked against the host's data and the asset tests, not in game.
- In 1.11.0 the hash collision message included `getRawStateProperties()`, which is binary NBT, so the
  state part of the message was not readable text. The current `feat/ai-made` code prints each state
  as `name[property=value,...]`, for example `Block state demo:lamp[demo:color=red,demo:lit=1,demo:n=3]
  has the same network ID hash (-1023595673) as demo:lamp[demo:color=red,demo:lit=1,demo:n=3].`
- In 1.11.0, `tools/doctor.php` could not report a configured server's mode; use `--server` (see above).
- `tests/restart-server.py` (now with `--port`) passed with two cycles on Axolotl 5.52.0 with hashed
  IDs and on 5.51.3; CI also runs it on the hashed matrix entries.
- The 2259 branch is a development branch of Axolotl, not a release. Gates derived from it are
  re-checked when a release exists.

## After 1.11.0 on feat/ai-made

`e7e175b` holds the code fixes listed under 1.11.1 in the changelog and released in 1.12.0: `tools/doctor.php
--server`, the readable collision message, converter error paths without a repeated prefix, and
`tests/restart-server.py --port`. The feature branches took the same commit. The other commits change
documentation and publishing only:

| Commit | Change |
| --- | --- |
| `cb324c6` | `feat/ai-made` replaces `feat/block-traits-presets` as the main branch; the Pages workflow deploys from it and site links point at it |
| `aae91ab` | `BRANCH-CHANGES.md` records every change on the branch with its reason; a build artifact committed by mistake (`proxy/waterdogpe/build/CustomiesProxy.jar`) is removed |
| `464d6a1` | The [development branches](branches.html) page publishes `BRANCH-CHANGES.md` with links to every branch; the Pages workflow also runs when that file changes |
| `fda52ff` | A "Changelog wiki" section on the website, built from `website/wiki/*.md` |
| `eb1c2bf` | A first `tools/fetch-data/main.go` that signed in with a Microsoft account and saved `nk:` items and blocks from a server at `127.0.0.1:19132` |
| `9366687` | `tools/fetch-data` rewritten: it sets up and runs Bedrock Dedicated Server, and saves items, blocks, entities and content packets as JSON, NBT and annotated SNBT, through Composer scripts. Listed under 1.11.1, released in 1.12.0. Its changelog entry linked `tools/fetch-data/README.md` relative to the site, so the Pages build failed from here until `5c08ae6` |
| `e6c4747` | The BDS 1.26.66.1 snapshot in `tools/fetch-data/mc-versions/1.26.66.1` (585 files) |
| `5c08ae6` | The [Bedrock data](bedrock-data.html) section: a page per committed snapshot, with every vanilla item and block component and its Customies wrapper, and the [data explorer](bedrock-data-explorer.html) for every file. Fixes the failing Pages build. Data-only commits rebuild the site and skip the PHP compatibility matrix |
