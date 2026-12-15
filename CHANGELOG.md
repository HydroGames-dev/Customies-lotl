# Customies changelog

Version history for this repository's published documentation branch. Library,
website and example-plugin changes are identified separately. A passing host test
does not establish Bedrock client rendering or prediction compatibility.

## 1.12.1 · 2026-12-15

**Areas:** library, tools, website, CI

Bug fixes found by static analysis, a release workflow, reproducible builds and Bedrock data
fetches, and a comparison of each Bedrock data snapshot with the one before it. The targets
are unchanged: Minecraft 26.70 on Axolotl 5.53.0, and 26.60 on Axolotl 5.51 and 5.52.
Replace `Customies-Axolotl.phar` and restart; content plugins need no change. 1.12.1 has no
GitHub release or tag: the phar is on the website's downloads page, built from `feat/ai-made`,
or build it with `examples/CustomiesShowcase/tools/build.py`.

### Fixed

PHPStan at level 8 (new in CI, see below) and a review before the release found these.
`tests/fixes.php` checks each one.

- `EffectType::INVISIBILITY` had no description ID, so
  `FoodComponent::addEffect(EffectType::INVISIBILITY)` threw `UnhandledMatchError`. It uses
  `potion.invisibility` now.
- Items that named the same custom creative group showed up as separate groups in the
  creative inventory: `registerCreativeInfo()` made a new group object for each item, and
  the client groups items by object. The first item's group is now stored and shared.
  `CreativeInventoryInfo::get()` no longer fails on groups with a plain string name.
- A creative group that another plugin added after Customies first read the creative
  inventory was not found, so `registerCreativeInfo()` made a second group with the same
  name. `CreativeInventoryInfo::get()` reads the inventory again when a name is missing.
- `UseAnimationComponent` accepted any name, and an unknown one failed only at registration
  with an "Undefined array key" error. The constructor now throws
  `InvalidArgumentException` with the valid names, which match Mojang's animation list.
- `SelectionBoxComponent` takes a nullable origin and size, but an explicit `null` was
  stored and failed when the component was written. `null` now means the default, the
  full block: `(-8, 0, -8)` and `(16, 16, 16)`.
- `MultiBlockTrait::getOffsetForPart()` threw `UnhandledMatchError` for an unknown direction;
  it throws `InvalidArgumentException` naming the direction.
- A component, state or property value with no NBT form (an object, for example) failed with
  a `TypeError` deep in the NBT writer. `NBT::tag()` now throws
  `InvalidArgumentException` naming the component or state and the value's type.
- Code that read a block state with `getState(...)->` failed with a null error when the
  block lacked the state. `BlockStatesTrait::requireState()` returns the state or throws
  `LogicException` naming the block class and the state; the slab, trait and multi-block
  helpers and both example plugins use it.
- `getPropertyMapping()` of 12 final item components is declared `array` instead of
  `?array`. They never returned null.

### Added

- **Static analysis:** `phpstan.neon.dist` runs PHPStan 2 at level 8 over the library,
  both example plugins and `tests/phpstan`, against Axolotl 5.53.0. CI runs it as the
  "PHPStan / Axolotl 5.53.0" job, and the PHP matrix runs `tests/fixes.php`.
- **Release workflow:** pushing a tag such as `v1.12.1` checks it against `plugin.yml` and a
  dated section here (`tools/release.py`), builds the phars and the resource pack from the
  tag and publishes them with `SHA256SUMS.txt` as the GitHub release. Notes come from
  `docs/releases/<version>.md` when it exists. A tag with a hyphen, such as `v1.13.0-rc1`,
  is published as a pre-release. A tag pushed before the workflow existed, such as
  `v1.12.0`, is released with Actions > Release > Run workflow; running it again for a
  published tag replaces the files and notes and removes files the build no longer makes.
- **Bedrock data comparison:** each BDS version page on the website lists what changed
  since the snapshot before it: added and removed items, blocks, entities and components,
  changed definitions grouped by change, packet list sizes, game rules and StartGame
  fields. For 26.60 to 26.70 it shows, for example, the first vanilla blocks sent with
  `minecraft:light_dampening`, the `invisibleArmor` game rule and the vibration flags
  removed from 48 wool slabs and stairs. Lists of plain values are compared as sets with
  counts, so a reordered list reads "same values in another order" and `1` is not taken for
  `true`. `website/bds_data_test.py` checks the comparison.

### Changed

