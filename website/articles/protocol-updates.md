## Minecraft 26.70 is the current target

Customies 1.12.1, like 1.12.0, targets Axolotl 5.53.0, Minecraft 26.70 and protocol 2259. Its plugin API stays 5.51.0, so Axolotl 5.51 and 5.52 servers on Minecraft 26.60 (protocol 2225) still load it; [version gates](#version-gates-and-minecraft-12670) pick each host's limits and fields. Each Axolotl release accepts one Minecraft version: 5.53.0 only 26.70 clients, 5.51 and 5.52 only 26.60 clients. Customies extends the host's registries and uses its codecs rather than translating client protocols.

| CI target | Axolotl commit | Minecraft / protocol |
| --- | --- | --- |
| Released 5.51.0 | `f5e6a67fdf2108cf63196c06db1eb5c0d400d4c8` | 26.60 / 2225, `64.0.0+bedrock-1.26.60` |
| Released 5.51.3 | `155f7209e725cf70dc0dd684479d791a7310990e` | 26.60 / 2225 |
| Released 5.52.0 | `c74f799cf1bea81e1aadd875a3f87691d438f7a0` | 26.60 / 2225; adds hashed block network IDs |
| Released 5.53.0 | `6f76778a7bed75ca75046d2f0c185bef1ed59ae9` | 26.70 / 2259, `65.0.0+bedrock-1.26.70` |
| Stable snapshot | `dab825deb2439736bea3454d0bdb6fa0a67c17e7` | 26.70 / 2259 (5.53.1 development) |

CI runs every test on all five, with hashed block network IDs on 5.52.0, 5.53.0 and stable. Axolotl 5.53.0 locks BedrockProtocol `65.0.0+bedrock-1.26.70` (`b524414`), BedrockData `6.11.0+bedrock-1.26.70`, block-upgrade schema `5.6.0` and item-upgrade schema `1.21.0`; 5.51.0 locks BedrockProtocol `64.0.0+bedrock-1.26.60`, BedrockData `6.10.0+bedrock-1.26.60`, block-upgrade schema `5.5.0` and item-upgrade schema `1.20.0`. Tests use PHP 8.4. The pinned workflow is the reproducible record; the [26.70 verification record](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/docs/bedrock-26.70-verification.md) lists the results.

## Hashed block network IDs (Axolotl 5.52.0)

Axolotl 5.52.0 adds `network.block-network-ids-are-hashes` to `pocketmine.yml` (off by default). With it on, a block state's network ID is the FNV-1a 32-bit hash of its sorted name and states NBT, the same value the client computes for every state, custom blocks included. With it off, the ID is the state's position in the sorted palette, so each custom block shifts the IDs of the states after it.

Customies 1.10 and earlier always wrote palette positions. With hashing on, every custom block, and many vanilla blocks after it, showed as the wrong block. Customies 1.11.0 reads the host's mode and writes hashes in hashed mode:

- vanilla IDs do not change when custom blocks are added, and existing translation caches stay valid;
- two states with the same hash stop registration with an error naming both states, and leave the palette unchanged; rename the block or one of its states;
- async workers register custom states after the host's own `TypeConverterSetupTask`, so chunk encoding uses the same IDs;
- `tools/doctor.php` reports `block_network_ids` as `hashed` or `offsets`.

`tests/hashed-ids.php` computes every custom state's hash independently of the host and compares it with the palette, lookups, round trips and translated world blocks. It skips on hosts before 5.52.0.

## Collision authoring JSON and network NBT differ

For 26.60 behavior-pack blocks, author an array of collision boxes rather than a single object. Customies sends processed network metadata: a compound containing `enabled` and a `boxes` NBT list. The released host's native definitions still use that envelope. Replacing it with raw behavior-pack JSON would be incorrect.

`addBox()` and `addBoxes()` now preserve earlier boxes, enforce the host's limit (16 on 26.60, 32 from 1.26.70, see [version gates](#version-gates-and-minecraft-12670)), and leave the old list intact after an invalid bulk append. On 1.26.70 hosts the envelope also carries `shape` (empty) and `useVoxelShapes` (false), as vanilla definitions do. Disabled collision emits an empty list rather than an empty-box placeholder. PHP must still return matching physical boxes.

## Explicit coordinate helpers

`new Box($origin, $size)` uses geometry pixels. `Box::fromMinMax($min, $max)` uses 26.60 voxel pixels: X/Z 0-16, Y 0-24. Converting geometry coordinates mirrors X. Origin `[-8,0,-8]` and size `[12,24,8]` become min `[4,0,0]` and max `[16,24,8]`.

```php
use customiesdevs\customies\block\component\CollisionBoxComponent;
use customiesdevs\customies\block\properties\Box;
use pocketmine\math\Vector3;

$shape = Box::fromMinMax(new Vector3(4, 0, 0), new Vector3(16, 24, 8));
$client = (new CollisionBoxComponent())->addBox($shape);
$serverBox = $shape->toBlockAABB();
```

Use `fromBlockAABB()` for local PocketMine block units. It and `toBlockAABB()` preserve fractional dimensions. Older `fromAABB()`/`toAxisAlignedBB()` methods use geometry pixels, not server units. The [shape visualizer](tool-shapes.html) now exposes voxel min/max and follows the same X-mirror rule.

## Updated component APIs

Durability sensors and swing sounds now accept custom sound-definition names alongside `SoundEvent` enums. Use modifiers already accepted custom start sounds; tests cover all three. Showcase fixtures use their existing custom chime.

`BlockEntityComponent` adds optional `entityStorage` and `containerTitle` arguments after its original parameters. Titles require a container and 1-256 UTF-8 characters. These experimental metadata fields require Upcoming Creator Features. PHP Tile/inventory/entity persistence remains your plugin's responsibility.

Boolean and Molang bone visibility retain their respective NBT types. Minecraft supplies the n-way visual-rotation synchronization fix; Customies continues sending registered state values.

`RedstoneConductivityComponent` (1.10.0) sends the processed client fields `redstoneConductor` and `allowsWireToStepDown`, matching all 96 vanilla definitions in the host. Axolotl 5.51 computes wire connections on the server and treats full, non-transparent cubes as conductors; declare the same value. Wire connects sideways to blocks that implement `pocketmine\block\utils\RedstoneSignalEmitter`.

The other components added in Mojang's 1.26.60 schemas, `vibration_properties`, `neighbor_change` and `enchantment_power_transmitter`, describe server behavior and are not sent to clients. The converter explains the PHP equivalent for each.

## Version gates and Minecraft 1.26.70

`BedrockVersion` reads the host's Minecraft network version. Gated behavior switches on only on hosts at that version or later, so 26.60 hosts keep their behavior:

| Gate | From | Effect |
| --- | --- | --- |
| `collision_box_32` | 1.26.70 | `CollisionBoxComponent::getMaxBoxes()` rises from 16 to 32 |
| `collision_box_shape` | 1.26.70 | `collision_box` also sends `shape: ""` and `useVoxelShapes: false` |
| `container_show_ui` | 1.26.70 | `BlockEntityComponent` can send `container.show_ui_on_interaction: false` |

`MAX_BOXES` stays 16, and `tools/doctor.php` lists every gate under `bedrock_features`. The gates were built on Axolotl's `bedrock-1.26.70` branch and the 1.26.70.26 preview. The released 26.70 data in Axolotl 5.53.0 and Mojang's 1.26.70.3 schemas match them wherever Customies reads them, so none changed.

Compared with 26.60, 26.70's vanilla block definitions add the two collision fields above and send `light_dampening`, and drop the vibration flags from `vanilla_block_data`; Customies already sent neither. In 26.70, `min`/`max` collision boxes (format 1.26.70, up to 32), block entity containers, `neighbor_change`, `enchantment_power_transmitter` and `vibration_properties` leave Upcoming Creator Features. Customies still enables that experiment for every client, which the remaining experimental fields (`entityStorage`, `jukebox_playlist_source`) need.

Format 1.26.70 renames `seconds_to_destroy` to `base_time_to_destroy`. Mojang's schema calls it server ticks, but Mojang's own 1.26.70 packs keep the old numbers (`calcite_stairs` 0.75) and the host networks them unchanged as `value`, so the converter passes the number through; 1.10.0 and 1.11.0 divided it by 20. The converter accepts 32 collision boxes and the `minecraft:unit_cube` and `minecraft:empty` shapes in format 1.26.70 files; custom voxel shapes and `jukebox_playlist_source` remain unsupported. Block entity containers gain `show_ui_on_interaction`, `SoundEvent` gains the six 1.26.70 sounds, and a negative projectile `minimum_critical_power` disables critical hits (`ProjectileComponent::NO_CRITICAL_HITS`). From item format 1.26.70 that is also Mojang's default, which the converter now writes out.

Mojang's 1.27.0.20 preview schemas add no released-format block or item components, and 1.27.0.22 leaves them unchanged. Their beta schemas add `minecraft:climbable` and `flammable.infinite_burning`, which no vanilla block sends yet, so Customies does not wrap them. Run `php tools/component-coverage.php /path/to/bedrock-samples origin/preview --strict` to compare Mojang's newest schemas with Customies; the [Bedrock version support](bedrock-versions.html) page has the full checklist.

## Verification and boundaries

```text
php tools/doctor.php /path/to/host
php tests/protocol.php /path/to/host
php tests/mc2660.php /path/to/host
php tests/versions.php /path/to/host
php tests/hashed-ids.php /path/to/host
python3 tests/restart-server.py /path/to/host --cycles 2 --hashed-ids
php examples/CustomiesShowcase/tests/guide.php /path/to/host
```

Tests cover join/registry codecs, state persistence, cache invalidation, hashed network IDs, canonical collision NBT, asymmetric coordinates, component fields and command removal. The example suite checks all 140 specimens, including slab/bench breaking, stairs and structures.

Mojang's Script API, stricter entity JSON schemas, loot changes and new experimental script components do not automatically become PocketMine PHP systems. Customies does not run `@minecraft/server` or a BDS behavior-pack interpreter. Use PHP hooks for authoritative gameplay. Test a real Minecraft client for rendering, custom sounds, prediction and experimental metadata acceptance.

Sources: [Axolotl 5.53.0](https://github.com/axolotl-pm/PocketMine-MP/tree/6f76778a7bed75ca75046d2f0c185bef1ed59ae9), [26.70 release notes](https://minecraft.wiki/w/Bedrock_Edition_26.70), [Mojang 26.70 changelog](https://feedback.minecraft.net/hc/en-us/articles/50315932701837-Minecraft-Bedrock-Edition-26-70-Changelog), [Axolotl 5.52.0 changelog](https://github.com/axolotl-pm/PocketMine-MP/blob/f104ac07908c7a7b5e9d0b49dec25815b6e5c47e/changelogs/5.52.md), [Mojang 26.60 changelog](https://feedback.minecraft.net/hc/en-us/articles/49852828563853-Minecraft-Bedrock-Edition-26-60-Changelog), [Axolotl 5.51.0](https://github.com/axolotl-pm/PocketMine-MP/tree/f5e6a67fdf2108cf63196c06db1eb5c0d400d4c8), [released lockfile](https://github.com/axolotl-pm/PocketMine-MP/blob/f5e6a67fdf2108cf63196c06db1eb5c0d400d4c8/composer.lock).
