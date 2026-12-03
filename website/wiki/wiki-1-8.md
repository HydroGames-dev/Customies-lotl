<!-- title: 1.8.0: merging slabs and authoring tools | description: Customies 1.8.0 (2026-10-28) adds SlabBlock, SlabPlacement and BlockPresets::slab(), browser tools that generate and convert content, and corrected Showcase stair models. -->
Customies 1.8.0 (commit `10678fd`, 28 October 2026) adds custom slabs that merge into a double slab in the same cell, as vanilla slabs do. It replaces the five small website tools with four authoring tools: a generator, a JSON-to-PHP converter, a collision/selection visualizer and a stair rotation workbench. Showcase 1.4.2 corrects the corner-stair models for the 26.60 X mirror introduced in [1.7.0](wiki-1-7.html). The next release is [1.9.0](wiki-1-9.html).

## Summary

From the CHANGELOG on `feat/ai-made` (areas: library, tools, website, showcase):

- Added item/block generators, JSON-to-PHP conversion, collision/selection previews and a 40-variant stair rotation workbench.
- Added `SlabBlock`, `SlabPlacement` and `BlockPresets::slab()` for same-cell merging, single/double collision, support faces, saved-state migration and two-slab drops.
- Showcase 1.4.2 corrected stair model X origins to match voxel bounds and vanilla corners while preserving the cardinal rotation mapping.
- Verified generated PHP, slab placement/save/reload/drops, mesh occupancy, packaged server startup, Pages deployment and public download checksums.