- The Showcase build is reproducible. `build.php` adds files to the phars sorted by path and
  with mode 0644, and writes 0 as every entry's time, so the same sources give the same phars
  on any machine, whatever the filesystem's listing order, the umask or the PHP build (some
  store the time each file was added). `build.py` stores zip entries with a fixed date
  and mode; the zips are byte-identical where the same zlib compresses them, such as two
  runs of the release workflow. Before, the phars followed the listing order: the 1.12.0
  release phars, built on GitHub's runner, hold the same files with the same contents as a
  local build of `1d63db4`, in another order. `examples/CustomiesShowcase/tests/reproducible.py`
  builds a shuffled copy of the sources with other modes and times, a second later, and
  compares the checksums; CI runs it with PocketMine's PHP 8.4.
- `tools/fetch-data` uses gophertunnel v1.64.1, which moves NetherNet to Pion WebRTC v5. It
  writes 0 for the per-session StartGame values (`EntityUniqueID`, `Time`,
  `DayCycleLockTime`) and the nil UUID for recipe UUIDs, so two fetches of the same server
  differ only in `fetched_at`. The 1.26.70.3 snapshot was fetched again with it and gains
  the `LevelID` and `ManagedChatEnabled` StartGame fields.
- GitHub Actions: `actions/checkout` v7, `setup-python` v7, `upload-artifact` v7,
  `configure-pages` v6, `deploy-pages` v5 and `upload-pages-artifact` v5. Website packages:
  `@fontsource-variable/inter` 5.3.2, `acorn` 8.19.2.
- Preview references move to bedrock-samples 1.27.0.22 (`b471bb1`). Its schemas are the
  same as 1.27.0.20's; only the entity documentation changed.
- CustomiesShowcase 1.6.1 and CustomiesPreview 1.1.1 read block states with
  `requireState()`, so they need Customies 1.12.1 or later. Their resource packs are
  unchanged.

### Compatibility and verification

- CI passes on Axolotl 5.51.0, 5.51.3, 5.52.0, 5.53.0 and stable `dab825d`, and PHPStan
  reports no errors.
- No new Axolotl, BedrockProtocol or BedrockData release came out since 1.12.0 (Axolotl
  stable says 5.53.1 is next).
- No Bedrock client was connected.

## 1.12.0 · 2026-12-10

**Areas:** library, tools, website, compatibility (Minecraft 26.70)

