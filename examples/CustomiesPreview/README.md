# CustomiesPreview: Bedrock 26.70 specimens

An example plugin and original resource pack for the Bedrock 26.70 (1.26.70) features that
Customies 1.12.0 supports behind version gates. It was written against the 1.26.70 previews
and keeps its name; the features are now released. Each specimen uses a 1.26.70 feature on
1.26.70 hosts and falls back to something 26.60 clients understand on 26.60 hosts.
**7 blocks and 3 items.** The plugin needs Customies-Axolotl and Axolotl API 5.51.0. Version 1.1.1 needs
Customies 1.12.1 or later for `requireState()`; 1.1.0 runs on Customies 1.12.0.

Customies uses the host's codec and does not negotiate protocols, so the host decides
which clients connect: Axolotl 5.53.0 and later (protocol 2259) serve 26.70 clients,
Axolotl 5.51 and 5.52 (protocol 2225) serve 26.60 clients. The plugin checks the
host once, at startup, and registers the matching content. No Bedrock client has been
connected to either host while testing this example.

## Install

1. Build: `python3 tools/build.py --php /path/to/php` writes `dist/CustomiesPreview.phar`,
   `dist/Customies-Axolotl.phar`, `dist/CustomiesPreview.mcpack` and an install ZIP.
2. Stop the server and copy both PHARs into `plugins/`. Keep exactly one Customies
   installation.
3. Copy `CustomiesPreview.mcpack` into `resource_packs/` and add it to `resource_stack`
   in `resource_packs/resource_packs.yml` (the ZIP has an example). The pack's minimum
   engine version is 1.26.60.
4. Start the server. Operators can run `/cpreview report`, `/cpreview kit` or
   `/cpreview give <id>` (`preview:` is optional). The permission is
   `customiespreview.command` (default: operator).

## Version gates

`BedrockVersion` gates switch each feature on for the host's version. All three open at
1.26.70. The plugin logs them at startup, and `/cpreview report` repeats the log.

| Gate | 1.26.70 host | 26.60 host |
| --- | --- | --- |
| `collision_box_32` | `CollisionBoxComponent::getMaxBoxes()` is 32 | 16; registering more boxes throws |
| `collision_box_shape` | `collision_box` also sends `shape: ""` and `useVoxelShapes: false` | Not sent |
| `container_show_ui` | `BlockEntityComponent` sends `container.show_ui_on_interaction: false` | Not sent |

New sounds have no library gate. `PreviewSounds` uses them when
`BedrockVersion::isAtLeast('1.26.70')` is true and otherwise picks an older sound from
`PreviewSounds::FALLBACKS`.

Startup log on Axolotl 5.53.0 (protocol 2259):

```text
[CustomiesPreview] Bedrock 1.26.70 (protocol 2259), collision box limit 32
[CustomiesPreview] gate collision_box_32     from 1.26.70  active
[CustomiesPreview] gate collision_box_shape  from 1.26.70  active
[CustomiesPreview] gate container_show_ui    from 1.26.70  active
[CustomiesPreview] rime_dome: 32 collision boxes, geometry.preview.rime_dome_32
[CustomiesPreview] hoarfrost_spikes: converted HoarfrostSpikes (format 1.26.70, 32 boxes)
[CustomiesPreview] frost_locker: show_ui_on_interaction sent, use opens the PHP menu
[CustomiesPreview] sounds: 1.26.70 sounds in use (convert_to_frostbite, convert_to_zombie, crack, ice_ball.throw, record.flurry, imitate.frostbite)
```

Startup log on a 26.60 host (Axolotl 5.52.0, protocol 2225):

```text
[CustomiesPreview] Bedrock 1.26.60 (protocol 2225), collision box limit 16
[CustomiesPreview] gate collision_box_32     from 1.26.70  inactive
[CustomiesPreview] gate collision_box_shape  from 1.26.70  inactive
[CustomiesPreview] gate container_show_ui    from 1.26.70  inactive
[CustomiesPreview] rime_dome: 16 collision boxes, geometry.preview.rime_dome_16
[CustomiesPreview] hoarfrost_spikes: converted HoarfrostSpikesLegacy (format 1.26.60, 16 boxes)
[CustomiesPreview] frost_locker: show_ui_on_interaction not sent, use opens the server inventory window
[CustomiesPreview] sounds: 26.60 fallbacks (convert_to_frostbite -> convert_to_stray, convert_to_zombie -> mob.husk.convert_to_zombie, crack -> block.turtle_egg.crack, ice_ball.throw -> throw, record.flurry -> record.null, imitate.frostbite -> imitate.stray)
```

