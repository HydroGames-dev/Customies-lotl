<!-- title: Multi-version servers | description: How Customies registers blocks and items for every client version on multi-version hosts such as NetherGames PocketMine-MP, and what each Bedrock version receives. -->
The `feat/multi-version` branch makes Customies work on hosts that accept several Bedrock client
versions at once, such as NetherGames PocketMine-MP (32 protocols, Bedrock 1.20.0 to 1.26.60). Custom
blocks and items are registered in every client version's block and item dictionary, including in
async workers, and each client receives its join packets in the format its version reads.
Single-version hosts such as Axolotl behave as before.

## Summary

| Commit | Change |
| --- | --- |
| `cd0ca2b` | `ProtocolRegistry` and `ProtocolAdapter`; `BlockPalette`, `CustomiesItemFactory` and `CustomiesListener` work per dictionary and per protocol; `item_registry_packet` and `collision_box_list` gates; `tests/multiversion.php` and `tests/packets.php`; NetherGames host in CI |
| `9874ce1` | Merge of the 1.11.0 fixes: hashed block network IDs decided per dictionary, 1.26.70 `shape`/`useVoxelShapes` removed for older clients, worker palette check in the restart test |
| `d3345cd` | Website and Showcase links point to `feat/ai-made`; the site gains a "Multi-version servers" page built from `docs/multi-version.md` |
| `ff945ae`, `ddd9866` | `BRANCH-CHANGES.md`, a record of every change on the branch and why |
| `4ffeb44` | The [CustomiesMultiVersion](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/multi-version/examples/CustomiesMultiVersion) example and its `tools/inspect.php`; `--port` for `tests/restart-server.py` |
| `55c4be7` | `BRANCH-CHANGES.md` records the example plugin |
| `513e636` | The 1.11.1 fixes from `feat/ai-made`, with the collision message in the per-dictionary palette plan; see [1.11.0](wiki-1-11.html#after-1110-on-featai-made) |

The changes are listed under "1.12.0 · Unreleased" in
[CHANGELOG.md](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/multi-version/CHANGELOG.md);
the branch record is
[docs/multi-version.md](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/multi-version/docs/multi-version.md).
The target stays Axolotl API 5.51.0 / protocol 2225. Existing plugins need no code change.

## Why multi-version hosts broke Customies

A single-version host has one `TypeConverter`, with one block state dictionary and one item type
dictionary. Customies 1.11.0 and earlier patched exactly that pair, through
`TypeConverter::getInstance()`, and rewrote join packets in the host's own format.

NetherGames PocketMine-MP serves 32 client protocols. It keeps one `TypeConverter` per protocol,
created on demand by `TypeConverter::getInstance($protocol)` when the first client of that protocol
joins, in the main thread and separately in every async worker that encodes chunks. Protocols that
share data files share dictionaries: the 32 protocols use 24 block state dictionaries and 28 item type
dictionaries. On such a host, Customies 1.11.0 had four problems:

| Problem | Consequence for a client of an older protocol |
| --- | --- |
| Custom states were inserted only into the current protocol's block dictionary | The older palette has no entry for them, so the translator returns its fallback state (`minecraft:info_update`) |
| Custom items were added only to the current item dictionary | The older item dictionary has no ID for them |
| Join packets were written in the 1.26.60 format | Clients before 1.21.60 take item definitions from the StartGame item table and components from a separate legacy packet; clients before 1.21.130 read one `origin`/`size` collision box, not a `boxes` list |
| Palettes were sorted by the names NetherGames stores | NetherGames stores older palettes under current block names; sorting by those would shift every vanilla block that was renamed since that version |

## Host detection and protocols

### ProtocolRegistry

[`src/network/ProtocolRegistry.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/multi-version/src/network/ProtocolRegistry.php)
answers three questions: does the host accept several protocols, which ones, and which
`TypeConverter` serves each.

A host is multi-protocol when all three exist:

```php
public static function isMultiProtocol(): bool {
	return defined(ProtocolInfo::class . '::ACCEPTED_PROTOCOL')
		&& method_exists(TypeConverter::class, 'addCreationListener')
		&& method_exists(TypeConverter::class, 'getAll');
}
```

Accepted protocols come from `ProtocolInfo::ACCEPTED_PROTOCOL`, deduplicated and sorted oldest first.
Single-version hosts report `[ProtocolInfo::CURRENT_PROTOCOL]`. Version names come from the host's
`ProtocolInfo::PROTOCOL_1_<minor>_<patch>` constants (for example `PROTOCOL_1_21_60 = 776` gives
`776 => "1.21.60"`), and the current protocol is always named `ProtocolInfo::MINECRAFT_VERSION_NETWORK`.
A protocol the host adds later is picked up without a Customies change, as long as the host defines
its constant.

### Converters created later and async workers

`ProtocolRegistry::onEveryTypeConverter(Closure $apply)` is the hook the registries use. On a
multi-protocol host it creates the current protocol's converter, calls `$apply` for every converter in
`TypeConverter::getAll()`, then registers `$apply` with `TypeConverter::addCreationListener()`, so every
converter created later in the same thread is patched before it is used. On a single-protocol host it
calls `$apply` once with `TypeConverter::getInstance()`.

`BlockPalette` and `CustomiesItemFactory` call it from their constructors. Converters that share data
files share their translator and dictionaries, so both keep the dictionaries they patched in a map
keyed by `spl_object_id()` and skip one they have seen.

Async workers are separate threads with their own static state. Customies already replays block
registration in each worker (`CustomiesBlockFactory::addWorkerInitHook()` submits
`AsyncRegisterBlocksTask` to every worker as it starts). That registration constructs `BlockPalette`
inside the worker, which registers the same creation listener there. When a worker later encodes a
chunk for a client of an older protocol, NetherGames creates that protocol's converter in the worker,
and the listener inserts the custom states into it. Two server tests check this: the restart probe and
the example's server probe translate a custom block with the oldest protocol's palette inside a worker
and compare the result with the main thread.

## Block palettes

### Insertion into every dictionary

[`src/block/BlockPalette.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/multi-version/src/block/BlockPalette.php)
now keeps a list of targets, one per distinct block state dictionary:

1. `attach(BlockTranslator $translator)` runs for every converter (through `onEveryTypeConverter`). It
   records the dictionary's vanilla states in host order and the name each state has for its client,
   then inserts the custom states registered so far.
2. `insertStates(array $states)` adds new custom states to every target. It first plans the new state
   order and IDs for all targets, and only then writes any of them. A hash collision in one dictionary
   throws before anything changes, so all palettes stay consistent.
3. `plan()` groups states by client name, keeps the host order inside each group, appends custom
   states and sorts the groups with `BlockPaletteBuilder::sortNames()`, the client's order (FNV-1 64-bit
   hash of the name). It then builds a new `BlockStateDictionary` from the keyed states, so the host's
   constructor computes the lookup table, including host aliases such as NetherGames' skull fallbacks.