Customies 1.12.0 targets Minecraft Bedrock 26.70 (protocol 2259) on Axolotl 5.53.0.
Its plugin API stays 5.51.0, so Axolotl 5.51 and 5.52 servers on Minecraft 26.60
(protocol 2225) still load it, with the 26.60 limits. It also contains the 1.11.1
fixes below, which were not released on their own. Tag `v1.12.0` (`1d63db4`); its
[GitHub release](https://github.com/HydroGames-dev/Customies-lotl/releases/tag/v1.12.0), published on
15 December 2026, holds the phars, the resource pack and the install zip that the release workflow
added in 1.12.1 built from the tag.

### Changed

- Release target: Axolotl 5.53.0 `6f76778` (BedrockProtocol 65.0.0, BedrockData
  6.11.0) and Minecraft 26.70. `RuntimeCompatibility` reports protocol 2259 as "26.70
  (Axolotl 5.53.0 and later, release target)" and 2225 as "26.60 (Axolotl 5.51.0 to
  5.52.x, still supported)". `plugin.yml` version 1.12.0; `api` stays 5.51.0.
- The 1.26.70 version gates (`collision_box_32`, `collision_box_shape`,
  `container_show_ui`) were built on Axolotl's preview branch. They were checked against
  Mojang's 1.26.70.3 schemas and Axolotl 5.53.0's data and did not need to change: the
  released data matches wherever Customies reads it.
- `tools/component-coverage.php` and the converter now say that `vibration_properties`,
  `neighbor_change` and `enchantment_power_transmitter` left Upcoming Creator Features
  in 26.70, and that the new `jukebox_playlist_source` is not sent (jukebox playlists
  run on the server, and Axolotl has none). `--strict` passes against bedrock-samples
  v1.26.70.3.
- The website generator writes format 1.26.70 block files, with
  `destructible_by_mining.base_time_to_destroy`.
- CI runs Axolotl 5.51.0, 5.51.3, 5.52.0 `c74f799` and 5.53.0 `6f76778` and stable
  `dab825d`, with hashed block network IDs on the last three. The 26.60 stable,
  protocol master and allowed-to-fail `bedrock-1.26.70` targets were removed.
- `tools/fetch-data` uses gophertunnel v1.64.0 (protocol 2259) and installs BDS 1.26.70.3
  by default. It can no longer log in to 26.60 servers; check out `9f02223` to fetch
  26.60 data. For BDS 1.26.70, which has no RakNet, setup chooses NetherNet, and fetch
  connects over NetherNet without a Microsoft account (`--auth` is only needed for
  online-mode servers). Setup refuses `--transport raknet` for 1.26.70 and later.
- `tools/fetch-data` writes `.nbt` files with sorted compound keys, so the same data gives
  the same bytes and every `.snbt` converts back to an identical `.nbt`. The 1.26.66.1
  snapshot's `.nbt` files were rewritten that way from its `.snbt` files (same values).
- Website packages: Inter 5.3.1, Manrope 5.3.2, Markdown 3.11.4 and Pygments 2.21.0.
  The API reference is exported from Axolotl 5.53.0.
- Documentation: README, installation guide, compatibility matrix, Bedrock version
  record, Migration Lab matrix, tool pages and a Changelog wiki page for 1.12.0.
  CustomiesPreview 1.1.0 and the Showcase README describe 26.70 as the target.

### Added

- `BlockEntityComponent` takes `showUiOnInteraction` (default true). False sends
  `container.show_ui_on_interaction: false`, from Mojang's 1.26.70 container schema,
  so using the block runs normal interaction instead of opening the container screen.
  Containers left Upcoming Creator Features in 26.70. The field is sent only to 26.70
  and later clients (new gate `container_show_ui`), needs a container, and
  `getValueFor($version)` returns the form for a given client version. No vanilla
  block sends the field, so its networked name is unverified.
- `SoundEvent` lists every sound in Mojang's 1.27.0.20 schema. New in 1.26.70:
  `CONVERT_TO_FROSTBITE`, `CONVERT_TO_ZOMBIE`, `CRACK`, `ICE_BALL_THROW`,
  `RECORD_FLURRY` and `IMITATE_FROSTBITE`, marked as unknown to 26.60 clients. Older
  sounds that were missing: `RECORD_NULL` and 20 `IMITATE_*` mob sounds.
- The converter reads `format_version`. Format 1.26.70 files may have 32 collision
  boxes (with a note that the generated PHP needs a 26.70 host) and the shapes
  `minecraft:unit_cube` and `minecraft:empty`, converted to a full box and to disabled
  collision. Custom voxel shapes are rejected. Box field names that do not match the
  file's format are noted.
- The converter converts `block_entity.container.show_ui_on_interaction`.
- `tools/component-coverage.php --beta` lists beta-only components it knows about
  (`minecraft:climbable`, and the `flammable.infinite_burning` field) as
  "beta, not wrapped" instead of new.
- `examples/CustomiesPreview`, an example plugin for these features with their 26.60
  fallbacks: a block with as many collision boxes as the host allows (32 or 16), a
  container with `showUiOnInteraction: false` that opens a PHP menu, the six new sounds
  and older `IMITATE_*` sounds, four blocks converted from format 1.26.70 and 1.26.60
  files by the website converter, and a startup log of the active gates.
- The converter fills in `projectile.minimum_critical_power` for item format 1.26.70
  files that leave it out: -1 (`ProjectileComponent::NO_CRITICAL_HITS`), Mojang's
  default from that format, with a note. Earlier formats keep 0.
- [docs/bedrock-26.70-verification.md](docs/bedrock-26.70-verification.md): the sources,
  differences from the preview data and test results for this release.
- The BDS 1.26.70.3 snapshot in `tools/fetch-data/mc-versions/1.26.70.3` (protocol 2259,
  678 files): 2,109 items (81 with component data), 125 data-driven blocks, 139 entities and
  14 entity property sets. The website's [Bedrock data](https://hydrogames-dev.github.io/Customies-lotl/bedrock-data.html)
  section publishes it beside 1.26.66.1.

### Fixed

- `tools/fetch-data` (all fixes found while fetching BDS 1.26.70.3): fetch waits until a
  NetherNet server's signaling port accepts connections, and before starting BDS waits until
  the port is free. BDS 1.26.70 started without its port when the previous run's
  connections were still in TIME_WAIT, and then never answered. gophertunnel v1.64.0 reads
  the VoxelShapes packet itself during login; the tool saves it as
  `json/packets/voxel_shapes.json` again and keeps it out of `start_game.json`.
- `destructible_by_mining.base_time_to_destroy` is passed through unchanged. 1.10.0
  and 1.11.0 divided it by 20 because Mojang's schema calls it server ticks, but
  Mojang's own 1.26.70 packs keep the old numbers (`calcite_stairs` 0.75) and the
  2259 host networks them unchanged. Convert affected packs again.
- `tools/component-coverage.php --beta` found no beta item schema: the file is named
  `Item Components (Beta).json`.
- The version record said the 2259 host renumbers the sounds after `convert_to_stray`.
  Only ID 614 changes, from `ice_ball.break` to `convert_to_frostbite`; the other five
  new sounds take 615–619.

### Upgrading from 1.11.x

- Replace the Customies PHAR and restart. Content plugins need no code change, and
  `api: 5.51.0` still works on every supported host.
- To move a server to 26.70, update Axolotl to 5.53.0 or later; it accepts only 26.70
  clients. Customies then allows 32 collision boxes, sends `shape` and
  `useVoxelShapes`, and sends `showUiOnInteraction: false` where a block sets it. On
  5.51 and 5.52 it keeps the 26.60 behavior.
- Blocks that call `addBox()` more than 16 times need a 26.70 host. Use
  `CollisionBoxComponent::getMaxBoxes()` to fall back on 26.60, as CustomiesPreview
  does.
- Convert again any pack converted with Customies 1.10.0 or 1.11.x that used
  `base_time_to_destroy`, and any format 1.26.70 projectile that relied on the default
  critical power.

### Compatibility and verification

- Every CI step passes on Axolotl 5.51.0, 5.51.3, 5.52.0, 5.53.0 and stable `dab825d`
  ([run 48507054559](https://github.com/HydroGames-dev/Customies-lotl/actions/runs/48507054559)).
  On 5.53.0, `tests/mc2660.php` compares the wrappers with 107 vanilla data-driven
  block definitions, and `tests/restart-server.py` restarts servers with offsets and
  with hashed IDs.
- `tests/versions.php` checks the `show_ui_on_interaction` gate and tag type; the
  converter tests cover 32 boxes, both shape names, the pass-through, the container
  field and the projectile default, and `website/check-php.php` loads the generated
  classes on each host.
- `examples/CustomiesPreview/tests/verify.php` registers the example on each host and
  checks box counts, the `show_ui_on_interaction` field and every sent sound against
  the host's sound list; `tests/preview-server.py` starts real servers that reload the
  blocks and the container's items from world storage.
- No Bedrock client was connected. Whether 26.70 clients honour
  `show_ui_on_interaction` under this name, and how they render 32 boxes and play the
  new sounds, is unverified.
- BDS 1.26.70.3 itself sends `collision_box` with `shape: ""` and `useVoxelShapes: 0b`,
  the fields and tag types the `collision_box_shape` gate adds, and networks
  `calcite_stairs` (format 1.26.70 `base_time_to_destroy: 0.75`) with mining time 0.75.

## 1.11.1 · Released in 1.12.0

**Areas:** library, tools, website, tests

### Fixed

- `tools/doctor.php` takes `--server=SERVER_DATA` and reads that folder's
  `pocketmine.yml`. With `network.block-network-ids-are-hashes` on, it sets up hashed
  IDs the way the server does and reports `"block_network_ids": "hashed"`, plus a
  `server_config` entry. In 1.11.0 it never read the file and always reported
  `offsets`, so the 1.11.0 upgrade check could not pass. On a host older than Axolotl
  5.52.0 with the setting on, it says the host lacks hashed IDs and exits with 1.
- A block network ID hash collision names both states as `name[property=value,...]`.
  In 1.11.0 the message held the states' binary NBT.
- The block and item converters no longer repeat a component's path in an error
  message when the inner error already starts with it.
- `tests/restart-server.py` takes `--port` (default 19265), so several restart tests
  can run at once.
- The documentation site was not deployed after `9366687`: `website/check.py` stopped the
  build because the changelog page linked `tools/fetch-data/README.md` relative to the site.
  Links to repository files in `CHANGELOG.md` and `BRANCH-CHANGES.md` now point at GitHub.

### Added

- `tools/fetch-data` and Composer scripts to run it (`composer bds:setup`, `bds:run`,
  `bds:fetch`, `nbt:read`, `nbt:convert`, `fetch-data:test`) in a new root `composer.json`.
  `bds:setup` downloads Bedrock Dedicated Server 1.26.66.1 (or `--version latest`/`preview`)
  and sets it up for a local login: RakNet transport, `online-mode=false`,
  `allow-list=false`. `bds:fetch` starts it, logs in with gophertunnel v1.63.0 (protocol
  2225), saves what the server sends and stops it. Item components, data-driven block
  definitions, entity identifiers and entity properties are written three ways: JSON with
  readable Molang, little-endian binary NBT, and SNBT with the type of every value
  (`nutrition: 4, // Int`). Recipes, creative content, biomes, voxel shapes, commands and
  other content packets are written as JSON. `--address` fetches from a running server,
  such as Axolotl with Customies, and `--namespace` limits the files to some namespaces.
  `nbt:read` and `nbt:convert` read and convert `.nbt` (any encoding, gzip, `level.dat`),
  `.snbt` and `.json`. SNBT converts back to identical NBT. See
  [tools/fetch-data/README.md](tools/fetch-data/README.md).
- The BDS 1.26.66.1 snapshot in `tools/fetch-data/mc-versions/1.26.66.1` (protocol 2225,
  fetched 2026-12-05): 2,080 items (78 with component data), 98 data-driven blocks, 138
  entities, 13 entity property sets and 10 content packets in 585 files.
- A [Bedrock data](https://hydrogames-dev.github.io/Customies-lotl/bedrock-data.html) section
  on the website, built from every snapshot in `tools/fetch-data/mc-versions`. A page per
  snapshot lists every item and block component BDS sent with the Customies wrapper that
  writes it, the entity properties, packets and StartGame fields. The
  [data explorer](https://hydrogames-dev.github.io/Customies-lotl/bedrock-data-explorer.html)
  opens every item, block, entity, packet and index file as a tree, the JSON file, SNBT with
  every value's type, or the NBT bytes, and downloads each form. Site search finds vanilla
  items, blocks, entity properties and packets. A new committed snapshot folder appears on
  the site with no other change. `website/build.py --bds-data DIR` adds local snapshots.

### Changed

- The Pages workflow runs when `tools/fetch-data/mc-versions` changes and runs
  `website/bds-data.test.cjs`. The compatibility workflow no longer runs for commits that
  change only snapshot data.

## 1.11.0 · 2026-12-03

**Areas:** library, showcase, tools, website, compatibility

### Fixed

- Custom blocks on Axolotl 5.52.0 with `network.block-network-ids-are-hashes`
  enabled. Customies wrote palette offsets in both modes, so custom blocks, and
  vanilla blocks sorted after them, showed as the wrong block. In hashed mode it now
  writes the FNV-1a hash the client computes for each state; vanilla IDs no longer
  move when custom blocks register. A hash collision stops registration with both
  state names and leaves the palette unchanged.
- Stretched, squeezed and flickering textures in the Showcase pack. Block faces
  stretched the whole 16×16 texture over partial faces (2,193 faces now map one texel
  per pixel), coplanar faces z-fought on cables, telescopes and other multi-part
  models, flower planes smeared one texel column, and gear UVs squeezed textures. The
  held staff gear, frost blade guard, leggings, boots and chestplate shoulder pads
  shared face planes and flickered; their cubes now meet at edges or differ in depth.
- `ItemVisualComponent` ignored each material's `face_dimming: false` and `isotropic`
  flags. Defaults still send face dimming only.

### Added

- Bedrock 1.26.70 readiness behind version gates: on 1.26.70 hosts `collision_box`
  also sends `shape: ""` and `useVoxelShapes: false`, matching the vanilla definitions
  of Axolotl's 2259 host (`collision_box_shape` gate,
  `CollisionBoxComponent::getValueFor()`). `RuntimeCompatibility` recognizes protocol
  2259. `ProjectileComponent::NO_CRITICAL_HITS` documents the 1.26.70 meaning of a
  negative minimum critical power.
- `tools/doctor.php` reports `block_network_ids` (`hashed` or `offsets`).
- `tests/hashed-ids.php` checks every custom state against an independently computed
  client hash, vanilla stability, lookups, round trips and collisions.
- The [model texture checker](https://hydrogames-dev.github.io/Customies-lotl/tool-model-checker.html)
  finds stretched and out-of-texture UVs, z-fighting faces, flat cubes with two faces
  and oversized block models in `.geo.json` files, and downloads a repaired copy with
  position-based UVs. With UV repair set to "Rewrite every face from its position",
  its repairs of the 1.5.0 Showcase models match the hand-fixed 1.6.0 UVs wherever
  the geometry did not change; the default setting changes only faces with problems.
- Showcase 1.6.0 (resource pack 1.6.0): `tests/verify_assets.py` fails on stretched
  UVs, UVs outside the texture, coplanar overlaps (block and gear models, at the rest
  pose across bones) and geometry/texture size mismatches.

### Changed

- CI runs Axolotl 5.51.0, 5.51.3, the 5.52.0 release branch, current stable, protocol
  master, and the 1.26.70 development branch (allowed to fail).
- Documentation: hashed IDs and 1.26.70 in the compatibility matrix and Bedrock
  version record, texture rules in the resource-pack guide, three new debugging
  symptoms and an updated homepage.

### Upgrading from 1.10.0

- Replace the Customies PHAR and restart. The target is still Axolotl API 5.51.0 /
  protocol 2225; no code changes are needed.
- Before enabling `network.block-network-ids-are-hashes` on Axolotl 5.52.0, update to
  1.11.0 and check that `tools/doctor.php /path/to/axolotl --server=/path/to/server`
  reports `"block_network_ids": "hashed"` (`--server` reads that server's
  `pocketmine.yml`; added after 1.11.0, older doctors always report `offsets`).
  If registration reports a hash collision, rename the block or the state.
- Code that compares a `CollisionBoxComponent` value with exactly `boxes` and
  `enabled` must accept `shape` and `useVoxelShapes` on 1.26.70 hosts.
- Showcase users: install Showcase 1.6.0 with resource pack 1.6.0 and reconnect
  clients. Run your own models through the model texture checker.

### Compatibility and verification

- All PHP tests pass on Axolotl 5.51.3 `155f720`, 5.52.0 `f104ac0` (offsets and
  hashed mode), stable `938ab53` and `bedrock-1.26.70` `d520d54` (protocol 2259);
  `tests/hashed-ids.php` skips before 5.52.0.
- `tests/restart-server.py --hashed-ids` starts real 5.52.0 servers with hashed IDs;
  the probe now checks that every async worker, which encodes chunks, translates the
  custom block to the main thread's network ID. The probe plugin was split into one
  class per file: workers could not autoload its block class, which the old run never
  noticed because it started no worker.
- Mojang bedrock-samples 1.26.70.26 `5da555c` and 1.27.0.20 `5258bd1` add no
  unclassified block or item components. On the 2259 host, vanilla networked block
  definitions differ from 26.60 only by the collision fields, `light_dampening` and
  the removal of two vibration flags from `vanilla_block_data`.
- No Bedrock client was connected. Hashed IDs, the collision fields and the texture
  fixes are verified against the host's data and the asset tests, not in game.

## 1.10.0 · 2026-11-11

**Areas:** library, showcase, tools, website, compatibility

### Added

- `RedstoneConductivityComponent`, the only block component Mojang's 26.60 host
  networks for vanilla data-driven blocks that Customies did not wrap. It sends the
  processed client fields `redstoneConductor` and `allowsWireToStepDown`; defaults
  follow Mojang (not a conductor, wire may step down). Showcase 1.5.0 (resource
  pack 1.5.0, 140 specimens) adds a laboratory specimen whose value matches
  Axolotl's server wire rule; reinstall the pack so clients fetch the new version.
- `BedrockVersion` gates keyed on the host's network version. `collision_box_32`
  raises `CollisionBoxComponent::getMaxBoxes()` from 16 to 32 once the host runs
  1.26.70; on 26.60 hosts nothing changes. `MAX_BOXES` stays 16, limit errors name the
  host version, and `tools/doctor.php` reports every gate under `bedrock_features`.
- `tools/component-coverage.php` compares Mojang's newest block and item component
  schemas with the wrapped components, including from sparse clones and the preview
  branch. `--strict` fails on unclassified new components.
- A [Bedrock version support record](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/docs/bedrock-version-support.md)
  with 26.60 coverage, server-side equivalents, Axolotl 5.51 redstone notes, 1.26.70
  preview status and an update checklist.

### Changed

- The authoring and migration converter translates `minecraft:redstone_conductivity`.
  It reports specific PHP guidance for `vibration_properties`, `neighbor_change` and
  `enchantment_power_transmitter` (26.60) and `jukebox_playlist_source` (1.26.70
  preview) instead of a generic manual-work note, and does not send them to clients.
- The converter accepts format 1.26.70 `destructible_by_mining.base_time_to_destroy`
  (server ticks) and converts it to seconds. Previously the field was dropped and
  the block was generated with a zero mining time.

### Upgrading from 1.9.1

- Replace the Customies PHAR and restart. The target is still Axolotl API 5.51.0 /
  protocol 2225, and existing content needs no code changes.
- `CollisionBoxComponent::MAX_BOXES` is still 16. Code that checks the limit itself
  should call `CollisionBoxComponent::getMaxBoxes()`, which follows the host
  version. The overflow message now names the limit and host version, so code that
  matches the old message text must be updated.
- For custom blocks that take part in redstone, add `RedstoneConductivityComponent`
  with the value Axolotl computes (`isFullCube() && !isTransparent()`), and implement
  `pocketmine\block\utils\RedstoneSignalEmitter` on blocks that wire should connect to.
- Convert format 1.26.70 packs that use `base_time_to_destroy` again: 1.9.x output
  gave those blocks a zero mining time. Packs at earlier formats are unaffected.
- Showcase users: install Showcase 1.5.0 with resource pack 1.5.0 and reconnect
  clients so they download the new pack version.

### Compatibility and verification

- Rechecked Axolotl stable `7831952d6a970d1700ca82742ab2ac4dbe61ff80` (unchanged
  protocol 2225), Mojang bedrock-samples 1.26.60.5 `15701fa` and preview 1.26.70.23
  `4301426`. No host supports 1.26.70 yet; 1.26.70 support is limited to the gates
  and converter handling above.
- Every block wrapper with a vanilla counterpart in the host's
  `data_driven_blocks.nbt` matches its field names and tag types. `tests/mc2660.php`
  compares redstone conductivity against all 96 vanilla definitions; the new
  `tests/versions.php` covers version parsing and the 1.26.70 gate. No Bedrock client
  was connected.

## 1.9.1 · 2026-11-05

**Areas:** library, showcase, tools, compatibility

### Fixed

- Merge current custom item/block-item definitions into early or cached login
  item-registry packets. Replace stale own entries, preserve other entries and
  subclient routing, and avoid duplicate definitions or mutation of shared packets.
  Conflicting plugin snapshots cancel the affected login without crashing the
  server event loop.
- Register a direct name-only custom block-item deserializer and both directions
  of the host block/item mapping. Full stack/state NBT remains supported.
- Reject existing parser aliases before publishing saved-item mappings, preventing
  partial registration when an exception is caught by a content plugin.
- Register Showcase 1.4.3 and newly generated/migrated definitions in `onLoad()`
  before inventories/worlds are read. Event setup remains in `onEnable()`.

### Diagnostics and verification

- Log registration counts and a stable identifier-set fingerprint after startup;
  expose the fingerprint through the PHP diagnostics API. No commands added.
- Add 16-fresh-process persistence regressions with changed runtime IDs and order,
  sparse slots, names/lore, typed nested tags, block state and 26.60 inventory/registry
  codecs. The suite passed on released Axolotl 5.51.0 and current stable 5.51.2-dev.
- Native server testing passed 12 independent restarts on current stable and six
  on released 5.51.0, retaining a real chest, native world block state, synthetic
  player-file inventory data and all Showcase definitions. No real Bedrock client
  was connected.
- Independently reproduce the name-only reload, early registry snapshot and
  partial alias failures against unchanged 1.9.0. The reporter's production
  inventory plugin/startup log was unavailable, so its exact trigger remains
  unconfirmed; already overwritten data cannot be reconstructed by this update.
- Pin current stable `7831952d6a970d1700ca82742ab2ac4dbe61ff80` in CI and add
  process/server restart checks. BedrockProtocol master remains
  `64eae48f05b8d1e4d474ead89711600996f1c5af`; the target stays 26.60 / protocol 2225.

See the [restart investigation and test instructions](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/docs/restart-persistence.md).
Sources: [Axolotl stable snapshot](https://github.com/axolotl-pm/PocketMine-MP/tree/7831952d6a970d1700ca82742ab2ac4dbe61ff80),
[26.60 protocol snapshot](https://github.com/axolotl-pm/BedrockProtocol/tree/64eae48f05b8d1e4d474ead89711600996f1c5af).

## 1.9.0 · 2026-10-28

**Areas:** library, tools, website, compatibility

### Added

- A separate Migration Lab with a script/pack converter, migration walkthrough
  and supported-pattern matrix. Inputs include .js, JSON/JSONC, .mcpack, .mcaddon
  and ZIP archives, including nested behavior/resource packs.
- AST-based translation of supported Script API item-use/break subscriptions and
  bound custom item/block callbacks into separate PocketMine listener methods.
  Supported player actions include messages, action bars, effects, XP and fire/motion.
- Project ZIP exports containing PHP source, resource files, originals and a
  migration report with source locations. Unsupported callbacks remain entirely
  manual; no uploaded script is executed.
- Generator controls for lore, uploaded PNG textures, hardness, light, food,
  durability, armor slots/defense, additional states and component overrides.
- Forest, Ocean and Ember palettes, light/dark modes, bundled variable fonts,
  responsive section tabs, reduced-motion-aware transitions and active chapter links.
- This filterable changelog, a rewritten documentation home and a clearer first-use
  guide. CustomiesShowcase remains a separate example section.

### Fixed

- Normalize legacy single collision-box objects to arrays in exported native
  definitions. Mojang requires arrays for box objects at format version 1.26.60.
- Match generated PHP collision and selection boxes to client Y-axis quarter-turn
  transformations, including matching state permutations. Other transformations
  receive explicit manual-review notes.
- Preserve binary assets when exporting ZIPs and isolate each translated callback's
  early returns. Bound archive extraction checks size, paths, checksums and nesting.
- Match script identifiers through cached Bedrock names, preserving colored-block
  distinctions and shared potion identifiers. Leave JavaScript coercion patterns
  with different PHP semantics for manual work.

### Compatibility and verification

- Rechecked the released Axolotl 5.51.0 host, stable commit
  `61eb9b4e23457145efd39ae4785825d4045c765f` and BedrockProtocol master
  `64eae48f05b8d1e4d474ead89711600996f1c5af` on 2026-10-28. The target remains
  Bedrock 26.60 / protocol 2225; this release does not add a protocol translator.
- Extend automated coverage to generated migration classes, real event execution,
  custom component binding, resource copying, compressed packs and malformed inputs.
  Existing palette, packet, state, slab and 40 stair-variant checks remain required.
- Packaged startup checks enabled Customies 1.9.0 and four generated migration
  plugins on isolated Axolotl 5.51.0 with two packs, 74 blocks, 3213 states and
  141 item entries. Registry freezing and clean shutdown passed.
- Browser visual checks remained blocked by the browser tool's saved permission
  policy after approval and a reported reset. Static site/resource checks passed;
  the new responsive appearance and interactive upload flow remain unverified in-browser.
- Native 26.60 experimental APIs, including named ticks, entity storage and newer
  metadata, still require an explicit host/gameplay implementation where unsupported.
  Real Bedrock appearance, input behavior and prediction require client playtests.

Sources: [Mojang 26.60 changelog](https://feedback.minecraft.net/hc/en-us/articles/49852828563853-Minecraft-Bedrock-Edition-26-60-Changelog),
[Microsoft custom components](https://learn.microsoft.com/en-us/minecraft/creator/documents/scripting/custom-components?view=minecraft-bedrock-stable),
[Axolotl stable](https://github.com/axolotl-pm/PocketMine-MP/tree/61eb9b4e23457145efd39ae4785825d4045c765f),
[protocol snapshot](https://github.com/axolotl-pm/BedrockProtocol/tree/64eae48f05b8d1e4d474ead89711600996f1c5af).

## 1.8.0 · 2026-10-28

**Areas:** library, tools, website, showcase

- Added item/block generators, JSON-to-PHP conversion, collision/selection previews
  and a 40-variant stair rotation workbench.
- Added `SlabBlock`, `SlabPlacement` and `BlockPresets::slab()` for same-cell merging,
  single/double collision, support faces, saved-state migration and two-slab drops.
- Showcase 1.4.2 corrected stair model X origins to match voxel bounds and vanilla
  corners while preserving the cardinal rotation mapping.
- Verified generated PHP, slab placement/save/reload/drops, mesh occupancy, packaged
  server startup, Pages deployment and public download checksums.

## 1.7.0 · 2026-10-28

**Areas:** library, compatibility

- Targeted released Minecraft 26.60 dependencies on Axolotl API 5.51.0, protocol 2225.
- Removed library commands and command permissions; retained the PHP diagnostics
  API and standalone host doctor.
- Added canonical collision NBT, mirrored min/max coordinates, fractional box
  conversions, block-entity field and custom item-sound checks.
- Published a three-target host/protocol compatibility workflow and versioned downloads.

## 1.6.0 · 2026-10-27

**Areas:** library, compatibility, website

- Added host contract diagnostics and protocol/cache validation.
- Expanded state, registry and packet checks across pinned Axolotl snapshots.
- Added compatibility guidance and updated library documentation.

## Maintaining this log

For each release, add a dated entry with its version, areas, concrete behavior
changes, migration requirements and test evidence. Link upstream changes when
they affect compatibility. Mark experiments and manual work explicitly. Update
the host/protocol pins and verification record together; do not infer support from
a version number alone. The website renders this file directly.