`plugin.yml` is `version: 1.8.0`, `api: 5.51.0`. The library changes are three files: [`src/block/SlabBlock.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/10678fd6557789e9fc08ffee65e7e1c69278baec/src/block/SlabBlock.php), [`src/block/SlabPlacement.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/10678fd6557789e9fc08ffee65e7e1c69278baec/src/block/SlabPlacement.php) and `BlockPresets::slab()` in [`src/block/preset/BlockPresets.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/10678fd6557789e9fc08ffee65e7e1c69278baec/src/block/preset/BlockPresets.php). All three are unchanged on `feat/ai-made`.

## What changed and why

### Slabs that merge

**Problem.** Before 1.8.0, a custom slab was a `TraitBlock` with `PlacementPositionTrait::verticalHalf()` plus a top-half permutation. That was the Showcase `slab` specimen. It could be placed as a bottom or top half, but:

- using a second slab on it placed a new block in the next cell instead of making a double slab
- the server collision, support faces and drops did not change for a full block
- nothing marked a slab as double in saved worlds

**Change.**

- `BlockPresets::slab()` adds the vertical-half trait, a Boolean state `customies:double_slab`, the bottom-half geometry and boxes, and two permutations: a top half, and a double slab with full geometry and boxes.
- `SlabPlacement` holds the server rules: when a merge is allowed, how placement sets the states, and how old saves are read.
- `SlabBlock` is a ready base class that uses both. It overrides:
  - `canBePlacedAt()` and `place()`
  - `isSolid()` and `isTransparent()`
  - `getSupportType()`
  - `recalculateCollisionBoxes()`
  - `getDropsForCompatibleTool()`
  - `deserializeState()`

The merge rule follows vanilla PocketMine `Slab::canBePlacedAt()`. A single slab of the same type can be replaced when:

- it is a bottom half and the click is in the upper half of the cell (`click.y >= 0.5`), or the slab was not the clicked block and the face is `DOWN`
- it is a top half and the click is in the lower half (`click.y <= 0.5`), or the slab was not the clicked block and the face is `UP`

A double slab never merges again, so a third slab goes into the neighboring cell.

### Saved-state migration

Worlds saved with a pre-1.8 slab have only `minecraft:vertical_half` in their block state. Reading them with the default `deserializeState()` would throw because `customies:double_slab` is missing. `SlabPlacement::readState()` reads every declared state. Only for `customies:double_slab`, a reader error whose message contains `is missing` becomes `false` (a single slab). A value of the wrong type still throws.

### Showcase 1.4.2

- The `slab` specimen now calls `BlockPresets::slab($this, 'geometry.showcase.slab', 'geometry.showcase.slab_top', 'geometry.showcase.cube')`. `ShowcaseBlock` delegates the slab methods to `SlabPlacement`, because one class serves all specimens.
- **Stair model fix.** [1.7.0](wiki-1-7.html) made `Box` mirror geometry X. The server collision of `corner_stairs` was already correct, but the ten stair models still placed their raised quarters at the unmirrored X. `tools/generate_assets.py` now writes the quarter origin as `-x` instead of `x - 8`, with the comment "Geometry X is mirrored relative to server/voxel X, including corner handedness". All ten `stairs_*.geo.json` models were regenerated. `tests/verify_assets.py` now compares model cubes with collision using the mirrored formula `(8 - x - w) / 16`.
- **New test** `tests/shapes.php`. It places slabs through the real `World::useItemOn()` and compares every stair mesh with vanilla stairs. It also writes `website/shape-fixtures.json`. CI fails if that file changes (`git diff --exit-code`).
- **New tool** `tools/render_shapes.py`. It draws the 40 stair fixtures (client, server and vanilla boxes) into one PNG proof sheet.

### Authoring tools on the website

`website/tool_pages.py`, `tools-lib.js`, `tools.js` and `tools.test.cjs` were removed. They are replaced by:

| Page | Title | What it does |
| --- | --- | --- |
| `tool-generator.html` | Item & block generator | Builds a content class, a registering plugin and resource-pack scaffolding for presets `cube`, `cardinal`, `slab` (blocks) and `basic`, `food`, `durable`, `armor` (items) |
| `tool-converter.html` | Mojang JSON → Customies PHP | Translates native `minecraft:block`/`minecraft:item` JSON into reviewable PHP with a conversion report |
| `tool-shapes.html` | Collision & selection visualizer | Shows physical and targeting boxes, rotates them and exports PHP bounds |
| `tool-rotation.html` | State & rotation workbench | Compares the 40 actual stair variants: client mesh, PHP collision and vanilla shape |

The logic is in `website/authoring-lib.js`, a plain script that works in a browser and under Node. `authoring.js` binds the forms, `authoring_pages.py` defines the pages and `authoring.test.cjs` tests the library. Everything runs locally in the browser; nothing is uploaded.

`website/check-php.php` evaluates every generated class against a real host. It checks:

- registration
- stack limits, food values, durability, armor defense
- geometry
- converted permutation light and collision
- that generated slabs merge and drop two items

## How it works

### Slab state layout and client shapes

`BlockPresets::slab()` must be called before `parent::__construct()`. It adds:

| Part | Value |
| --- | --- |
| Trait | `PlacementPositionTrait::verticalHalf()`, state `minecraft:vertical_half` = `bottom`, `top` |
| State | `BlockState::bool('customies:double_slab')` |
| Base components | `GeometryComponent($bottomGeometry)`, collision and selection box origin `(-8,0,-8)` size `(16,8,16)` |
| Permutation 1 | `!q.block_state('customies:double_slab') && q.block_state('minecraft:vertical_half') == 'top'`: `GeometryComponent($topGeometry)`, collision and selection origin `(-8,8,-8)` size `(16,8,16)` |
| Permutation 2 | `q.block_state('customies:double_slab')`: `GeometryComponent($doubleGeometry)`, default (full) collision and selection boxes |

That gives 2 × 2 = 4 runtime states. A double slab is always stored with `vertical_half = bottom`, so one of the four is never used.

### Placement flow

1. The player uses a slab item on a block. PocketMine asks the item's block `canBePlacedAt($replace, $click, $face, $isClickedBlock)`, first for the clicked block, then for the adjacent cell. `SlabBlock` returns `true` if the parent allows it or if `SlabPlacement::canMerge()` does.
2. `SlabBlock::place()` calls `SlabPlacement::place()`:
   1. It applies the traits, which sets the half from the face and click as before.
   2. It decides whether to merge, using the same half and click rules.
   3. It sets `customies:double_slab`, and for a merge resets the half to `bottom`.
   4. It adds the block to the transaction at the replaced position.
3. The new state ID selects permutation 2 on the client, which shows the full geometry and boxes. On the server, `recalculateCollisionBoxes()` returns `AxisAlignedBB::one()`, `isSolid()` is `true`, and every face supports `FULL`.
4. Breaking a double slab drops `asItem()` with count 2.

### Saving

The default serializer writes every state: `customies:double_slab` as a byte and `minecraft:vertical_half` as a string. On load, `SlabBlock::deserializeState()` calls `SlabPlacement::readState()`, which handles saves without the double flag.

## API reference

### SlabBlock

```php
/** Apply BlockPresets::slab() before parent construction to supply its state layout and client shapes. */
class SlabBlock extends TraitBlock {
	public function deserializeState(BlockStateReader $in): void
	public function canBePlacedAt(Block $replace, Vector3 $click, int $face, bool $isClickedBlock): bool
	public function place(BlockTransaction $tx, Item $item, Block $replace, Block $clicked, int $face, Vector3 $click, ?Player $player = null): bool
	public function isSolid(): bool
	public function isTransparent(): bool
	public function getSupportType(int $facing): SupportType
	protected function recalculateCollisionBoxes(): array
	public function getDropsForCompatibleTool(Item $item): array
}
```

| Method | Single bottom | Single top | Double |
| --- | --- | --- | --- |
| `isSolid()` | `false` | `false` | `true` |
| `isTransparent()` | `true` | `true` | `false` |
| `getSupportType(Facing::UP)` | `NONE` | `FULL` | `FULL` |
| `getSupportType(Facing::DOWN)` | `FULL` | `NONE` | `FULL` |
| other faces | `NONE` | `NONE` | `FULL` |
| `recalculateCollisionBoxes()` | `(0,0,0)–(1,0.5,1)` | `(0,0.5,0)–(1,1,1)` | `AxisAlignedBB::one()` |
| `getDropsForCompatibleTool()` | 1 item | 1 item | 1 stack of 2 |

`SlabBlock` itself does not call `BlockPresets::slab()`. Your subclass must call it in its constructor.

### SlabPlacement

```php
final class SlabPlacement {
	public const DOUBLE = 'customies:double_slab';
	public static function isDouble(BlockStates $block): bool
	public static function canMerge(Block $self, Block $replace, Vector3 $click, int $face, bool $isClickedBlock): bool
	public static function place(TraitBlock $self, BlockTransaction $tx, Item $item, Block $replace, Block $clicked, int $face, Vector3 $click, ?Player $player): bool
	public static function readState(BlockStates $block, BlockStateReader $in): void
}
```

| Method | Behavior |
| --- | --- |
| `isDouble()` | `true` only when the block has the state and it is `true` |
| `canMerge()` | `false` unless `$replace` implements `BlockStates`, has `customies:double_slab`, has the same type ID as `$self` and is not double. Then the half and click rules above apply |
| `place()` | Always returns `true`. Call it only after `canBePlacedAt()` allowed the placement. It needs the `customies:double_slab` state on `$self`. Trait exceptions propagate |
| `readState()` | Reads each state by the type of its first allowed value. A missing double flag (reader message contains `is missing`) becomes `false`. Other `BlockStateDeserializeException`s are rethrown |

To use these rules from an existing `TraitBlock` subclass, do what Showcase 1.4.2 does: delegate `canBePlacedAt()`, `place()` and `deserializeState()`, and supply the same collision, support and drop overrides.

### BlockPresets::slab()

```php
public static function slab(TraitBlock $block, string $bottomGeometry, string $topGeometry, string $doubleGeometry = 'minecraft:geometry.full_block'): void
```

It adds the trait, state, components and permutations listed under [How it works](#slab-state-layout-and-client-shapes). Do not combine it with `BlockPresets::multiBlock()` or with another trait that supplies `minecraft:vertical_half`. The trait-state conflict check would throw `InvalidArgumentException`. You still add materials and break info yourself.

### authoring-lib.js

`website/authoring-lib.js` exports `{parse, visualize, bounds, rotate, condition, adapter, identifier, className, value, php, stateDefinitions, convert, generate, zip}` as `module.exports` under Node and as `window.CustomiesAuthoring` in a browser. The main entry points at `10678fd` are:

| Function | Purpose |
| --- | --- |
| `generate(options)` | `options.kind` is `'block'` or `'item'`. `options.preset` is one of the presets above. Also `className`, `identifier`, `name`, `stack`. Returns `{files, report}` with `plugin.yml`, `src/<Class>.php`, `src/ContentPlugin.php`, `conversion-report.json`, `README.txt` and resource-pack files |
| `convert(source, options={})` | Native JSON (string or object), `options.className`. Returns `{files, report}`. Unsupported Molang conditions and components are listed in `report.review` |
| `visualize(input, direction='north')` | Collision and selection boxes from JSON, rotated for a cardinal direction |
| `bounds(box, path='box')`, `rotate(b, direction='north')` | Convert one box to local bounds, or rotate local bounds by quarter turns |
| `condition(source, states)` | Translates a small, safe subset of Molang `q.block_state()` expressions to PHP, or returns `null` |
| `zip(files)` | Builds a ZIP archive of the generated files |

This is a website library, not part of the PHP plugin API. [1.9.0](wiki-1-9.html) extended it.

## Tools and tests

All commands were run from a checkout of `10678fd`.

| Command | Checks | Result |
| --- | --- | --- |
| `php examples/CustomiesShowcase/tests/shapes.php HOST` | Runs `verify.php`, then checks:<br>• slab merging in both orders and from four side directions<br>• item consumption, full collision and two drops<br>• legacy saves<br>• all 40 stair meshes against vanilla stair occupancy<br>It writes `website/shape-fixtures.json` | `PASS: slab merges in both orders and four side directions, consumption, full collision, two drops, legacy saves; 40 actual stair meshes/rotations match vanilla.` on Axolotl 5.51.3 and 5.51.4. The fixture file was unchanged afterwards |
| `node website/authoring.test.cjs --fixtures OUT/authoring.json` | 7 generator presets, native conversion, safe PHP strings, Molang condition subset, input limits, ZIP, 40 rotation fixtures. Writes the generated classes as fixtures | `PASS: 7 generator patterns, native conversion, safe PHP strings, state/permutation handling, input limits, ZIP and 40 tested rotation fixtures.` |
| `php website/check-php.php HOST OUT/authoring.json` | Evaluates every generated class on the host | `PASS: 11 generated content classes, registration, authoritative item/block behavior and merging slabs; charged-item tutorial and saved NBT.` on both hosts |
| `python examples/CustomiesShowcase/tools/render_shapes.py --output OUT/shapes.png` | Renders the 40 fixtures | `Rendered all 40 tested variants`, a 1600×1110 PNG |
| `python examples/CustomiesShowcase/tests/verify_assets.py` | Stair models against server collision with the X mirror | Passed |
| `php tests/protocol.php HOST`, `php tests/mc2660.php HOST`, `php examples/CustomiesShowcase/tests/guide.php HOST` | Release regression suites | Passed on both hosts |
| `python website/build.py && python website/check.py` | Site build and static checks | 115 pages built. `check.py` passed on 116 pages |

The compatibility workflow adds two steps after the 1.7.0 steps:

```yaml
- name: Slab placement and mesh collision against vanilla
  run: |
    php examples/CustomiesShowcase/tests/shapes.php .compat/host
    git diff --exit-code -- website/shape-fixtures.json
- name: Generated PHP classes against the host
  run: |
    node website/authoring.test.cjs --fixtures .compat/authoring.json
    php website/check-php.php .compat/host .compat/authoring.json
```

`pages.yml` now runs `node --check` on `authoring-lib.js` and `authoring.js`, plus `node website/authoring.test.cjs`, instead of the old tool checks.

## Worked examples

### Generating a slab

Under Node at `10678fd`:

```bash
node -e "const A=require('./website/authoring-lib.js');const out=A.generate({kind:'block',preset:'slab',className:'PrismSlab',identifier:'mycontent:prism_slab',name:'Prism Slab',stack:64});console.log(out.files['src/PrismSlab.php'])"
```

The generated files are `plugin.yml`, `src/PrismSlab.php`, `src/ContentPlugin.php`, `conversion-report.json`, `README.txt`, two half models in `resource_pack/models/blocks/`, `resource_pack/manifest.json` and `resource_pack/textures/terrain_texture.json`. The class:

```php
<?php
declare(strict_types=1);
namespace contentprismslab;
use customiesdevs\customies\block\{SlabBlock, preset\BlockPresets};
use customiesdevs\customies\block\component as B;
use customiesdevs\customies\block\properties\Material;
use pocketmine\block\{BlockIdentifier, BlockTypeInfo, BlockBreakInfo};
final class PrismSlab extends SlabBlock {
    public function __construct(int $id){
        BlockPresets::slab($this, 'geometry.mycontent_prism_slab.bottom', 'geometry.mycontent_prism_slab.top');
        $this->addComponent(new B\MaterialInstancesComponent([new Material('*', 'mycontent_prism_slab')]));
        $this->addComponent(new B\DestructibleByMiningComponent(1.5));
        parent::__construct(new BlockIdentifier($id), 'Prism Slab', new BlockTypeInfo(new BlockBreakInfo(1.0)));
    }
}
```

The registering plugin allocates one ID and registers in `onEnable()`:

```php
final class ContentPlugin extends \pocketmine\plugin\PluginBase {
    protected function onEnable(): void {
        $id = \pocketmine\block\BlockTypeIds::newId();
        \customiesdevs\customies\block\CustomiesBlockFactory::getInstance()->registerBlock(static fn() => new PrismSlab($id), 'mycontent:prism_slab');
    }
}
```

The report has `state_combinations: 4` and `converted_components: 6`. Its review notes say to:

- tune `BlockBreakInfo`
- that the slab preset uses `SlabBlock`
- supply `resource_pack/textures/blocks/mycontent_prism_slab.png` yourself

[1.9.1](wiki-1-9-1.html) moved generated registration to `onLoad()`.

### Merging, saving and loading the generated slab

`slab.php` loads the generated `PrismSlab` class unchanged and registers it. It then works on blocks in a minimal in-memory `ChunkManager`. It ran at `10678fd` and at `feat/ai-made` on Axolotl 5.51.4, with identical output:

```php
$id = BlockTypeIds::newId();
CustomiesBlockFactory::getInstance()->registerBlock(static fn() => new contentprismslab\PrismSlab($id), 'mycontent:prism_slab');
$factory = CustomiesBlockFactory::getInstance();
$prototype = $factory->get('mycontent:prism_slab');
show('states', array_map(static fn($s) => $s->getValues(), $prototype->getStates()));
$root = $factory->getBlockPaletteEntries()[0]->getStates()->getRoot();
foreach($root->getListTag('permutations') as $permutation){ show('permutation', $permutation->getString('condition')); }

// A bottom slab is already in the cell; a second slab is used on its top face.
$bottom = $factory->get('mycontent:prism_slab');
$second = $factory->get('mycontent:prism_slab');
$click = new Vector3(0.5, 0.5, 0.5);
show('canBePlacedAt (merge)', $second->canBePlacedAt($bottom, $click, Facing::UP, true));
$tx = new BlockTransaction(new MemoryWorld());
show('place()', $second->place($tx, $second->asItem(), $bottom, $bottom, Facing::UP, $click));
show('isDouble / half', [SlabPlacement::isDouble($second), $second->getState('minecraft:vertical_half')->getCurrentValue()]);
show('isSolid / isTransparent', [$second->isSolid(), $second->isTransparent()]);
$bb = $second->getCollisionBoxes()[0];
show('collision', [$bb->minX, $bb->minY, $bb->minZ, $bb->maxX, $bb->maxY, $bb->maxZ]);
show('drops', $second->getDropsForCompatibleTool(VanillaItems::AIR())[0]->getCount());
show('support UP / DOWN (bottom single)', [$bottom->getSupportType(Facing::UP)->name, $bottom->getSupportType(Facing::DOWN)->name]);
show('canBePlacedAt on a vanilla oak slab', SlabPlacement::canMerge($second, VanillaBlocks::OAK_SLAB(), new Vector3(.5, .75, .5), Facing::UP, true));

// Saved-state migration: a slab saved before the double flag existed.
$legacy = BlockStateData::current('mycontent:prism_slab', ['minecraft:vertical_half' => new StringTag('top')]);
$restored = RuntimeBlockStateRegistry::getInstance()->fromStateId(GlobalBlockStateHandlers::getDeserializer()->deserialize($legacy));
show('legacy save -> double / half', [SlabPlacement::isDouble($restored), $restored->getState('minecraft:vertical_half')->getCurrentValue()]);
$saved = GlobalBlockStateHandlers::getSerializer()->serialize($second->getStateId());
show('double slab saved states', array_map(static fn($t) => $t->getValue(), $saved->getStates()));
```

```text
states                             {"customies:double_slab":[false,true],"minecraft:vertical_half":["bottom","top"]}
permutation                        !q.block_state('customies:double_slab') && q.block_state('minecraft:vertical_half') == 'top'
permutation                        q.block_state('customies:double_slab')
canBePlacedAt (merge)              true
place()                            true
isDouble / half                    [true,"bottom"]
isSolid / isTransparent            [true,false]
collision                          [0,0,0,1,1,1]
drops                              2
support UP / DOWN (bottom single)  ["NONE","FULL"]
canBePlacedAt on a vanilla oak slab false
legacy save -> double / half       [false,"top"]
double slab saved states           {"customies:double_slab":1,"minecraft:vertical_half":"bottom"}
```

Step by step:

1. The preset added the double state directly. The trait's half state was added at initialization, so it comes second.
2. Clicking the top face of a bottom slab with a click Y of 0.5 is a merge. The result is a double slab stored as `bottom`.
3. The double slab is solid, opaque, has a full collision box and drops two items.
4. A vanilla oak slab is not a merge target, because it lacks the state and has a different type.
5. A saved state with only `vertical_half = top` loads as a single top slab instead of throwing.
6. The Boolean is saved as a byte.

### The stair model correction

The bottom `outer_left` model before and after Showcase 1.4.2. These values were read from the committed `stairs_outer_left_bottom.geo.json`:

| Bone | `ed56066` (1.4.1) cube origin, size | `10678fd` (1.4.2) cube origin, size |
| --- | --- | --- |
| `base` | `[-8, 0, -8]`, `[16, 8, 16]` | `[-8, 0, -8]`, `[16, 8.0, 16]` |
| `quarter_0` | `[-8, 8, -8]`, `[8, 8, 8]` | `[0.0, 8.0, -8]`, `[8.0, 8.0, 8.0]` |

With the 26.60 mirror (`voxel minX = 8 - (origin.x + size.x)`), the new quarter covers voxel X 0–8. That is server X 0–0.5, the same as the PHP collision box `[0, 0.5, 0, 0.5, 1, 0.5]`. The old quarter covered voxel X 8–16, the opposite side. The `outer_left / bottom / north` entry of `website/shape-fixtures.json` now lists identical client, server and vanilla boxes:

```json
{"shape": "outer_left", "half": "bottom", "direction": "north", "client": [[0, 0, 0, 1, 0.5, 1], [0, 0.5, 0, 0.5, 1, 0.5]], "server": [[0, 0, 0, 1, 0.5, 1], [0, 0.5, 0, 0.5, 1, 0.5]], "vanilla": [[0, 0, 0, 1, 0.5, 1], [0, 0.5, 0, 0.5, 1, 0.5]]}
```

For the straight `none` shape the client and server lists use two quarter boxes, while the vanilla entry uses one box across the full width. They cover the same volume, and `tests/shapes.php` compares occupancy, not box lists.

## Upgrade notes

- **New slabs:** extend `SlabBlock`. Call `BlockPresets::slab($this, $bottom, $top[, $double])` before `parent::__construct()`, then add materials and break info.
- **Existing slab classes** built on `PlacementPositionTrait::verticalHalf()` get a new state. Their runtime IDs and palette change, so restart the server and reconnect clients. Use `SlabPlacement::readState()` (or `SlabBlock`) so that worlds saved before the change still load.
- If you used Showcase stair models as a template for your own asymmetric models, mirror their X origins as `generate_assets.py` now does.
- Links to the removed website tools (`tool-states`, `tool-boxes`, `tool-identifiers`, `tool-components`, `tool-starter`) no longer resolve. Use the new tool pages.

## Limits and what was not verified

- No Bedrock client was connected. Client-side prediction of merging (whether the client shows a double slab before the server confirms it) and the appearance of the corrected stair models were not observed.
- These CHANGELOG claims were not repeated: packaged-server startup, the GitHub Pages deployment and the public download checksums.
- The browser user interfaces of the four tools were not exercised. Only `authoring-lib.js` was run under Node, and its generated PHP was run on the hosts.
- `SlabPlacement::place()` returns `true` without checking the merge again. It relies on PocketMine having called `canBePlacedAt()` first. Calling it directly on an unsuitable cell replaces that cell.
- The CI hosts were not rebuilt. Tests ran on Axolotl 5.51.3 and 5.51.4.