4. `apply()` moves the new state order and lookup into the existing dictionary object (item
   translators and chunk encoders hold references to it), clears the host's meta cache and the
   translator's network ID cache, and resets the fallback state ID to `minecraft:info_update`.

Custom states are identical in every client version. On hosts whose `BlockStateDictionaryEntry`
constructor takes a fourth argument (the original state of an upgraded entry), Customies passes `null`.

### Sorting older palettes by their own names

Bedrock numbers block states by sorting block names by hash. NetherGames loads each older palette and
upgrades its states to current names, keeping the original in `BlockStateDictionaryEntry::$oldBlockStateData`.
The order of that palette is the order of the old names. `attach()` reads the old name when the
property exists:

```php
$old = $this->oldBlockStateData?->getValue($state);
$names[] = $old?->getName() ?? $state->getStateName();
```

Sorting by the current names would move every vanilla state whose block was renamed since that
version. `tests/multiversion.php` and the example's `tests/protocols.php` load each protocol's own
palette file (the host's `BlockTranslator::PATHS`) and compare the vanilla order state by state; with
the old names ignored, the example test fails at once with `1.20.0: vanilla state 0 moved`.

### Hashed IDs per dictionary

Axolotl 5.52.0 can send FNV-1a state hashes as block network IDs (`network.block-network-ids-are-hashes`,
see [1.11.0](wiki-1-11.html)). The mode is now read per dictionary,
`BlockPalette::usesHashedNetworkIds($dictionary)`, inside `plan()`. A hashed dictionary is keyed by
`BlockPalette::hashNetworkId()`, an offset dictionary by position. NetherGames `eaa2e58` has no hashed
mode, so the mixed case has not been run; on Axolotl the single dictionary follows the server setting.

## Item dictionaries

[`src/item/CustomiesItemFactory.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/multi-version/src/item/CustomiesItemFactory.php)
attaches every item type dictionary the same way. A dictionary seen for the first time receives every
custom entry registered so far; `registerItem()` adds a new entry to every attached dictionary.

Custom items keep one network ID in every dictionary. On NetherGames they start at 20329 for items and
10858 for block items, above every vanilla ID of the accepted versions (-1251 to 887), so one ID is free
everywhere. Conflicts are handled in two places:

| When | Check | Result |
| --- | --- | --- |
| `registerItem()` | Identifier and network ID against every attached dictionary | `InvalidArgumentException`: "Item '...' conflicts with registered item '...' (network ID ...). Allocate a unique type ID." |
| A dictionary created later (a client version first joining) | Identifier already present: skipped. Network ID taken by another identifier | The item is left out of that dictionary and the main logger records "[Customies] Item '...' (network ID ...) conflicts with '...' in a client item palette; players on that version cannot use it." |

The second case logs instead of throwing because it runs while a player joins; failing that login would
be worse than one missing item in one version.

## Join packets per client version

### Version gates

[`BedrockVersion::FEATURES`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/multi-version/src/network/BedrockVersion.php)
gains two gates. They only matter when clients older than the host connect:

| Gate | From | Clients before it receive |
| --- | --- | --- |
| `item_registry_packet` | 1.21.60 | Custom items in the StartGame item table; components in the legacy item component packet after `BiomeDefinitionListPacket` |
| `collision_box_list` | 1.21.130 | One `origin`/`size` collision box |
| `collision_box_32` (1.11.0) | 1.26.70 | At most 16 collision boxes |
| `collision_box_shape` (1.11.0) | 1.26.70 | `collision_box` without `shape` and `useVoxelShapes` |

The first gate follows the host protocol libraries, whose item format changes at 1.21.60. The second is
taken from Customies' own history: `origin`/`size` until 14 November 2025, `boxes` from 14 December 2025,
five days after 1.21.130 shipped.

### CustomiesListener

[`src/CustomiesListener.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/multi-version/src/CustomiesListener.php)
handles `DataPacketSendEvent` at `HIGHEST` priority. NetherGames sends packets per protocol, so all
targets of one event share a protocol. The listener reads it from the first target
(`ProtocolRegistry::getSessionProtocol()`, which calls `NetworkSession::getProtocolId()` where it
exists), looks up its version, and falls back to `BedrockVersion::host()` for an event without targets
or a protocol the host does not name. Then, per packet:

| Packet | Change |
| --- | --- |
| `StartGamePacket` | Block palette: the host's entries merged with the custom entries after `ProtocolAdapter::adaptBlockPalette()`, cached per protocol. Experiments added. Before 1.21.60, and when the packet has an `itemTable` property, the custom items are merged into that table |
| `ItemRegistryPacket` (1.21.60 and later) | Replaced with a copy that includes the custom entries, cached per protocol; the event entry is replaced, not a shared packet object |
| `ResourcePackStackPacket` | Experiments added, as before |
| `BiomeDefinitionListPacket` (before 1.21.60) | Followed by an `ItemRegistryPacket` holding only component-based custom items; the host codec writes it in the legacy component format for those protocols. Sent once per session (a `WeakMap` of sessions) |

A conflicting item snapshot from another plugin still cancels the event and disconnects its targets,
now per protocol cache.

### ProtocolAdapter

[`src/network/ProtocolAdapter.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/multi-version/src/network/ProtocolAdapter.php)
converts definitions built in the host's newest format for one client version.
`adaptBlockPalette()` returns the entries unchanged when the client supports box lists, its box limit is
at least the host's, and it agrees with the host on `collision_box_shape`. Otherwise it clones each
entry's NBT and runs `adaptCollisionBox()` on the `minecraft:collision_box` of the base components and of
every permutation:

| Client | Collision sent |
| --- | --- |
| Before 1.21.130 | One box enclosing all boxes, as `origin`/`size` in geometry pixels (X mirrored: origin X = 8 - maxX, Z = minZ - 8), height clipped to 16 pixels. Collision entirely above 16 pixels keeps a one-pixel box at the top. Disabled collision keeps the full-block placeholder with `enabled: 0` |
| A list client below the host's box limit | The first `limit - 1` boxes and one box enclosing the rest |
| 1.21.130 to 1.26.60 on a 1.26.70 host | The `shape` and `useVoxelShapes` fields removed |
| Same as the host | Unchanged (the same object) |

Nothing else is converted. Components and fields newer than a client, such as `redstone_conductivity`,
`liquid_detection` or geometry `culling_shape`, are sent unchanged.

## Doctor output

`tools/doctor.php` gains `multi_protocol` and `accepted_protocols`, and `profile` names the range. On
NetherGames `eaa2e58` (excerpt):

```bash
php tools/doctor.php /path/to/nethergames-checkout
```

```json
{
    "protocol": 2225,
    "minecraft": "1.26.60",
    "profile": "26.60 (stable API target); multi-version host accepting 32 protocols from 1.20.0",
    "bedrock_features": {
        "item_registry_packet": {
            "minimum": "1.21.60",
            "enabled": true
        },
        "collision_box_list": {
            "minimum": "1.21.130",
            "enabled": true
        },
        "collision_box_32": {
            "minimum": "1.26.70",
            "enabled": false
        },
        "collision_box_shape": {
            "minimum": "1.26.70",
            "enabled": false
        }
    },
    "multi_protocol": true,
    "accepted_protocols": {
        "589": "1.20.0",
        "594": "1.20.10",
        "618": "1.20.30",
        "2193": "1.26.50",
        "2225": "1.26.60"
    },
    "block_network_ids": "offsets",
    "contract_errors": [],
    "host": "NG-PocketMine-MP 5.51.2"
}
```

(`accepted_protocols` shortened; the full list has 32 entries.) `bedrock_features` describes the host's
own version. `contract_errors` also reports a `BlockStateDictionaryEntry` constructor that takes neither
3 nor 4 parameters.

## API reference

### ProtocolRegistry (new)

`final class customiesdevs\customies\network\ProtocolRegistry`; static only.

| Signature | Returns and behavior |
| --- | --- |
| `public static function isMultiProtocol(): bool` | `true` when `ProtocolInfo::ACCEPTED_PROTOCOL`, `TypeConverter::addCreationListener()` and `TypeConverter::getAll()` exist |
| `public static function getAcceptedProtocols(): array` | `list<int>`, oldest first; `[ProtocolInfo::CURRENT_PROTOCOL]` on single-protocol hosts |
| `public static function getMinecraftVersion(int $protocol): string` | Network version such as `"1.21.60"`. Throws `InvalidArgumentException` ("Protocol N is not known to this host") for a protocol without a `PROTOCOL_1_x_y` constant that is not the current one |
| `public static function getVersionTable(): array` | `array<int, string>`, protocol to version, for the accepted protocols |
| `public static function getSessionProtocol(NetworkSession $session): int` | `$session->getProtocolId()` where it exists, else `ProtocolInfo::CURRENT_PROTOCOL` |
| `public static function getTypeConverter(int $protocol): TypeConverter` | `TypeConverter::getInstance($protocol)` on multi-protocol hosts (created on demand), `TypeConverter::getInstance()` otherwise |
| `public static function onEveryTypeConverter(Closure $apply): void` | Calls `$apply(TypeConverter)` for every existing converter and, on multi-protocol hosts, every one created later in this thread. Converters can share dictionaries, so `$apply` must be idempotent per dictionary |

### ProtocolAdapter (new)

`final class customiesdevs\customies\network\ProtocolAdapter`; static only. `$version` is a Bedrock
network version accepted by `BedrockVersion::normalize()`.

| Signature | Returns and behavior |
| --- | --- |
| `public static function adaptBlockPalette(array $entries, string $version): array` | `list<BlockPaletteEntry>` for that client; the same array when nothing needs converting, otherwise new entries with cloned NBT |
| `public static function adaptBlockProperties(CompoundTag $root, string $version): CompoundTag` | Converts `minecraft:collision_box` in `components` and in every permutation's `components`, in place; returns `$root` |
| `public static function adaptCollisionBox(CompoundTag $collision, string $version): CompoundTag` | The collision form for `$version` (table above). Never changes `$collision`; returns it unchanged when the client accepts it |
| `public static function legacyItemComponentEntries(array $entries): array` | `list<ItemTypeEntry>`: the component-based entries only, for the legacy component packet |

### BedrockVersion (changed)

`BedrockVersion::FEATURES` gains `'item_registry_packet' => '1.21.60'` and
`'collision_box_list' => '1.21.130'`. `supports()`, `describe()` and the rest are unchanged:

```php
public static function supports(string $feature, ?string $version = null): bool
public static function getCollisionBoxLimit(?string $version = null): int
public static function describe(?string $version = null): array
public static function normalize(string $version): string
```

### BlockPalette (changed)

| Signature | Change |
| --- | --- |
| `public function __construct()` | Attaches every block state dictionary through `ProtocolRegistry::onEveryTypeConverter()` |
| `public function getStates(): array` | Now reads the current protocol's live dictionary (`TypeConverter::getInstance()`) instead of a copy kept by the palette |
| `public function getCustomStates(): array` | Unchanged: the custom `BlockStateDictionaryEntry` objects, shared by every dictionary |
| `public function getDictionaryCount(): int` | New: number of distinct dictionaries carrying the custom states |
| `public function insertState(CompoundTag $state, int $meta = 0): void` | Inserts into every dictionary |
| `public function insertStates(array $states): void` | Inserts into every dictionary; IDs are planned for all before any is written. Throws `RuntimeException` on a missing name/states tag or a hash collision, leaving every palette unchanged |
| `public static function usesHashedNetworkIds(?BlockStateDictionary $dictionary = null): bool` | Unchanged signature; now called per dictionary |

### CustomiesItemFactory (changed)

| Signature | Change |
| --- | --- |
| `public function __construct()` | New: attaches every item type dictionary through `ProtocolRegistry::onEveryTypeConverter()` |
| `public function getDictionaryCount(): int` | New: number of distinct item type dictionaries carrying the custom entries |
| `registerItem()` | Unchanged signature; the conflict check covers every attached dictionary and the entry is added to each |

### CustomiesListener (changed)

`public function onDataPacketSend(DataPacketSendEvent $event): void` keeps its signature. Caches are per
protocol, and the packets are adapted as described above. The constructor is unchanged.

### RuntimeCompatibility (changed)

| Signature | Change |
| --- | --- |
| `public static function getProfile(int $protocol): string` | On multi-protocol hosts, the current protocol's profile ends with "; multi-version host accepting N protocols from V" |
| `public static function getContractErrors(): array` | Adds "BlockStateDictionaryEntry has an unsupported constructor" unless the constructor takes 3 or 4 parameters |
| `public static function describe(): array` | Adds `multi_protocol` (bool) and `accepted_protocols` (`getVersionTable()`) |

### Test helpers (new)

[`tests/packets.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/multi-version/tests/packets.php)
lets tests build and encode packets on either kind of host. NetherGames adds a protocol argument to
`DataPacket::encode()`/`decode()` and extra parameters to some `create()` methods.

| Signature | Behavior |
| --- | --- |
| `function packetWrite(DataPacket $packet, ?int $protocol = null): string` | Encodes for `$protocol` (default: current). Throws `LogicException` for another protocol on a single-protocol host |
| `function packetRead(string $class, string $bytes, ?int $protocol = null): DataPacket` | Decodes; gives NetherGames' `StartGamePacket` a placeholder `serverTelemetryData` first, because its decoder reads that uninitialized property |
| `function testCreate(string $class, array $values): DataPacket` | Calls `$class::create()` with arguments by name; missing ones get their default or a neutral value (`false`, `0`, `0.0`, `''`, `[]`, `null`) |
| `function testMovementSettings(): PlayerMovementSettings` | Movement settings in the host's constructor shape |
| `function testInventoryContent(int $windowId, array $items, object $containerName, object $storage): InventoryContentPacket` | `InventoryContentPacket::create()` in the host's shape |

## Tests and tools

| Command | Checks |
| --- | --- |
| `php -d memory_limit=2G tests/multiversion.php HOST` | Legacy wire rules on any host (one `origin`/`size` box, mirrored X, 16-pixel clip, one-pixel top box, disabled placeholder, list clients unchanged, first 15 + enclosing box, shape fields removed only for older clients, legacy packet lists component items only, both gates). On multi-protocol hosts, for each of the 32 protocols: vanilla order against that version's palette file, client name sort, custom and vanilla runtime IDs, item registration and stack round trips, and encoded and decoded join packets, including the legacy component packet once per session |
| `python3 tests/restart-server.py HOST --cycles 3 [--port 19265]` | Real server restarts; the probe now also translates a custom block with the oldest protocol's palette inside an async worker. `--port` (default 19265) was added with the example so parallel runs can use other ports |
| `php tools/doctor.php HOST` | `multi_protocol`, `accepted_protocols`, the gates |
| `php -d memory_limit=2G examples/CustomiesMultiVersion/tools/inspect.php HOST` | Per protocol: join packet order, collision form of each example block, palette positions and runtime IDs, item paths |
| `php -d memory_limit=2G examples/CustomiesMultiVersion/tests/protocols.php HOST [--hashed]` | The inspect report against expectations computed independently of `ProtocolAdapter`, for every protocol |
| `php examples/CustomiesMultiVersion/tests/content.php HOST` | Example definitions: client and server collision agree in every state, gate, models, assets |
| `python3 examples/CustomiesMultiVersion/tests/server.py HOST --port 19450 [--hashed-ids]` | Real server with the example: join packets for the oldest and newest protocol, every worker's palette |
| `python3 examples/CustomiesMultiVersion/tests/verify_assets.py` | Example resource pack: manifest, PNG sizes, one texel per pixel, no coplanar overlaps |

The CI workflow `.github/workflows/compatibility.yml` adds a `nethergames-multiversion` matrix entry
(`NetherGamesMC/PocketMine-MP` at `eaa2e58`) and runs all of these on every host in the matrix.

Results of the final runs:

| Host | Existing suite | `multiversion.php` | Example tests | Server tests |
| --- | --- | --- | --- | --- |
| NetherGames `eaa2e58` (32 protocols) | Pass | Pass: 32 protocols, 24 block / 28 item dictionaries, 14 legacy item and 23 legacy collision clients | Pass | Example server and `restart-server.py --cycles 2 --port 19470` pass |
| Axolotl 5.51.3 | Pass | Pass (single protocol) | Pass | Example server passes |
| Axolotl stable | Pass | Pass (single protocol) | Pass, also hashed | Example server passes, also hashed |
| Axolotl 5.52.0 | Pass | Pass (single protocol) | Pass, also hashed | Example server passes, also hashed |
| Axolotl 1.26.70 branch | Pass | Pass (single protocol) | Pass (32-box ramp) | Example server passes |

## Worked example: CustomiesMultiVersion

[examples/CustomiesMultiVersion](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/multi-version/examples/CustomiesMultiVersion)
registers four blocks and two items, each hitting one version difference, and ships the inspection tool.
All output below is from real runs.

| Identifier | Shows |
| --- | --- |
| `mvshow:survey_marker` | One box: the same shape for every client, as `origin`/`size` or a one-box list |
| `mvshow:trellis_planter` | Three boxes, one 24 pixels tall: one enclosing box cut at 16 pixels before 1.21.130 |
| `mvshow:sluice_gate` | Two states (four palette entries) and permutations with their own collision |
| `mvshow:terrace_ramp` | A feature gated to 1.26.70 hosts: 32 boxes there, 16 elsewhere |
| `mvshow:survey_staff` | 13 item components: item registry packet or StartGame table plus legacy packet |
| `mvshow:trail_ration` | 8 food components, the same paths |

### Registration

`Content::register()` runs in `onLoad()`. Each block ID is allocated outside its closure, so async
workers rebuild the block with the same ID; every class lives in its own file, so workers can autoload
it:

```php
public static function register(): void {
	foreach(self::BLOCKS as $identifier => $class){
		// One ID per block, allocated outside the closure: async workers rebuild the block with the same ID.
		$id = BlockTypeIds::newId();
		CustomiesBlockFactory::getInstance()->registerBlock(static fn() => new $class($id), $identifier);
	}
	foreach(self::ITEMS as $identifier => $class){
		$id = ItemTypeIds::newId();
		CustomiesItemFactory::getInstance()->registerItem(static fn() => new $class($id), $identifier, new CreativeInventoryInfo(CreativeInventoryInfo::CATEGORY_ITEMS));
	}
}
```

Nothing in it is version-specific: Customies converts per client.

### The API on a multi-version host

A scratch script registered the example on NetherGames and called the new API:

```php
Content::register();
$accepted = ProtocolRegistry::getAcceptedProtocols();
$newest = $accepted[count($accepted) - 1];
printf("isMultiProtocol(): %s; %d protocols, %d = %s to %d = %s\n", var_export(ProtocolRegistry::isMultiProtocol(), true),
	count($accepted), $accepted[0], ProtocolRegistry::getMinecraftVersion($accepted[0]), $newest, ProtocolRegistry::getMinecraftVersion($newest));
printf("Dictionaries after registration: %d block, %d item\n", BlockPalette::getInstance()->getDictionaryCount(), CustomiesItemFactory::getInstance()->getDictionaryCount());

$seen = 0;
ProtocolRegistry::onEveryTypeConverter(function(TypeConverter $converter) use (&$seen): void { ++$seen; });
$before = $seen;
$oldest = ProtocolRegistry::getTypeConverter($accepted[0]);
printf("onEveryTypeConverter(): called %d time(s) at once, %d after getTypeConverter(%d)\n", $before, $seen, $accepted[0]);
printf("Dictionaries now: %d block, %d item\n", BlockPalette::getInstance()->getDictionaryCount(), CustomiesItemFactory::getInstance()->getDictionaryCount());
$state = CustomiesBlockFactory::getInstance()->get('mvshow:survey_marker')->getStateId();
printf("mvshow:survey_marker runtime ID: %d for protocol %d, %d for protocol %d\n",
	$oldest->getBlockTranslator()->internalIdToNetworkId($state), $accepted[0],
	ProtocolRegistry::getTypeConverter($newest)->getBlockTranslator()->internalIdToNetworkId($state), $newest);
```

```text
isMultiProtocol(): true; 32 protocols, 589 = 1.20.0 to 2225 = 1.26.60
Dictionaries after registration: 1 block, 1 item
onEveryTypeConverter(): called 1 time(s) at once, 2 after getTypeConverter(589)
Dictionaries now: 2 block, 2 item
mvshow:survey_marker runtime ID: 9887 for protocol 589, 16318 for protocol 2225
```

Step by step: only the current protocol's converter exists after registration, so one dictionary of
each kind carries the custom content. `getTypeConverter(589)` creates the 1.20.0 converter; the creation
listener runs (the second call) and both registries attach its dictionaries, inserting the content
registered earlier. The same block state then has a different runtime ID in each palette. On Axolotl
5.51.3 the same script prints `isMultiProtocol(): false`, one protocol (2225) and one dictionary of
each kind throughout.

The gates and the collision conversion, from the same script:

```php
foreach(['1.21.50', '1.21.60', '1.21.124', '1.21.130', '1.26.70'] as $version){
	printf("%-9s item_registry_packet=%-5s collision_box_list=%-5s getCollisionBoxLimit()=%d\n", $version,
		var_export(BedrockVersion::supports('item_registry_packet', $version), true),
		var_export(BedrockVersion::supports('collision_box_list', $version), true), BedrockVersion::getCollisionBoxLimit($version));
}
$trellis = NBT::getTagType(Shapes::component(Shapes::TRELLIS_PLANTER)->getValue());
foreach(['1.21.120', '1.21.130'] as $version){
	echo "adaptCollisionBox(trellis, '$version'): ", show(ProtocolAdapter::adaptCollisionBox($trellis, $version)), PHP_EOL;
}
```

```text
1.21.50   item_registry_packet=false collision_box_list=false getCollisionBoxLimit()=16
1.21.60   item_registry_packet=true  collision_box_list=false getCollisionBoxLimit()=16
1.21.124  item_registry_packet=true  collision_box_list=false getCollisionBoxLimit()=16
1.21.130  item_registry_packet=true  collision_box_list=true  getCollisionBoxLimit()=16
1.26.70   item_registry_packet=true  collision_box_list=true  getCollisionBoxLimit()=32
adaptCollisionBox(trellis, '1.21.120'): enabled=1 origin=[-8,0,-8] size=[16,16,16]
adaptCollisionBox(trellis, '1.21.130'): enabled=1 boxes=[0,0,0,16,6,8] [0,0,8,16,10,16] [0,10,14,16,24,16]
```

(`show()` is a five-line formatter in the script.) The trellis's three boxes reach Z 0 to 16 and Y 0 to
24; the legacy box encloses them and stops at 16 pixels.

### Inspecting what each client receives

```bash
php -d memory_limit=2G examples/CustomiesMultiVersion/tools/inspect.php /path/to/nethergames-checkout --protocol=589,2225
```

```text
Host NG-PocketMine-MP 5.51.2, network version 1.26.60, collision box limit 16
Accepts 32 client protocols (1.20.0 to 1.26.60): multi-version host; 24 block and 28 item dictionaries; block network IDs: offsets
Definitions as built for this host:
  mvshow:survey_marker     base 1 box: 0,0,0 to 16,8,16
  mvshow:trellis_planter   base 3 boxes: 0,0,0 to 16,6,8 | 0,0,8 to 16,10,16 | 0,10,14 to 16,24,16
  mvshow:sluice_gate       base 3 boxes: 0,0,5 to 3,16,11 | 13,0,5 to 16,16,11 | 3,0,7 to 13,16,9; when q.block_state('mvshow:open') 3 boxes: 0,0,5 to 3,16,11 | 13,0,5 to 16,16,11 | 3,0,7 to 13,1,9
  mvshow:terrace_ramp      base 16 boxes within 0,0,0 to 16,16,16

Protocol  Bedrock   Custom item definitions                         Example block collision                    Palette
589       1.20.0    StartGame item table + legacy component packet  one origin/size box                          13148
2225      1.26.60   item registry packet                            box lists, up to 16 boxes                    23967

Protocol 589 = Bedrock 1.20.0
  Join packets: StartGamePacket, BiomeDefinitionListPacket, ItemRegistryPacket (legacy item components)
  Block palette: 13148 states, 7 custom
  mvshow:survey_marker     base   one origin/size box: origin -8,0,-8 size 16,8,16
                           ids    palette position 9887 = runtime ID
  mvshow:trellis_planter   base   one origin/size box: origin -8,0,-8 size 16,16,16 (encloses the 3 boxes, cut at 16 px)
                           ids    palette position 10456 = runtime ID
  mvshow:sluice_gate       base   one origin/size box: origin -8,0,-3 size 16,16,6 (encloses the 3 boxes)
                           perm   q.block_state('mvshow:open'): one origin/size box: origin -8,0,-3 size 16,16,6 (encloses the 3 boxes)
                           ids    position = runtime ID: open=false,axis=x 7517 | open=false,axis=z 7518 | open=true,axis=x 7519 | open=true,axis=z 7520
  mvshow:terrace_ramp      base   one origin/size box: origin -8,0,-8 size 16,16,16 (encloses the 16 boxes)
                           ids    palette position 12264 = runtime ID
  mvshow:survey_marker     item   ID 10858 via StartGame item table; block item, no components
  mvshow:trellis_planter   item   ID 10859 via StartGame item table; block item, no components
  mvshow:sluice_gate       item   ID 10860 via StartGame item table; block item, no components
  mvshow:terrace_ramp      item   ID 10861 via StartGame item table; block item, no components
  mvshow:survey_staff      item   ID 20329 via StartGame item table; 13 components in the legacy component packet
  mvshow:trail_ration      item   ID 20330 via StartGame item table; 8 components in the legacy component packet

Protocol 2225 = Bedrock 1.26.60
  Join packets: StartGamePacket, ItemRegistryPacket, BiomeDefinitionListPacket
  Block palette: 23967 states, 7 custom
  mvshow:survey_marker     base   1 box: 0,0,0 to 16,8,16
                           ids    palette position 16318 = runtime ID
  mvshow:trellis_planter   base   3 boxes: 0,0,0 to 16,6,8 | 0,0,8 to 16,10,16 | 0,10,14 to 16,24,16
                           ids    palette position 17675 = runtime ID
  mvshow:sluice_gate       base   3 boxes: 0,0,5 to 3,16,11 | 13,0,5 to 16,16,11 | 3,0,7 to 13,16,9
                           perm   q.block_state('mvshow:open'): 3 boxes: 0,0,5 to 3,16,11 | 13,0,5 to 16,16,11 | 3,0,7 to 13,1,9
                           ids    position = runtime ID: open=false,axis=x 12015 | open=false,axis=z 12016 | open=true,axis=x 12017 | open=true,axis=z 12018
  mvshow:terrace_ramp      base   16 boxes within 0,0,0 to 16,16,16
                           ids    palette position 21512 = runtime ID
  mvshow:survey_marker     item   ID 10858 via item registry packet; block item, no components
  mvshow:trellis_planter   item   ID 10859 via item registry packet; block item, no components
  mvshow:sluice_gate       item   ID 10860 via item registry packet; block item, no components
  mvshow:terrace_ramp      item   ID 10861 via item registry packet; block item, no components
  mvshow:survey_staff      item   ID 20329 via item registry packet; 13 components in the same entry
  mvshow:trail_ration      item   ID 20330 via item registry packet; 8 components in the same entry
```

How the tool gets these numbers: it registers the example, then for each protocol builds the join
packets with that protocol's converter, runs them through a real `CustomiesListener` with a session of
that protocol, encodes and decodes them with that protocol's codec, and reads the decoded packets. The
dictionary counts are taken after every protocol's converter exists.

Reading it:

- The 1.20.0 client gets the biome definitions before the item components, and its custom items in
  the StartGame table. Only the two component items are in the legacy packet; block items are not.
- The sluice gate's posts span Z 5 to 11, so its legacy box is `origin -8,0,-3 size 16,16,6`: X mirrored
  (8 - 16 = -8), Z = 5 - 8. The permutation for the open gate gets the same box, because the enclosing
  box of the open shape is the same; the opening between the posts is solid for this client.
- Palette positions differ per version (the gate sits at 7517 for 1.20.0 and 12015 for 1.26.60). With
  offset IDs, the position is the runtime ID. The four gate states stay together in state order.
- Item network IDs are the same in both versions.

The summary table for all 32 protocols (`--markdown`) is in the
[example README](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/multi-version/examples/CustomiesMultiVersion/README.md);
protocols 589 to 766 (1.20.0 to 1.21.50) use the legacy item path, 589 to 860 (to 1.21.124) one collision
box, 898 (1.21.130) and later box lists.

With hashed IDs (Axolotl 5.52.0, `--hashed`), the `ids` lines show different numbers:

```text
                           ids    palette position 16318, runtime ID -1716584263
```

That is `mvshow:survey_marker`: the same position as on NetherGames' 1.26.60 palette, and the FNV-1a
hash the client computes as its runtime ID.

### A gated feature: the terrace ramp

```php
/** 32 on hosts whose clients accept 32 collision boxes (1.26.70 and later), otherwise 16. */
public static function steps(): int {
	return BedrockVersion::supports('collision_box_32') ? 32 : 16;
}
```

`CollisionBoxComponent` rejects more boxes than the host's clients accept, so the block chooses the box
count with the host gate. On the 1.26.70 development host, `--as` shows what `ProtocolAdapter` would
send to clients that host does not accept:

```bash
php examples/CustomiesMultiVersion/tools/inspect.php /path/to/axolotl-1.26.70 --as=1.21.120,1.26.0
```

```text
  mvshow:terrace_ramp      base   32 boxes within 0,0,0 to 16,16,16 + shape/useVoxelShapes

Hypothetical Bedrock 1.21.120 client (ProtocolAdapter only; this host does not accept it, so no packets):
  mvshow:terrace_ramp      base   one origin/size box: origin -8,0,-8 size 16,16,16 (encloses the 32 boxes)

Hypothetical Bedrock 1.26.0 client (ProtocolAdapter only; this host does not accept it, so no packets):
  mvshow:terrace_ramp      base   16 boxes within 0,0,0 to 16,16,16 (first 15 kept, last encloses 17)
```

The 1.26.0 lines carry no `+ shape/useVoxelShapes`: the 1.26.70 fields are removed for older list
clients. No tested host accepts both 1.26.70 and older clients, so this conversion runs only through
`ProtocolAdapter` and `tests/multiversion.php`, not in join packets.

### Telling a player what their client gets

`ClientForms::describe()` reads the same gates as the listener, for the player's protocol:

```php
public static function describe(int $protocol): array {
	try{
		$version = ProtocolRegistry::getMinecraftVersion($protocol);
	}catch(\InvalidArgumentException){
		// Same fallback as CustomiesListener: a protocol the host does not name is treated as the host's version.
		$version = BedrockVersion::host();
	}
	return [
		'protocol' => $protocol,
		'version' => $version,
		'item_definitions' => BedrockVersion::supports('item_registry_packet', $version) ? self::ITEMS_REGISTRY : self::ITEMS_LEGACY,
		'collision' => BedrockVersion::supports('collision_box_list', $version) ? self::COLLISION_LIST : self::COLLISION_LEGACY,
		// Content is built for the host's limit; an older client on a newer host gets its own, lower limit.
		'collision_box_limit' => min(BedrockVersion::getCollisionBoxLimit($version), BedrockVersion::getCollisionBoxLimit()),
		// Only 1.26.70 hosts add these fields, and only 1.26.70 clients keep them.
		'voxel_shape_fields' => BedrockVersion::supports('collision_box_shape') && BedrockVersion::supports('collision_box_shape', $version)
	];
}
```

`/mvshow client` and the survey staff call it with `ProtocolRegistry::getSessionProtocol($player->getNetworkSession())`.
`ClientForms::lines()` for protocols 589 and 2225 on NetherGames:

```text
Protocol 589 is Bedrock 1.20.0. This server accepts 32 protocols (1.20.0 to 1.26.60).
Items: custom items are listed in the StartGame item table; their components follow in the legacy item component packet.
Collision: one origin/size box per block. Several boxes become the box that encloses them, cut at 16 pixels.

Protocol 2225 is Bedrock 1.26.60. This server accepts 32 protocols (1.20.0 to 1.26.60).
Items: custom item definitions arrive in the item registry packet.
Collision: box lists of up to 16 boxes.
```

`tests/protocols.php` checks that these forms match the decoded packets for every protocol.

### Real server and async workers

```bash
python3 examples/CustomiesMultiVersion/tests/server.py /path/to/nethergames-checkout --php /path/to/php --port 19452
```

```text
Registered 4 blocks and 2 items for 32 client protocols (Bedrock 1.20.0 to 1.26.60).
MULTIVERSION SERVER PASS: 4 blocks, 6 item entries; join packets and every async worker's palette for protocol 589 (1.20.0) and 2225 (1.26.60) agree.
Port 19452; no Bedrock client was connected. Log: /path/to/customies-multiversion-server-.../console.log
```

The probe plugin fires a `DataPacketSendEvent` through the server's registered Customies listener for a
1.20.0 and a 1.26.60 session, then opens and turns the sluice gate (`open=true`, `axis=z`) and asks each
of the two async workers for its runtime ID and state under both palettes. The worker task lives in its
own file (`WorkerPaletteProbe.php`) so workers can load it. Each worker must return exactly the main
thread's `[networkId, name, states]`; a worker without the custom states would return the fallback.

### Resource pack version

`Content::PACK_MIN_ENGINE_VERSION` (`'1.20.0'`) is written into the pack manifest by
`tools/generate_assets.py`. On enable the plugin compares it with the oldest accepted client; for a
server accepting 1.19.80 it would log:

```text
The resource pack declares min_engine_version 1.20.0, newer than the oldest client this server accepts (1.19.80). Lower Content::PACK_MIN_ENGINE_VERSION and run tools/generate_assets.py to cover those clients.
```

(`MultiVersionPlugin::packWarnings('1.19.80')`; no tested host accepts 1.19.80.)

## Upgrading

- Plugins need no change. Register content in `onLoad()` as before; Customies converts per client.
- Allocate block and item IDs outside registration closures, and keep each class a worker may load in its
  own file. Workers replay block registration and must create the same blocks.
- Code that called `TypeConverter::getInstance()` to translate for a player should use
  `ProtocolRegistry::getTypeConverter(ProtocolRegistry::getSessionProtocol($session))` on multi-version
  hosts; the current protocol's dictionaries differ from older clients'.
- `BlockPalette::getStates()` now returns the current protocol's live dictionary. Read another
  protocol's states with `ProtocolRegistry::getTypeConverter($protocol)->getBlockTranslator()->getBlockStateDictionary()->getStates()`.
- Plugins that patch join packets themselves should run before `HIGHEST` or leave the Customies entries
  alone; the listener caches per protocol and adds the legacy component packet after
  `BiomeDefinitionListPacket` for clients before 1.21.60.
- Choose collision for the oldest client you accept. Before 1.21.130 every block has one box.
- Set the resource pack's `min_engine_version` no higher than the oldest accepted client. The Showcase
  pack declares 1.26.60.

## Limits and what was not verified

- No Bedrock client of any version was connected. All checks are server-side: registries, palettes
  against each version's data files, and packets encoded and decoded with each protocol's codec.
  Whether a client accepts a definition, renders the models or collides as described was not observed.
- The `item_registry_packet` gate comes from the host protocol libraries, and `collision_box_list` from
  Customies' release history around 1.21.130; neither was confirmed with a client.
- Only collision and the item path are converted. Components newer than a client are sent unchanged.
- An enclosing legacy box is solid where the shape has gaps, and the server keeps the precise collision.
  Older clients may predict collision the server does not have (the open sluice gate).
- No host is multi-version and hashed at once, so per-dictionary hashed IDs ran on single-dictionary
  hosts only. No host is multi-version and 1.26.70, so the 32-to-16 box conversion and the removal of
  `shape`/`useVoxelShapes` ran through `ProtocolAdapter` only.
- The legacy component packet is added per event. If one `BiomeDefinitionListPacket` event targets
  several sessions and some of them already received the packet, those receive it again. NetherGames
  sends the biome definitions to one session at a time at join (`PreSpawnPacketHandler` calls
  `sendDataPacket()`), so joins are not affected.
- NetherGames' `StartGamePacket` decoder reads an uninitialized property; servers never decode that
  packet, and the tests give it a placeholder.
- Protocol numbers, palette sizes and IDs above are for NetherGames `eaa2e58` (NG-PocketMine-MP 5.51.2).
- Axolotl 5.51.0 and protocol-master were covered by CI only: the CI run of the example passed on all
  seven matrix hosts, including NetherGames, with the hashed steps on 5.52.0 and stable.
