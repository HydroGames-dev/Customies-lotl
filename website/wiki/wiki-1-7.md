<!-- title: 1.7.0: Minecraft 26.60 and canonical collision | description: Customies 1.7.0 (2026-10-28) targets released Minecraft 26.60 on Axolotl API 5.51.0, removes the library command and fixes collision boxes, block-entity metadata and custom item sounds. -->
Customies 1.7.0 (commit `ed56066`, 28 October 2026) moves the library to the released Minecraft 26.60 dependencies: Axolotl API 5.51.0 and protocol 2225. It removes the library command that [1.6.0](wiki-1-6.html) had added. It rewrites collision boxes to match the canonical 26.60 data, adds two block-entity fields, and lets item components use custom sound names. The next release is [1.8.0](wiki-1-8.html).

## Summary

From the CHANGELOG on `feat/ai-made` (areas: library, compatibility):

- Targeted released Minecraft 26.60 dependencies on Axolotl API 5.51.0, protocol 2225.
- Removed library commands and command permissions; retained the PHP diagnostics API and standalone host doctor.
- Added canonical collision NBT, mirrored min/max coordinates, fractional box conversions, block-entity field and custom item-sound checks.
- Published a three-target host/protocol compatibility workflow and versioned downloads.

The full release note is [`docs/changes-1.7.0.md`](https://github.com/HydroGames-dev/Customies-lotl/blob/ed56066976d4d63f0138b25350faa0004b9742e6/docs/changes-1.7.0.md). `plugin.yml` is `version: 1.7.0`, `api: 5.51.0`, with no `commands` or `permissions` section. CustomiesShowcase became 1.4.1 and its pack `min_engine_version` became `[1, 26, 60]`.

| Area | Files |
| --- | --- |
| Library | `src/Customies.php`, `src/network/RuntimeCompatibility.php`, `src/block/component/CollisionBoxComponent.php`, `src/block/properties/Box.php`, `src/block/component/BlockEntityComponent.php`, `src/item/component/DurabilitySensorComponent.php`, `src/item/component/SwingSoundsComponent.php`, `plugin.yml` |
| Tests and CI | `tests/mc2660.php` (new), `.github/workflows/compatibility.yml` |
| Showcase 1.4.1 | `ComponentCatalog.php`, `ExpansionBlocks.php`, `ShowcaseBlock.php`, `tests/combined.php`, `tools/generate_assets.py`, `resource_pack/manifest.json` |
| Website | `tools-lib.js` box converter and starter manifest, `articles/diagnostics.md`, `articles/protocol-updates.md`, `api-reference.json` |

## What changed and why

### Released 26.60 target

1.6.0 treated protocol 2193 (26.50) as the stable target and 2225 (26.60) as the development target. 26.60 was then released on Axolotl API 5.51.0, so:

- `plugin.yml` requires `api: 5.51.0`
- `RuntimeCompatibility::getProfile(2225)` returns `"26.60 (stable API target)"`, and 2193 now returns `"unverified host protocol"`
- the CI matrix pins the Axolotl 5.51.0 release commit, the stable branch and BedrockProtocol master (see [Compatibility workflow](#compatibility-workflow))

### Library command removed

The `/customies` command, the `customies.command.status` permission and `Customies::onCommand()` were removed. The library no longer registers any command. Diagnostics stay available through `Diagnostics::report()`/`inspect()` and `php tools/doctor.php HOST`. The warning for an unverified protocol now says: "Registry contracts match, but this protocol has not been regression-tested. Use tools/doctor.php against the matching host source when reporting problems." The Showcase keeps its own `/cshow` command.

### Collision boxes

The 1.6.0 `CollisionBoxComponent` had three bugs:

| Before (1.6.0) | Effect | 1.7.0 |
| --- | --- | --- |
| `addBox()`/`addBoxes()` cleared the list when it held exactly one box | Adding a second box dropped the first one | Boxes are appended |
| `new CollisionBoxComponent(false)` emitted `boxes: [[]]` | One empty box compound, unlike canonical data | `boxes` is an empty `ListTag` |
| No limit | More boxes than the client accepts | At most `MAX_BOXES = 16`. `addBoxes()` checks the total first, so a failed call adds nothing |

Disabled components also ignore any boxes that were added.

The network definition keeps the processed envelope `{boxes: [...], enabled: bool}`. The 26.60 behavior-pack rule that `minecraft:collision_box` must be an array of box objects is a JSON authoring rule. It does not change this wire envelope.

### The X mirror in Box

**Problem.** `Box` takes geometry-style `origin` and `size` in pixels: a full cube is origin `(-8, 0, -8)`, size `(16, 16, 16)`. `toNbtArray()` converted that to voxel min/max by adding 8 on X and Z. Canonical 26.60 collision data shows that geometry X is mirrored relative to voxel X, so asymmetric boxes ended up on the wrong side.

**Change.** `toNbtArray()` now computes:

```text
minX = 8 - (origin.x + size.x)     maxX = 8 - origin.x
minY = origin.y                    maxY = origin.y + size.y
minZ = origin.z + 8                maxZ = origin.z + size.z + 8
```

A symmetric box such as the default full cube gives the same result as before. An asymmetric box moves to the other X side.

### Exact and fractional boxes

The 1.6.0 constructor forced each size to at least 1 pixel (`max(1, …)`) and silently clamped everything. 1.7.0 changes the constructor:

- it rejects non-finite values
- it rejects sizes `<= 0`
- it still clamps the origin into `(-8, 0, -8)`…`(8, 24, 8)` and the size to `(16, 24, 16)`
- it then rejects a box that has no volume left inside the bounds

Three helpers make the coordinate systems explicit and keep fractions:

| Helper | Input / output |
| --- | --- |
| `Box::fromMinMax(Vector3 $min, Vector3 $max)` | 26.60 voxel pixels: X/Z 0–16, Y 0–24, strictly increasing |
| `Box::fromBlockAABB(AxisAlignedBB $bb)` | PocketMine block-local units (0–1, Y up to 1.5), as used in `recalculateCollisionBoxes()` |
| `$box->toBlockAABB()` | The reverse, ready for `recalculateCollisionBoxes()` |

The older `fromAABB()` and `toAxisAlignedBB()` keep their geometry-pixel meaning.

### Block entity metadata

`BlockEntityComponent` gained two optional constructor arguments for experimental 26.60 fields:

- `entityStorage` emits `entity_storage: true`
- `containerTitle` emits `container.title`. It requires a container (`slotCount`) and 1 to 256 UTF-8 characters

These are client metadata only. Customies does not implement a PHP inventory, tile or entity-storage service for them.

### Custom item sounds

`DurabilitySensorComponent` thresholds and `SwingSoundsComponent` accept either a `SoundEvent` enum case or a string. The string is a custom event name from your pack's `sound_definitions.json`. `tests/mc2660.php` also checks that `UseModifiersComponent` keeps a custom `startSound` name, which it already accepted.

### Showcase 1.4.1 and website

- `ExpansionBlocks` and the cable/stair collision builders in `ShowcaseBlock` now use `Box::fromBlockAABB()` instead of hand-written pixel offsets. The server collision and the client collision NBT therefore come from the same block-local boxes.
- `ComponentCatalog` uses the new fields:
  - `new BlockEntityComponent(true, 9, true, 'Showcase Storage')`
  - custom `showcase.chime` sounds in the durability sensor and swing sounds
  - `startSound: 'showcase.chime'` in use modifiers
- The pack version is `[1, 4, 1]` with `min_engine_version [1, 26, 60]`. The UUIDs are unchanged.
- The website box converter applies the mirror and also outputs `collision_min_max`. The starter manifest uses `api: 5.51.0`.

## How it works

Customies collision data goes to two places:

1. **Client.** `CollisionBoxComponent::getValue()` is converted by `NBT::getTagType()` into the block definition's `components` (or into a permutation's components). It is sent in the `StartGamePacket` block palette. Each box is six `FloatTag` fields, `minX` to `maxZ`, in voxel pixels.
2. **Server.** PocketMine uses `Block::recalculateCollisionBoxes()`, which your PHP class must override for non-full shapes. It works in block-local units.

The two must describe the same volume. Converting with `Box::fromBlockAABB()` (server to client) or `toBlockAABB()` (client to server) keeps them consistent. Keep this in mind if you write geometry origin/size by hand:

```text
geometry origin.x -8 ... 8   (model space, X mirrored)
voxel   minX/maxX  0 ... 16  (collision NBT)
server  minX/maxX  0 ... 1   (AxisAlignedBB, voxel / 16)
```

`tests/mc2660.php` compares the wrapper output with the host's own canonical 26.60 collision definition. It checks the same field names, `FloatTag` types and the envelope.

## API reference

Signatures are from `ed56066`. `Box`, `BlockEntityComponent`, `DurabilitySensorComponent` and `SwingSoundsComponent` are byte-identical on `feat/ai-made`.

### CollisionBoxComponent

[`src/block/component/CollisionBoxComponent.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/ed56066976d4d63f0138b25350faa0004b9742e6/src/block/component/CollisionBoxComponent.php)

```php
final class CollisionBoxComponent implements BlockComponent {
	public const MAX_BOXES = 16;
	public function __construct(bool $enabled = true)
	public function getName(): string            // 'minecraft:collision_box'
	public function getValue(): array            // ['boxes' => list|ListTag, 'enabled' => bool]
	public function addBox(Box $box): self
	public function addBoxes(array $boxes): self
}
```

| Case | `boxes` value |
| --- | --- |
| Enabled, no boxes added | One full cube: `minX 0, minY 0, minZ 0, maxX 16, maxY 16, maxZ 16` |
| Enabled, boxes added | Each `Box::toNbtArray()` in insertion order |
| Disabled | `new ListTag()` (empty), whatever boxes were added |

`addBox()` and `addBoxes()` throw `InvalidArgumentException('At most 16 collision boxes are allowed')` when the total would exceed 16. `addBoxes()` also throws `InvalidArgumentException("All boxes must be instances of …Box")`. Both checks run before anything is added.

**Later.** On `feat/ai-made` (1.10.0 and 1.11.0):

- `MAX_BOXES = BedrockVersion::COLLISION_BOX_LIMIT`, still 16.
- `public static function getMaxBoxes(): int` follows the host version: 16 on 26.60, 32 from 1.26.70. `addBox()`/`addBoxes()` use it, and the message names the version, for example `At most 16 collision boxes are allowed on Bedrock 1.26.60`.
- `public function getValueFor(string $version): array` adds `shape: ""` and `useVoxelShapes: false` for 1.26.70 clients. `getValue()` calls it with the host version.

See [1.10](wiki-1-10.html) and [1.11](wiki-1-11.html).

### Box

[`src/block/properties/Box.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/ed56066976d4d63f0138b25350faa0004b9742e6/src/block/properties/Box.php). `final class Box`.

| Signature | Behavior |
| --- | --- |
| `public function __construct(Vector3 $origin, Vector3 $size)` | Geometry pixels. Throws `'Collision box coordinates must be finite'`, `'Collision box sizes must be positive'` or `'Collision box lies outside the valid block bounds'`. Clamps the origin to X/Z −8…8, Y 0…24 and the size to 16/24/16, then fits it inside the bounds |
| `public static function fromMinMax(Vector3 $min, Vector3 $max): self` | Voxel pixels. Throws `'Min/max collision bounds must be finite, increasing and within 16x24x16 pixels'`. Builds origin `(8 - max.x, min.y, min.z - 8)` and size `max - min` |
| `public static function fromBlockAABB(AxisAlignedBB $bb): self` | Multiplies by 16, then calls `fromMinMax()` |
| `public function toBlockAABB(): AxisAlignedBB` | `toNbtArray()` divided by 16 |
| `public static function fromAABB(AxisAlignedBB $bb): self` | Legacy: treats the AABB as geometry pixels |
| `public function toAxisAlignedBB(): AxisAlignedBB` | Legacy: geometry-pixel AABB |
| `public function toNbtArray(): array` | `minX … maxZ` as floats, with the X mirror |
| `public function getOrigin(): Vector3`, `getSize(): Vector3`, `getMax(): Vector3` | Clamped geometry values |
| `public static function defaultBox(): Box` | Origin `(-8, 0, -8)`, size `(16, 16, 16)` |

All exceptions are `InvalidArgumentException`.

### BlockEntityComponent

```php
public function __construct(bool $dynamicProperties = false, ?int $slotCount = null, bool $entityStorage = false, ?string $containerTitle = null)
public function getValue(): array
public function hasContainer(): bool
```

`slotCount` must be 1 to 54. A title without a container, or with invalid UTF-8, fewer than 1 or more than 256 characters, throws `InvalidArgumentException('Container title requires a container and 1-256 UTF-8 characters')`. `getValue()` always contains `dynamic_properties`. It adds `entity_storage: true` only when enabled, and `container: {slot_count, title?}` only with a slot count.

### DurabilitySensorComponent and SwingSoundsComponent

```php
// DurabilitySensorComponent
public function __construct(array $durabilityThresholds = [])   // each: durability, particle_type?, sound_event? (SoundEvent|string|null)
public function addDurabilityThreshold(int $durability, ?ParticleType $particleType = null, SoundEvent|string|null $soundEvent = null): self
// SwingSoundsComponent
public function __construct(
	private SoundEvent|string $critical = SoundEvent::ATTACK_CRITICAL,
	private SoundEvent|string $hit = SoundEvent::ATTACK_STRONG,
	private SoundEvent|string $miss = SoundEvent::ATTACK_NODAMAGE,
)
```

A string is written to the NBT exactly as given. An enum writes its `->value`. Customies does not check that the name exists in your pack.

### Customies and RuntimeCompatibility

- `Customies::onCommand()` was removed. `Customies` has `onLoad()` and `onEnable()` only.
- `RuntimeCompatibility::getProfile(int $protocol): string` maps `2225` to `'26.60 (stable API target)'` and everything else to `'unverified host protocol'`. 1.11.0 adds protocol 2259.

## Tools and tests

### tests/mc2660.php

```bash
php tests/mc2660.php /path/to/axolotl-checkout-with-vendor
```

It checks:

- the library `plugin.yml` has no `commands`/`permissions`, `Customies` has no `onCommand` override, the API is `5.51.0`, and the host codec is protocol 2225
- the X mirror, the min/max round trip, and fractional `fromBlockAABB()`/`toBlockAABB()` without rounding to whole pixels
- appending with `addBox()`/`addBoxes()`, atomic failure of an invalid bulk append, the 16-box limit
- the empty list for disabled collision, `FloatTag` coordinates, and the same envelope and fields as the host's canonical collision definition
- the `entity_storage` byte, the UTF-8 container title, and the minimal default block-entity value
- Boolean and Molang bone visibility keep their byte and string tag types
- custom and enum sound names in durability sensors, swing sounds and use modifiers
- the factory publishes every collision box, including in a disabled permutation

On Axolotl 5.51.3 and 5.51.4 it printed:

```text
PASS: 26.60 commands removed, canonical collision NBT, min/max mirroring, fractional bounds, block-entity fields, bone visibility and custom item sounds.
```

`tests/protocol.php` (`Protocol integration passed: 2225 / 1.26.60`), `tools/doctor.php` (exit 0) and `examples/CustomiesShowcase/tests/guide.php` also passed at `ed56066` on both hosts.

### Compatibility workflow

[`.github/workflows/compatibility.yml`](https://github.com/HydroGames-dev/Customies-lotl/blob/ed56066976d4d63f0138b25350faa0004b9742e6/.github/workflows/compatibility.yml):

| Name | Axolotl commit | BedrockProtocol override |
| --- | --- | --- |
| `release-26.60` | `f5e6a67fdf2108cf63196c06db1eb5c0d400d4c8` | none |
| `stable-26.60` | `61eb9b4e23457145efd39ae4785825d4045c765f` | none |
| `protocol-master-26.60` | `61eb9b4…` | `dev-master#64eae48f05b8d1e4d474ead89711600996f1c5af` |

Each job runs `php tools/doctor.php .compat/host`, `php tests/protocol.php .compat/host`, `php tests/mc2660.php .compat/host` and `php examples/CustomiesShowcase/tests/guide.php .compat/host`.

## Worked examples

`boxes.php` was run as `php boxes.php CUSTOMIES_CHECKOUT HOST` at `5a1930c` (1.6.0), at `ed56066` (1.7.0) and at `feat/ai-made`, on Axolotl 5.51.4. It uses the same `show()` helper as the [pre-1.6 examples](wiki-before-1-6.html#worked-examples).

### The mirror, appending and disabled collision

The box is Mojang's asymmetric example, as used in `tests/mc2660.php`:

```php
$box = new Box(new Vector3(-8, 0, -8), new Vector3(12, 24, 8));
show('origin/size -> toNbtArray()', $box->toNbtArray());
$collision = (new CollisionBoxComponent())->addBox($box)->addBox(Box::defaultBox());
show('boxes after two addBox()', count($collision->getValue()['boxes']));
$disabled = NBT::getTagType((new CollisionBoxComponent(false))->getValue());
show('disabled boxes tag', get_class($disabled->getListTag('boxes')) . ' with ' . count($disabled->getListTag('boxes')) . ' entries');
```

At 1.6.0:

```text
origin/size -> toNbtArray()        {"minX":0,"minY":0,"minZ":0,"maxX":12,"maxY":24,"maxZ":8}
boxes after two addBox()           1
disabled boxes tag                 pocketmine\nbt\tag\ListTag with 1 entries
```

At 1.7.0:

```text
origin/size -> toNbtArray()        {"minX":4,"minY":0,"minZ":0,"maxX":16,"maxY":24,"maxZ":8}
boxes after two addBox()           2
disabled boxes tag                 pocketmine\nbt\tag\ListTag with 0 entries
```

The box spans geometry X −8…4. Mirrored, that is voxel X 4…16, not 0…12. The second `addBox()` no longer replaces the first. Disabled collision sends an empty list instead of one empty compound.

### Min/max and fractional server boxes

```php
show('fromMinMax(4,0,0 / 16,24,8)', Box::fromMinMax(new Vector3(4, 0, 0), new Vector3(16, 24, 8))->toNbtArray());
$local = new AxisAlignedBB(0.125, 0.0, 0.25, 0.15625, 1.5, 0.75);
$restored = Box::fromBlockAABB($local)->toBlockAABB();
show('fromBlockAABB()->toBlockAABB()', [$restored->minX, $restored->minY, $restored->minZ, $restored->maxX, $restored->maxY, $restored->maxZ]);
```

```text
fromMinMax(4,0,0 / 16,24,8)        {"minX":4,"minY":0,"minZ":0,"maxX":16,"maxY":24,"maxZ":8}
fromBlockAABB()->toBlockAABB()     [0.125,0,0.25,0.15625,1.5,0.75]
```

`fromMinMax()` gives the same voxel box as the geometry example above, so both inputs describe one volume. A server box only 0.03125 blocks (half a pixel) wide survives the round trip. In 1.6.0 the size would have been forced to a whole pixel.

### Rejections

```php
foreach([
	'fromMinMax reversed X' => static fn() => Box::fromMinMax(new Vector3(8, 0, 0), new Vector3(4, 16, 16)),
	'zero size' => static fn() => new Box(new Vector3(0, 0, 0), new Vector3(0, 1, 1)),
	'NAN origin' => static fn() => new Box(new Vector3(NAN, 0, 0), new Vector3(1, 1, 1)),
	'17th box' => static fn() => (new CollisionBoxComponent())->addBoxes(array_fill(0, 17, $box)),
] as $label => $bad){
	try { $bad(); show($label, 'accepted'); } catch(InvalidArgumentException $e){ show($label, $e->getMessage()); }
}
```

```text
fromMinMax reversed X              Min/max collision bounds must be finite, increasing and within 16x24x16 pixels
zero size                          Collision box sizes must be positive
NAN origin                         Collision box coordinates must be finite
17th box                           At most 16 collision boxes are allowed
```

On `feat/ai-made` every line is the same except the last, which reads `At most 16 collision boxes are allowed on Bedrock 1.26.60`.

### Block entity and sounds

These values are the ones `tests/mc2660.php` and the Showcase catalog use:

```php
$entity = new BlockEntityComponent(true, 9, true, 'container.test.title');
show('BlockEntityComponent value', $entity->getValue());
try { new BlockEntityComponent(false, null, false, 'title'); } catch(InvalidArgumentException $e){ show('title without container', $e->getMessage()); }
show('SwingSounds custom', (new SwingSoundsComponent('showcase.chime', SoundEvent::ATTACK_STRONG, 'showcase.chime'))->getValue());
show('DurabilitySensor custom', (new DurabilitySensorComponent([['durability' => 10, 'sound_event' => 'showcase.chime']]))->getValue());
```

```text
BlockEntityComponent value         {"dynamic_properties":true,"entity_storage":true,"container":{"slot_count":9,"title":"container.test.title"}}
title without container            Container title requires a container and 1-256 UTF-8 characters
SwingSounds custom                 {"attack_critical_hit":"showcase.chime","attack_hit":"attack.strong","attack_miss":"showcase.chime"}
DurabilitySensor custom            {"durability_thresholds":[{"durability":10,"sound_event":"showcase.chime"}]}
```

## Upgrade notes

From `docs/changes-1.7.0.md`, checked against the code:

1. Back up and stop the server. Upgrade the host with its own consistent lockfile to API 5.51.0. Install one copy of the Customies library. If you use the Showcase, update its pack. Then restart and reconnect. Definitions must still register before the worker snapshot; there is no hot reload.
2. Remove any use of `/customies` or `customies.command.status`. Run `php tools/doctor.php HOST` or call `Diagnostics::report()` from your own code.
3. Review every asymmetric `new Box(origin, size)`. Boxes that are not centered on X now appear mirrored compared with 1.6.0. To make server and client agree, build boxes from your server shape with `Box::fromBlockAABB()`, or from voxel data with `Box::fromMinMax()`.
4. If you passed block-local units (0–1) to `Box::fromAABB()`, switch to `fromBlockAABB()`. `fromAABB()` expects geometry pixels.
5. Code that relied on the second `addBox()` replacing the first now gets two boxes. Remove the extra call.
6. More than 16 boxes now throws. On 1.10.0 and later, use `CollisionBoxComponent::getMaxBoxes()`.

## Limits and what was not verified

- No Bedrock client was connected. Collision feel, targeting, custom sound playback and acceptance of the experimental `entity_storage`/`container.title` fields by a client were not observed.
- The three CI hosts were not rebuilt locally. All commands ran on Axolotl 5.51.3 and 5.51.4, both protocol 2225.
- The packaged-server boot described in `docs/changes-1.7.0.md` was not repeated. That boot registered 73 blocks, 3210 states and 139 item entries; the same note mentions a Windows LevelDB error on fresh-world generation.
- The X mirror follows Mojang's canonical 26.60 data, as compared in `tests/mc2660.php`. In-game rendering of mirrored boxes was not checked.
- The Showcase stair models were not changed in this release. [1.8.0](wiki-1-8.html) mirrored their model X origins to match.
