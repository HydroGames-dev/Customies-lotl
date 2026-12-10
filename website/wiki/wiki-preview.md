<!-- title: Bedrock 1.26.70 and 1.27.0.20 previews | description: The feat/preview_updates branch corrects base_time_to_destroy, adds show_ui_on_interaction and the new sounds, teaches the converter format 1.26.70, and ships the CustomiesPreview example. -->
The `feat/preview_updates` branch follows Bedrock's 1.26.70 and 1.27.0.20 previews on top of
`feat/ai-made` (Customies 1.11.0). It corrects how `base_time_to_destroy` is converted, adds the container
field `show_ui_on_interaction` and the new sounds behind version checks, teaches the website converter format
1.26.70 files, and adds the CustomiesPreview example plugin, which uses every change with a 26.60 fallback.

> **Merged into 1.12.0.** Minecraft 26.70 was released on 8 December 2026 and Axolotl 5.53.0 runs it.
> This branch was merged into the main code for [1.12.0](wiki-1-12.html), released on 10 December 2026, which checks every change below
> against the released data (none needed changing) and makes 26.70 the target. This page describes the
> branch as it was built, on the preview data.

## Summary

| Commit | Change |
| --- | --- |
| `0c17c03` | `BlockEntityComponent` `showUiOnInteraction` and the `container_show_ui` gate; 27 `SoundEvent` cases; converter reads `format_version` (32 boxes, named shapes, show_ui field); `base_time_to_destroy` passed through; `component-coverage.php --beta` fix and beta classification; docs, API reference and changelog |
| `5853f7a` | `BRANCH-CHANGES.md` records every change on the branch with its reason; removes the accidentally committed `proxy/waterdogpe/build/CustomiesProxy.jar` (built by `proxy/waterdogpe/build.sh`) |
| `98013fa` | Neutral wording in `BRANCH-CHANGES.md` |
| `8c600a4` | [`examples/CustomiesPreview`](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/preview_updates/examples/CustomiesPreview); CI steps; corrects the sound numbering note in the version record |
| `51ed2e9` | `BRANCH-CHANGES.md` records the example plugin |
| `1e6c119` | The 1.11.1 fixes from `feat/ai-made`; see [1.11.0](wiki-1-11.html#after-1110-on-featai-made) |

All changes appear under "1.12.0 · Unreleased" in
[CHANGELOG.md](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/preview_updates/CHANGELOG.md).
The target is unchanged: Axolotl API 5.51.0, protocol 2225 (Minecraft 26.60). The 1.26.70 behavior switches
on only when the host is Axolotl's `bedrock-1.26.70` branch (protocol 2259). Background on the version gates
and the 2259 host is on [wiki-1-11.html](wiki-1-11.html).

The references used throughout:

| Reference | Version |
| --- | --- |
| Axolotl `bedrock-1.26.70` `d520d54` | Protocol 2259, Bedrock 1.26.70, vanilla data from the 1.26.70.26 preview, development branch |
| Axolotl stable `938ab53` | Protocol 2225, 5.51.4 development build |
| Axolotl 5.51.3, 5.52.0 | Protocol 2225 releases (5.52.0 with hashed block network IDs) |
| Mojang `bedrock-samples` | 1.26.60.5 release `15701fa`; previews 1.26.70.26 `5da555c` and 1.27.0.20 `5258bd1` |

## base_time_to_destroy is passed through

### The problem

Format 1.26.70 renames `minecraft:destructible_by_mining.seconds_to_destroy` to `base_time_to_destroy`.
Mojang's 1.26.70 schema describes the new field as server ticks. Customies 1.10.0 and 1.11.0 believed the
schema and divided the number by 20 when converting a pack, so a block written as `base_time_to_destroy: 1.5`
was sent to clients as `0.075`. Customies 1.9.x did not know the field at all and gave such blocks a zero
mining time.

### Evidence

Two independent sources show that the number keeps its old meaning.

Mojang's own vanilla behavior pack in the preview `bedrock-samples` uses the new name with the old values.
26 block files are format 1.26.70 and use `base_time_to_destroy`: ten with 0.5, fifteen with 0.75 and one with
2. The 26.60 pack has no file with the field.

```json
{
  "format_version": "1.26.70",
  "minecraft:block": {
    "description": { "identifier": "minecraft:calcite_stairs" },
    "components": {
      "minecraft:destructible_by_mining": { "base_time_to_destroy": 0.75 }
    }
  }
}
```

(Excerpt of `calcite_stairs.block.json`; other components omitted.)

The 2259 host networks those blocks unchanged. Its `data_driven_blocks.nbt`, which Axolotl sends to clients,
was read with a short script that prints the `destructible_by_mining` tag of five blocks:

| Block | 1.26.70 pack value | Networked on the 2259 host |
| --- | --- | --- |
| `calcite_stairs` | 0.75 | `value` FloatTag 0.75 |
| `polished_calcite` | 0.75 | `value` FloatTag 0.75 |
| `packed_ice_brick_slab` | 0.5 | `value` FloatTag 0.5 |
| `chiseled_soulshale` | 2 | `value` FloatTag 2 |
| `black_concrete_slab` (control) | `seconds_to_destroy: 1.8` in a format 1.26.50 file | `value` FloatTag 1.8, the same on the 26.60 host |

The networked form is still one float named `value`, and a file with the old name and a file with the new name
are networked the same way. Read as ticks, `calcite_stairs` would have been sent as 0.0375 instead of 0.75.

### What the converter does now

`website/authoring-lib.js` copies `base_time_to_destroy` into `DestructibleByMiningComponent` unchanged and adds
a review note. Supplying both names is still rejected.

```text
components.minecraft:destructible_by_mining: base_time_to_destroy (1.5, format 1.26.70) is sent unchanged, like seconds_to_destroy; set matching PHP hardness.
```

`website/authoring.test.cjs` checks that `base_time_to_destroy: 1.5` becomes
`new B\DestructibleByMiningComponent(1.5)`, and `website/check-php.php` loads the generated class on a host and
checks that the published `value` is `1.5`. The website's migration page and protocol article were corrected.

## show_ui_on_interaction

### What it is

Mojang's 1.26.70.26 container schema adds `show_ui_on_interaction` (default true) to
`minecraft:block_entity.container`. False tells the client not to open the container screen when the block
is used; the block's normal interaction runs instead. A plugin can then open its own form or inventory.

`BlockEntityComponent` gains a fifth constructor parameter, `bool $showUiOnInteraction = true`. False needs a
container (`$slotCount`), otherwise the constructor throws.

### The gate

26.60 clients do not know the field, so it is behind a new `BedrockVersion` gate:

```php
public const FEATURES = [
	'collision_box_32' => '1.26.70',
	'collision_box_shape' => '1.26.70',
	'container_show_ui' => '1.26.70'
];
```

`tools/doctor.php` lists the gate under `bedrock_features`, and `BedrockVersion::describe()` returns it with the
others.

### Network form

`getValue()` now returns `getValueFor(BedrockVersion::host())`. `getValueFor()` adds
`container.show_ui_on_interaction: false` only when the parameter is false and the version passes the gate.
The default (true) is never sent, so existing definitions are unchanged on every host. Output from the
CustomiesPreview locker (`new BlockEntityComponent(false, 9, false, 'Frost Locker', showUiOnInteraction: false)`)
on the 2259 host:

```text
1.26.60 {"dynamic_properties":false,"container":{"slot_count":9,"title":"Frost Locker"}}
1.26.70 {"dynamic_properties":false,"container":{"slot_count":9,"title":"Frost Locker","show_ui_on_interaction":false}}
1.27.0 {"dynamic_properties":false,"container":{"slot_count":9,"title":"Frost Locker","show_ui_on_interaction":false}}
```

`NBT::getTagType()` turns the array into the tag that `CustomiesBlockFactory` stores under
`components.minecraft:block_entity` of the block's `BlockPaletteEntry`; `CustomiesListener` puts the palette
into `StartGamePacket`. The boolean becomes a byte, like the other container flags:

```text
TAG_Compound={
  "dynamic_properties" => TAG_Byte=0
  "container" => TAG_Compound={
    "slot_count" => TAG_Int=9
    "title" => TAG_String="Frost Locker"
    "show_ui_on_interaction" => TAG_Byte=0
  }
}
```

### The networked name is unverified

No vanilla block in the 2259 host's `data_driven_blocks.nbt` sends `show_ui_on_interaction`, so there is no
networked example to copy. Customies uses the schema name and a byte, following the other container fields
(`slot_count`, `title`). Whether 1.26.70 clients read it under that name has not been checked with a client.

### Converter support

The converter reads `block_entity.container.show_ui_on_interaction`. False becomes the fifth constructor
argument and adds a review note; a value that is not a boolean is rejected.

```text
components.minecraft:block_entity.container.show_ui_on_interaction: sent to Bedrock 1.26.70 and later clients only; open your own form or inventory from PHP.
```

## SoundEvent additions

`SoundEvent` is the string enum used by `InstrumentSoundComponent`, `SwingSoundsComponent`,
`UseModifiersComponent` (`startSound`) and `DurabilitySensorComponent` (`sound_event`). It now lists every
name in Mojang's 1.27.0.20 `LevelSoundEvent` schema (576 names) plus the 27 `note.*` instrument names it already
had: 603 cases, 27 more than before.

### New in Bedrock 1.26.70

Each of these cases carries the doc comment "Bedrock 1.26.70 and later; earlier clients do not know this
sound." There is no gate for sounds: a plugin that targets both versions checks
`BedrockVersion::isAtLeast('1.26.70')` itself, as the example does.

| Case | Value |
| --- | --- |
| `CONVERT_TO_FROSTBITE` | `convert_to_frostbite` |
| `CONVERT_TO_ZOMBIE` | `convert_to_zombie` |
| `CRACK` | `crack` |
| `ICE_BALL_THROW` | `ice_ball.throw` |
| `RECORD_FLURRY` | `record.flurry` |
| `IMITATE_FROSTBITE` | `imitate.frostbite` |

### Older sounds that were missing

Every 26.60 client knows these; they were absent from `SoundEvent` before:

`RECORD_NULL` (`record.null`) and 20 parrot imitations: `IMITATE_EVOCATION_ILLAGER`, `IMITATE_GHAST`,
`IMITATE_HUSK`, `IMITATE_MAGMA_CUBE`, `IMITATE_POLAR_BEAR`, `IMITATE_SHULKER`, `IMITATE_SILVERFISH`,
`IMITATE_SKELETON`, `IMITATE_SLIME`, `IMITATE_SPIDER`, `IMITATE_STRAY`, `IMITATE_VEX`,
`IMITATE_VINDICATION_ILLAGER`, `IMITATE_WITCH`, `IMITATE_WITHER`, `IMITATE_WITHER_SKELETON`, `IMITATE_WOLF`,
`IMITATE_ZOMBIE`, `IMITATE_ZOMBIE_PIGMAN`, `IMITATE_ZOMBIE_VILLAGER`. Each value is `imitate.` followed by the
lowercase mob name.

### Sound IDs on the 2259 host and ice_ball.break

Axolotl's `level_sound_id_map.json` numbers the sounds. Comparing the 26.60 host's map (570 names) with the
2259 host's map (575 names) gives exactly these differences:

| ID | 26.60 host | 2259 host |
| --- | --- | --- |
| 614 | `ice_ball.break` | `convert_to_frostbite` |
| 615 | (none) | `convert_to_zombie` |
| 616 | (none) | `crack` |
| 617 | (none) | `ice_ball.throw` |
| 618 | (none) | `record.flurry` |
| 619 | (none) | `imitate.frostbite` |

No other ID changes. Mojang's schema agrees: the 26.60 list has 571 names including `ice_ball.break`; the
1.26.70.26 and 1.27.0.20 lists are identical, have 576 names, and drop `ice_ball.break`. `SoundEvent` never had
`ice_ball.break`, so nothing was removed.

The changed ID does not affect Customies. Component fields send sound names, and on all four hosts
`LevelSoundEventPacket` stores `public string $sound` and writes it with `CommonTypes::putString()`, so the
name, not the number, goes over the wire. An earlier version of the version record said the 2259 host
"renumbers the sounds after `convert_to_stray`"; that was wrong and is corrected in `8c600a4`.

The hosts' `LevelSoundEvent` constant class has five names that are in neither map nor Mojang's schema:
`lt.reaction.glow_stick`, `lt.reaction.glow_stick_2`, `lt.reaction.luminol`, `lt.reaction.salt` and
`spawn.baby`. Checks of sound names should therefore use the host's `level_sound_id_map.json`, as the
example's test does, not the constant class.

## Converter changes

All in `website/authoring-lib.js`, used by the browser converter and by Node.

### format_version

`convert()` passes `input.format_version` to each component adapter. A new helper decides whether a file is
at least a given format:

```javascript
function versionAtLeast(format,minimum){
  if(typeof format!=='string'||!/^\d+(\.\d+){1,3}$/.test(format))return false;
  const a=format.split('.').map(Number),b=minimum.split('.').map(Number);
  for(let i=0;i<Math.max(a.length,b.length);i++){const x=a[i]??0,y=b[i]??0;if(x!==y)return x>y;}
  return true;
}
```

Missing or malformed versions count as older, so a file without `format_version` gets 26.60 rules.

### Collision boxes

| Input | Format before 1.26.70 | Format 1.26.70 or later |
| --- | --- | --- |
| Up to 16 boxes | Converted | Converted |
| 17 to 32 boxes | Error: `at most 16 boxes on Bedrock 26.60 (format 1.26.70 and 1.26.70 hosts allow 32).` | Converted, with a note that the PHP needs a 1.26.70 host |
| More than 32 boxes | Error | Error: `at most 32 boxes.` |
| `min`/`max` fields | Converted, with a note that a 26.60 pack should use `origin`/`size` | Converted |
| `origin`/`size` fields | Converted | Converted, with a note to update the file to `min`/`max` |

The generated class still calls `CollisionBoxComponent::addBoxes()`, which throws on a 26.60 host when given
more than 16 boxes. The note says so:

```text
components.minecraft:collision_box: 32 boxes need a Bedrock 1.26.70 or later host; 26.60 hosts reject more than 16.
```

### Named shapes

Format 1.26.70 lets `minecraft:collision_box` be a shape identifier. Mojang marks shapes as part of the
VoxelShape experiment. Two names have exact box equivalents, which need no experiment:

| Shape | Converted to | Server collision |
| --- | --- | --- |
| `minecraft:unit_cube` | `(new B\CollisionBoxComponent())->addBoxes([Box::fromMinMax(new Vector3(0, 0, 0), new Vector3(16, 16, 16))])` | One full `AxisAlignedBB(0, 0, 0, 1, 1, 1)` |
| `minecraft:empty` | `new B\CollisionBoxComponent(false)` | No boxes |
| Any other identifier | Error: `custom voxel shape … is experimental (VoxelShape); use boxes, minecraft:unit_cube or minecraft:empty.` | |

A shape name in a file older than format 1.26.70 is an error (`named shapes need format_version 1.26.70 or
later.`). Each converted shape adds a note:

```text
components.minecraft:collision_box: minecraft:empty needs the VoxelShape experiment in a pack; converted to the equivalent disabled collision, which needs none.
```

### Tests

`website/authoring.test.cjs` adds: 32 boxes accepted at format 1.26.70 with the host note; 33 rejected; 17
rejected at 1.26.60; `minecraft:empty` disables client and server collision; `minecraft:unit_cube` is a full
box; shapes rejected at 1.26.60; custom shapes rejected; `show_ui_on_interaction: false` converted and noted;
a non-boolean rejected; `origin`/`size` in a 1.26.70 file noted. Two fixtures (`mining_time`,
`format_1_26_70`) go to `website/check-php.php`, which loads them on a real host and checks the published
`value` of 1.5, the disabled collision box and that `show_ui_on_interaction` reaches 1.26.70 only.

## component-coverage.php --beta

`tools/component-coverage.php` compares Mojang's schemas with the components Customies wraps. Two changes:

- **Beta item schema found.** With `--beta` the tool found no item schema, because Mojang names the file
  `Item Components (Beta).json`. The pattern now accepts the suffix:
  `#^metadata/json_schemas/server/item/([0-9.]+|beta)/Item Components(?: \(Beta\))?\.json$#`.
- **Beta-only components classified.** A new `BETA_UNWRAPPED` list holds components that exist only in the
  beta schemas, that no vanilla block sends, and that Customies therefore does not wrap. They are reported as
  "beta, not wrapped" instead of "new", so `--strict` does not fail on them.

```php
const BETA_UNWRAPPED = [
	'block' => [
		'minecraft:climbable' => 'beta schema of the 1.26.70 and 1.27.0.20 previews: makes a block climbable like a ladder; networked form unverified',
		'minecraft:flammable.infinite_burning' => '1.27.0.20 preview beta schema field of a wrapped component; networked name unverified'
	],
	'item' => []
];
```

The tool compares component names only, so the `flammable.infinite_burning` entry records a field for
reference and never matches. Against the 1.27.0.20 preview with `--beta`:

```text
[block] schema beta: 54 components; 34 wrapped by Customies
  ...
  beta, not wrapped (1):
    minecraft:climbable: beta schema of the 1.26.70 and 1.27.0.20 previews: makes a block climbable like a ladder; networked form unverified
  ...
[item] schema beta: 44 components; 42 wrapped by Customies
```

## 1.27.0.20 findings

- The released-format schemas add no block or item components. `component-coverage.php … --strict` against
  the 1.27.0.20 preview reports block schema 1.27.0 with 53 components (34 wrapped, 8 server-side, 11
  deprecated) and item schema 1.26.70 with 44 (42 wrapped, 2 server-side), nothing new, and exits 0.
- The beta schemas add `minecraft:climbable` (already in the 1.26.70.26 beta schema) and the
  `flammable.infinite_burning` field (fire on top burns forever; needs `destroy_chance_modifier: 0`), found
  only in the 1.27.0.20 beta files `Flammable Component (beta).json` and `Detailed Flammable (beta).json`.
  Neither is wrapped.
- The sound list is identical to 1.26.70.26.
- No Axolotl branch targets 1.27, so Customies has no 1.27 version profile. `BedrockVersion` gates opened at
  1.26.70 apply to 1.27 as well (`getValueFor('1.27.0')` sends `show_ui_on_interaction`).

## API reference

### BlockEntityComponent

`customiesdevs\customies\block\component\BlockEntityComponent` (final, implements `BlockComponent`).

| Member | Behavior |
| --- | --- |
| `public function __construct(bool $dynamicProperties = false, ?int $slotCount = null, bool $entityStorage = false, ?string $containerTitle = null, bool $showUiOnInteraction = true)` | New last parameter. False stops the client opening the container screen when the block is used. Throws `InvalidArgumentException('showUiOnInteraction requires a container')` when false and `$slotCount` is null. Existing checks unchanged: slot count 1–54, title 1–256 UTF-8 characters and only with a container |
| `public function getValueFor(string $version): array` | New. The networked form for clients on `$version` (network or display version, as `BedrockVersion::normalize()` accepts). Adds `container.show_ui_on_interaction = false` only when the parameter is false and `container_show_ui` is supported for `$version` |
| `public function getValue(): array` | Now `getValueFor(BedrockVersion::host())` |
| `public function hasContainer(): bool` | Unchanged: true when a slot count was given |
| `public function getName(): string` | Unchanged: `minecraft:block_entity` |

### BedrockVersion

`customiesdevs\customies\network\BedrockVersion` (final, static). Only `FEATURES` changed; the rest is listed
because the example uses it.

| Member | Behavior |
| --- | --- |
| `public const FEATURES` | Adds `'container_show_ui' => '1.26.70'` |
| `public const COLLISION_BOX_LIMIT = 16`, `public const COLLISION_BOX_LIMIT_1_26_70 = 32` | Unchanged |
| `public static function host(): string` | The host's `ProtocolInfo::MINECRAFT_VERSION_NETWORK`, e.g. `1.26.70` |
| `public static function isAtLeast(string $minimum, ?string $version = null): bool` | Compares major.minor.patch; build numbers are ignored |
| `public static function supports(string $feature, ?string $version = null): bool` | Throws `InvalidArgumentException` for an unknown gate name |
| `public static function getCollisionBoxLimit(?string $version = null): int` | 32 when `collision_box_32` is supported, otherwise 16 |
| `public static function describe(?string $version = null): array` | `array<string, array{minimum: string, enabled: bool}>`, now with three gates |
| `public static function normalize(string $version): string` | Accepts `1.26.60`, `1.26.70.21`, `26.60`, `v26.60` |

### SoundEvent

`customiesdevs\customies\item\properties\SoundEvent` (`enum SoundEvent: string`): 27 new cases, listed above.
No case was removed or renamed.

### Component classes that take sounds (unchanged signatures)

| Class | Sound parameters |
| --- | --- |
| `block\component\InstrumentSoundComponent` | `__construct(SoundEvent|string|null $upNote = "note.harp", SoundEvent|string|null $downNote = "note.none")` |
| `item\component\SwingSoundsComponent` | `__construct(SoundEvent|string $critical = SoundEvent::ATTACK_CRITICAL, SoundEvent|string $hit = SoundEvent::ATTACK_STRONG, SoundEvent|string $miss = SoundEvent::ATTACK_NODAMAGE)` |
| `item\component\UseModifiersComponent` | `__construct(float $movementModifier = 1.0, float $useDuration = 0.0, bool $emitVibrations = false, SoundEvent|string|null $startSound = null, string $startUsing = 'always')` |
| `item\component\DurabilitySensorComponent` | `__construct(array $durabilityThresholds = [])`, each threshold `array{durability: int, particle_type?: ParticleType|null, sound_event?: SoundEvent|string|null}` |

### Converter (website/authoring-lib.js)

`convert(source, {className})` keeps its signature. Internal changes: `boxes(v, path = 'collision', limit = 32)`
accepts a shape string; `adapter(kind, name, v, notes, path, format)` receives the file's `format_version`;
`versionAtLeast(format, minimum)` is new. The `minecraft:block_entity` adapter emits a fifth argument `false`
when `show_ui_on_interaction` is false.

### tools/component-coverage.php

New constant `BETA_UNWRAPPED` (`array<'block'|'item', array<string, string>>`) and output group
`beta, not wrapped`. Arguments are unchanged: `php tools/component-coverage.php /path/to/bedrock-samples [ref] [--beta] [--strict]`.

## The CustomiesPreview example

[`examples/CustomiesPreview`](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/preview_updates/examples/CustomiesPreview)
([README](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/preview_updates/examples/CustomiesPreview/README.md))
is a plugin with 7 blocks, 3 items and an original resource pack drawn by
`tools/generate_assets.py` (Pillow, deterministic). It decides once, at startup, from the host version.

| ID | Shows | 1.26.70 host | 26.60 host |
| --- | --- | --- | --- |
| `preview:rime_dome` | Collision box limit | 32 boxes | 16 boxes |
| `preview:frost_locker` | `showUiOnInteraction: false` | PHP form menu | Server inventory window |
| `preview:rime_chime` | The six new sounds | Plays them | Plays fallbacks |
| `preview:echo_chime` | Older `IMITATE_*` cases | Same | Same |
| `preview:hoarfrost_spikes` | 32-box format 1.26.70 conversion | `HoarfrostSpikes` | `HoarfrostSpikesLegacy` (16 boxes, format 1.26.60) |
| `preview:rime_bricks` | `minecraft:unit_cube` | Full box | Same |
| `preview:powder_drift` | `minecraft:empty` | No collision | Same |
| `preview:ice_ball` | `ice_ball.throw` | `ice_ball.throw` | `throw` |
| `preview:icebreaker` | `crack`, `convert_to_frostbite`, `convert_to_zombie` | Those sounds | Fallbacks |
| `preview:frostbite_whistle` | `imitate.frostbite` | `imitate.frostbite` | `imitate.stray` |

Example helpers (all `public static`):

| Class | Method | Returns |
| --- | --- | --- |
| `PreviewSounds` | `hasNewSounds(?string $version = null): bool` | Whether clients on `$version` know the 1.26.70 sounds |
| `PreviewSounds` | `pick(SoundEvent $sound, ?string $version = null): SoundEvent` | `$sound`, or its fallback from `FALLBACKS` |
| `PreviewSounds` | `newSounds(?string $version = null): array` | The six sounds or their fallbacks |
| `PreviewSounds` | `play(Position $position, SoundEvent $sound): void` | Broadcasts `LevelSoundEventPacket::nonActorSound()` to viewers |
| `RimeDome` | `tiersFor(int $maxBoxes): int` | 32 or 16; throws `InvalidArgumentException` below 16 |
| `FrostLocker` | `blockEntity(): BlockEntityComponent` | The locker's block entity component |
| `FrostLocker` | `interactionMode(?string $version = null): string` | `menu` or `inventory` |
| `PreviewContent` | `spikesClass(int $maxBoxes): string` | `HoarfrostSpikes` (32+) or `HoarfrostSpikesLegacy` |
| `VersionReport` | `lines(?string $version = null): array` | The startup log lines |

## Worked examples

Every output below was produced by running the code against the hosts named.

### A block that uses the host's collision box limit

`RimeDome` chooses its model from `CollisionBoxComponent::getMaxBoxes()` and registers the same boxes on the
client and the server:

```php
public function __construct(int $id, ?int $tiers = null){
	$this->tiers = $tiers ?? self::tiersFor(B\CollisionBoxComponent::getMaxBoxes());
	$this->addComponent(new B\DisplayNameComponent('Rime Dome'));
	$this->addComponent(new B\GeometryComponent('geometry.preview.rime_dome_' . $this->tiers));
	$this->addComponent(new B\MaterialInstancesComponent([new Material('*', 'preview_rime_dome')]));
	$this->addComponent((new B\CollisionBoxComponent())->addBoxes(self::boxes($this->tiers)));
	$this->addComponent(new B\SelectionBoxComponent(true));
	$this->addComponent(new B\DestructibleByMiningComponent(1.0));
	$this->addComponent(new B\MapColorComponent('#f0f8fc'));
	parent::__construct(new BlockIdentifier($id), 'Rime Dome', new BlockTypeInfo(new BlockBreakInfo(1.0)));
}
```

1. `tiersFor(32)` is 32 and `tiersFor(16)` is 16; `tiersFor(8)` throws
   `No Rime Dome model fits 8 collision boxes`.
2. `boxes(16)` returns 16 slabs, each one pixel tall; half-widths from the bottom are
   `[8,8,8,8,7.5,7.5,7.5,7,7,6.5,6,6,5.5,4.5,4,3]` pixels.
3. On the 2259 host the collision component's envelope is `{"enabled":true,"shape":"","useVoxelShapes":false}`
   (`getValueFor('1.26.70')`), on 26.60 `{"enabled":true}`; the first box is
   `{"minX":0,"minY":0,"minZ":0,"maxX":16,"maxY":1,"maxZ":16}`.
4. Adding 32 boxes works on the 2259 host. On the 26.60 host it throws
   `At most 16 collision boxes are allowed on Bedrock 1.26.60`, which is why the example never registers the
   32-box model there.
5. `recalculateCollisionBoxes()` returns the same boxes as `AxisAlignedBB`, so server movement matches the
   client's collision.

### A container whose screen PHP opens

```php
public static function blockEntity(): B\BlockEntityComponent {
	return new B\BlockEntityComponent(false, LockerInventory::SLOTS, false, 'Frost Locker', showUiOnInteraction: false);
}

public static function interactionMode(?string $version = null): string {
	return BedrockVersion::supports('container_show_ui', $version) ? self::MODE_MENU : self::MODE_INVENTORY;
}

public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []): bool {
	if($player === null){ return false; }
	$tile = $this->getPosition()->getWorld()->getTile($this->getPosition());
	if(!$tile instanceof LockerTile){ return false; }
	if(self::interactionMode() === self::MODE_MENU){
		$player->sendForm(new LockerMenu($tile));
	}else{
		$player->setCurrentWindow($tile->getInventory());
	}
	return true;
}
```

1. The block is built with `new BlockIdentifier($id, LockerTile::class)`, so placing it creates a
   `LockerTile`. The plugin registers the tile in `onLoad()` with
   `TileFactory::getInstance()->register(LockerTile::class, [LockerTile::SAVE_ID, 'preview:frost_locker'])`.
2. The component's network form for each version is shown under "Network form" above.
   `interactionMode('1.26.70')` is `menu` and `interactionMode('1.26.60')` is `inventory`.
3. On a 1.26.70 host the client is told not to open its own screen, and `onInteract()` sends `LockerMenu`, a
   form with "Open the locker", "Store the held stack", "Take everything" and "Close". Its content line is
   `N/9 slots used` followed by the stacks.
4. 26.60 clients never receive the field. On a 26.60 host `onInteract()` opens the tile inventory as a server
   window, as PocketMine does for a chest.
5. In both cases the nine slots are `LockerTile`'s inventory and are saved with the world.

### New sounds with fallbacks

```php
public const FALLBACKS = [
	'CONVERT_TO_FROSTBITE' => SoundEvent::CONVERT_TO_STRAY,
	'CONVERT_TO_ZOMBIE' => SoundEvent::MOB_HUSK_CONVERT_TO_ZOMBIE,
	'CRACK' => SoundEvent::BLOCK_TURTLE_EGG_CRACK,
	'ICE_BALL_THROW' => SoundEvent::THROW,
	// No 26.60 music disc matches; record.null starts no music.
	'RECORD_FLURRY' => SoundEvent::RECORD_NULL,
	'IMITATE_FROSTBITE' => SoundEvent::IMITATE_STRAY
];

public static function pick(SoundEvent $sound, ?string $version = null): SoundEvent {
	return isset(self::FALLBACKS[$sound->name]) && !self::hasNewSounds($version) ? self::FALLBACKS[$sound->name] : $sound;
}
```

`pick(SoundEvent::CRACK, '1.26.60')` is `block.turtle_egg.crack`; `pick(SoundEvent::CRACK, '1.26.70')` is
`crack`. The items use `pick()` wherever they name a sound, for example
`new I\SwingSoundsComponent(critical: PreviewSounds::pick(SoundEvent::CRACK))` and the durability thresholds
of the Icebreaker:

```php
public const THRESHOLDS = [100 => 'CONVERT_TO_FROSTBITE', 20 => 'CONVERT_TO_ZOMBIE'];
// ...
foreach(self::THRESHOLDS as $durability => $sound){
	$thresholds[] = ['durability' => $durability, 'sound_event' => PreviewSounds::pick(constant(SoundEvent::class . '::' . $sound))];
}
$this->addComponent(new I\DurabilitySensorComponent($thresholds));
```

The Rime Chime plays the next sound from `newSounds()` on each use through `PreviewSounds::play()`; the Echo
Chime does the same with six older `IMITATE_*` cases that every client knows.

### Blocks converted from format 1.26.70 files

`definitions/rime_bricks.block.json` uses a named shape and the new mining field:

```json
"minecraft:collision_box": "minecraft:unit_cube",
"minecraft:destructible_by_explosion": { "explosion_resistance": 6 },
"minecraft:map_color": "#a3d8f0",
"minecraft:destructible_by_mining": { "base_time_to_destroy": 1.0 }
```

`node examples/CustomiesPreview/tools/convert.cjs` runs `website/authoring-lib.js` on all four files and writes
`converted/<Class>/<Class>.php` and `conversion-report.json` unchanged. The generated constructor:

```php
parent::__construct(new BlockIdentifier($id), 'Rime Bricks', new BlockTypeInfo(new BlockBreakInfo(1.0)));
$this->addComponent(new B\DisplayNameComponent('Rime Bricks'));
$this->addComponent(new B\GeometryComponent('minecraft:geometry.full_block'));
$this->addComponent(new B\MaterialInstancesComponent([new Material('*', 'preview_rime_bricks', RenderMethod::from('opaque'), TintMethod::from('none'), 1, true, false)]));
$this->addComponent((new B\CollisionBoxComponent())->addBoxes([Box::fromMinMax(new Vector3(0, 0, 0), new Vector3(16, 16, 16))]));
$this->addComponent(new B\DestructibleByExplosionComponent(6));
$this->addComponent(new B\MapColorComponent('#a3d8f0'));
$this->addComponent(new B\DestructibleByMiningComponent(1));
```

`powder_drift.block.json` uses `"minecraft:empty"` and becomes `new B\CollisionBoxComponent(false)` with a
`recalculateCollisionBoxes()` that returns no boxes. `hoarfrost_spikes.block.json` has 32 `min`/`max` boxes;
`hoarfrost_spikes_legacy.block.json` is the same identifier at format 1.26.60 with 16 `origin`/`size` boxes and
`seconds_to_destroy`. The plugin registers one or the other:

```php
public static function spikesClass(int $maxBoxes): string {
	return $maxBoxes >= 32 ? 'HoarfrostSpikes' : 'HoarfrostSpikesLegacy';
}
```

The converter puts each class in namespace `content` plus the lowercase class name. The plugin adds those
namespaces to the server's class loader in `onLoad()`, so async workers, which rebuild the block registry, can
load them:

```php
foreach(PreviewContent::convertedNamespaces($this->getFile() . 'converted') as $namespace => $directory){
	$this->getServer()->getLoader()->addPath($namespace, $directory);
}
```

`node examples/CustomiesPreview/tools/convert.cjs --check` exits 1 when the committed output differs from
what the converter produces now:

```text
PASS: 4 committed conversions match website/authoring-lib.js
```

### The startup log

`VersionReport::lines()` is logged in `onEnable()` and by `/cpreview report`. From the real-server test on the
2259 host:

```text
Bedrock 1.26.70 (protocol 2259), collision box limit 32
gate collision_box_32     from 1.26.70  active
gate collision_box_shape  from 1.26.70  active
gate container_show_ui    from 1.26.70  active
rime_dome: 32 collision boxes, geometry.preview.rime_dome_32
hoarfrost_spikes: converted HoarfrostSpikes (format 1.26.70, 32 boxes)
frost_locker: show_ui_on_interaction sent, use opens the PHP menu
sounds: 1.26.70 sounds in use (convert_to_frostbite, convert_to_zombie, crack, ice_ball.throw, record.flurry, imitate.frostbite)
```

And on the 26.60 stable host:

```text
Bedrock 1.26.60 (protocol 2225), collision box limit 16
gate collision_box_32     from 1.26.70  inactive
gate collision_box_shape  from 1.26.70  inactive
gate container_show_ui    from 1.26.70  inactive
rime_dome: 16 collision boxes, geometry.preview.rime_dome_16
hoarfrost_spikes: converted HoarfrostSpikesLegacy (format 1.26.60, 16 boxes)
frost_locker: show_ui_on_interaction not sent, use opens the server inventory window
sounds: 26.60 fallbacks (convert_to_frostbite -> convert_to_stray, convert_to_zombie -> mob.husk.convert_to_zombie, crack -> block.turtle_egg.crack, ice_ball.throw -> throw, record.flurry -> record.null, imitate.frostbite -> imitate.stray)
```

## Tools and tests

| Command | Checks |
| --- | --- |
| `php tests/versions.php HOST` | Adds: no `show_ui_on_interaction` for 1.26.60; `false` for 1.26.70; the default is not sent to 1.27.0; the tag is a `ByteTag`; `getValue()` follows the host; false without a container throws |
| `node website/authoring.test.cjs` | The converter cases listed under "Converter changes" |
| `php website/check-php.php HOST FIXTURES` | The `mining_time` and `format_1_26_70` fixtures on a real host |
| `php examples/CustomiesPreview/tests/verify.php HOST` | Registers the example and checks, per host: box counts on client and server, models against boxes, the spikes class, `show_ui_on_interaction` in `getValueFor()` and in the registered NBT, the locker menu actions, every sent sound against the host's `level_sound_id_map.json`, the converted blocks' collision and mining values, state round trips and resource pack references |
| `python3 examples/CustomiesPreview/tests/preview-server.py HOST --php PHP --port PORT` | Two real server processes on an isolated world (default port 19268). The first places every block and fills the locker; both check the startup log against the host's box limit, reload blocks, states, the `LockerTile` name and items from world storage, and ask every async worker for each placed state's class and network ID |
| `node examples/CustomiesPreview/tools/convert.cjs --check` | Committed converter output is current |

`.github/workflows/compatibility.yml` runs the three example commands on every host in the matrix and now
triggers on `examples/CustomiesPreview/**`.

Results for this branch:

| Host | Suite (`tools/doctor.php`, `tests/protocol.php`, `restarts.php`, `mc2660.php`, `versions.php`, `hashed-ids.php`, `run.php`, Showcase `guide.php`, `shapes.php`) | `verify.php` | `preview-server.py` |
| --- | --- | --- | --- |
| 2259 (`bedrock-1.26.70`) | Pass (`hashed-ids.php` skips) | Pass: 32 boxes, field sent, 14 sound names | Pass, 2 processes |
| Stable (2225) | Pass | Pass: 16 boxes, field withheld, 13 sound names | Pass, 2 processes |
| 5.51.3 | Pass (`hashed-ids.php` skips) | Pass: 16 boxes | Not run |
| 5.52.0 | Pass | Pass: 16 boxes | Not run |

`node website/authoring.test.cjs` passes. `convert.cjs --check` passes.

## Upgrading

- Convert packs again if they were converted from format 1.26.70 files with `base_time_to_destroy` by
  Customies 1.9.x (zero mining time) or 1.10.0/1.11.0 (the number divided by 20). Hand-written
  `DestructibleByMiningComponent` values are unaffected.
- `BlockEntityComponent`'s new parameter is last and optional; existing calls are unchanged and send the same
  data on every host.
- A `match` over `SoundEvent` without a `default` arm must handle the 27 new cases.
- Sounds new in 1.26.70 are not gated by the library. On a 26.60 host, sending one names a sound the client
  does not know; check `BedrockVersion::isAtLeast('1.26.70')` first, as `PreviewSounds::pick()` does.
- `CollisionBoxComponent::MAX_BOXES` stays 16. Use `getMaxBoxes()` for the host's limit, and keep a 16-box
  variant of any block that should also run on 26.60 hosts.
- The deleted `proxy/waterdogpe/build/CustomiesProxy.jar` was build output. Build it with
  `proxy/waterdogpe/build.sh`.

## Limits and what was not verified

- No Bedrock client was connected to any host. Client rendering, collision prediction, sound playback and
  whether 1.26.70 clients honour `show_ui_on_interaction` under that name are untested.
- The 2259 host is Axolotl's development branch with data from the 1.26.70.26 preview. The released 1.26.70
  may differ; gates taken from preview schemas are rechecked before a host update is accepted.
- `minecraft:climbable` and `flammable.infinite_burning` are not wrapped; their networked forms are unknown.
- Custom voxel shapes are not supported by the converter or the library.
- The example picks its behavior per host, not per player.
- Moving a world between a 1.26.70 host and a 26.60 host was not tested; the identifiers stay the same but
  the models and the spikes class change.
- The release-5.51.0 and protocol-master hosts were covered by CI only (the CI run of the example passed on
  all six matrix hosts); locally the real-server test ran on the 2259 and stable hosts.
