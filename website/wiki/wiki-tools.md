<!-- title: Tools and tests | description: Every tool, test script and workflow on every Customies branch, with its command line, what it checks, its exit status and when to run it. -->
This page lists every tool, test and workflow in the repository, on `feat/ai-made` and on each
feature branch, with the exact command line, what it checks or produces, its exit status and when to
run it. It describes the branches as they were on 2026-12-03 (`feat/ai-made` at `fda52ff`), plus
`tools/fetch-data`, its committed snapshot and the website's Bedrock data section, added to
`feat/ai-made` on 2026-12-05.

## Conventions

- PHP tests and tools run with PHP 8.4 and take the path of an Axolotl (PocketMine-MP) checkout whose
  Composer dependencies are installed (`vendor/autoload.php` must exist). Most also read the
  `AXOLOTL_ROOT` environment variable when no path is given. They load the Customies classes from
  this repository's `src/`; nothing needs to be installed in the host.
- A failed check throws `RuntimeException` (or `AssertionError` in Python and Java), which ends the
  process with a non-zero status: 255 for an uncaught PHP exception, 1 for Python and Java.
- PHP tests print one `PASS: ...` line at the end; tests that need a newer host print `SKIP: ...` and
  exit 0.
- Scripts that start real PocketMine servers write their port into `server.properties` and take
  `--port`: `tests/restart-server.py` (default 19265) and the server test of every example plugin.
  `tests/entity-server.py` on `feat/entity-support` also takes `--port` (default 19266). Give runs on one machine different ports, and keep them away from a server that
  already uses the port. In CI each step runs alone.
