<!-- title: Running behind WaterdogPE | description: How feat/waterdog-proxy makes every Customies server behind one WaterdogPE proxy send identical custom definitions, with a shared network registry, a network fingerprint and a WaterdogPE plugin. -->
The `feat/waterdog-proxy` branch makes Customies servers behind one WaterdogPE proxy send identical custom block definitions, item registries and network IDs, also when the servers run different content. It changes how item network IDs and `block_id` values are chosen, adds a shared network registry folder, a network fingerprint, proxied-login detection and a WaterdogPE plugin, and ships the [CustomiesNetwork example](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/waterdog-proxy/examples/CustomiesNetwork) with three real servers.

## Summary

| Commit | Change |
| --- | --- |
| `2463900` | Identifier-based item network IDs (`ItemNetworkIds`), palette-ordered `block_id`, `NetworkRegistry`, `ProxyDetector`, `resources/config.yml`, worker handling in `AsyncRegisterBlocksTask`, `Diagnostics` keys, `proxy/waterdogpe`, `tests/proxy.php`, `tests/proxy-node.php`, `tests/restart-server.py --network-folder`, CI steps, [docs/proxy.md](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/waterdog-proxy/docs/proxy.md) and a website page generated from it |
| `f781881` | The website and its source links are built from `feat/ai-made` |
| `ced4540` | `examples/CustomiesNetwork`, `tests/restart-server.py --port`, CI steps for the example |
| `119359d` | `Diagnostics::inspect()` describes client-only blocks (`network_only`, states from the definition) instead of throwing |
| `7462e35` | `BRANCH-CHANGES.md` records the example plugin |
| `a6ca96a` | The 1.11.1 fixes from `feat/ai-made`; see [1.11.0](wiki-1-11.html#after-1110-on-featai-made) |

The changes are listed under "1.12.0 · Unreleased" in [CHANGELOG.md](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/waterdog-proxy/CHANGELOG.md). The target stays Axolotl API 5.51.0 / protocol 2225 (Minecraft 26.60); hashed block network IDs from [1.11.0](wiki-1-11.html) are supported. No registration code has to change, but item network IDs change once (see [Upgrading](#upgrading)).

## The problem

### What WaterdogPE forwards

A Bedrock proxy such as WaterdogPE keeps one client connection and moves the player between servers without a new login. The client receives the custom block definitions (in `StartGamePacket`) and the item registry (`ItemRegistryPacket`) from the first server only and keeps them for the whole session; WaterdogPE drops the next server's copies. Chunks, block updates and inventories from later servers are decoded with the first server's numbers. Every server behind the proxy must therefore send:

- the same custom block definitions, including `vanilla_block_data.block_id`;
- the same block state network IDs (in offset mode these depend on every block in the palette);
- the same custom item registry entries with the same numeric IDs;
- the same block network ID mode (`network.block-network-ids-are-hashes`).

### Why the IDs diverged

Up to 1.11.0 none of this was guaranteed, even for servers with identical content:

| Data | Before | Why it differed between servers |
| --- | --- | --- |
| Item network ID | PocketMine's type ID (`Item::getTypeId()`, `BlockTypeInfo` type ID for block items) | Type IDs are handed out by `ItemTypeIds::newId()` / `BlockTypeIds::newId()` in load order; any plugin that adds items or blocks first moves them |
| `vanilla_block_data.block_id` | 10000 + registration index | Registration order depends on plugin load order and on the order inside a plugin |
| StartGame definition order | Registration order | Same as above |
| Palette / offset state IDs | Only the server's own blocks | Servers with different content have different palettes, so shared blocks get other offsets |

A player who joined one server and switched to another then saw items as other items, blocks as other blocks or the update block, and inventories that decoded wrongly. The branch fixes the first three rows for servers with the same content, and adds the [network registry folder](#the-network-registry-folder) for servers with different content.

## Item network IDs from identifiers

### Hashing

[`ItemNetworkIds`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/waterdog-proxy/src/network/ItemNetworkIds.php) derives an ID from the identifier alone:

```text
preferred(identifier) = MIN + fnv1a32(identifier) mod (MAX - MIN + 1)
MIN = 8192, MAX = 32767  (24576 slots)
```

`MIN` lies above every vanilla item ID on 26.60 (-1251 to 887); `MAX` is the top of the signed 16-bit registry range. `next($start, $taken)` returns the first ID from `$start` for which `$taken` returns false, wrapping from `MAX` to `MIN`, and throws `OverflowException` when all 24576 slots are taken.

### Collisions and planning

Two identifiers can hash to the same slot. `plan($identifiers, $reserved)` removes duplicates, sorts the identifiers as strings and assigns them in that order, each taking `next(preferred(id))` while skipping IDs already used in the plan and IDs for which `$reserved` returns true. The same identifiers and reservations give the same plan on every server, whatever the registration order: the alphabetically first identifier keeps the slot, the next one moves to the next free ID.

### When IDs are assigned

1. **Registration.** `registerItem()` and `registerBlockItem()` no longer use the type ID. They call a private `allocateNetworkId()`: the planned ID if one exists, otherwise the preferred slot, moving on past IDs the host's `ItemTypeDictionary` already maps and IDs planned for other identifiers. The ID is written into the item component NBT (`id`) and into the dictionary.
2. **Startup.** After all content registered, `CustomiesItemFactory::planNetworkIds()` plans IDs over the sorted set of all custom identifiers (own and client-only), reserving every dictionary ID that does not belong to a Customies entry, and replaces each entry whose ID changed. A private `replaceInDictionary()` releases all old IDs before claiming the new ones, so two entries can swap IDs.
3. **Async workers.** Workers register only blocks and their block items, so they could resolve a collision differently. They receive the main thread's plan and apply it with `planNetworkIds($itemIds)` (see [Async workers](#async-workers)).

### Worked example

This script calls the library directly (`php cnet-ids.php /path/to/axolotl /path/to/Customies-lotl`):

```php
<?php
require $argv[1] . '/vendor/autoload.php';
$repo = $argv[2];
spl_autoload_register(static function(string $class) use ($repo): void {
	$prefix = 'customiesdevs\\customies\\';
	if(str_starts_with($class, $prefix)){ require $repo . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php'; }
});
use customiesdevs\customies\network\ItemNetworkIds;

foreach(['cnet:travel_ticket', 'cnet:hub_stone', 'proxy:item_1', 'proxy:item_360'] as $id){
	$h = hash('fnv1a32', $id);
	printf("%-20s fnv1a32=%s (%d) %% 24576 = %d -> preferred %d\n", $id, $h, hexdec($h), hexdec($h) % 24576, ItemNetworkIds::preferred($id));
}
echo "plan(['proxy:item_360', 'proxy:item_1']) = ", json_encode(ItemNetworkIds::plan(['proxy:item_360', 'proxy:item_1'], static fn(int $id): bool => false)), "\n";
echo "plan with 11840 reserved = ", json_encode(ItemNetworkIds::plan(['proxy:item_360', 'proxy:item_1'], static fn(int $id): bool => $id === 11840)), "\n";
echo "next(32767, taken 32767) = ", ItemNetworkIds::next(32767, static fn(int $id): bool => $id === 32767), "\n";
```

Output on Axolotl 26.60:

```text
cnet:travel_ticket   fnv1a32=3f0779ae (1057454510) % 24576 = 22958 -> preferred 31150
cnet:hub_stone       fnv1a32=1814e10e (404021518) % 24576 = 16654 -> preferred 24846
proxy:item_1         fnv1a32=292d4e40 (690835008) % 24576 = 3648 -> preferred 11840
proxy:item_360       fnv1a32=a0f62e40 (2700488256) % 24576 = 3648 -> preferred 11840
plan(['proxy:item_360', 'proxy:item_1']) = {"proxy:item_1":11840,"proxy:item_360":11841}
plan with 11840 reserved = {"proxy:item_1":11841,"proxy:item_360":11842}
next(32767, taken 32767) = 8192
```

`proxy:item_1` and `proxy:item_360` share slot 11840; the order of the input list does not matter. `tests/proxy.php` uses this pair, and `tests/restart-probe/RestartProbe.php` uses `restart:a6888` and `restart:block` for the same purpose on async workers.

## Block definitions in palette order

[`CustomiesBlockFactory::getBlockPaletteEntries()`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/waterdog-proxy/src/block/CustomiesBlockFactory.php) now stores each definition without `vanilla_block_data` and builds the list on demand (cached until the next registration):

1. sort the custom block names with `BlockPaletteBuilder::sortNames()`, the order the client palette uses: by the FNV-1 64-bit hash of the name as a hex string, then by name;
2. give the block at position `i` the tag `vanilla_block_data.block_id = 10000 + i`;
3. return the entries in that order.

`StartGamePacket` therefore carries the same definitions in the same order on every server with the same blocks. The CustomiesNetwork blocks, from the same script:

```php
use customiesdevs\customies\network\BlockPaletteBuilder;

$blocks = ['cnet:hub_stone', 'cnet:route_sign', 'cnet:welcome_lamp', 'cnet:amber_ore', 'cnet:moss_brick', 'cnet:score_panel', 'cnet:arena_barrier'];
foreach(BlockPaletteBuilder::sortNames($blocks) as $position => $name){ printf("%d %-20s fnv164=%s\n", 10000 + $position, $name, hash('fnv164', $name)); }
echo "lobby only: ";
foreach(BlockPaletteBuilder::sortNames(['cnet:hub_stone', 'cnet:route_sign', 'cnet:welcome_lamp']) as $position => $name){ echo (10000 + $position), "=$name "; }
echo "\nminigames only: ";
foreach(BlockPaletteBuilder::sortNames(['cnet:hub_stone', 'cnet:route_sign', 'cnet:score_panel', 'cnet:arena_barrier']) as $position => $name){ echo (10000 + $position), "=$name "; }
```

```text
10000 cnet:arena_barrier   fnv164=236fdf2785161266
10001 cnet:score_panel     fnv164=4936e9c4c60f5386
10002 cnet:route_sign      fnv164=818ddf8b53b7fe50
10003 cnet:hub_stone       fnv164=ab506c88bc131d08
10004 cnet:amber_ore       fnv164=af4efec9391efb0f
10005 cnet:moss_brick      fnv164=c88c11ca6e5166c9
10006 cnet:welcome_lamp    fnv164=fd359ba78b2cdde8
lobby only: 10000=cnet:route_sign 10001=cnet:hub_stone 10002=cnet:welcome_lamp
minigames only: 10000=cnet:arena_barrier 10001=cnet:score_panel 10002=cnet:route_sign 10003=cnet:hub_stone
```

Palette order removes the dependence on load order, but `block_id` still depends on which blocks exist: `cnet:hub_stone` is 10001 on a lobby-only server and 10003 on a minigames-only server. Servers with different content need the same set of blocks, which is what the registry folder provides.

## The network registry folder

### What it does

[`NetworkRegistry`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/waterdog-proxy/src/network/NetworkRegistry.php) lets servers with different content send the union of all content. Each server writes the definitions it registers itself to `<folder>/<server-name>.json`. At startup it reads the other servers' files and adds their blocks and items as **client-only** content: palette entries, block states (which also move vanilla offsets) and item registry entries. Item IDs are then planned over the union, so every server that read the same files sends the same data.

The server registers no PHP block or item class, parser alias or state serializer for client-only content; it exists only in what the client receives, so a client that joined another server first already knows it.

### Startup sequence

`Customies::onLoad()` saves the default `config.yml`. `Customies::onEnable()` reads `network-registry.folder` and `network-registry.server-name`, registers `CustomiesListener` and a [`ProxyDetector`](#proxydetector), and schedules a task with a 0-tick delay, which runs once the server has started (after every plugin's `onLoad()` and `onEnable()`):

1. `NetworkRegistry::sync($folder, $serverName, $warn)`:
    1. with a folder: `assertServerName()`, check that the folder exists, read the other files in sorted order and import them;
    2. `CustomiesItemFactory::planNetworkIds()`;
    3. `fingerprint()`;
    4. with a folder: write this server's file atomically (temporary file and `rename()`), then list the servers whose file has another fingerprint.
2. If `sync()` throws `InvalidArgumentException` (missing folder, invalid server name), log `Network registry disabled: <reason>` as an error and run `sync(null, ...)`.
3. `CustomiesBlockFactory::addWorkerInitHook()`, which captures the client-only states and the final item IDs for async workers.
4. `RegistrationGuard::freeze()`; later registrations throw `LogicException`.
5. Log `Registry ready`, the registry summary, the mismatch warning and the fingerprint.

`Customies::getNetworkSummary()` returns the result of step 1, or null before the task ran.

### Log messages

| Level | Message | Meaning |
| --- | --- | --- |
| info | `Network registry: this server is "<name>"; added N blocks and M items from K other server(s).` | Only with a folder. N and M count client-only content |
| warning | `These servers last started without this server's current content or with different definitions: <names>. Restart them, and fix any "Cannot add" warning, until every server logs the same network fingerprint.` | Those servers' files carry another fingerprint |
| info | `Network fingerprint <sha256>. Servers behind one proxy must all show the same value.` | Always logged |
| warning | `Ignoring network registry file <file>: <reason>` | Unreadable JSON, unknown format, bad field, bad NBT, or the file names another server |
| warning | `Ignoring server <name>: it runs protocol P, this server Q. Servers behind one proxy need the same Minecraft version.` | File skipped |
| warning | `Server <name> uses hashed block network IDs, this server offsets. WaterdogPE refuses to switch players between them; set network.block-network-ids-are-hashes the same on every server.` | File still imported; fingerprints differ |
| warning | `Cannot add block <id> from server <name>: <reason>` / `Cannot add item ...` | That entry is skipped and listed in `skipped` |
| warning | `Cannot write the network registry file <path>. Other servers will not add this server's content.` | The folder is not writable |
| error | `Network registry disabled: Network registry folder does not exist: <path>` | The server sends only its own content |
| error | `Network registry disabled: Network registry server name "<name>" must be 1-64 letters, digits, '.', '_' or '-'.` | Same |

### File format

`<folder>/<server-name>.json`, one JSON object, written with `JSON_UNESCAPED_SLASHES` on one line. It holds only the server's own content (`export()` skips client-only entries), so importing never feeds back.

| Field | Type | Content |
| --- | --- | --- |
| `format` | int | `NetworkRegistry::FORMAT`, currently 1 |
| `server` | string | The server name; must equal the file name |
| `protocol` | int | `ProtocolInfo::CURRENT_PROTOCOL` |
| `minecraft` | string | `ProtocolInfo::MINECRAFT_VERSION_NETWORK`, informational |
| `block_network_ids` | string | `offsets` or `hashed` |
| `fingerprint` | string | This server's network fingerprint when it wrote the file |
| `blocks` | list | `{name, definition, states}`: `definition` is the base64 little-endian NBT palette entry without `vanilla_block_data`; `states` are base64 `{name, states}` compounds in this server's palette order |
| `items` | list | `{name, component_based, version, nbt}`: `nbt` is the base64 little-endian component NBT (block items carry an empty compound) |

The lobby file of the CustomiesNetwork test, pretty-printed with long base64 values shortened (offset mode, written after the minigames server was retired):

```json
{
  "format": 1,
  "server": "lobby",
  "protocol": 2225,
  "minecraft": "1.26.60",
  "block_network_ids": "offsets",
  "fingerprint": "3d0c0ee7686214fc0db19a6d3d4b20e45a7ebb0d012bd2470d9d9c974f88e391",
  "blocks": [
    {"name": "cnet:route_sign", "definition": "CgAAC...", "states": ["CgAACAQAbmFtZQ8AY25ldDpyb3V0ZV9zaWduCgYA...", "...", "...", "..."]},
    {"name": "cnet:hub_stone", "definition": "CgAAC...", "states": ["CgAACAQAbmFtZQ4AY25ldDpodWJfc3RvbmUKBgBz..."]},
    {"name": "cnet:welcome_lamp", "definition": "CgAAC...", "states": ["...", "..."]}
  ],
  "items": [
    {"name": "cnet:hub_stone", "component_based": false, "version": 2, "nbt": "CgAAAA=="},
    {"name": "cnet:route_sign", "component_based": false, "version": 2, "nbt": "CgAAAA=="},
    {"name": "cnet:welcome_lamp", "component_based": false, "version": 2, "nbt": "CgAAAA=="},
    {"name": "cnet:travel_ticket", "component_based": true, "version": 1, "nbt": "CgAAC..."},
    {"name": "cnet:network_compass", "component_based": true, "version": 1, "nbt": "CgAAC..."},
    {"name": "cnet:confetti", "component_based": true, "version": 1, "nbt": "CgAAC..."},
    {"name": "cnet:lobby_badge", "component_based": true, "version": 1, "nbt": "CgAAC..."}
  ]
}
```

Decoded with `LittleEndianNbtSerializer`, the `cnet:welcome_lamp` entry has the top-level tags `menu_category, permutations, properties, blockTags, components, molangVersion` (no `vanilla_block_data`) and two states:

```text
state 0: TAG_Compound={
  "name" => TAG_String="cnet:welcome_lamp"
  "states" => TAG_Compound={
    "cnet:lit" => TAG_Byte=0
  }
}
state 1: TAG_Compound={
  "name" => TAG_String="cnet:welcome_lamp"
  "states" => TAG_Compound={
    "cnet:lit" => TAG_Byte=1
  }
}
item cnet:travel_ticket top-level tags: components, id, name; id tag: 31150
```

### Reading and import rules

`parse()` rejects a file (the server logs `Ignoring network registry file` and goes on) when:

- it is missing or larger than 16 MiB;
- it is not valid JSON (nesting depth 16) or `format` is not 1 (`unknown format; update Customies on every server`);
- `server`, `protocol`, `block_network_ids`, `fingerprint`, `blocks` or `items` is missing or has the wrong type;
- it lists more than 8192 blocks, 65536 block states or 24000 items;
- a block has no states, or an entry has invalid base64 or NBT.

`readFolder()` then skips its own file, a file whose `server` differs from its file name and a file with another protocol, and only warns about another block network ID mode. Files are read in sorted file-name order.

`import()` adds, for each other server in name order, every block and item whose identifier this server does not already have:

- a server always keeps its own definition of an identifier;
- among other servers, the first in name order wins;
- blocks go through `CustomiesBlockFactory::registerNetworkBlock()`, which validates the identifier and states, inserts the states into `BlockPalette` (meta = position in the file) and stores the definition;
- items go through `CustomiesItemFactory::registerNetworkItem()`, which allocates an ID and maps the entry into the item dictionary;
- an entry that throws is skipped with `Cannot add ...`.

When two servers define one identifier differently, each keeps its own, both fingerprints differ from the other's file, and both keep warning until the definitions match (`tests/proxy.php`, step 4).

### Convergence

A server can only import files that exist when it starts. The first servers to start cannot know the content of later ones, so after every server has started once, each must restart once more; from then on restarts keep the fingerprints equal. After content is added, changed or removed on one server, restart that server first, then the others. To retire a server, delete its file and restart the others; while the file exists they keep sending its content. `examples/CustomiesNetwork/tests/servers.py` checks each of these steps with real servers.

## Network fingerprint

`NetworkRegistry::fingerprint()` is the SHA-256 of this JSON, with every map sorted by key:

```text
{
  "protocol": ProtocolInfo::CURRENT_PROTOCOL,
  "block_network_ids": "offsets" | "hashed",
  "experiments": CustomiesListener::EXPERIMENTS,
  "blocks": { name: base64(palette entry NBT, including vanilla_block_data.block_id) },
  "items":  { identifier: [numeric ID, component based, version, base64(component NBT)] }
}
```

It covers the custom data a client receives at login and is independent of registration order. It is logged at startup, returned by `Diagnostics::report()['network_fingerprint']` and in `Customies::getNetworkSummary()['fingerprint']`, and stored in the registry file.

It does not cover the vanilla palette of the host build, blocks added outside Customies, resource packs, or state network IDs as numbers; offset IDs follow from the custom states together with the host palette. `examples/CustomiesNetwork/tools/check_network.py` compares a palette hash for that reason. The older `identifier_fingerprint` hashes only the sorted item identifiers.

## ProxyDetector

WaterdogPE's `use_login_extras: true` adds `Waterdog_IP` and `Waterdog_XUID` to the client data token. Axolotl's login handler drops unknown client data fields, so they never reach `PlayerInfo`. [`ProxyDetector`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/waterdog-proxy/src/network/ProxyDetector.php) listens to `DataPacketReceiveEvent` at `MONITOR` priority and parses the raw `LoginPacket::$clientDataJwt` with `JwtUtils::parse()` (no signature check, only the claims are read). On the first login with either claim it calls its callback with `WaterdogPE`, and Customies logs once:

```text
Players join through WaterdogPE. It forwards only the first server's custom definitions, so every server behind it must log the same network fingerprint (<sha256>).
```

When the registry read no other server, the line adds ` Servers with different content need network-registry.folder in config.yml.` The listener unregisters itself after the first proxied login or after `MAX_LOGINS` (32) logins, so it does not stay on every packet for the server's lifetime.

## Async workers

Async workers encode chunks and need the main thread's block palette and item IDs. Before the branch, `AsyncRegisterBlocksTask` only re-registered the server's own blocks. With client-only content and planned item IDs, a worker would otherwise have a palette without the imported states (other offsets) and could resolve an item ID collision differently.

`CustomiesBlockFactory::addWorkerInitHook()` now captures, once after `sync()`:

- every client-only block state, encoded with `AsyncRegisterBlocksTask::encodeState()` (little-endian NBT), with its meta;
- every custom identifier and its final network ID.

Each worker start submits `new AsyncRegisterBlocksTask($blocks, $networkStates, $itemIds)`. `onRun()` registers the own blocks as before, then inserts the decoded client-only states with `BlockPalette::insertStates()` in the main thread's order, then calls `CustomiesItemFactory::planNetworkIds($itemIds)`, which replaces the worker's block item IDs with the planned ones and reserves the others. `tests/restart-server.py --network-folder` checks on every worker that a custom and a vanilla state translate to the main thread's IDs, that the palette hash matches and that the custom item IDs match.

## The CustomiesProxy WaterdogPE plugin

[`proxy/waterdogpe`](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/waterdog-proxy/proxy/waterdogpe) is a Java plugin for WaterdogPE, written against the WaterdogPE 2.0.4 API (protocol 2225); CI compiles it against a pinned 2.0.4 snapshot. It is optional; the servers' configuration matters more.

### Classes

| Class | Member | Description |
| --- | --- | --- |
| `customiesdevs.customies.proxy.CustomiesProxy extends Plugin` | `public static final List<ExperimentData> EXPERIMENTS` | `data_driven_items` and `upcoming_creator_features`, both enabled; mirrors `CustomiesListener::EXPERIMENTS` |
| | `public void onEnable()` | Subscribes the four events below and logs its state |
| | `public static ResourcePackStackPacket withExperiments(ResourcePackStackPacket source)` | `source` when it already contains every experiment; otherwise a field-by-field copy with the other experiments kept, Customies' experiments added and `experimentsPreviouslyToggled` set |
| | `public static Map<String, NbtMap> byName(List<BlockPropertyData> properties)` | Block definitions by name (sorted); null gives an empty map |
| `customiesdevs.customies.proxy.BlockDefinitions` | `public static <T> String describe(Map<String, T> held, Map<String, T> target)` | null when equal; otherwise `N unknown to the client (...)`, `N defined differently (...)` and `N missing on this server, which shifts palette-offset block IDs (...)`, joined by `; `, at most 8 names per list |

### Events

| Event | What the plugin does |
| --- | --- |
| `PlayerResourcePackApplyEvent` | Replaces the stack packet with `withExperiments()`; the copy is cached per source packet |
| `InitialServerConnectedEvent` | Stores the block definitions in the player's rewrite data (the first server's) and the server name |
| `ServerTransferEvent` | Compares the stored definitions with the rewrite data's current ones (the target's) and logs each new difference once per source, target and difference |
| `PlayerDisconnectedEvent` | Forgets the player |

Messages: `Customies: adding the data_driven_items and upcoming_creator_features experiments to the proxy's resource pack stack.` at start (with ` (enable_packs is off: servers negotiate packs themselves)` when packs are off), `Customies: use_login_extras is off, ...` when login extras are off, and on a difference `Customies: <target> sends other custom block definitions than <source>, where <player> joined: <difference>. ...`. WaterdogPE drops the target's item registry before plugins see it, so item differences show only in the servers' fingerprints.

### Build and test

```bash
proxy/waterdogpe/build.sh /path/to/waterdog.jar [output.jar]
javac -d /tmp/customies-proxy-test proxy/waterdogpe/src/customiesdevs/customies/proxy/BlockDefinitions.java proxy/waterdogpe/test/BlockDefinitionsTest.java
java -cp /tmp/customies-proxy-test BlockDefinitionsTest
```

`build.sh` compiles with `javac --release 17 -proc:none -Xlint:all -Werror` against the given jar, adds `waterdog.yml` and writes `proxy/waterdogpe/build/CustomiesProxy.jar` by default. Copy it into WaterdogPE's `plugins/` folder. `BlockDefinitionsTest` covers equal maps in another order, extra, missing and changed blocks and the 8-name limit; it prints `BlockDefinitions tests passed`.

## Configuration reference

### Customies config.yml

New file [`resources/config.yml`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/waterdog-proxy/resources/config.yml), saved on first start to `plugins/Customies-Axolotl/config.yml`, or `plugin_data/Customies-Axolotl/config.yml` when `plugins.legacy-data-dir` is false in `pocketmine.yml`. Restart after changing it.

| Key | Default | Description |
| --- | --- | --- |
| `network-registry.folder` | `""` | Shared folder every server behind the proxy can read and write, as an absolute path. Trimmed, trailing `/` or `\` removed. Empty turns the registry off |
| `network-registry.server-name` | `""` | This server's file name: 1-64 characters, letters, digits, `.`, `_`, `-`, starting with a letter or digit. Empty uses the host name (other characters replaced by `-`) plus `-` and the server port, which changes when a container is recreated |

### Server and proxy settings

| Setting | Where | Requirement |
| --- | --- | --- |
| Minecraft version | every server | The same protocol; other-protocol files are ignored |
| `network.block-network-ids-are-hashes` | every `pocketmine.yml` (Axolotl 5.52.0+) | The same value; Customies warns, WaterdogPE refuses to transfer between modes |
| `use_login_extras` | WaterdogPE `config.yml` | `true` lets `ProxyDetector` log proxied logins |
| `enable_packs` | WaterdogPE `config.yml` | `true` (default): the proxy sends the packs in its own `packs/` folder; install CustomiesProxy for the experiments. `false`: the client gets the first server's packs, so every server needs every pack |

## API reference

All PHP classes are in the `customiesdevs\customies` namespace. Methods marked internal are public for Customies' own use; plugins should not call them.

### network\ItemNetworkIds (new, final)

| Member | Description |
| --- | --- |
| `public const MIN = 8192` | Lowest custom item network ID |
| `public const MAX = 32767` | Highest; item registry IDs are signed 16-bit |
| `public static function preferred(string $identifier): int` | `MIN + fnv1a32($identifier) % (MAX - MIN + 1)` |
| `public static function next(int $start, Closure $taken): int` | First ID from `$start` (expected between `MIN` and `MAX`) for which `$taken(int): bool` is false, wrapping inside the range. Throws `OverflowException` when none is free |
| `public static function plan(array $identifiers, Closure $reserved): array` | `list<string>` in, `array<string, int>` out; sorted, collision-stable assignment that never uses an ID for which `$reserved(int): bool` is true |

### network\NetworkRegistry (new, final)

| Member | Description |
| --- | --- |
| `public const FORMAT = 1` | Registry file format |
| `public static function fingerprint(): string` | SHA-256 hex of the custom client data (see [Network fingerprint](#network-fingerprint)) |
| `public static function sync(?string $folder, string $serverName, Closure $warn): array` | Imports, plans item IDs, fingerprints, writes and compares. Returns `array{servers: list<string>, imported_blocks: int, imported_items: int, skipped: list<string>, mismatched: list<string>, fingerprint: string}`. With `$folder` null it only plans IDs and fingerprints. Throws `InvalidArgumentException` for an invalid server name or a missing folder. `$warn(string)` receives every warning. Call once, after all content registered; Customies does this itself |
| `public static function export(string $serverName, string $fingerprint): array` | The file content for this server: its own blocks and items only |
| `public static function assertServerName(string $name): void` | Throws `InvalidArgumentException` unless the name matches `^[A-Za-z0-9][A-Za-z0-9_.-]{0,63}$` |
| `public static function parse(string $file): array` | Reads and validates one file; returns `server`, `protocol`, `block_network_ids`, `fingerprint`, `blocks` (decoded `CompoundTag`s) and `items`. Throws `InvalidArgumentException`, `JsonException` or `NbtException` |

### network\ProxyDetector (new, final, implements Listener)

| Member | Description |
| --- | --- |
| `public const MAX_LOGINS = 32` | Logins checked before the listener gives up |
| `public function __construct(private Closure $onProxied)` | `$onProxied(string $proxy)` is called once, with `WaterdogPE` |
| `public static function proxyOf(string $clientDataJwt): ?string` | `WaterdogPE` when the token's claims contain `Waterdog_IP` or `Waterdog_XUID`; null for a direct login or an unparsable token |
| `public function isDone(): bool` | True after a proxied login or `MAX_LOGINS` logins |
| `public function onDataPacketReceive(DataPacketReceiveEvent $event): void` | `@priority MONITOR`; handles `LoginPacket` only and unregisters itself when done |

### Customies (changed)

| Member | Description |
| --- | --- |
| `public function getNetworkSummary(): ?array` | The `sync()` result, or null before the startup task ran |
| `onLoad()` | Now also calls `saveDefaultConfig()` |
| `onEnable()` | Reads `network-registry`, registers `ProxyDetector`, runs `sync()` in the startup task before `addWorkerInitHook()` and `RegistrationGuard::freeze()` |

### CustomiesListener (changed)

| Member | Description |
| --- | --- |
| `public const EXPERIMENTS = ["data_driven_items" => true, "upcoming_creator_features" => true]` | The experiments added to `StartGamePacket` and `ResourcePackStackPacket`; used by the fingerprint. Same values as before, now a constant |

### item\CustomiesItemFactory (changed)

| Member | Description |
| --- | --- |
| `public function registerItem(Closure $itemFunc, string $identifier, CreativeInventoryInfo $creativeInfo = new CreativeInventoryInfo(CreativeInventoryInfo::CATEGORY_EQUIPMENT)): void` | Signature unchanged. The network ID now comes from `allocateNetworkId()`, not `Item::getTypeId()` |
| `public function registerBlockItem(string $identifier, Block $block): void` | Signature unchanged. Same change; the block type ID is no longer the network ID |
| `public function isNetworkOnly(string $identifier): bool` | True for client-only items imported from another server |
| `public function assertCanRegister(string $identifier, ?int $networkId = null): void` | Internal. `$networkId` is now optional and only range-checked when given |
| `public function planNetworkIds(?array $plan = null): array` | Internal. With null, plans over all custom identifiers, reserving non-Customies dictionary IDs; with an `array<string, int>`, applies that plan (workers). Replaces changed entries in the item dictionary and returns the plan |
| `public function registerNetworkItem(string $identifier, bool $componentBased, int $version, CompoundTag $nbt): void` | Internal. Adds a client-only item. Throws `InvalidArgumentException` for an invalid or already registered identifier |

### block\CustomiesBlockFactory (changed)

| Member | Description |
| --- | --- |
| `public function getBlockPaletteEntries(): array` | Now in palette order with `block_id = 10000 + position`, including client-only blocks |
| `public function registerBlock(Closure $blockFunc, string $identifier, CreativeInventoryInfo $creativeInfo = new CreativeInventoryInfo(CreativeInventoryInfo::CATEGORY_CONSTRUCTION), ?Closure $serializer = null, ?Closure $deserializer = null): void` | Signature unchanged. Rejects an identifier that already has a definition (also a client-only one) with `Block already registered` |
| `public function isNetworkOnly(string $identifier): bool` | True for client-only blocks |
| `public function getNetworkDefinition(string $identifier): ?array` | Internal. `[CompoundTag definition without vanilla_block_data, list<CompoundTag> states]` of a locally registered block; null for unknown or client-only blocks |
| `public function registerNetworkBlock(string $identifier, CompoundTag $definition, array $states): void` | Internal. Adds a client-only block and inserts its states. Throws `InvalidArgumentException` for an invalid or duplicate identifier, no states, or a state of another block |
| `public function addWorkerInitHook(): void` | Signature unchanged; now also passes client-only states and item IDs to workers |

### task\AsyncRegisterBlocksTask (changed)

| Member | Description |
| --- | --- |
| `public function __construct(array $blockFuncs, array $networkStates = [], array $itemIds = [])` | `$networkStates`: `list<array{string, int}>` encoded state and meta; `$itemIds`: `array<string, int>` |
| `public static function encodeState(CompoundTag $state): string` | Little-endian NBT |
| `public static function decodeState(string $encoded): CompoundTag` | Inverse of `encodeState()` |
| `public function onRun(): void` | Registers own blocks, inserts client-only states, applies the item ID plan |

### util\Diagnostics (changed)

`Diagnostics::report()` gains three keys:

| Key | Value |
| --- | --- |
| `network_fingerprint` | `NetworkRegistry::fingerprint()` |
| `network_only_blocks` | Number of client-only blocks |
| `network_only_items` | Number of client-only item entries (block items included) |

`custom_blocks` and `custom_item_entries` now include client-only content.

`Diagnostics::inspect($identifier)` gains a `network_only` key for blocks and items. A client-only
block is not registered on this server, so there is no block object to ask: `class` is `null` and
`states` is read from the `properties` list of the definition the other server wrote, as state name
to list of values. Boolean states therefore read as `0` and `1` there. For `proxy:a_tile`, the states
match what the owning server reports. `tests/proxy.php` checks both.

```php
Diagnostics::inspect('proxy:a_tile');
// on the server that registers it:
// ['kind' => 'block', 'identifier' => 'proxy:a_tile', 'network_only' => false, 'class' => 'ProxyDirectionBlock', 'states' => [...], 'registry_nbt_bytes' => ...]
// on a server that only imported it:
// ['kind' => 'block', 'identifier' => 'proxy:a_tile', 'network_only' => true, 'class' => null, 'states' => [...], 'registry_nbt_bytes' => ...]
```

## Tools and tests

| Command | What it checks |
| --- | --- |
| `php tests/proxy.php /path/to/host` | Simulated servers, each a fresh process via `tests/proxy-node.php`: the same content in reverse order after other plugins moved type IDs gives identical registries, definitions, palettes and state IDs; the 11840 collision; two servers with different content converge after one restart and mark only the other's content client-only; exported files hold own content only; broken, unknown-format, renamed, other-protocol, bad-NBT and other-mode files; conflicting definitions; a missing folder; `../escape` as a server name; mixed modes; `ProxyDetector` with synthetic tokens. Offset mode, and hashed mode where the host supports it |
| `python3 tests/restart-server.py /path/to/host --cycles 2 --network-folder [--hashed-ids] [--port N]` | Real Axolotl restarts with a peer server's registry file (3 blocks and 7 items imported); every async worker has the main thread's palette and custom item IDs; identifier and network fingerprints are stable across restarts with changed type IDs and order. `--port` defaults to 19265 |
| `php tests/restarts.php /path/to/host` | `tests/restart-fixture.php` now also checks that network IDs (`network-ids.json`) do not change with type IDs or registration order |
| `python3 examples/CustomiesNetwork/tests/servers.py /path/to/host --php php --port 19400` | Three real servers with the example configuration and one shared folder; see [below](#worked-example-customiesnetwork) |
| `python3 examples/CustomiesNetwork/tools/check_network.py <server folders or reports>` | Compares fingerprints, item IDs, `block_id`, definitions, state IDs and palettes; exit 0 equal, 1 different, 2 report missing |
| `proxy/waterdogpe/build.sh` and `BlockDefinitionsTest` | See [Build and test](#build-and-test) |

CI ([`.github/workflows/compatibility.yml`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/waterdog-proxy/.github/workflows/compatibility.yml)) runs `tests/proxy.php`, `restart-server.py --network-folder` (also with `--hashed-ids` on hashed hosts), the CustomiesNetwork server test, `check_network.py --help` with a YAML parse of the example's configuration snippets, and a `waterdogpe-plugin` job that compiles the plugin against a pinned WaterdogPE 2.0.4 snapshot and runs `BlockDefinitionsTest`.

Results on the hosts used for this page:

| Host | `tests/proxy.php` | CustomiesNetwork `servers.py` | Existing suite |
| --- | --- | --- | --- |
| Axolotl 5.51.3 | 27 checks, offset | 999 checks, offset | passes |
| Axolotl 5.52.0 | 51 checks, offset and hashed | 1463 checks, offset and hashed | passes |
| Axolotl stable 26.60 | 51 checks, offset and hashed | 1463 checks, offset and hashed | passes |
| Axolotl 1.26.70 development branch (protocol 2259) | 27 checks, offset | 999 checks, offset | passes |

`restart-server.py --cycles 2 --network-folder` passed on 5.51.3, and with `--hashed-ids` on 5.52.0. `build.sh` compiled the plugin against a local WaterdogPE jar and `BlockDefinitionsTest` passed.

## Worked example: CustomiesNetwork

[examples/CustomiesNetwork](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/waterdog-proxy/examples/CustomiesNetwork) is one plugin whose `config.yml` picks a content set, with ready-to-copy configuration for a lobby, a survival and a minigames server and for WaterdogPE. Its [README](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/waterdog-proxy/examples/CustomiesNetwork/README.md) has the full setup.

### Content sets

| Content | lobby | survival | minigames |
| --- | --- | --- | --- |
| Blocks `cnet:hub_stone`, `cnet:route_sign`; items `cnet:travel_ticket`, `cnet:network_compass` | yes | yes | yes |
| Item `cnet:confetti` | yes | | yes |
| Block `cnet:welcome_lamp` (`cnet:lit`, 2 states); item `cnet:lobby_badge` | yes | | |
| Blocks `cnet:amber_ore`, `cnet:moss_brick`; items `cnet:amber_shard`, `cnet:camp_ration` | | yes | |
| Blocks `cnet:score_panel` (`cnet:score`, 4 states), `cnet:arena_barrier`; item `cnet:team_flag` | | | yes |

`cnet:route_sign` uses `BlockPresets::cardinal()` (4 states). With block items the network carries 7 blocks and 14 item entries. The plugin registers in `onLoad()` from [`src/ContentSets.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/waterdog-proxy/examples/CustomiesNetwork/src/ContentSets.php) and, once `Customies::getNetworkSummary()` is non-null, writes `network-report.json` with the fingerprint, each item's network ID and each block's `block_id`, definition hash and state network IDs.

### One server's configuration

`servers/survival/plugins/Customies-Axolotl/config.yml`:

```yaml
network-registry:
  folder: "/srv/customies-network"
  server-name: "survival"
```

`servers/survival/plugins/CustomiesNetwork/config.yml`:

```yaml
content-set: survival
```

WaterdogPE keys from `servers/waterdogpe/config.yml`:

```yaml
listener:
  priorities:
  - lobby
servers:
  lobby:
    address: 127.0.0.1:19133
  survival:
    address: 127.0.0.1:19134
  minigames:
    address: 127.0.0.1:19135
use_login_extras: true
enable_packs: true
force_server_packs: true
overwrite_client_packs: false
```

### Startup logs

From `tests/servers.py` on Axolotl 26.60 (protocol 2225, offsets). Minigames on its first start, after lobby and survival had written their files:

```text
[Customies-Axolotl] Registry ready: 7 blocks, 14 item entries; identifiers 1744ddf34aa4c2d4cfd882db1dd7a168c356a4e962e130abf54c713f889d0358
[Customies-Axolotl] Network registry: this server is "minigames"; added 3 blocks and 6 items from 2 other server(s).
[Customies-Axolotl] These servers last started without this server's current content or with different definitions: lobby, survival. Restart them, and fix any "Cannot add" warning, until every server logs the same network fingerprint.
[Customies-Axolotl] Network fingerprint 1d9f0c9d523f301963e8e55da99562fc88ae278b40ce4d3cc7c201a2c29a11a2. Servers behind one proxy must all show the same value.
[CustomiesNetwork] Content set minigames: 4 blocks and 8 items of its own, 3 blocks and 6 items of other servers sent as client-only content. Compare network-report.json across servers with tools/check_network.py.
```

The test starts the three servers at the same time, restarts all of them until the fingerprints match, and requires that this takes exactly one restart and that a third start logs no `These servers last started without` warning.

### check_network.py after convergence

```text
Servers
server     set        protocol  block IDs  network fingerprint                                               blocks  items
lobby      lobby      2225      offsets    1d9f0c9d523f301963e8e55da99562fc88ae278b40ce4d3cc7c201a2c29a11a2  3+4     7+7
survival   survival   2225      offsets    1d9f0c9d523f301963e8e55da99562fc88ae278b40ce4d3cc7c201a2c29a11a2  4+3     8+6
minigames  minigames  2225      offsets    1d9f0c9d523f301963e8e55da99562fc88ae278b40ce4d3cc7c201a2c29a11a2  4+3     8+6
  (blocks and items: own + client-only content of other servers)

Items: network ID per server (* = client-only, - = not sent)
identifier            lobby   survival  minigames
cnet:amber_ore        21651*  21651     21651*
cnet:amber_shard      23339*  23339     23339*
cnet:arena_barrier    13864*  13864*    13864
cnet:camp_ration      15386*  15386     15386*
cnet:confetti         32533   32533*    32533
cnet:hub_stone        24846   24846     24846
cnet:lobby_badge      21271   21271*    21271*
cnet:moss_brick       19313*  19313     19313*
cnet:network_compass  16810   16810     16810
cnet:route_sign       29782   29782     29782
cnet:score_panel      14212*  14212*    14212
cnet:team_flag        23851*  23851*    23851
cnet:travel_ticket    31150   31150     31150
cnet:welcome_lamp     21390   21390*    21390*

Blocks: vanilla_block_data block_id per server (* = client-only, - = not sent)
identifier          lobby   survival  minigames  states  state network IDs (first server)
cnet:amber_ore      10004*  10004     10004*     1       18278
cnet:arena_barrier  10000*  10000*    10000      1       2869
cnet:hub_stone      10003   10003     10003      1       18058
cnet:moss_brick     10005*  10005     10005*     1       19923
cnet:route_sign     10002   10002     10002      4       13173 13172 13170 13171
cnet:score_panel    10001*  10001*    10001      4       7398 7399 7400 7401
cnet:welcome_lamp   10006   10006*    10006*     2       23901 23902

OK: 3 servers send identical custom definitions; network fingerprint 1d9f0c9d523f301963e8e55da99562fc88ae278b40ce4d3cc7c201a2c29a11a2
```

Step by step:

- The item IDs equal `preferred()` of each identifier: `cnet:travel_ticket` is 31150 and `cnet:hub_stone` 24846, as computed [above](#worked-example). None of the 14 collides.
- `block_id` 10000 to 10006 follow the `sortNames()` order of the 7 blocks, on every server, whether a block is own or client-only.
- State IDs are listed in sorted property order; for `cnet:route_sign` that is east, north, south, west.
- With `network.block-network-ids-are-hashes: true` on all three servers (Axolotl 5.52.0 and stable 26.60) the same run gives fingerprint `910fabfb9dcd43ba59c81a9de4462768c96e5131568145b70033c0a3d49693c8`, the same item IDs and `block_id` values, and hashed state IDs such as `-764394122 1963201957 -836156785 -245479876` for `cnet:route_sign` and `1800221904 -1439438821` for `cnet:welcome_lamp`. On the 1.26.70 development branch (protocol 2259) the offset fingerprint starts with `62043d086b106916`, because the protocol is part of it.

### Retiring a server moves offsets

After `minigames.json` is deleted and lobby and survival restart, both send 5 blocks and agree on fingerprint `3d0c0ee7686214fc0db19a6d3d4b20e45a7ebb0d012bd2470d9d9c974f88e391`. Lobby's `network-report.json` then shows:

```json
{
  "cnet:route_sign": {"block_id": 10000, "states": {"minecraft:cardinal_direction=east": 13168, "minecraft:cardinal_direction=north": 13167, "minecraft:cardinal_direction=south": 13165, "minecraft:cardinal_direction=west": 13166}, "client_only": false},
  "cnet:welcome_lamp": {"block_id": 10004, "states": {"cnet:lit=0": 23896, "cnet:lit=1": 23897}, "client_only": false}
}
```

(`definition` hashes left out.) `cnet:route_sign` moved from `block_id` 10002 to 10000 because `cnet:arena_barrier` and `cnet:score_panel` no longer sort before it, and each offset state ID dropped by 5, the number of minigames states (1 + 4) that sorted before it. This is why every server must send the same set of blocks in offset mode, and why a retired server's file must be deleted on all servers at once.

### Adding content later

The test adds an item `cnetlate:ticket_stub` (network ID 20950) to survival only. Survival's restart changes its fingerprint and lists lobby and minigames as mismatched; `check_network.py` exits 1 with `Item cnetlate:ticket_stub is not sent by lobby, minigames`. After lobby and minigames restart, all three agree. Removing the item and restarting in the same order restores the earlier fingerprint `1d9f0c9d...` on every server.

### Without the folder

With `folder: ""` on lobby and survival and a missing folder on minigames (which logs `Network registry disabled: Network registry folder does not exist: <path>`), each server sends only its own set. Shared items keep their IDs, because they come from the identifier, but shared blocks differ:

```text
MISMATCH: 21 problem(s). Players who switch between these servers see wrong items or blocks.
 - Different network fingerprints: lobby 008467b37ba1, survival b564885a3a03, minigames 12ed6005d088
 - Item cnet:amber_ore is not sent by lobby, minigames
 ...
 - Block cnet:hub_stone has different block_id values: lobby 10001, survival 10001, minigames 10003
 - Block cnet:hub_stone states have different network IDs
 ...
 - The block palettes differ (vanilla or custom network IDs)
```

The `block_id` values match the per-set orders computed [above](#block-definitions-in-palette-order). This run uses `plugins.legacy-data-dir: false`, so configuration and reports are in `plugin_data/`.

## Upgrading

### Item network IDs change once

Custom items and block items move from PocketMine type IDs to 8192-32767. Saved worlds and inventories store string identifiers and are unaffected (`tests/restarts.php`, `tests/restart-server.py`). Code that builds packets from `Item::getTypeId()` for a custom item must look the network ID up in the host's item dictionary instead:

```php
use pocketmine\network\mcpe\convert\TypeConverter;

$networkId = TypeConverter::getInstance()->getItemTypeDictionary()->fromStringId('proxy:wand');
```

A `tests/proxy-node.php` run (three type IDs shifted first, as another plugin would) with these lookups added printed:

```text
proxy:wand: getTypeId() 20333, fromStringId() 28109, fromIntId(28109) proxy:wand
proxy:item_1: getTypeId() 20331, fromStringId() 11840, fromIntId(11840) proxy:item_1
proxy:item_360: getTypeId() 20332, fromStringId() 11841, fromIntId(11841) proxy:item_360
```

### Other changes

- **`block_id` and definition order change** for servers whose registration order differed from palette order. Clients receive the new values at their next login.
- **Every server behind one proxy must run this version.** Older versions use type IDs and registration order, write no registry file and log no fingerprint. Files of another `format` are skipped with `unknown format; update Customies on every server`.
- **Register before startup completes.** Content must register in `onLoad()` or `onEnable()`. The startup task imports other servers' content and fixes item IDs; a later registration fails with `Cannot register '<id>' after Customies startup. Register in onLoad()/onEnable() and restart the server.`
- **Plugin load order no longer matters** for IDs, as long as every content plugin depends on `Customies-Axolotl`.
- Servers with exactly the same content need no folder. Set it only for servers with different content, with a fixed `server-name` on each.
- `AsyncRegisterBlocksTask::__construct()` and `CustomiesItemFactory::assertCanRegister()` gained optional parameters; existing calls still work.

## Limits and what was not verified

- **No WaterdogPE and no Bedrock client were run.** What the proxy forwards and keeps is taken from the WaterdogPE 2.0.4 API the plugin compiles against and from the branch's documentation, not observed. The CustomiesProxy event handlers, the experiments in the proxy's pack stack, `/server` switching and what players see after a switch are untested in game.
- **`ProxyDetector`** was tested with synthetic login tokens built from WaterdogPE's claim names, not with a real proxied login.
- **Client-only content cannot be used on servers that do not register it.** Those servers have no block or item class for it.
- `Diagnostics::inspect()` on a client-only block reports the states from its definition only; it has
  no class or behaviour on that server. (An earlier commit on this branch threw
  `Custom block ... is not registered` here; fixed with a test in `tests/proxy.php`.)
- **Convergence needs restarts.** A server knows only the files that exist when it starts. After concurrent starts a `These servers last started without ...` warning can remain in a log even when the fingerprints already match; it disappears at the server's next restart.
- **The folder is trusted.** Any process that can write it can add block and item definitions to every server. Sizes are bounded (16 MiB, 8192 blocks, 65536 states, 24000 items per file), but the content is not otherwise validated beyond identifier, state and NBT checks.
- **Other item dictionary entries are reserved.** IDs that other plugins add to the host's item dictionary outside Customies are kept free; servers behind one proxy need the same such entries.
- **The fingerprint does not cover** the host's vanilla palette, blocks added outside Customies or resource packs. Run the same host build on every server, and compare palettes with `check_network.py`.
- **Item ID space:** 24576 custom slots; registration throws `OverflowException` when all are taken.