`VersionReport::lines('1.26.60')` prints the 26.60 report on any host, for comparison.

## Specimens

| ID | Shows | 1.26.70 host | 26.60 host |
| --- | --- | --- | --- |
| `preview:rime_dome` | As many collision boxes as the host allows | 32 boxes, `rime_dome_32` model | 16 boxes, `rime_dome_16` model |
| `preview:frost_locker` | `showUiOnInteraction: false` | Use opens a PHP form menu | Use opens the server's inventory window |
| `preview:rime_chime` | The six new sounds | Cycles through the six sounds | Cycles through their fallbacks |
| `preview:echo_chime` | Older `IMITATE_*` sounds new to `SoundEvent` | Same on both | Same on both |
| `preview:hoarfrost_spikes` | 32-box format 1.26.70 conversion | `HoarfrostSpikes`, 32 boxes | `HoarfrostSpikesLegacy`, 16 boxes from a 1.26.60 file |
| `preview:rime_bricks` | `collision_box: "minecraft:unit_cube"` | Full-block collision | Same |
| `preview:powder_drift` | `collision_box: "minecraft:empty"` | No collision, replaceable | Same |
| `preview:ice_ball` | `ice_ball.throw` | Throw plays `ice_ball.throw` | `throw` |
| `preview:icebreaker` | `crack`, `convert_to_frostbite`, `convert_to_zombie` | Critical hit and wear warnings use them | Fallbacks |
| `preview:frostbite_whistle` | `imitate.frostbite` | Plays it, once per second | `imitate.stray` |

### Rime Dome: the collision box limit

`src/RimeDome.php` builds a stepped ice dome from stacked slabs, one collision box per
slab. The slab count is `RimeDome::tiersFor(CollisionBoxComponent::getMaxBoxes())`: the
largest model (32 or 16 slabs) that fits the host's limit. Each slab is `16 / N` pixels
tall and narrows toward the top. The same boxes go to the client
(`CollisionBoxComponent::addBoxes()`) and to the server
(`recalculateCollisionBoxes()`), and `tools/generate_assets.py` writes a model whose
cubes match them exactly, so collision and visuals agree on both hosts.

```php
$this->tiers = $tiers ?? self::tiersFor(B\CollisionBoxComponent::getMaxBoxes());
$this->addComponent(new B\GeometryComponent('geometry.preview.rime_dome_' . $this->tiers));
$this->addComponent((new B\CollisionBoxComponent())->addBoxes(self::boxes($this->tiers)));
```

On a 26.60 host `addBoxes()` throws for more than 16 boxes, so the 32-slab model is never registered there.

### Frost Locker: a container the client does not open

`src/FrostLocker.php` registers a nine-slot titled container:

```php
new B\BlockEntityComponent(false, LockerInventory::SLOTS, false, 'Frost Locker', showUiOnInteraction: false)
```

On a 1.26.70 host the definition carries `container.show_ui_on_interaction: false`, so
the client should run normal block interaction instead of opening the container screen.
`onInteract()` then sends `LockerMenu`, a PHP form with four buttons: open the locker,
store the held stack, take everything, close. The items live in `LockerTile`, a native
tile that saves with the world.

26.60 clients never receive the field (`BlockEntityComponent::getValueFor('1.26.60')`
leaves it out). On a 26.60 host `onInteract()` opens the tile's inventory as a server
window, the way PocketMine opens a chest. The result on both hosts is the same nine
saved slots; only the menu is missing on 26.60.

No vanilla block sends `show_ui_on_interaction`, so whether 1.26.70 clients read the
field under this name is unverified.

### Rime Chime and Echo Chime: sounds

Each use plays the next of six sounds at the block, shows its name in the action bar
and stores its position in the state `preview:tone`. Both blocks also name two sounds
in `InstrumentSoundComponent`, which is experimental client metadata.

- Rime Chime cycles through `CONVERT_TO_FROSTBITE`, `CONVERT_TO_ZOMBIE`, `CRACK`,
  `ICE_BALL_THROW`, `RECORD_FLURRY` and `IMITATE_FROSTBITE` on 1.26.70 hosts. On 26.60
  hosts `PreviewSounds::pick()` swaps each for its fallback.