- The feature branches are each `feat/ai-made` plus one feature, so they contain every tool listed for
  `feat/ai-made` as well. Each also has an example plugin under `examples/`; its tests and tools are
  listed under [Example plugin tests](#example-plugin-tests).

## Overview

| Tool or test | Branch | Kind | Command |
| --- | --- | --- | --- |
| `tools/doctor.php` | all | Report | `php tools/doctor.php HOST [--server=SERVER_DATA]` |
| `tools/component-coverage.php` | all | Report | `php tools/component-coverage.php SAMPLES [REF] [--beta] [--strict]` |
| `tools/fetch-data` (Go, run through Composer) | `feat/ai-made` | Report, generator | `composer bds:setup -- --accept-eula`, `composer bds:fetch [-- FLAGS]` |
| `tests/run.php` | all | Test | `php tests/run.php HOST` |
| `tests/protocol.php` | all | Test | `php tests/protocol.php HOST` |
| `tests/mc2660.php` | all | Test | `php tests/mc2660.php HOST` |
| `tests/versions.php` | all | Test | `php tests/versions.php HOST` |
| `tests/hashed-ids.php` | all | Test | `php tests/hashed-ids.php HOST` |
| `tests/fixes.php` | `feat/ai-made` (from 1.12.1) | Test | `php tests/fixes.php HOST` |
| PHPStan (`phpstan.neon.dist`, `tests/phpstan/`) | `feat/ai-made` (from 1.12.1) | Static analysis | `AXOLOTL_ROOT=HOST HOST/vendor/bin/phpstan analyse -c phpstan.neon.dist --memory-limit=2G` |
| `tools/release.py` | `feat/ai-made` (from 1.12.1) | Release check | `python3 tools/release.py vX.Y.Z [--source DIR] [--notes-dir DIR] [--out FILE]` |
| `tests/restarts.php` (+ `restart-fixture.php`) | all | Test, 16 processes | `php tests/restarts.php HOST` |
| `tests/restart-server.py` (+ `restart-probe/`) | all | Test, real servers | `python3 tests/restart-server.py HOST [--php PHP] [--cycles N] [--hashed-ids] [--port N]` |
| `examples/CustomiesShowcase/tests/verify.php` | all | Test | `php examples/CustomiesShowcase/tests/verify.php HOST` |
| `examples/CustomiesShowcase/tests/guide.php` | all | Test | `php examples/CustomiesShowcase/tests/guide.php HOST` |
| `examples/CustomiesShowcase/tests/shapes.php` | all | Test, writes a fixture | `php examples/CustomiesShowcase/tests/shapes.php HOST` |
| `examples/CustomiesShowcase/tests/verify_assets.py` | all | Test | `python3 examples/CustomiesShowcase/tests/verify_assets.py` |
| `examples/CustomiesShowcase/tools/build.php` | all | Build | `php -d phar.readonly=0 examples/CustomiesShowcase/tools/build.php [OUTDIR]` |
| `examples/CustomiesShowcase/tools/build.py` | all | Build | `python3 examples/CustomiesShowcase/tools/build.py [--php PHP] [--output DIR]` |
| `examples/CustomiesShowcase/tools/benchmark.php` | all | Report | `php examples/CustomiesShowcase/tools/benchmark.php HOST` |
| `examples/CustomiesShowcase/tools/generate_assets.py` | all | Generator | `python3 examples/CustomiesShowcase/tools/generate_assets.py` |
| `examples/CustomiesShowcase/tools/generate_buildings.py` | all | Generator | run by `generate_assets.py` |
| `examples/CustomiesShowcase/tools/generate_gear.py` | all | Generator | run by `generate_assets.py` |
| `examples/CustomiesShowcase/tools/render_shapes.py` | all | Generator | `python3 examples/CustomiesShowcase/tools/render_shapes.py [--fixtures F] [--output F]` |
| `website/build.py` | all | Build | `python3 website/build.py [--output DIR] [--downloads DIR] [--bds-data DIR]` (`--bds-data` from `5c08ae6`) |
| `website/check.py` | all | Test | `python3 website/check.py` |
| `website/bds-data.test.cjs` | `feat/ai-made` | Test | `node website/bds-data.test.cjs [DIST]` |
| `website/bds_data_test.py` | `feat/ai-made` (from 1.12.1) | Test | `python3 website/bds_data_test.py` |
| `examples/CustomiesShowcase/tests/reproducible.py` | `feat/ai-made` (from 1.12.1) | Test | `python3 examples/CustomiesShowcase/tests/reproducible.py [--php PHP]` |
| `website/authoring.test.cjs` | all | Test | `node website/authoring.test.cjs [--fixtures FILE]` |
| `website/migration.test.cjs` | all | Test | `node website/migration.test.cjs [--fixtures FILE]` |
| `website/check-php.php` | all | Test | `php website/check-php.php HOST FIXTURES` |
| `website/check-migration.php` | all | Test | `php website/check-migration.php HOST FIXTURES` |
| `website/export-api.php` | all | Generator | `php website/export-api.php HOST [OUTPUT]` |
| `.github/workflows/compatibility.yml` | all (extended per branch) | CI | push, pull request, manual |
| `.github/workflows/pages.yml` | all; deploys from `feat/ai-made` | CI | push, pull request, manual |
| `.github/workflows/release.yml` | `feat/ai-made` (from 1.12.1) | CI, publishes releases | `v*` tag push, manual with a tag |
| `tests/entities.php` | `feat/entity-support` | Test | `php tests/entities.php HOST` |
| `tests/entity-server.py` (+ `entity-probe/`) | `feat/entity-support` | Test, real servers | `python3 tests/entity-server.py HOST [--php PHP] [--port N]` |
| `tests/recipes.php` | `feat/recipes` | Test | `php tests/recipes.php HOST` |
| `tests/proxy.php` (+ `proxy-node.php`) | `feat/waterdog-proxy` | Test, several processes | `php tests/proxy.php HOST` |
| `tests/restart-server.py --network-folder` | `feat/waterdog-proxy` | Test, real servers | `python3 tests/restart-server.py HOST --network-folder` |
| `proxy/waterdogpe/build.sh` | `feat/waterdog-proxy` | Build (Java) | `proxy/waterdogpe/build.sh WATERDOG.jar [OUTPUT.jar]` |
| `proxy/waterdogpe/test/BlockDefinitionsTest.java` | `feat/waterdog-proxy` | Test (Java) | see below |
| `tests/multiversion.php` (+ `packets.php`) | `feat/multi-version` | Test | `php -d memory_limit=2G tests/multiversion.php HOST` |
| `examples/CustomiesEntities/tests/definitions.php` | `feat/entity-support` | Test | `php examples/CustomiesEntities/tests/definitions.php HOST` |
| `examples/CustomiesEntities/tests/coverage.php` | `feat/entity-support` | Test | `php examples/CustomiesEntities/tests/coverage.php HOST` |
| `examples/CustomiesEntities/tests/verify_pack.py` | `feat/entity-support` | Test | `python3 examples/CustomiesEntities/tests/verify_pack.py` |
| `examples/CustomiesEntities/tests/entity-server.py` (+ `server-probe/`) | `feat/entity-support` | Test, real server | `python3 examples/CustomiesEntities/tests/entity-server.py HOST [--php PHP] [--port N] [--timeout S]` |
| `examples/CustomiesRecipes/tests/recipes.php` | `feat/recipes` | Test | `php examples/CustomiesRecipes/tests/recipes.php HOST` |
| `examples/CustomiesRecipes/tests/server.py` (+ `server-probe/`) | `feat/recipes` | Test, real server | `python3 examples/CustomiesRecipes/tests/server.py HOST [--php PHP] [--port N] [--hashed-ids]` |
| `examples/CustomiesNetwork/tests/servers.py` (+ `probe/`) | `feat/waterdog-proxy` | Test, three real servers | `python3 examples/CustomiesNetwork/tests/servers.py HOST [--php PHP] [--port N] [--keep]` |
| `examples/CustomiesNetwork/tools/check_network.py` | `feat/waterdog-proxy` | Report | `python3 examples/CustomiesNetwork/tools/check_network.py SERVER [SERVER ...]` |
| `examples/CustomiesMultiVersion/tests/content.php` | `feat/multi-version` | Test | `php examples/CustomiesMultiVersion/tests/content.php HOST` |
| `examples/CustomiesMultiVersion/tests/protocols.php` | `feat/multi-version` | Test | `php -d memory_limit=2G examples/CustomiesMultiVersion/tests/protocols.php HOST [--hashed]` |
| `examples/CustomiesMultiVersion/tests/server.py` (+ `server-probe/`) | `feat/multi-version` | Test, real server | `python3 examples/CustomiesMultiVersion/tests/server.py HOST [--php PHP] [--port N] [--hashed-ids]` |
| `examples/CustomiesMultiVersion/tests/verify_assets.py` | `feat/multi-version` | Test | `python3 examples/CustomiesMultiVersion/tests/verify_assets.py` |
| `examples/CustomiesMultiVersion/tools/inspect.php` | `feat/multi-version` | Report | `php -d memory_limit=2G examples/CustomiesMultiVersion/tools/inspect.php HOST [--protocol=P,...] [--as=V,...] [--hashed] [--summary/--markdown/--json]` |
| `examples/CustomiesPreview/tests/verify.php` | `feat/ai-made` (from 1.12.0), `feat/preview_updates` | Test | `php examples/CustomiesPreview/tests/verify.php HOST` |
| `examples/CustomiesPreview/tests/preview-server.py` (+ `server-probe/`) | `feat/ai-made` (from 1.12.0), `feat/preview_updates` | Test, two real servers | `python3 examples/CustomiesPreview/tests/preview-server.py HOST [--php PHP] [--port N] [--cycles N]` |
| `examples/CustomiesPreview/tools/convert.cjs` | `feat/ai-made` (from 1.12.0), `feat/preview_updates` | Generator | `node examples/CustomiesPreview/tools/convert.cjs [--check]` |

## Library reports

### tools/doctor.php

```bash
php tools/doctor.php /path/to/axolotl-checkout-with-vendor [--server=/path/to/server-data]
```

Loads the host and Customies classes outside a server and prints `Diagnostics::report()` as
pretty-printed JSON: PHP version, `protocol`, `minecraft`, `profile`, `bedrock_features` (version
gates), `block_network_ids`, `contract_errors`, `packages` (bedrock-protocol, bedrock-data and the
upgrade schemas with versions and commit references), `client_validation`, `host`,
`registry_frozen`, the custom content counts and `identifier_fingerprint`.

| Exit | Meaning |
| --- | --- |
| 0 | `contract_errors` is empty |
| 1 | The host lacks a class, method or property Customies depends on (listed in `contract_errors`), or `--server` enables hashed IDs on a host older than Axolotl 5.52.0 |
| 2 | No usable host path (prints the usage line), or `--server` is not a folder |

Run it before updating Axolotl and after every host update. Because it runs outside a server, it
registers no content (counts are 0; the fingerprint is the hash of an empty list,
`4f53cda18c2baa0c0354bb5f9a3ecbe5ed12ab4d8e11ba873c2f11161202b945`). Without `--server`,
`block_network_ids` is the host default, `offsets`. With `--server`, doctor reads
`network.block-network-ids-are-hashes` from that folder's `pocketmine.yml`, sets up hashed IDs the way
the server would, and adds a `server_config` entry to the report. The 1.11.0 release had no
`--server` option. See [1.11.0](wiki-1-11.html).

### tools/component-coverage.php

```bash
php tools/component-coverage.php /path/to/bedrock-samples [git-ref] [--beta] [--strict]
```

Reads Mojang's block and item component schemas from a `bedrock-samples` checkout through `git -C`,
so sparse and partial clones work (`git fetch origin preview` for preview data). For the newest schema
at `git-ref` (default `HEAD`) it prints, per kind, the components that Customies wraps, those it
classifies as server-side (with the PHP equivalent), deprecated ones, and "new" ones that are neither.

| Argument | Effect |
| --- | --- |
| `git-ref` | Ref to read, such as `HEAD` or `origin/preview` |
| `--beta` | Include beta schema files |
| `--strict` | Exit 1 if any component is "new" |

| Exit | Meaning |
| --- | --- |
| 0 | Done (with `--strict`: nothing unclassified) |
| 1 | `--strict` and at least one new component; the last line reads `<n> new component(s): check the host's networked definitions, then wrap or classify them.` |
| 2 | Path missing or without `.git`; prints the usage line |

Run it after every Bedrock release or preview. Results on 2026-12-03: at 1.26.60.5, 52 block
components (34 wrapped, 7 server-side, 11 deprecated) and 44 item components (42 wrapped, 2
server-side), exit 0. On `feat/ai-made`, `origin/preview --beta --strict` (1.27.0.20) lists
`minecraft:climbable` as new and exits 1, and the item side falls back to the 1.26.70 schema. On
`feat/preview_updates` the same command exits 0: the beta item schema
(`Item Components (Beta).json`) is found, and `minecraft:climbable` and `flammable.infinite_burning`
are classified as "beta, not wrapped".

### tools/fetch-data

```bash
composer bds:setup -- --accept-eula [--version 1.26.70.3|latest|preview] [--transport nethernet|raknet] [--port 19132]
composer bds:fetch [-- --address HOST:PORT] [--namespace minecraft] [--auth] [--formats json,nbt,snbt]
composer bds:run
composer nbt:read -- FILE [--to snbt|json] [--plain]
composer nbt:convert -- INPUT [OUTPUT] [--to json|nbt|snbt] [--encoding little|network|big]
composer fetch-data:test
```

A Go program (Go 1.25 or later) that the Composer scripts build into `tools/fetch-data/bin/` and run
through `tools/fetch-data/fetch-data.php`. `bds:setup` downloads Bedrock Dedicated Server into
`tools/fetch-data/bds/` and sets `online-mode=false`, `allow-list=false` and the transport: NetherNet
for BDS 1.26.70 and later, which have no RakNet, and RakNet before. `bds:fetch` starts that server,
waits until its port accepts connections, logs in with gophertunnel (protocol 2259 from 1.12.0, 2225
before), saves what the server sends and stops it. With `--address` it fetches from a server that is already running, such as an Axolotl
server with Customies. A snapshot in `tools/fetch-data/data/<label>/` holds item components,
data-driven block definitions, entity identifiers and entity properties in three forms (`json/`,
little-endian `nbt/`, and `snbt/` with a `// Type` comment after every value), the content packets
(recipes, creative content, biomes, voxel shapes, commands) as JSON, and the index files
`summary.json`, `items.json`, `blocks.json`, `entity_properties.json` and `start_game.json`.
`nbt:read` and `nbt:convert` read `.nbt` (little-endian, network varint or big-endian, gzip,
`level.dat`), `.snbt` and `.json`.

| Exit | Meaning |
| --- | --- |
| 0 | Done |
| 1 | A download, server start, login, read or conversion failed; the message says which and how to fix it |
| 2 | A mistake in the command line, the EULA was not accepted, or `--transport raknet` for BDS 1.26.70 or later (until 1.12.0: `--transport nethernet` without `--auth`) |

Run it after a Bedrock release to see what vanilla sends for a component before wrapping it, and to
diff two versions. Snapshots meant to be kept go in `tools/fetch-data/mc-versions/<version>/`
(`composer bds:fetch -- --out tools/fetch-data/mc-versions --label 1.26.70.3`); the website
publishes every folder there (see [website/build.py](#websitebuildpy-and-websitecheckpy)). The
1.26.66.1 snapshot was committed in `e6c4747`. On 2026-12-05, BDS 1.26.66.1 for Linux sent 2,080 items (78 with component data),
98 data-driven blocks, 138 entities and 13 entity property sets, over RakNet. On 2026-12-10, BDS
1.26.70.3 for Linux sent 2,109 items (81 with component data), 125 data-driven blocks, 139 entities and
14 entity property sets, over NetherNet without a sign-in; that snapshot is in `mc-versions/1.26.70.3`.

For 26.70 the tool needed four changes, all in 1.12.0. BDS 1.26.70 has no RakNet, so setup chooses
NetherNet. In offline mode BDS answers a NetherNet offer without an identity, which go-nethernet refuses
unless `AllowIdentitylessServer` is set; the tool sets it, so `--auth` is no longer needed for a local
BDS. BDS 1.26.70 binds its signaling port without `SO_REUSEADDR`, so a port left in TIME_WAIT by the
previous run made it start without one; fetch now waits until the port can be bound
(`port_unix.go`). And gophertunnel v1.64.0 keeps the VoxelShapes packet to itself during login; the tool
saves it as `json/packets/voxel_shapes.json` as before. A fifth fix applies to every version: `.nbt`
files are written with sorted compound keys. gophertunnel writes Go maps in random order, so before,
the same data gave different bytes on each run: rechecked on 2026-12-10, 177 of the 190 `.snbt` files of
1.26.66.1 converted to `.nbt` files with the same values as the committed ones but in another key
order. The committed `.nbt` files of 1.26.66.1 were rewritten from its `.snbt` files with sorted keys
(same values). Now every `.snbt` file in both snapshots converts back to a byte-identical `.nbt`.

From 1.12.1 (`8f6bb70`) the tool runs on gophertunnel v1.64.1, which moved go-nethernet to Pion WebRTC
v5; the tool's WebRTC settings now start from `nethernet.NewSettingEngine()`, which keeps vanilla's SCTP
receive window. It also writes 0 for the StartGame values the server makes up per session
(`EntityUniqueID`, `Time`, `DayCycleLockTime`) and the nil UUID for recipe UUIDs, which BDS draws at
random on every start. Two fetches of the same server now differ only in `fetched_at`; before, all
4,809 recipe UUID lines of the 1.26.70.3 `crafting_data.json` changed on every run. The 1.26.70.3 snapshot was fetched again that way.
The [snapshot comparison](#websitebuildpy-and-websitecheckpy) relies on it. See
`tools/fetch-data/README.md`.

## Library tests

### tests/run.php

```bash
php tests/run.php /path/to/axolotl-checkout-with-vendor
```

The base regression suite: trait and state storage, state meta and NBT round trips (bool states,
numeric keys), connection states, multi-block placement and part indexes, placement direction,
palette insertion and cached runtime ID invalidation, batched palette states, permutations and corner
updates. Prints
`All regression checks passed`. Without a host path it prints
`Usage: php tests/run.php /path/to/axolotl-checkout-with-vendor` and exits 1. `protocol.php`,
`mc2660.php`, `entities.php`, `recipes.php` and `multiversion.php` include it, so they run it first
and show the same usage message.

### tests/protocol.php

```bash
php tests/protocol.php /path/to/axolotl-checkout-with-vendor
```

Wire codec and registration regressions against the host's packet classes: byte-identical
re-encoding of the join packets, item registry entries (signed IDs, component NBT), the join palette
merge (other plugins' entries kept, custom blocks merged once, no duplicates on repeat, same-size
cache invalidation), experiments in `StartGamePacket` and `ResourcePackStackPacket` (from 1.11.0 it
accepts the 1.26.70 `editorPackTypes` int), failed registrations that must leave no parser alias or
registry entry, entity registry NBT, `Diagnostics::inspect()` and the support report. On
`feat/multi-version` it is protocol-aware. Run after any change to `src/` or a host update.

### tests/mc2660.php

```bash
php tests/mc2660.php /path/to/axolotl-checkout-with-vendor
```

Compares wrappers with the host's own networked vanilla definitions (`data_driven_blocks.nbt` through
`StaticPacketCache`): removed 26.60 commands, canonical collision NBT and the whole collision envelope,
min/max mirroring, fractional bounds, block entity fields, bone visibility, custom item sounds and
`redstone_conductivity` against every vanilla definition that has it. Ends with `PASS: 26.60 commands
removed, ... native redstone conductivity (96 vanilla definitions).` (107 on the 2259 host).

### tests/versions.php

```bash
php tests/versions.php /path/to/axolotl-checkout-with-vendor
```

`BedrockVersion` comparison and normalization, the 16/32 collision box limits, `MAX_BOXES` staying 16,
gates following the host, the doctor report, the 1.26.70 collision envelope (`shape`, `useVoxelShapes`
as a byte), `ItemVisualComponent` flags, `ProjectileComponent::NO_CRITICAL_HITS` and the limit error
text. Prints `PASS: Bedrock version gates on host 1.26.60 (collision limit 16); 1.26.70 and later
raise it to 32.` On `feat/preview_updates` it also checks the `container_show_ui` gate and its tag
type. Usage errors exit 1.

### tests/fixes.php

```bash
php tests/fixes.php /path/to/axolotl-checkout-with-vendor
```

From 1.12.1. One check per bug PHPStan or the review before the release found: a plain-string creative
group is found, three items in one custom group share one group object, a group another plugin adds
after the first lookup is reused instead of duplicated, every `EffectType` has a description ID (invisibility
included), `UseAnimationComponent` rejects an unknown name and lists the valid ones, an explicit `null`
selection box origin and size mean the full block, an unknown multi-block direction and a missing
block state throw exceptions that name them, and `NBT::tag()` names the context and the value's type.
Prints `Static analysis fixes passed`. CI runs it on every host as "Bugs found by static analysis stay
fixed".

### PHPStan

```bash
AXOLOTL_ROOT=/path/to/axolotl /path/to/axolotl/vendor/bin/phpstan analyse -c phpstan.neon.dist --no-progress --memory-limit=2G
```

From 1.12.1. `phpstan.neon.dist` runs level 8 over `src/`, both example plugins' `src/` and
`tests/phpstan/` (classes that use each rotation trait, so PHPStan analyses the traits). It loads the
host's autoloader and its `pmmpthread` stub from `AXOLOTL_ROOT`, which needs Composer's dev
dependencies (`composer install` without `--no-dev`): PHPStan comes with them. Three ignore rules
cover `missingType.iterableValue` and the `method_exists()` guards that keep 5.51 hosts working.
Expected output: `[OK] No errors`.

### tests/hashed-ids.php

```bash
php tests/hashed-ids.php /path/to/axolotl-checkout-with-vendor
```

On hosts without `BlockStateDictionary::useBlockNetworkIdsHashes()` (before Axolotl 5.52.0, and the
2259 branch) it prints `SKIP: host has no hashed block network ID support (added in Axolotl 5.52.0)`
and exits 0. Otherwise it switches the process to hashed mode with
`TypeConverter::setInstance(new TypeConverter(true))`, registers a 16-state connection block and a
stateless block, and checks the fallback state, every custom state against an independently computed
client hash, unchanged vanilla IDs, lookups, round trips, a collision (message and unchanged palette)
and `describe()['block_network_ids'] === 'hashed'`. Prints `PASS: hashed block network IDs: 17
custom states use client FNV-1a hashes, vanilla IDs unchanged, collisions rejected atomically.` On
`feat/recipes` it also converts recipes in hashed mode and the line ends with `recipes convert.`

### tests/restarts.php

```bash
php tests/restarts.php /path/to/host
```

Starts `tests/restart-fixture.php HOST DIR CYCLE` 16 times as new PHP processes against one
temporary directory (`customies-restarts-<hex>` under the system temp directory, removed at the end).
Each pass changes type-ID allocation and registration order, then checks saved slots, counts, names,
lore, nested typed NBT, a placed block state, the name-only block-item fallback, inventory and item
registry packet codecs, early registry snapshot repair, a conflicting snapshot and a failed alias
registration. Details are on [1.9.1](wiki-1-9-1.html). Prints `Restart regression passed: 16 fresh
processes; ...`. A bad host path throws `InvalidArgumentException` (exit 255). Takes about 20 seconds.
On `feat/waterdog-proxy` it also requires the network IDs to stay the same across passes
(`network-ids.json`).

### tests/restart-server.py

```bash
python3 tests/restart-server.py /path/to/host [--php PHP] [--cycles N] [--hashed-ids] [--port N]
```

| Option | Default | Meaning |
| --- | --- | --- |
| `host` | required | Axolotl checkout with dependencies |
| `--php` | `php` | PHP binary used for the build and the servers |
| `--cycles` | 12 | Server starts, 2 to 100 |
| `--hashed-ids` | off | Writes `network: block-network-ids-are-hashes: true` into `pocketmine.yml` (Axolotl 5.52.0 or later) |
| `--port` | 19265 | Server port written into `server.properties` |
| `--network-folder` | off | `feat/waterdog-proxy` only; see below |

Creates `customies-server-restarts-*` in the system temp directory with `server.properties`
(the `--port` value, flat world, view distance 2) and `pocketmine.yml` (two async workers, console
input off), builds the library and Showcase PHARs with `tools/build.php`, and packs
`tests/restart-probe/*.php` (`RestartProbe`, `ProbeBlock`, `WorkerNetworkIdProbe`; one class per file
because async workers autoload the block class) into a probe PHAR. Each cycle runs
`src/PocketMine.php --no-wizard --disable-ansi --data=DIR --plugins=DIR/plugins` with a 90-second
timeout. A cycle fails on a non-zero exit, a missing `RESTART PASS <cycle>:` line, any `CRITICAL` line,
any `item will be replaced by AIR` line, or a probe result file that does not hold the cycle number.
The probe checks a real chest and placed custom block, player data through
`DatFilePlayerDataProvider`, registry repair through a real packet event, the full Showcase counts, a
stable identifier fingerprint and, for every async worker, the same network ID and mode as the main
thread. The data directory and per-cycle logs are kept and their path is printed. Bad arguments exit
2 (`Supply an installed host and 2-100 cycles`); a failed cycle raises `RuntimeError` (exit 1).

On `feat/ai-made` it passed with `--cycles 2` on Axolotl 5.52.0 with `--hashed-ids` and on 5.51.3:

```text
PASS server process 1/2
PASS server process 2/2
Native server restart regression passed with hashed block network IDs; no Bedrock client was connected. Logs: /tmp/customies-server-restarts-...
```

## Showcase tests and tools

All paths below are under `examples/CustomiesShowcase/`.

### tests/verify.php

```bash
php examples/CustomiesShowcase/tests/verify.php /path/to/axolotl-checkout
```

Registers the whole Showcase against the host and checks item and block behavior, then includes
`lore.php`, `breaking.php`, `combined.php`, `expansion.php` and `asset_refs.php`. It rewrites
`component-coverage.json` and `asset-references.json` (no change when the sources are consistent).
Output on Axolotl 5.51.4:

```text
PASS: all 140 specimens have descriptive lore in creative inventory and saved stacks; Prism data appends correctly.
PASS: both slab halves and either bench part in all four directions are targetable and break through World::useBreakOn().
PASS: 40 corner/half/direction cases, legacy stairs, ten client/server wire shapes, interactions, crafting, repair, effects, blade and food.
PASS: expansion placement, every-part breaking, directions, bounds/obstructions, grouped toggles, miniatures, offerings, armor, staff, fan and food.
PASS: arbitrary footprints in four directions, every-part breaks, powered abilities, cell consumption, unrelated-block protection and bounded diagnostics.
PASS: hollow house entrance, preserved furniture and banked high-part indices.
PASS: 34 block components, 42 item components, 74 blocks, 66 items; every block state round-trips.
```

Without a host: `Usage: php tests/verify.php /path/to/axolotl-checkout`, exit 1. `guide.php`,
`shapes.php`, `benchmark.php`, `website/check-php.php` and `website/check-migration.php` include it.

### tests/guide.php and tests/shapes.php

```bash
php examples/CustomiesShowcase/tests/guide.php /path/to/axolotl-checkout
php examples/CustomiesShowcase/tests/shapes.php /path/to/axolotl-checkout
git diff --exit-code -- website/shape-fixtures.json
```

`guide.php` loads, registers and runs every PHP example in the guide and checks that all 76 components
are documented (`PASS: all guide PHP examples load/register and execute; all 76 components
documented.`). `shapes.php` checks slab merging in both orders and four side directions, consumption,
full collision, drops, legacy saves and 40 stair meshes and rotations against vanilla collision, and
writes `website/shape-fixtures.json`. CI fails if that file changes, so commit it together with any
intended shape change.

### tests/verify_assets.py

```bash
python3 examples/CustomiesShowcase/tests/verify_assets.py
```

No arguments and no host. Checks the resource pack: valid JSON and UTF-8, manifest UUIDs, atlas entries
and PNG sizes, unique geometries, the 16 rotor rotations, cable connection bones, Ogg audio, stair
models against `stair-shapes.json`, every exported geometry/material/icon reference, attachables,
animations and controllers, flipbooks, and (from 1.11.0) the texture rules: `uv_size` equal to the
face size, UVs inside the texture, no coplanar overlaps in block and gear models, geometry texture
size equal to the PNG. Last line: `PASS: 2193 block faces and 192 gear faces keep one texel per pixel
inside their texture; no coplanar overlaps.` A failure raises `AssertionError` (exit 1). Run after
changing models or textures.

### tools/build.php and tools/build.py

```bash
php -d phar.readonly=0 examples/CustomiesShowcase/tools/build.php [OUTDIR]
python3 examples/CustomiesShowcase/tools/build.py [--php PHP] [--output DIR]
```

`build.php` writes `CustomiesShowcase.phar` and `Customies-Axolotl.phar` to `OUTDIR` (default
`examples/CustomiesShowcase/dist`). It must run from the source tree and needs `phar.readonly=0`.
`build.py` (defaults `--php php`, `--output examples/CustomiesShowcase/dist`) runs it and adds
`CustomiesShowcase.mcpack`, `CustomiesShowcase-install.zip` (plugins, resource pack, README, guide,
benchmark sample, a `resource_packs.yml` example) and `SHA256SUMS.txt`. It needs no Python packages.
From 1.12.1 the output is reproducible. `build.php` adds files to the phars sorted by path, sets each
one's mode to 0644 and then writes 0 as each entry's time and signs the phar again (`fixTimestamps()`).
A phar stores the order, the modes and the times, which follow the filesystem's directory listing, the
umask and the PHP build: PHP 8.3 writes 0, while PocketMine's PHP 8.4 build in CI wrote different times
for two builds a second apart. Phar has no method to set an entry's time, so `fixTimestamps()` rewrites
the manifest. With all three fixed, the same sources give the same phars on any machine. `build.py` gives zip
entries a fixed date and mode (`ad64ab2`). The zips are byte-identical wherever the same zlib
compresses them, such as two runs of the release workflow; another zlib version may compress the same
entries differently, so compare the extracted files instead. Before, the phars matched between builds
on one machine but not across machines: the 1.12.0 release phars, built on GitHub's runner, hold the
same files with the same contents as a local build of `1d63db4`, in another order.

### tests/reproducible.py

```bash
python3 examples/CustomiesShowcase/tests/reproducible.py [--php PHP]
```

Builds the four files twice: from the checkout, and from a temporary copy of every source the build
reads, written in shuffled order, with mode 0664 and random file times. The second build starts 1.1
seconds after the first. It fails when the two `SHA256SUMS.txt` differ, and then lists, for each phar,
the entries whose size, time, CRC32 or flags differ, such as
`plugin.yml: (size, time, CRC32, flags) (304, 0, 1459029067, 420) and (304, 0, 1459029067, 436)` for
modes 0644 and 0664. With the `build.php` that sorted files but kept their modes it fails, and with the
current one it prints `PASS: reproducible Showcase build: 581 source files …`. CI runs it in the
PHPStan job, and the compatibility workflow now also runs when `examples/CustomiesShowcase/tools/`
changes. Its first CI run found the entry times: PHP 8.4 gave the library phar's entries the time they
were added.

### tools/benchmark.php

```bash
php examples/CustomiesShowcase/tools/benchmark.php /path/to/axolotl-checkout
```

Runs `verify.php` silently, then times placing, toggling and breaking five prefab structures, 30
times each, in an in-memory world. Prints JSON with `generated_at`, `php`, `os`, `scope`, `excludes` (chunk I/O, lighting,
rendering, network, protection plugins, concurrent players), `setup_validation_ms`, memory figures and
per-structure `structures`. The numbers describe the machine it ran on, not server capacity.

### Generators

| Command | Writes | Needs |
| --- | --- | --- |
| `python3 examples/CustomiesShowcase/tools/generate_assets.py` | Textures, models, flipbooks, `chime.ogg`, manifest; runs `generate_buildings.py` and `generate_gear.py` | Pillow, `ffmpeg` |
| `python3 examples/CustomiesShowcase/tools/generate_buildings.py` | `resources/expansion_blocks.json` (prefab layouts) | nothing |
| `python3 examples/CustomiesShowcase/tools/generate_gear.py` | Armor and held-gear models and textures, attachables, animations, controllers, `model-preview.png` | Pillow |
| `python3 examples/CustomiesShowcase/tools/render_shapes.py [--fixtures F] [--output F]` | A proof sheet of the stair fixtures (defaults `website/shape-fixtures.json`, `website/preview/shapes-1.8.0.png`) | Pillow |

`generate_assets.py` refuses a model with coplanar overlapping faces. Re-running it on 2026-12-03
reproduced every JSON model byte for byte; PNG files differed in bytes but not in pixels (Pillow
version), and `chime.ogg` depends on the `ffmpeg` build. Restore the committed files if only those
differ.

## Website tools

### website/build.py and website/check.py

```bash
python -m pip install -r website/requirements.txt    # Markdown 3.8.2, Pygments 2.19.2
npm ci --prefix website --ignore-scripts
python examples/CustomiesShowcase/tools/build.py --php php
python website/build.py --downloads examples/CustomiesShowcase/dist
python website/check.py
```

`build.py` writes the static site to `--output` (default `website/dist`); `--downloads DIR` adds the
Showcase downloads and checks them against `SHA256SUMS.txt`. Without `website/node_modules` it stops
with `Run npm ci --prefix website before building`. It ends with `Built <n> documentation pages, 140
gallery specimens, 13 animated materials and 22 interactive models -> website/dist`. From `fda52ff` it
also needs one Markdown file per Changelog wiki page in `website/wiki/`, each starting with a
`<!-- title: ... | description: ... -->` line, and stops with `website/wiki/<key>.md is missing`
otherwise.

`check.py` takes no arguments, reads `website/dist` and prints five `PASS:` lines (internal links and
anchors, navigation and search per section, component articles against source hashes, guides and
browser tools, Migration Lab). A failed check raises and exits non-zero.

From `5c08ae6`, `build.py` also publishes the Bedrock data section. Every folder in
`tools/fetch-data/mc-versions` whose `summary.json` was written by `tools/fetch-data` is copied
unchanged to `website/dist/data/bds/<label>/` with an `explorer.json` index, and gets a page,
`bedrock-data-<label>.html`, beside `bedrock-data.html` and `bedrock-data-explorer.html`. Each
`--bds-data DIR` adds a snapshot folder, or a folder of them, such as `tools/fetch-data/data`; a
label already taken is skipped with a message. The build ends with `... and 1 Bedrock data snapshot
(1.26.66.1) -> website/dist`. `check.py` prints a sixth line, `PASS: Bedrock data section: 1
committed snapshot(s), 585 files published unchanged, explorer indexes match summary.json, 214 search
records.`, after checking every committed file byte for byte (line endings aside), the item, block,
entity and packet counts against `summary.json`, a page and an explorer option per snapshot, and the
data search index. It fails when `tools/fetch-data/mc-versions` holds no snapshot.

From 1.12.1 (`5137cfd`) every version page except the oldest has a section "Changes since the
previous snapshot" (`compare()` in `website/bds_data.py`): added and removed items, blocks, entities,
entity property sets and components; changed definitions as JSON paths, with entries that changed the
same way grouped; packet list sizes; game rules; and StartGame fields, leaving out the test world's
and the session's values. The overview links each one, the data search finds it, and `check.py`
fails if a page lacks it or does not link the older snapshot; its line then says `1 comparison(s)`.
Lists of plain values are compared as multisets of type and value, so a reordered list reads "same
values in another order", a duplicate that went away is listed as removed, and `1` and `true` count as
different values. A definition missing its JSON file in either snapshot (one fetched with
`--formats nbt`) is skipped. Removed components are listed with the entries that had them ("Was in
N"), added ones with the entries that have them ("Now in N").

### website/bds_data_test.py

```bash
python3 website/bds_data_test.py
```

From 1.12.1. Needs no build. Checks `json_changes()` on lists with a duplicate removed, `[1]` against
`[true]`, a reordered list, an added string, scalars and nested keys; builds the comparison section
from a copy of the 1.26.70.3 snapshot with its JSON files removed; checks "Now in" and "Was in" in
both directions and the intro. Prints `PASS: snapshot comparison: multiset lists, nested paths and snapshots
without JSON files.`. The Pages workflow runs it
after `check.py`.

From `5c08ae6` the build also rewrites links in `CHANGELOG.md` and `BRANCH-CHANGES.md` that point at
repository files to GitHub URLs. Before that, `check.py` failed on
`changelog.html: broken resource tools/fetch-data/README.md`.

### website/bds-data.test.cjs

```bash
node website/bds-data.test.cjs [website/dist]
```

Runs after `build.py` and loads the helpers of the data explorer (`website/bds-data.js`) in Node. For
every published snapshot it checks that the explorer rows match `summary.json`, that filtering by
`minecraft:food` finds only items whose JSON has that component, that every file size in
`explorer.json` is right, that each NBT hex dump starts with a compound tag, and that every SNBT
type comment is split off intact. On the 1.26.66.1 snapshot it prints `PASS: Bedrock data explorer
helpers on 1 published snapshot(s): rows match summary.json, component filters, file sizes, NBT hex
dumps and 7969 SNBT lines.` Without a build it fails with `no snapshot published`.

### website/authoring.test.cjs and website/migration.test.cjs

```bash
node website/authoring.test.cjs [--fixtures .compat/authoring.json]
node website/migration.test.cjs [--fixtures .compat/migration.json]
npm test --prefix website        # runs both without fixtures
```

`authoring.test.cjs` tests the generator, the Mojang JSON converter, PHP string escaping, states and
permutations, input limits, ZIP output, 40 rotation fixtures and the model texture checker (it
checks that the Showcase models are clean). `migration.test.cjs` tests the Migration Lab: nested and
compressed packs, binary assets, JSONC, three real hook translations, escaping, that no uploaded
JavaScript is executed, path traversal, duplicates, checksums and size limits. With `--fixtures` they
also write the generated projects for the PHP checks below, plus `authoring-test.zip`, or
`migration-test.mcaddon` and `migration-resources.mcpack`, next to the fixture file.

### website/check-php.php and website/check-migration.php

```bash
php website/check-php.php /path/to/axolotl .compat/authoring.json
php website/check-migration.php /path/to/axolotl .compat/migration.json
```

Both include the Showcase `verify.php` first, then load the generated PHP classes from the fixture file
into the host and register and exercise them. Output on 2026-12-03: `PASS: 17 generated content
classes, registration, authoritative item/block behavior and merging slabs; charged-item tutorial and
saved NBT.` (18 classes on `feat/preview_updates`, which adds a 1.26.70 block) and `PASS: generated
migration classes, registration, live PocketMine events, custom binding filters, effects, messages and
PHP escaping.` Run the Node test with `--fixtures` first.

### website/export-api.php

```bash
php website/export-api.php /path/to/axolotl [OUTPUT]
```

Exports constructor signatures, defaults, constants and fixture serialization of every component
wrapper to `OUTPUT` (default `website/api-reference.json`) and prints `Exported 34 block and 42 item
wrappers.` Without a host it throws `RuntimeException: Pass an Axolotl source checkout with
dependencies`. Commit the export when a wrapper changes; `check.py` refuses stale metadata.

## Workflows

### compatibility.yml

Runs on pushes and pull requests that touch `src/`, `tests/`, `tools/` (except
`tools/fetch-data/mc-versions/`, from `5c08ae6`), `plugin.yml`, the workflow, the Showcase sources,
tests or resource pack, or the website's authoring, migration and PHP check files, and manually. One job per host, Ubuntu 22.04, PHP 8.4, `composer install --no-dev` in
`.compat/host`:

| Entry | Host | Extra |
| --- | --- | --- |
| `release-5.51.0` | `f5e6a67` | |
| `release-5.51.3` | `155f720` | |
| `release-5.52.0` | `c74f799` (tag) | `hashed` |
| `release-5.53.0` | `6f76778` (tag), Minecraft 26.70 | `hashed` |
| `stable-26.70` | `dab825d`, Minecraft 26.70 | `hashed` |

That is the matrix from 1.12.0. Until 1.11.x, and on the feature branches, it was:

| Entry | Host | Extra |
| --- | --- | --- |
| `release-5.51.0` | `f5e6a67` | |
| `release-5.51.3` | `155f720` | |
| `release-5.52.0` | `f104ac0` | `hashed` |
| `stable-26.60` | `938ab53` | `hashed` |
| `protocol-master-26.60` | `7831952` | `composer require axolotl-pm/bedrock-protocol:dev-master#64eae48...` |
| `bedrock-1.26.70-preview` | `d520d54` | experimental, `continue-on-error` |

The `protocol` matrix field is still supported, so a protocol development commit can be added back for
the next Minecraft version. The `experimental` field and its `continue-on-error` were removed in 1.12.1,
because no entry set it (actionlint reported the unknown key); add both back with an allowed-to-fail
branch.

From 1.12.1 a second job, "PHPStan / Axolotl 5.53.0", checks out 5.53.0 `6f76778`, runs `composer
install` with dev dependencies and then PHPStan (see [PHPStan](#phpstan)). `phpstan.neon.dist` is in
the trigger paths.

Steps on `feat/ai-made`, in order: `tools/doctor.php`, `tests/protocol.php`, `tests/restarts.php`,
`tests/restart-server.py --cycles 3`, `tests/restart-server.py --cycles 2 --hashed-ids` (hashed
entries), `tests/mc2660.php`, `tests/versions.php`, `tests/hashed-ids.php`, Showcase `guide.php`,
`shapes.php` with `git diff --exit-code -- website/shape-fixtures.json`, `npm ci`, then the authoring
and migration tests with `--fixtures` and `check-php.php`/`check-migration.php`. From 1.12.1 `tests/fixes.php`
runs after `tests/hashed-ids.php`. From 1.12.0 it also runs
the CustomiesPreview `verify.php`, `preview-server.py --port 19268` and `convert.cjs --check`, merged
from `feat/preview_updates`.

Additions on feature branches:

| Branch | Added steps |
| --- | --- |
| `feat/entity-support` | `php tests/entities.php`, `python3 tests/entity-server.py` |
| `feat/recipes` | `php tests/recipes.php` |
| `feat/waterdog-proxy` | `php tests/proxy.php`; `restart-server.py --cycles 2 --network-folder`; on hashed entries `--cycles 2 --hashed-ids --network-folder`; a `waterdogpe-plugin` job (Java 17) that downloads a pinned WaterdogPE snapshot, checks its SHA-1, runs `build.sh` and `BlockDefinitionsTest`. Trigger paths add `resources/**` and `proxy/**` |
| `feat/multi-version` | A `repo` field per entry and a `nethergames-multiversion` entry (`NetherGamesMC/PocketMine-MP` `eaa2e58`); `php -d memory_limit=2G tests/multiversion.php` |
| `feat/preview_updates` | The three CustomiesPreview steps, now on `feat/ai-made` too |

### pages.yml

Builds the website on pushes to `master`, `main` and `feat/ai-made` that touch `CHANGELOG.md`,
`BRANCH-CHANGES.md`, `website/`, `docs/`, `src/`, `plugin.yml`, the Showcase,
`tools/fetch-data/mc-versions/` (from `5c08ae6`) or the workflow; on pull requests (build only); and
manually. The build job (Python 3.13) installs `website/requirements.txt`, runs `npm ci`, the
Showcase `build.py`, `website/build.py --downloads`, `check.py`, `node --check` on the browser scripts,
`bds-data.test.cjs` and the authoring and migration Node tests, then uploads the Pages artifact and a preview artifact. The
deploy job publishes with `actions/deploy-pages` to the `github-pages` environment, except for pull
requests.

### release.yml

From 1.12.1. Runs when a `v*` tag is pushed, and manually with a `tag` input for a tag pushed before
the workflow existed (`v1.12.0`). It checks out the tag, and the workflow's own commit's
`tools/release.py` and `docs/releases/` beside it, so an older tag can be released with current notes.
Steps: `tools/release.py` (the tag must be `v` plus the `plugin.yml` version, and `CHANGELOG.md` must
have a section `## VERSION · YYYY-MM-DD`; "Unreleased" fails), the Showcase `build.py` into the
runner's temporary folder, then `gh release create` with the four files and `SHA256SUMS.txt`. Tags with
a hyphen (`v1.13.0-rc.1`) become prereleases. If the release already exists, its files, title, notes
and prerelease flag are replaced, and files the build no longer makes are deleted from it. The notes are `docs/releases/VERSION.md`, or else the changelog section with a list of the
files. Needs `contents: write`, which `GITHUB_TOKEN` has in this workflow.

```bash
python3 tools/release.py v1.12.1
```

prints `Customies 1.12.1 (2026-12-15): notes from …/docs/releases/1.12.1.md` when the tag can be
released, and otherwise exits 1 with the reason, such as `release: the tag is v1.12.0 but plugin.yml says
version 1.12.1`.

## Feature branch tools

### feat/entity-support

| Command | What it does |
| --- | --- |
| `php tests/entities.php HOST` | Runs `run.php`, then custom entity properties, components, groups, events, persistence rules, wire format and registration. Prints `PASS entity properties, components, groups, events, persistence rules, wire format and registration` |
| `python3 tests/entity-server.py HOST [--php PHP] [--port N]` | Builds the library and Showcase PHARs and an `EntityProbe` PHAR from `tests/entity-probe/` (`EntityProbe.php`, `ProbeDisplay.php`, `ProbeMob.php`), then starts a server twice (the `--port` value, default 19266, one async worker). Each run must exit 0, log `ENTITY PASS <cycle>:` and no `CRITICAL` or `ENTITY FAIL`, and write the cycle number; a crashed server is stopped as soon as the crash is logged, otherwise after 90 seconds. Prints `Custom entity server test passed; no Bedrock client was connected. Logs: DIR`. Bad host: exit 2 |

See [Custom entities](wiki-entities.html). `entity-server.py` passed on Axolotl 5.52.0 and the `bedrock-1.26.70` build, including the hurt-cooldown check.

### feat/recipes

`php tests/recipes.php HOST` runs `run.php`, then item lookup, tags, crafting, stonecutter, furnace,
brewing, Bedrock recipe JSON files, custom crafting tables and the crafting packet. Prints
`PASS recipes: item lookup, tags, crafting, stonecutter, furnace, brewing, Bedrock JSON files, custom
crafting tables and the crafting packet`. See [Recipes](wiki-recipes.html).

### feat/waterdog-proxy

| Command | What it does |
| --- | --- |
| `php tests/proxy.php HOST` | Simulates several servers behind one proxy, each a fresh PHP process running `tests/proxy-node.php`, and checks that they send identical registries. Prints `Proxy regression passed: 51 checks over offset and hashed block IDs; equal registries across order/type-ID changes, shared-folder union, bad files, conflicts, config errors and proxied login detection.` Bad host: `InvalidArgumentException` (exit 255) |
| `php tests/proxy-node.php HOST '<json spec>' OUTPUT.json` | One simulated server; called by `proxy.php` and by `restart-server.py --network-folder` |
| `python3 tests/restart-server.py HOST --network-folder [--hashed-ids]` | Creates a shared network registry folder, fills it with a simulated peer server (`proxy-node.php`), points the library's `config.yml` (`network-registry.folder`, `server-name`) at it, then runs the restart cycles |
| `proxy/waterdogpe/build.sh WATERDOG.jar [OUTPUT.jar]` | Compiles the WaterdogPE companion plugin with `javac --release 17 -Xlint:all -Werror` against the given WaterdogPE jar and packs it with `waterdog.yml` (default output `proxy/waterdogpe/build/CustomiesProxy.jar`). Without arguments: `Usage: build.sh /path/to/waterdog.jar [output.jar]`, exit 2 (dash) |
| `javac -d out proxy/waterdogpe/src/customiesdevs/customies/proxy/BlockDefinitions.java proxy/waterdogpe/test/BlockDefinitionsTest.java && java -cp out BlockDefinitionsTest` | Tests the block definition comparison (equal maps in another order, missing, extra and changed definitions, shortened long lists) without WaterdogPE. Prints `BlockDefinitions tests passed` |

See [WaterdogPE proxy](wiki-proxy.html). `restart-server.py --network-folder --hashed-ids` passed on
Axolotl 5.52.0, and CI's `waterdogpe-plugin` job compiles the plugin with `build.sh` against a pinned
WaterdogPE snapshot. WaterdogPE itself was never started.

### feat/multi-version

| Command | What it does |
| --- | --- |
| `php -d memory_limit=2G tests/multiversion.php HOST` | Runs `run.php`, then the legacy wire rules on any host. On a multi-protocol host (NetherGames PocketMine-MP) it also checks every accepted protocol's registries, client palette order, runtime IDs, item round trips and join packets. On a single-protocol host it ends with `PASS: legacy collision/item wire rules; single-protocol host 1.26.60 needs no per-protocol registries.` |
| `tests/packets.php` | Helper functions for protocol-aware packet encoding, included by `multiversion.php` |
| `tests/restart-probe/ProtocolProbeTask.php` | An async task the restart probe uses to translate a custom block state with a client protocol's palette inside a worker |

On NetherGames PocketMine-MP `eaa2e58` the test printed `PASS: 32 protocols (1.20.0 to 1.26.60): 24
block / 28 item dictionaries, client palette order, runtime IDs, item round trips and join packets; 14
legacy item, 23 legacy collision clients; lazy palettes 10.8s total.` See
[Multi-version hosts](wiki-multi-version.html).

### feat/preview_updates

No new tool or test files. `tests/versions.php` checks the `container_show_ui` gate and its tag type;
`tools/component-coverage.php --beta` finds the beta item schema and classifies two beta
components; `website/authoring.test.cjs` covers 32 boxes, the named collision shapes, the
`base_time_to_destroy` pass-through and the container field; `website/check-php.php` loads a generated
1.26.70 block. See [Bedrock previews](wiki-preview.html).

## Example plugin tests

Each feature branch has an example plugin under `examples/`. Every one has `tools/build.php` and
`tools/build.py` (library and plugin PHARs plus the resource pack, like the Showcase) and
`tools/generate_assets.py` (original Pillow textures; the same bytes on every run). Server tests copy
the built PHARs and a small probe plugin into a temporary server folder, start Axolotl with
`--no-wizard`, and read the probe's result file and the log. Each prints the log folder.

### CustomiesEntities (`feat/entity-support`)

| Command | What it checks |
| --- | --- |
| `php examples/CustomiesEntities/tests/definitions.php HOST` | Registers the 11 example entities and checks their definitions, spawn eggs, the actor identifier list, the property packets and the events that do not need a world |
| `php examples/CustomiesEntities/tests/coverage.php HOST` | Fails if the example stops using any entity component class, property type (client-synced and server-only), event feature or filter helper. Component and property classes are discovered from `src/entity`, so a new class must also be used in the example. Removing one component was tried and made it fail |
| `python3 examples/CustomiesEntities/tests/verify_pack.py` | The resource pack without Pillow or a client: JSON, manifest, one client entity per entity, texture, geometry and render controller references, PNG sizes, box UV layout, no z-fighting faces, spawn egg icons and language entries |
| `python3 examples/CustomiesEntities/tests/entity-server.py HOST [--php PHP] [--port N] [--timeout S]` | A real server, then a restart on the same data. A probe plugin drives every entity: spawn eggs, timers, environment and damage sensors (including a weaker hit inside the hurt cooldown), interactions through a session-less player object (including the arm swing), ageable growth, `MenagerieRules`, the `/menagerie` commands and the saved state after the restart |

### CustomiesRecipes (`feat/recipes`)

| Command | What it checks |
| --- | --- |
| `php examples/CustomiesRecipes/tests/recipes.php HOST` | Loads the host's vanilla recipes with `CraftingManagerFromDataHelper`, registers the example, and checks every PHP recipe and recipe file against the host's crafting manager: shaped, shapeless, stonecutter, cartography, smithing, the 5 furnace types and brewing, the 36 table checks (each table recipe works only at its table) and the encoded crafting packet. 8 files load and 5 are skipped with the expected reasons |
| `python3 examples/CustomiesRecipes/tests/server.py HOST [--php PHP] [--port N] [--hashed-ids]` | Starts a real server with the example and `RecipesProbe`, which checks the live recipe counts, that `RecipeListener` is registered, the crafting packet and the custom tables in a real world, then stops the server. Fails on unexpected skipped recipe files or a block network ID mode other than the one asked for |

### CustomiesNetwork (`feat/waterdog-proxy`)

| Command | What it checks |
| --- | --- |
| `python3 examples/CustomiesNetwork/tests/servers.py HOST [--php PHP] [--port N] [--keep]` | Starts three real servers (lobby, survival, minigames) on `N`, `N+1` and `N+2` that share one network registry folder, restarting them until their fingerprints converge. Then it covers content added later, a retired server, a server without the folder and the `plugin_data` layout, with offset IDs and, where the host supports them, hashed IDs. `--keep` keeps the server folders. Prints `CustomiesNetwork server test passed: 1463 checks over offset and hashed block network IDs with three real servers; WaterdogPE and a Bedrock client were not run.` on 5.52.0 |
| `python3 examples/CustomiesNetwork/tools/check_network.py SERVER [SERVER ...]` | Reads each server folder's (or report file's) `network-report.json` and compares fingerprints, item IDs, `block_id` values, definitions, state IDs and palettes. Exit 0 if all match, 1 on a mismatch, 2 if a report is missing |

### CustomiesMultiVersion (`feat/multi-version`)

| Command | What it checks |
| --- | --- |
| `php examples/CustomiesMultiVersion/tests/content.php HOST` | Server collision equals client collision in every state, the models match, the ramp has as many steps as the host's box limit (16, or 32 on 1.26.70), and every asset reference resolves |
| `php -d memory_limit=2G examples/CustomiesMultiVersion/tests/protocols.php HOST [--hashed]` | For every protocol the host accepts: join packet order, how items are sent (item registry or legacy), each block's collision form, client palette order, every state's runtime ID and item round trips, all compared with `tools/inspect.php`. On NetherGames PocketMine-MP it covers 32 protocols (1.20.0 to 1.26.60) |
| `python3 examples/CustomiesMultiVersion/tests/server.py HOST [--php PHP] [--port N] [--hashed-ids]` | A real server and its async workers: on a multi-version host the worker palettes are checked for an old and a current protocol |
| `python3 examples/CustomiesMultiVersion/tests/verify_assets.py` | Manifest (`min_engine_version` 1.20.0), textures, and models at one texel per pixel without coplanar overlaps |
| `php -d memory_limit=2G examples/CustomiesMultiVersion/tools/inspect.php HOST [--protocol=P,...] [--as=V,...] [--hashed] [--summary/--markdown/--json]` | Prints what each client version receives. `--as` shows versions the host does not accept, through the library's protocol adapter |

Breaking the 16 px legacy collision clip or the old palette order in the library makes `protocols.php`
fail; both were tried.

### CustomiesPreview (`feat/ai-made` from 1.12.0, `feat/preview_updates`)

| Command | What it checks |
| --- | --- |
| `php examples/CustomiesPreview/tests/verify.php HOST` | The version gates and their fallbacks: 32 collision boxes on 1.26.70 hosts and 16 on 26.60, `show_ui_on_interaction` sent or withheld, and which sound names the host knows (the six 1.26.70 sounds or their replacements) |
| `python3 examples/CustomiesPreview/tests/preview-server.py HOST [--php PHP] [--port N] [--cycles N]` | Starts the server `--cycles` times (default 2) on one world. Cycle 0 places every preview block and fills the Frost Locker; every cycle checks the startup version report and what native world storage gave back, and asks each async worker (`WorkerStateProbe`) how it sees the placed states |
| `node examples/CustomiesPreview/tools/convert.cjs [--check]` | Converts the JSON in `definitions/` with `website/authoring-lib.js` into `converted/`; `--check` fails if the committed output is stale |


| Change | Run |
| --- | --- |
| Any library code in `src/` | `tests/run.php`, `tests/protocol.php`, `tests/mc2660.php`, `tests/versions.php`, `tests/hashed-ids.php`, Showcase `guide.php` and `shapes.php` |
| Registration, item registry or saved data | Also `tests/restarts.php`, and `tests/restart-server.py --port N` with a free port |
| A new component wrapper | Also `website/export-api.php` (commit the export) and `website/check.py` |
| New Axolotl host | `tools/doctor.php` first, then everything above on that host |
| New Bedrock release or preview | `tools/component-coverage.php ... --strict`, then [the checklist in the version record](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/docs/bedrock-version-support.md) |
| Showcase models or textures | `verify_assets.py`, `verify.php` |
| Authoring or migration tools | Both Node tests with `--fixtures`, then `check-php.php` and `check-migration.php` |
| Documentation | `website/build.py` and `website/check.py` |
| A new BDS snapshot in `tools/fetch-data/mc-versions` | `website/build.py`, `website/check.py` and `node website/bds-data.test.cjs` |
| An example plugin | Its own tests (see [Example plugin tests](#example-plugin-tests)) and its `tools/build.py` |

## Results for this page

Run on 2026-12-03 with PHP 8.4.16. "Suite" means `tools/doctor.php`, `tests/run.php`, `protocol.php`,
`mc2660.php`, `versions.php`, `hashed-ids.php`, `restarts.php`, the Showcase `guide.php` and `shapes.php`,
plus the branch's own library test (`entities.php`, `recipes.php`, `proxy.php` or `multiversion.php`).

| Branch | Hosts | Result |
| --- | --- | --- |
| `feat/ai-made` | Axolotl 5.51.3, 5.51.4 (dev), 5.52.0, `bedrock-1.26.70` (2259) | Suite passes everywhere; `hashed-ids.php` skips on 5.51.3 and 2259. `restart-server.py` passes on 5.52.0 with hashed IDs and on 5.51.3 |
| `feat/entity-support` | 5.51.3, 5.51.4, 5.52.0, 2259 | Suite and `entities.php` pass; the example's `definitions.php`, `coverage.php` and `verify_pack.py` pass; the example server test passes on 5.51.4, `tests/entity-server.py` on 2259 and 5.52.0 |
| `feat/recipes` | 5.51.4, 5.52.0, 2259 | Suite passes; the example's `recipes.php` passes and its server test passes on 5.52.0 (hashed) and 2259 |
| `feat/waterdog-proxy` | 5.51.3, 5.52.0 | Suite passes; `proxy.php` 27 checks on 5.51.3 and 51 on 5.52.0; the example's `servers.py` 1463 checks on 5.52.0; `restart-server.py --network-folder --hashed-ids` passes |
| `feat/multi-version` | NetherGames PocketMine-MP, 5.52.0 | Suite passes; the example's `content.php`, `protocols.php` (32 protocols on NetherGames, hashed on 5.52.0) and server test pass; `restart-server.py` passes on NetherGames |
| `feat/preview_updates` | 5.51.4, 2259 | Suite passes; the example's `verify.php` passes on both and its server test on 2259; `convert.cjs --check` passes |

CI ran every example's steps on all matrix hosts, including Axolotl 5.51.0 and protocol-master, which
were not available locally; all passed.

For 1.12.0, CI ran every step on Axolotl 5.51.0, 5.51.3, 5.52.0, 5.53.0 and stable `dab825d` on
2026-12-10 ([run 48507054559](https://github.com/HydroGames-dev/Customies-lotl/actions/runs/48507054559)),
and all passed; see [1.12.0](wiki-1-12.html#ci-host-matrix). The Showcase `verify_assets.py`, `benchmark.php`, the website
Node tests, `check-php.php`, `check-migration.php` and `export-api.php` (output identical to the
committed file) were run on `feat/ai-made` against Axolotl 5.51.4.

Not run: WaterdogPE itself. No Bedrock client was connected for any test.
