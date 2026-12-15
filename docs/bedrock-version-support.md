# Bedrock version support · 2026-12-10

Customies uses the host's codec and does not negotiate protocols, so Axolotl decides
which Bedrock version clients run. This record lists what each Bedrock release
changed for custom blocks and items, what Customies does about it, and how to check
the next release.

## Current target

| Item | Value |
| --- | --- |
| Customies | 1.12.1 (same targets as 1.12.0) |
| Minecraft | 26.70 (network 1.26.70), protocol 2259, released 8 December 2026 |
| Axolotl, 26.70 | [5.53.0 `6f76778`](https://github.com/axolotl-pm/PocketMine-MP/tree/6f76778a7bed75ca75046d2f0c185bef1ed59ae9) (9 December 2026): BedrockProtocol 65.0.0, BedrockData 6.11.0, block upgrade schema 5.6.0, item upgrade schema 1.21.0; stable [`dab825d`](https://github.com/axolotl-pm/PocketMine-MP/tree/dab825deb2439736bea3454d0bdb6fa0a67c17e7) |
| Axolotl, 26.60 (still supported) | Plugin API 5.51.0. [5.51.0 `f5e6a67`](https://github.com/axolotl-pm/PocketMine-MP/tree/f5e6a67fdf2108cf63196c06db1eb5c0d400d4c8), [5.51.3 `155f720`](https://github.com/axolotl-pm/PocketMine-MP/tree/155f7209e725cf70dc0dd684479d791a7310990e), [5.52.0 `c74f799`](https://github.com/axolotl-pm/PocketMine-MP/tree/c74f799cf1bea81e1aadd875a3f87691d438f7a0); protocol 2225 |
| Mojang schemas, release | [bedrock-samples v1.26.70.3 `8f675ac`](https://github.com/Mojang/bedrock-samples/tree/8f675ac1018d3c170a8cc1027421275c7867ad2b); 26.60: [v1.26.60.5 `15701fa`](https://github.com/Mojang/bedrock-samples/tree/15701fa9c13923f12662984c32c124327e40e3d3) |
| Mojang schemas, preview | [1.27.0.22 `b471bb1`](https://github.com/Mojang/bedrock-samples/tree/b471bb1138abd81858007e2454f8dc2526869fa0), 10 December 2026. Its schemas are the same as [1.27.0.20 `5258bd1`](https://github.com/Mojang/bedrock-samples/tree/5258bd1e0425f1c56b03292cd547af3f2620adf3)'s |
| Bedrock Dedicated Server | 1.26.70.3 (`tools/fetch-data` default); snapshots of 1.26.70.3 and 1.26.66.1 in `tools/fetch-data/mc-versions`. BDS 1.26.70.3 sends `collision_box` with `shape` and `useVoxelShapes` as the `collision_box_shape` gate does |

Axolotl 5.53.0 accepts only 26.70 clients, and 5.51/5.52 only 26.60 clients. The
version gates below switch Customies between the two. `RuntimeCompatibility` reports
protocol 2259 as the release target and 2225 as still supported. CI runs every test on
5.51.0, 5.51.3, 5.52.0, 5.53.0 and stable; see the
[26.70 verification record](../docs/bedrock-26.70-verification.md) for the results.

## Hashed block network IDs

Axolotl 5.52.0 (and stable from `891ca16`) adds `network.block-network-ids-are-hashes`,
off by default. With it on, network block IDs are FNV-1a 32-bit hashes of each state's
sorted name/states NBT, which the client computes for custom blocks too. Customies
1.11.0 writes those hashes in hashed mode and palette offsets otherwise. Hash
collisions stop registration with both state names and leave the palette unchanged.
`tools/doctor.php HOST --server=SERVER_DATA` reports the mode a server's `pocketmine.yml`
selects as `block_network_ids`; `tests/hashed-ids.php`
checks every custom state against an independent hash.

Customies 1.10 and earlier wrote offsets in both modes. Do not enable the setting with
those versions: custom blocks, and vanilla blocks sorted after them, show as the wrong
block.

## Component coverage at 1.26.70

Customies wraps 34 of the 53 block components and 42 of the 44 item components in
Mojang's 1.26.70.3 schemas (1.26.60.5: 52 block components; 1.26.70 adds
`jukebox_playlist_source`). The 1.26.70.3 block and item schemas are identical to the
1.26.70.26 preview's. Eleven of the remaining block components are deprecated event
components (`on_interact`, `queued_ticking`, `unit_cube` and similar). The rest describe
server behavior, which Customies does not send to clients:

| Component | Customies | Server-side equivalent on Axolotl |
| --- | --- | --- |
| `redstone_conductivity` | `RedstoneConductivityComponent`, new in 1.10.0 | Server conductor rule, see [Redstone](#redstone-on-axolotl-551) |
| `vibration_properties` (format 1.26.60; out of experiments in 26.70) | Not sent | Axolotl has no sculk or vibration system |
| `neighbor_change` (format 1.26.60; out of experiments in 26.70) | Not sent | A Script API event filter; override `onNearbyBlockChange()` (it does not report the changed side) |
| `enchantment_power_transmitter` (format 1.26.60; out of experiments in 26.70) | Not sent | Needs host support: `EnchantingHelper` only counts bookshelves through air gaps |
| `jukebox_playlist_source` (new in 26.70; format 1.26.70 and Upcoming Creator Features) | Not sent | Jukebox playlists run on the server; Axolotl 5.53.0 has none |
| `redstone_producer` | Not sent | Implement `pocketmine\block\utils\RedstoneSignalEmitter` |
| `redstone_consumer` | Not sent | Axolotl computes power in PHP |
| `loot` | Not sent | Override `getDropsForCompatibleTool()` |
| `tick` | Not sent | Use `onScheduledUpdate()` or `onRandomTick()` |
| Item `block_placer`, `entity_placer` | Not sent | Customies registers block items; spawn entities from PHP item use |

Mojang's server networks only the components a client uses. Vanilla
`minecraft:black_wool_slab` declares 12 components in its behavior-pack JSON, and the
26.60 host networks four of them: `destructible_by_mining`, `destruction_particles`,
`liquid_detection` and `redstone_conductivity`. Networked field names are often the
processed names, such as `redstoneConductor`, rather than the JSON names, so compare
new wrappers against the host's `data_driven_blocks.nbt`, not against the JSON schema.

Every Customies block wrapper that has a vanilla counterpart in that file was compared
for field names and NBT tag types. All of them match. `tests/mc2660.php` compares
`redstone_conductivity` exactly against all 96 vanilla definitions.

## Redstone on Axolotl 5.51

Axolotl 5.51 stores redstone-wire connections as block states and recalculates them
when neighbors change. The following is taken from `RedstoneWire` at `7831952` and
has not been tested with a client:

- Wire connects sideways to repeaters and to any block implementing
  `pocketmine\block\utils\RedstoneSignalEmitter`. Implement it on custom blocks that
  should look powered-capable to wire.
- The server treats a block as a conductor when `isFullCube() && !isTransparent()`.
  Declare the same value in `RedstoneConductivityComponent` so the client's
  prediction agrees with the server's wire states.

```php
use customiesdevs\customies\block\component\RedstoneConductivityComponent;

// A full, opaque cube: Axolotl treats it as a conductor, so say so to the client too.
$this->addComponent(new RedstoneConductivityComponent(redstoneConductor: true));
```

## Version gates

`customiesdevs\customies\network\BedrockVersion` reads the host's network version
(`ProtocolInfo::MINECRAFT_VERSION_NETWORK`). A gated behavior switches on only when
Axolotl moves to that Minecraft version, so content keeps loading on 26.60 hosts.

| Gate | From | Effect |
| --- | --- | --- |
| `collision_box_32` | 1.26.70 | `CollisionBoxComponent::getMaxBoxes()` rises from 16 to 32 |
| `collision_box_shape` | 1.26.70 | `collision_box` also sends `shape: ""` and `useVoxelShapes: false`, as the 2259 host's vanilla definitions do |
| `container_show_ui` | 1.26.70 | `BlockEntityComponent(..., showUiOnInteraction: false)` sends `container.show_ui_on_interaction: false` |

`CollisionBoxComponent::MAX_BOXES` stays 16 for existing callers. `tools/doctor.php`
lists every gate and whether it is active under `bedrock_features`. All three gates were
taken from previews and Axolotl's `bedrock-1.26.70` branch, and re-checked against the
release: Mojang's 1.26.70.3 schemas still allow 32 boxes and add
`show_ui_on_interaction`, and Axolotl 5.53.0's vanilla `data_driven_blocks.nbt` still
networks `shape` and `useVoxelShapes`.

## 26.70 (1.26.70)

Checked against the release: Axolotl 5.53.0 (protocol 2259), Mojang's v1.26.70.3
schemas and the 26.70 release notes. The release notes were read from
[minecraft.wiki](https://minecraft.wiki/w/Bedrock_Edition_26.70) because
[Mojang's changelog page](https://feedback.minecraft.net/hc/en-us/articles/50315932701837-Minecraft-Bedrock-Edition-26-70-Changelog)
refused automated requests.

The work was first done against Axolotl's `bedrock-1.26.70` branch `d520d54`, whose data
came from the 1.26.70.26 preview. The release differs from that branch only where
Customies does not look:

- BedrockProtocol 65.0.0 against the branch's `90b40fb`: chat, music playback, virtual
  container and `PassengerOfBlockData` code. `ResourcePackStackPacket`,
  `LevelSoundEvent`, `StartGamePacket`, `ItemRegistryPacket` and the block palette types
  are unchanged.
- BedrockData 6.11.0 against the branch's `3f2f566`: `protocol_info.json` (revision 3
  instead of 26) and `required_item_list.json`, where 34 vanilla items (apple, bundles,
  spears, trial keys, wind charge, ice ball and others) now send
  `item_properties.allow_off_hand: true` for the 26.70 Off-hand Parity experiment.
  `canonical_block_states.nbt`, `data_driven_blocks.nbt`, `level_sound_id_map.json`
  and `voxel_shapes.json` are byte-identical.
- Mojang's block and item schemas: no difference between 1.26.70.26 and 1.26.70.3.

The networked vanilla block definitions differ from 26.60 in three places:
`collision_box` adds `shape` and `useVoxelShapes`, `light_dampening` (`lightLevel`, a
byte) is now sent for vanilla blocks, and `vanilla_block_data` drops
`can_dampen_vibrations` and `can_occlude_vibrations`. Customies matches the first two
and never sent the vibration flags.

| Change | Customies status |
| --- | --- |
| `collision_box` accepts up to 32 boxes | Gated, see above |
| `collision_box` network envelope adds `shape` and `useVoxelShapes` | Gated; sends an empty shape and `false`, as vanilla does |
| `collision_box` accepts a shape identifier (`minecraft:empty`, `minecraft:unit_cube` or a custom voxel shape) behind the VoxelShape experiment | The converter turns `minecraft:unit_cube` into a full box and `minecraft:empty` into disabled collision, which need no experiment. Custom voxel shapes are not supported; they need shape registration on the host |
| Format 1.26.70 `collision_box` boxes use `min`/`max` (0–16); `origin`/`size` is deprecated. `min`/`max` no longer needs Upcoming Creator Features | The converter accepts both and notes the field names that do not match the file's format |
| `destructible_by_mining` at format 1.26.70 renames `seconds_to_destroy` to `base_time_to_destroy` | Sent unchanged as `value`. Mojang's schema calls the number server ticks, but Mojang's own 1.26.70 packs keep the old values (`calcite_stairs` 0.75, `packed_ice_brick_slab` 0.5) and the 2259 host networks them unchanged. Customies 1.10.0 and 1.11.0 divided the number by 20; convert those packs again |
| Block entity containers leave Upcoming Creator Features (format 1.26.20 and later); `container.show_ui_on_interaction` (default true) is new | `BlockEntityComponent` parameter `showUiOnInteraction`, behind the `container_show_ui` gate. No vanilla block sends it, so the networked name follows the other container fields and is unverified |
| Six new sounds: `convert_to_frostbite`, `convert_to_zombie`, `crack`, `ice_ball.throw`, `record.flurry`, `imitate.frostbite` | Added to `SoundEvent` and marked 1.26.70 and later; 26.60 clients do not know them. In Axolotl 5.53.0's `level_sound_id_map.json`, ID 614 changes from `ice_ball.break` to `convert_to_frostbite` and the other five take 615–619; no other ID changes. Mojang's 1.26.70 list drops `ice_ball.break`, which `SoundEvent` never had. Sound fields and `LevelSoundEventPacket` carry names, not IDs. [CustomiesPreview](../examples/CustomiesPreview/README.md) falls back to older sounds on 26.60 hosts |
| Item `projectile.minimum_critical_power` defaults to -1 at item format 1.26.70; negative values disable critical hits | Customies always sends the value; `ProjectileComponent::NO_CRITICAL_HITS` is -1. The converter now converts `minecraft:projectile` and writes -1 when a format 1.26.70 file leaves the field out (0 for older formats) |
| `jukebox_playlist_source` (Upcoming Creator Features) | Not wrapped: playlists are server behavior. The converter reports it |
| `vibration_properties`, `neighbor_change`, `enchantment_power_transmitter` leave Upcoming Creator Features | Still not sent: they describe server behavior, see above |
| `PassengerOfBlockData` gains `blockType` and `packUUID` | Host codec change; Customies does not build this packet |
| `ResourcePackStackPacket` editor pack type becomes an int (`EditorPackType`) | Host codec change. Customies only merges experiments into the packet; `tests/protocol.php` builds it with either signature |
| Off-hand Parity experiment: every item can be held in the off-hand | Vanilla items send `allow_off_hand: true`. Custom items keep what `AllowOffHandComponent` says |
| Repeaters gain a `locked` block state (Axolotl 5.53.0 `RedstoneRepeater::isLocked()`) | Vanilla block; no effect on custom blocks |

Axolotl 5.53.0 keeps 5.52.0's hashed block network IDs, so `tests/hashed-ids.php` and the
hashed restart test run on it. (The `bedrock-1.26.70` development branch had no hashed IDs.)

The [CustomiesPreview example](../examples/CustomiesPreview/README.md) uses each
26.70 change with its 26.60 fallback: a 32- or 16-box block, a container with
`showUiOnInteraction: false`, the new sounds, and blocks converted from format 1.26.70
files. Its startup log lists which gates are active on the host.

## 1.27.0.22 preview

Mojang's 1.27.0.20 schemas add no released-format block or item components, and the
1.27.0.22 preview (10 December 2026) leaves every schema as it was: it changes only the
entity documentation (`damage_range_max`/`min`, `shape`, `range_max`/`min`,
`trigger_for_each_entity`). No Axolotl branch targets 1.27 yet, so Customies has no 1.27
profile. BDS offers the 1.27.0.22 preview; `composer bds:setup -- --version preview`
installs it, but gophertunnel v1.64.1 speaks only protocol 2259. The beta schemas
(Upcoming Creator Features) list two additions that no vanilla block sends:

| Change | Customies status |
| --- | --- |
| `minecraft:climbable` (beta since the 1.26.70 preview) | Not wrapped; networked form unverified. `tools/component-coverage.php --beta` lists it as beta |
| `flammable.infinite_burning` (fire on top burns forever; needs `destroy_chance_modifier: 0`) | Not wrapped; networked name unverified |

## Checking the next release

1. Update both references: `git pull` in Axolotl and in `bedrock-samples`, plus
   `git fetch origin preview` for previews.
2. List schema changes:
   `php tools/component-coverage.php /path/to/bedrock-samples [ref] --strict`.
   It exits 1 when a schema component is neither wrapped nor classified.
3. For every new component, find out whether the host networks it (search the new
   host's `data_driven_blocks.nbt`) and copy the networked field names and tag types.
   A component that only describes server behavior gets a classification in
   `tools/component-coverage.php` and a converter note in `website/authoring-lib.js`.
4. Add a `BedrockVersion` gate for every client limit that changes, with a test in
   `tests/versions.php`.
5. Pin the new host commit in `.github/workflows/compatibility.yml`, add the protocol
   to `RuntimeCompatibility::getProfile()` once its tests pass, and connect a real
   client before release.
6. Compare the host's networked vanilla definitions with the previous host: dump the
   field paths and tag types of every `data_driven_blocks.nbt` entry and diff them.
   New fields on components Customies wraps need a gate (as `collision_box_shape`).
