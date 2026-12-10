# Bedrock 26.70 verification · 2026-12-10

Customies 1.12.0 moves the release target from Minecraft 26.60 (protocol 2225) to
Minecraft 26.70 (protocol 2259) on Axolotl 5.53.0. This record lists the sources
checked, what differs from the preview data the 1.26.70 support was first built on,
and the test results. Like the [26.60 record](bedrock-26.60-verification.md), it
separates host and data tests from client tests: no Bedrock client was connected.

## Sources checked

| Source | Snapshot / finding |
| --- | --- |
| [Axolotl 5.53.0](https://github.com/axolotl-pm/PocketMine-MP/tree/6f76778a7bed75ca75046d2f0c185bef1ed59ae9) `6f76778`, 9 December 2026 | "Bedrock 1.26.70 (#98)". Protocol 2259; BedrockProtocol 65.0.0, BedrockData 6.11.0, block upgrade schema 5.6.0, item upgrade schema 1.21.0, NetherNet 0.4.0. Drops 26.60 clients. Adds `transport.nethernet.sctp-recovery-profile` and the repeater `locked` state. No plugin API change |
| [Axolotl stable](https://github.com/axolotl-pm/PocketMine-MP/tree/dab825deb2439736bea3454d0bdb6fa0a67c17e7) `dab825d` | 5.53.0 plus "5.53.1 is next" |
| [BedrockProtocol 65.0.0+bedrock-1.26.70](https://github.com/axolotl-pm/BedrockProtocol/tree/b524414e244d6e1cf6c5ab3006614fcf8d6d9a28) `b524414` | Against 64.0.2: `ResourcePackStackPacket::$editorPackTypes` (int, `EditorPackType`) replaces `$useVanillaEditorPacks`; attribute types move to `types\attribute`; `DisconnectReason`, `SCTPRecoveryProfile`, `TransferPlayerUIOptions`, virtual container and music playback packets are new. The classes Customies reads or changes (`StartGamePacket`, `ItemRegistryPacket`, `ItemTypeEntry`, `BlockPaletteEntry`, `Experiments`, `InventoryContentPacket`) are unchanged |
| [BedrockData 6.11.0](https://github.com/axolotl-pm/BedrockData) `f02aa5b` | Against the `bedrock-1.26.70` branch data `3f2f566`: `protocol_info.json` revision 3 instead of 26, and `allow_off_hand: true` on 34 vanilla items. Block states, data-driven blocks, sounds and voxel shapes are byte-identical |
| [Mojang bedrock-samples v1.26.70.3](https://github.com/Mojang/bedrock-samples/tree/8f675ac1018d3c170a8cc1027421275c7867ad2b) `8f675ac` | Block and item schemas identical to the 1.26.70.26 preview. `php tools/component-coverage.php bedrock-samples v1.26.70.3 --strict`: 53 block components (34 wrapped, 8 server-side, 11 deprecated), 44 item components (42 wrapped, 2 server-side), none unclassified |
| [26.70 release notes](https://minecraft.wiki/w/Bedrock_Edition_26.70) (minecraft.wiki) | Released 8 December 2026 ("Deep Freeze"). Collision `min`/`max` boxes at format 1.26.70 leave Upcoming Creator Features and `origin`/`size` is deprecated; block entity containers, `neighbor_change`, `enchantment_power_transmitter` and `vibration_properties` leave Upcoming Creator Features; `jukebox_playlist_source` is new; `seconds_to_destroy` becomes `base_time_to_destroy`; `projectile.minimum_critical_power` defaults to -1 at format 1.26.70. [Mojang's own page](https://feedback.minecraft.net/hc/en-us/articles/50315932701837-Minecraft-Bedrock-Edition-26-70-Changelog) refused automated requests, so the wiki copy was used |
| [gophertunnel v1.64.0](https://github.com/Sandertv/gophertunnel/tree/v1.64.0) `50defa7` | "Support for 1.26.70", protocol 2259. `tools/fetch-data` builds and its Go tests pass with it |
| Bedrock Dedicated Server | minecraft.net serves 1.26.70.3 (release) and 1.27.0.22 (preview) |

The 1.26.70 version gates (`collision_box_32`, `collision_box_shape`,
`container_show_ui`), the six new sounds and the converter's format 1.26.70 handling were
built against Axolotl's `bedrock-1.26.70` branch `d520d54` and the 1.26.70.26 preview
(see [the preview work](https://hydrogames-dev.github.io/Customies-lotl/wiki-preview.html)).
Because the release data matches that branch wherever Customies reads it, none of them
changed. [Bedrock version support](bedrock-version-support.md) lists every 26.70 change
and how Customies handles it.

## Automated results

CI run [48507054559](https://github.com/HydroGames-dev/Customies-lotl/actions/runs/48507054559)
on `5ef9845`, PHP 8.4, every step of `.github/workflows/compatibility.yml`:

| Host | Protocol | Result |
| --- | --- | --- |
| Axolotl 5.51.0 `f5e6a67` | 2225 | Pass |
| Axolotl 5.51.3 `155f720` | 2225 | Pass |
| Axolotl 5.52.0 `c74f799` | 2225 | Pass, including hashed block network IDs |
| Axolotl 5.53.0 `6f76778` | 2259 | Pass, including hashed block network IDs |
| Axolotl stable `dab825d` | 2259 | Pass, including hashed block network IDs |

On 5.53.0:

- `tools/doctor.php` reports protocol 2259, Minecraft 1.26.70, profile
  "26.70 (Axolotl 5.53.0 and later, release target)" and all three gates enabled.
- `tests/versions.php`: collision limit 32 on the host.
- `tests/mc2660.php` compares the wrappers with 107 vanilla data-driven block
  definitions (96 on 26.60), including `shape` and `useVoxelShapes` in `collision_box`.
- `tests/hashed-ids.php`: 17 custom states hash as the client computes them.
- `tests/restart-server.py`: three server processes with offsets and two with hashed
  IDs reload custom blocks, chests and player inventories; every async worker
  translates custom states to the main thread's network IDs.
- `examples/CustomiesPreview/tests/verify.php`: 32 collision boxes,
  `show_ui_on_interaction` sent, all 14 sound names in the host's sound map.
  `preview-server.py` passes two server processes.
- `website/check-php.php` loads 19 generated classes, including the new format 1.26.70
  projectile fixture, whose `minimum_critical_power` is -1.

The same steps on 5.52.0 report the 26.60 profile, collision limit 16,
`show_ui_on_interaction` withheld and the 26.60 sound fallbacks.

Locally, the browser converter, Migration Lab, Bedrock data explorer and site checks
pass with the updated Markdown 3.11.4 and Pygments 2.21.0, whose output differs from
3.8.2/2.19.2 only in not escaping quotes inside code blocks.

## Bedrock Dedicated Server 1.26.70.3

`tools/fetch-data` fetched what BDS 1.26.70.3 for Linux sends a client on 2026-12-10 (the
maintainer asked for the snapshot, which meant accepting the Minecraft EULA for the install).
It is committed in `tools/fetch-data/mc-versions/1.26.70.3` and published on the website's
Bedrock data pages next to BDS 1.26.66.1.

| | BDS 1.26.66.1 (26.60) | BDS 1.26.70.3 (26.70) |
| --- | --- | --- |
| Items (with component data) | 2,080 (78) | 2,109 (81) |
| Data-driven blocks | 98 | 125 |
| Entities, property sets | 138, 13 | 139, 14 |
| `collision_box` fields | `boxes`, `enabled` | `boxes`, `enabled`, `shape` (String `""`), `useVoxelShapes` (Byte 0) |
| `light_dampening` sent | 0 blocks | 6 blocks |

This confirms against Mojang's own server what the gates were built from Axolotl's data:

- `collision_box_shape`: 26.70 sends `shape: ""` and `useVoxelShapes: 0b` with every
  `collision_box`, with the same tag types as Customies; 26.60 sends neither.
- `base_time_to_destroy` pass-through: `calcite_stairs`, whose format 1.26.70 definition has
  `base_time_to_destroy: 0.75`, is networked with `destructible_by_mining.value` 0.75.
- No vanilla block sends `container` or `show_ui_on_interaction`, so the networked name of
  that field is still unconfirmed.

The snapshot's item components need no new wrapper: the same seven item components as on
1.26.66.1 have none (`use_duration`, `seed`, `block_placer`, `publisher_on_use_on`, `block`,
`camera`, `foil`), now on four items for `block_placer` (`ice_crystal`, `icicle`).

The tool needed four changes for 26.70, all in this release: BDS 1.26.70 has no RakNet (its
`server.properties` has no `transport` key and it listens only for NetherNet signaling on TCP),
it answers NetherNet offers without an identity in offline mode, it starts without its
signaling port when the port is still in TIME_WAIT from the last run, and gophertunnel v1.64.0
keeps the VoxelShapes packet to itself during login. Separately, the tool now writes `.nbt`
files with sorted keys; before, gophertunnel's random map order made every run's bytes
differ. The [tool's README](../tools/fetch-data/README.md) has the details.

## Not verified

- No Bedrock 26.70 client was connected. Rendering, collision prediction, the new
  sounds, and whether clients read `container.show_ui_on_interaction` under that name
  (no vanilla block sends it) are unverified.
- Mojang's changelog page itself was not read; the wiki copy was.

Before production, run the client checklist at the end of the
[26.60 record](bedrock-26.60-verification.md#limits-and-client-acceptance) with a 26.70
client, and on 26.70 also check boxes 17 to 32, a container block with
`showUiOnInteraction: false`, and the new sounds.