- Echo Chime cycles through `IMITATE_POLAR_BEAR`, `IMITATE_STRAY`, `IMITATE_SKELETON`,
  `IMITATE_WOLF`, `IMITATE_GHAST` and `IMITATE_SHULKER`. Every client knows these
  sounds; `SoundEvent` only gained them in Customies 1.12.0.

Sounds play through `LevelSoundEventPacket::nonActorSound()`, which carries the sound's
name, so no ID table is involved. `tests/verify.php` checks every sound the example
sends against the host's `level_sound_id_map.json`.

### Converted blocks: format 1.26.70 JSON

`definitions/` holds four behavior-pack block files. `tools/convert.cjs` converts them
with the website converter (`website/authoring-lib.js`) and writes each class and its
conversion report to `converted/<Class>/` unchanged. The plugin adds the converter's
namespaces (`content` + lowercase class name) to the server's class loader, which async
workers share.

| File | Format | Shows |
| --- | --- | --- |
| `hoarfrost_spikes.block.json` | 1.26.70 | 32 `min`/`max` boxes: eight ice crystals of four boxes each |
| `hoarfrost_spikes_legacy.block.json` | 1.26.60 | The same identifier with 16 `origin`/`size` boxes and `seconds_to_destroy` |
| `rime_bricks.block.json` | 1.26.70 | `"minecraft:collision_box": "minecraft:unit_cube"`, converted to a full box |
| `powder_drift.block.json` | 1.26.70 | `"minecraft:collision_box": "minecraft:empty"`, converted to disabled collision |

The 1.26.70 files use `base_time_to_destroy: 1.0`. The converter passes the number
through unchanged (Customies 1.10.0 and 1.11.0 divided it by 20) and gives the PHP
class `BlockBreakInfo(1.0)`, so the client value and the server hardness are the same
number, as for the hand-written specimens. The
conversion reports note that the 32-box class needs a 1.26.70 host and that both shape
names need the VoxelShape experiment in a pack but not after conversion.
`PreviewContent::spikesClass()` registers `HoarfrostSpikes` on 1.26.70 hosts and
`HoarfrostSpikesLegacy` on 26.60 hosts.

## Regenerating

```bash
python3 examples/CustomiesPreview/tools/generate_assets.py   # textures, models, pack JSON, definitions/
node examples/CustomiesPreview/tools/convert.cjs             # converted/ from definitions/
node examples/CustomiesPreview/tools/convert.cjs --check     # exit 1 if converted/ is stale
```

The asset generator needs Pillow and writes the same bytes on every run. All art is
original and drawn by the script.

## Tests

```bash
php examples/CustomiesPreview/tests/verify.php /path/to/axolotl
python3 examples/CustomiesPreview/tests/preview-server.py /path/to/axolotl --php /path/to/php --port 19268
```

- `tests/verify.php` registers everything on the host and checks the gated behavior:
  box counts on the client and server side, models against boxes, which spikes class
  registers, `show_ui_on_interaction` in `getValueFor()` and in the registered NBT, the
  locker menu actions, every sent sound against the host's sound list, and the
  converted blocks' collision and mining values.
- `tests/preview-server.py` starts two real server processes on an isolated world.
  The first places every block and fills the Frost Locker; both check the startup log,
  reload the blocks and locker items from world storage, and ask every async worker for
  each placed state's class and network ID.

CI runs both on every host in `.github/workflows/compatibility.yml`: Axolotl 5.53.0
and stable (26.70, protocol 2259) and 5.51.0, 5.51.3 and 5.52.0 (26.60, protocol 2225).
All pass. Before the 26.70 release they were also run on Axolotl's `bedrock-1.26.70`
development branch.

## Limits

- No Bedrock client was connected. Client rendering, collision prediction, sound
  playback and the `show_ui_on_interaction` field are untested in a client.
- The fallback is chosen per host, not per player.
- `InstrumentSoundComponent` is experimental client metadata.
- Moving a world between a 26.70 and a 26.60 host was not tested. The identifiers
  stay the same, but the models and the spikes class change.

See [Bedrock version support](../../docs/bedrock-version-support.md) for every
26.70 and 1.27.0.20 preview change and how Customies handles it.
