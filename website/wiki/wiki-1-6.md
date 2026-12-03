<!-- title: 1.6.0: host checks and registration lifecycle | description: Customies 1.6.0 (2026-10-27) checks the host API at load, fixes stale runtime IDs, closes registration after startup and adds diagnostics, a doctor tool and protocol tests. -->
Customies 1.6.0 (commit `5a1930c`, 27 October 2026) is about correctness on real hosts. It checks the host internals that Customies changes before anything registers, and fixes stale vanilla runtime IDs after a custom block is inserted. Registration is closed once the startup snapshot is taken. The release also adds diagnostics, a `tools/doctor.php` command, packet round-trip tests and a CI matrix over pinned Axolotl hosts. It follows the [pre-1.6 line](wiki-before-1-6.html) and is followed by [1.7.0](wiki-1-7.html).

## Summary

The CHANGELOG on `feat/ai-made` lists 1.6.0 under the areas library, compatibility and website:

- Added host contract diagnostics and protocol/cache validation.
- Expanded state, registry and packet checks across pinned Axolotl snapshots.
- Added compatibility guidance and updated library documentation.

The detailed release note is [`docs/changes-1.6.0.md`](https://github.com/HydroGames-dev/Customies-lotl/blob/5a1930c38e18c5382e7ab3e506df643288c99940/docs/changes-1.6.0.md). `plugin.yml` is version `1.6.0` with `api: 5.49.0`. This release added a `/customies` command, which 1.7.0 removed again.

| Area | Files |
| --- | --- |
| New classes | `src/network/RuntimeCompatibility.php`, `src/network/BlockPaletteBuilder.php`, `src/util/Diagnostics.php`, `src/util/RegistrationGuard.php` |
| Changed | `src/Customies.php`, `src/CustomiesListener.php`, `src/block/BlockPalette.php`, `src/block/CustomiesBlockFactory.php`, `src/item/CustomiesItemFactory.php`, `src/entity/CustomiesEntityFactory.php`, `src/block/states/BlockStatesTrait.php`, `plugin.yml` |
| Tools and tests | `tools/doctor.php`, `tests/protocol.php`, additions to `tests/run.php`, `.github/workflows/compatibility.yml` |
| Website | `website/articles/diagnostics.md`, `website/articles/protocol-updates.md`. `build.py` reads the library version from `plugin.yml` |

## What changed and why

### Host contracts are checked at load

**Problem.** Customies changes private host state through reflection. Examples are the `BlockStateDictionary` lookup tables, the `ItemTypeDictionary` maps and `BlockItemIdMap::$itemToBlockId`. When an Axolotl update renamed or removed one of these fields, the plugin failed late with a `ReflectionException`, possibly after other plugins had already registered content.

**Change.** `RuntimeCompatibility::assertCompatible()` runs in `Customies::onLoad()`. It checks that every class and field Customies touches exists, and that `ItemTypeEntry` has exactly five constructor parameters. If anything is missing, the plugin fails to load with one message that lists every missing contract. `onEnable()` logs the host protocol and a profile name. For an unknown protocol it warns that the contracts match but the protocol was not regression-tested.

### Vanilla runtime IDs no longer go stale

**Problem.** `BlockPalette::sortWith()` rebuilds the runtime state dictionary in FNV-1 hash order. Inserting a custom block moves the network IDs of many vanilla states. `BlockTranslator` keeps a `networkIdCache` (internal state ID to network ID). Entries cached before the insertion kept the old IDs, so a client could be sent the wrong block even though the new dictionary was correct.

**Change.** After each re-sort, `BlockPalette` resets `BlockTranslator::networkIdCache` to `[]` through reflection, next to the existing `idMetaToStateIdLookupCache` reset. The [worked example](#stale-network-ids) measures the effect.

### StartGame palette merge

**Problem.** `CustomiesListener` built the join palette from `StaticPacketCache` plus the custom entries. It ignored what was already in the outgoing `StartGamePacket`, so entries added by another plugin were lost. The cache only checked the number of custom blocks.

**Change.** The listener now starts from `$packet->blockPalette` and calls `BlockPaletteBuilder::build()`:

- entries are keyed by name, so a custom entry replaces an incoming entry of the same name instead of duplicating it
- every other entry is kept
- the result is sorted once

The cache is rebuilt when the custom block count changes or when the incoming palette is not identical (`!==`) to the one it was built from. `BlockPalette` uses the same `BlockPaletteBuilder::sortNames()`, which hashes each name once, so the join palette and the runtime dictionary always have the same order.

### Registration lifecycle

**Problem.** Blocks registered after the async-worker snapshot did not exist on workers. Items registered after players joined were missing from their item registry. Invalid identifiers, out-of-range item IDs or malformed component NBT could fail halfway, leaving a parser alias or a saved-item mapping behind.

**Change.**

- `Customies::onEnable()` schedules a 0-tick `ClosureTask`. It calls `CustomiesBlockFactory::addWorkerInitHook()`, which is now idempotent, and then `RegistrationGuard::freeze()`. Any registration after that throws a `LogicException` before the factory closure runs.
- `RegistrationGuard::validateIdentifier()` requires a lowercase `namespace:name` and rejects the `minecraft:` namespace.
- `CustomiesItemFactory::assertCanRegister()` checks:
  - the network ID fits in a signed 16-bit range (`-32768` to `32767`, the item registry wire type)
  - no existing `ItemTypeDictionary` entry has the same identifier or numeric ID

  It runs for items and for the item of every block.
- `registerItem()` builds the component NBT before mapping anything. A component whose value has no NBT tag type throws `InvalidArgumentException("Component '…' has an unsupported NBT value.")`.
- `registerBlock()` builds and validates the whole definition (components, traits, permutations, palette states) before publishing anything. Only then does it publish:
  1. `RuntimeBlockStateRegistry`
  2. the block item
  3. the palette states
  4. the serializers
  5. the creative inventory

This is validation before publishing, not a transaction. An exception thrown by your own code after publishing is not rolled back.

### Entity registry

`CustomiesEntityFactory::registerEntity()` now:

- checks the guard and the identifier
- rejects duplicates with `InvalidArgumentException("Entity already registered: …")`
- records identifiers for `getRegisteredIdentifiers()`

It reads the actor-identifier packet through the public `StaticPacketCache::getAvailableActorIdentifiers()` instead of reflection. It clones the NBT root before adding the entry and attaches the `idlist` list to the root. When the root had no `idlist`, the old code pushed onto a new list that was never attached. Because the root is cloned, an NBT root that was already read or encoded is not mutated.

### Numeric state names

`BlockStatesTrait::serializeState()`/`deserializeState()` used the PHP array key as the state name. PHP converts a key such as `'0'` to the integer `0`, so a state named `0` was passed to the writer as an int. Both methods now use `$state->getName()`. `tests/run.php` covers it.

### Diagnostics and the doctor tool

`Diagnostics::report()` and `Diagnostics::inspect()` give read-only support data with no player data, paths or network requests. In 1.6.0 they were reachable through `/customies status|report|inspect` and through `tools/doctor.php`. 1.7.0 removed the command but kept the API and the tool.

## How it works

### Startup sequence

```text
Customies::onLoad()
  RuntimeCompatibility::assertCompatible()   -> RuntimeException if a host contract is missing
other plugins' onLoad()/onEnable()
  registerBlock()/registerItem()/registerEntity()
    RegistrationGuard::assertOpen() + validateIdentifier()
    CustomiesItemFactory::assertCanRegister()   (items and block items)
    build NBT -> publish to registries, palette, serializers
Customies::onEnable()
  log "Host protocol <n> / <version>: <profile>"
  register CustomiesListener
  schedule 0-tick task:
    CustomiesBlockFactory::addWorkerInitHook()   (once)
    RegistrationGuard::freeze()
player joins
  StartGamePacket: blockPalette = BlockPaletteBuilder::build(incoming, custom), experiments merged
  ResourcePackStackPacket: experiments merged
```

Customies loads before plugins that depend on it, so the host check runs before any of them can register. The freeze task runs on the first server tick after all plugins are enabled, which is the same moment the worker hook is installed.

### Runtime ID ordering

Both the server dictionary and the join palette are sorted by `hash('fnv164', $name)`. `BlockPaletteBuilder::sortNames()` compares the hex hashes with `strcmp()`, which matches an unsigned 64-bit comparison. Equal hashes fall back to `strcmp()` of the names. `BlockPalette::sortWith()` keeps the original state order inside each block name. It then:

1. rebuilds `stateDataToStateIdLookup`
2. clears `idMetaToStateIdLookupCache`
3. clears `networkIdCache` (new in 1.6.0)
4. updates `fallbackStateId` to the new ID of `minecraft:info_update`

## API reference

Signatures are from `5a1930c`. The "Later" column says what `feat/ai-made` changed.

### RuntimeCompatibility

[`src/network/RuntimeCompatibility.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/5a1930c38e18c5382e7ab3e506df643288c99940/src/network/RuntimeCompatibility.php). `final class RuntimeCompatibility`. It checks the host contracts Customies mutates; it does not negotiate protocols.

| Method | Returns / throws | Later |
| --- | --- | --- |
| `public static function getProfile(int $protocol): string` | `2193` gives `"26.50 (stable API target)"`. `2225` gives `"26.60 (development API target)"`. Anything else gives `"unverified host protocol"` | 1.7.0: `2225` is `"26.60 (stable API target)"` and 2193 is unverified. 1.11.0 adds 2259 (the 1.26.70 development branch) |
| `public static function getContractErrors(): array` | `list<string>`, empty when compatible. Messages: `"Missing host class …"`, `"Missing host field …::$…"`, `"ItemTypeEntry requires an unsupported registry adapter"` | Later releases also require `BlockItemIdMap::$blockToItemId` |
| `public static function assertCompatible(): void` | `RuntimeException("Customies cannot use this host registry API: <errors>. Update Axolotl and Customies together.")` | Unchanged |
| `public static function describe(): array` | `php`, `protocol`, `minecraft`, `profile`, `contract_errors`, `packages` (version and reference of `axolotl-pm/bedrock-protocol`, `bedrock-data`, `bedrock-block-upgrade-schema`, `bedrock-item-upgrade-schema`), `client_validation` | 1.10.0 adds `bedrock_features`. 1.11.0 adds `block_network_ids` and `blockNetworkIdMode(): string` |

Fields checked at 1.6.0:

| Class | Fields |
| --- | --- |
| `BlockStateDictionary` | `states`, `stateDataToStateIdLookup`, `idMetaToStateIdLookupCache` |
| `BlockTranslator` | `fallbackStateId`, `networkIdCache` |
| `ItemTypeDictionary` | `intToStringIdMap`, `stringToIntMap`, `itemTypes` |
| `BlockItemIdMap` | `itemToBlockId` |
| `StartGamePacket` | `blockPalette`, `levelSettings` |
| `ResourcePackStackPacket` | `experiments` |

### BlockPaletteBuilder

[`src/network/BlockPaletteBuilder.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/5a1930c38e18c5382e7ab3e506df643288c99940/src/network/BlockPaletteBuilder.php). `final class BlockPaletteBuilder`, unchanged on `feat/ai-made`.

```php
/** @param list<string> $names @return list<string> */
public static function sortNames(array $names): array
/**
 * Preserve other plugins' entries, replace matching custom entries and sort once.
 * @param list<BlockPaletteEntry> $base
 * @param list<BlockPaletteEntry> $custom
 * @return list<BlockPaletteEntry>
 */
public static function build(array $base, array $custom): array
```

### Diagnostics

[`src/util/Diagnostics.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/5a1930c38e18c5382e7ab3e506df643288c99940/src/util/Diagnostics.php). `final class Diagnostics`.

| Method | Returns / throws |
| --- | --- |
| `public static function report(): array` | `RuntimeCompatibility::describe()` plus `host` (`VersionInfo::NAME . ' ' . BASE_VERSION`), `registry_frozen`, `custom_blocks`, `custom_block_states`, `custom_item_entries` (items and block items), `custom_entities`. 1.9.1 adds `identifier_fingerprint`, a SHA-256 of the sorted item identifiers |
| `public static function inspect(string $identifier): array` | Block: `kind`, `identifier`, `class`, `states` (name to allowed values), `registry_nbt_bytes`. Item: `kind`, `identifier`, `network_id`, `component_based`, `registry_version`, `registry_nbt_bytes`. Otherwise `InvalidArgumentException("No Customies block or item registered as '…'.")` |

`inspect()` describes the registered prototype, not a block in a world or an item in an inventory.

### RegistrationGuard

[`src/util/RegistrationGuard.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/5a1930c38e18c5382e7ab3e506df643288c99940/src/util/RegistrationGuard.php). `final class RegistrationGuard`, unchanged on `feat/ai-made`.

| Method | Behavior |
| --- | --- |
| `public static function freeze(): void` | Closes registration. Called by Customies only |
| `public static function isFrozen(): bool` | Current state |
| `public static function assertOpen(string $identifier): void` | `LogicException("Cannot register '<id>' after Customies startup. Register in onLoad()/onEnable() and restart the server.")` |
| `public static function validateIdentifier(string $identifier): void` | Must match `/^[a-z0-9_.-]+:[a-z0-9_\.\/\-]+$/D` and must not start with `minecraft:`. Otherwise `InvalidArgumentException("Invalid custom identifier '<id>'; use lowercase namespace:name with your own namespace.")` |

### Factory additions

| Signature | Behavior |
| --- | --- |
| `CustomiesItemFactory::assertCanRegister(string $identifier, int $networkId): void` (marked `@internal`) | Guard and identifier checks. `InvalidArgumentException("Item '<id>' has network ID <n> outside the signed 16-bit registry range.")` or `"Item '<id>' conflicts with registered item '<other>' (network ID <n>). Allocate a unique type ID."` |
| `CustomiesEntityFactory::getRegisteredIdentifiers(): array` | `list<string>` of entity identifiers registered through Customies |
| `CustomiesBlockFactory::addWorkerInitHook(): void` | Returns early after the first call |

`registerBlock()`, `registerItem()`, `registerBlockItem()` and `registerEntity()` keep their 1.5 signatures. They now throw the guard, identifier and conflict exceptions above.

### The 1.6.0 command (removed in 1.7.0)

`plugin.yml` declared `/customies [status|report|inspect <namespace:name>]` with permission `customies.command.status` (default `op`). `status` printed versions and counts, `report` printed `Diagnostics::report()` as JSON, and `inspect` printed `Diagnostics::inspect()`. 1.7.0 removed the command, the permission and `Customies::onCommand()`. Use the PHP API or `tools/doctor.php` instead.

## Tools and tests

### tools/doctor.php

```bash
php tools/doctor.php /path/to/axolotl-checkout-with-vendor
```

It loads the host's Composer autoloader and the Customies sources, prints `Diagnostics::report()` as pretty JSON, and exits with:

- `0` when there are no contract errors
- `1` when there are contract errors
- `2` when the host path is missing or invalid (the usage text goes to stderr)

On Axolotl 5.51.4 at `5a1930c`:

```json
{
    "php": "8.4.16",
    "protocol": 2225,
    "minecraft": "1.26.60",
    "profile": "26.60 (development API target)",
    "contract_errors": [],
    "packages": {
        "axolotl-pm/bedrock-protocol": {
            "version": "64.0.2+bedrock-1.26.60",
            "reference": "316192185881019847caad9961d9f9cd4dfeb788"
        },
        "axolotl-pm/bedrock-data": {
            "version": "6.10.0+bedrock-1.26.60",
            "reference": "aeb5f24894f1873dde6f7b4f39490ad85ce59094"
        },
        "axolotl-pm/bedrock-block-upgrade-schema": {
            "version": "5.5.0",
            "reference": "25b40fbb4866caab71d21793ddbe9636acc1fb05"
        },
        "axolotl-pm/bedrock-item-upgrade-schema": {
            "version": "1.20.0",
            "reference": "1945fa451cfba4a0aa7b738da697f7e5687d7b45"
        }
    },
    "client_validation": "In-game rendering and prediction must be tested separately; Customies uses the host protocol.",
    "host": "Axolotl-PM 5.51.4",
    "registry_frozen": false,
    "custom_blocks": 0,
    "custom_block_states": 0,
    "custom_item_entries": 0,
    "custom_entities": 0
}
```

The exit code was 0. On Axolotl 5.51.3 the tool also exited 0 and reported `"host": "Axolotl-PM 5.51.3"`. Without an argument it printed `Usage: php tools/doctor.php /path/to/axolotl-checkout-with-vendor` and exited 2. The doctor runs outside a server, so the registries are empty. It checks the host, not your content.

### tests/protocol.php

```bash
php tests/protocol.php /path/to/axolotl-checkout-with-vendor
```

It first runs `tests/run.php`, then checks:

- `ItemRegistryPacket`, `StartGamePacket`, `ResourcePackStackPacket` and `AvailableActorIdentifiersPacket` encode, decode and re-encode byte-identically
- `getProfile(0)` is `"unverified host protocol"`
- every item and block item is sent, with signed IDs and component NBT preserved
- the join palette:
  - keeps another plugin's incoming entry
  - merges custom blocks once and in runtime order
  - is not duplicated by a second listener pass
  - is rebuilt when a same-size incoming palette changes
- unrelated experiments are kept, and the join and resource-stack experiments agree
- invalid identifiers are rejected before the factory closure runs
- a duplicate item ID, an out-of-range ID, an item component with a `null` value and a block component with a `null` value leave no registry entry and no parser alias
- entity registration does not mutate an already-cached NBT root, and the new actor is encoded
- `Diagnostics::inspect()`/`report()` work, and a late registration throws an error that mentions a restart

The last line printed is `Protocol integration passed: 2225 / 1.26.60`. It passed on Axolotl 5.51.3 and 5.51.4.

### tests/run.php additions

- A state named `'0'` serializes and deserializes by its string name.
- After warming the translator cache for every `VanillaBlocks` state and inserting a block, every cached network ID equals a fresh dictionary lookup. The fixture must actually move at least one ID.

### Compatibility workflow

[`.github/workflows/compatibility.yml`](https://github.com/HydroGames-dev/Customies-lotl/blob/5a1930c38e18c5382e7ab3e506df643288c99940/.github/workflows/compatibility.yml) runs on pushes and pull requests that touch `src/`, `tests/`, `tools/`, `plugin.yml` or the Showcase sources. It uses PHP 8.4 and this matrix:

| Name | Axolotl commit | BedrockProtocol override |
| --- | --- | --- |
| `stable-lock` | `c96300392ade9fb4ed423c2662815be7e79c45a3` | none (lockfile) |
| `stable-protocol-head` | `c963003…` | `dev-master#da83718c6e329de77dc4b9d654839bf5460dd6f8` |
| `preview-lock` | `3bf5c010a1c05790b2ba64d12832102b62822b1f` | none |
| `preview-protocol-head` | `3bf5c01…` | `dev-bedrock-1.26.60#f9d8b40da3940cef8242b0da34ba41fe49ea7364` |

Each job checks out the host, runs `composer install --no-dev`, applies the protocol override if there is one, and runs `php tools/doctor.php .compat/host`, `php tests/protocol.php .compat/host` and `php examples/CustomiesShowcase/tests/guide.php .compat/host`.

## Worked examples

The script `diagnostics.php` was run as `php diagnostics.php CUSTOMIES_CHECKOUT HOST`, with the same `show()` helper as on the [pre-1.6 page](wiki-before-1-6.html#worked-examples). It ran at `5a1930c` and at `feat/ai-made` on Axolotl 5.51.4.

### Profiles and contracts

```php
show('profile(2225)', RuntimeCompatibility::getProfile(2225));
show('profile(2193)', RuntimeCompatibility::getProfile(2193));
show('contract errors', RuntimeCompatibility::getContractErrors());
```

```text
profile(2225)                      26.60 (development API target)
profile(2193)                      26.50 (stable API target)
contract errors                    []
```

On `feat/ai-made` the first two lines are `26.60 (stable API target)` and `unverified host protocol`.

### Stale network IDs

```php
$translator = TypeConverter::getInstance()->getBlockTranslator();
$before = [];
foreach(VanillaBlocks::getAll() as $name => $block){ $before[$name] = $translator->internalIdToNetworkId($block->getStateId()); }

final class Beacon extends TraitBlock {
	public function __construct(int $id){
		BlockPresets::connections($this);
		parent::__construct(new BlockIdentifier($id), 'Beacon', new BlockTypeInfo(BlockBreakInfo::instant()));
	}
}
$blockId = BlockTypeIds::newId();
CustomiesBlockFactory::getInstance()->registerBlock(static fn() => new Beacon($blockId), 'docs:beacon');
$moved = array_filter(VanillaBlocks::getAll(), static fn($b, $name) => $translator->internalIdToNetworkId($b->getStateId()) !== $before[$name], ARRAY_FILTER_USE_BOTH);
show('vanilla blocks whose ID moved', count($moved) . ' of ' . count($before));
$name = array_key_first($moved);
show("e.g. $name before/after", [$before[$name], $translator->internalIdToNetworkId($moved[$name]->getStateId())]);
```

```text
vanilla blocks whose ID moved      481 of 849
e.g. AIR before/after              [18894,18910]
```

Registering `docs:beacon` inserted 16 states (four Boolean connection states). In FNV-1 order they come before many vanilla names, so 481 of the 849 `VanillaBlocks` states got new network IDs. Air moved from 18894 to 18910, which is exactly 16. With 1.6.0 the translator returns the new IDs.

A second script, `cache.php`, compares every cached ID with a fresh dictionary lookup, the same check as `tests/run.php`. At `d608a29` it printed `stale cached vanilla network IDs   481 of 849`. At `5a1930c` and `feat/ai-made` it printed `0 of 849`.

### Report and inspect

The script registers the item from `tests/protocol.php`. It is an anonymous `Item` with `ItemComponentsTrait` and `ItemPresets::basic()`:

```php
$itemId = ItemTypeIds::newId();
CustomiesItemFactory::getInstance()->registerItem(static function() use ($itemId): Item {
	$item = new class(new ItemIdentifier($itemId), 'Network item') extends Item implements ItemComponents { use ItemComponentsTrait; };
	ItemPresets::basic($item, 'test_texture', 'Network item');
	return $item;
}, 'docs:network_item');

$report = Diagnostics::report();
foreach(['protocol', 'profile', 'registry_frozen', 'custom_blocks', 'custom_block_states', 'custom_item_entries', 'custom_entities'] as $key){ show("report[$key]", $report[$key]); }
show('inspect(docs:beacon)', Diagnostics::inspect('docs:beacon'));
show('inspect(docs:network_item)', Diagnostics::inspect('docs:network_item'));
show('sortNames', BlockPaletteBuilder::sortNames(['docs:beacon', 'minecraft:stone', 'minecraft:air']));
```

```text
report[protocol]                   2225
report[profile]                    26.60 (development API target)
report[registry_frozen]            false
report[custom_blocks]              1
report[custom_block_states]        16
report[custom_item_entries]        2
report[custom_entities]            0
inspect(docs:beacon)               {"kind":"block","identifier":"docs:beacon","class":"Beacon","states":{"minecraft:connection_north":[false,true],"minecraft:connection_south":[false,true],"minecraft:connection_west":[false,true],"minecraft:connection_east":[false,true]},"registry_nbt_bytes":476}
inspect(docs:network_item)         {"kind":"item","identifier":"docs:network_item","network_id":20328,"component_based":true,"registry_version":1,"registry_nbt_bytes":521}
sortNames                          ["minecraft:stone","docs:beacon","minecraft:air"]
```

`custom_item_entries` is 2: the block item of `docs:beacon` and `docs:network_item`. The numeric item ID depends on how many IDs the host has already allocated.

### Validation and the freeze

```php
foreach(['minecraft:reserved', 'MissingNamespace', 'docs:Upper'] as $bad){
	try { RegistrationGuard::validateIdentifier($bad); }
	catch(InvalidArgumentException $e){ show("validate($bad)", $e->getMessage()); }
}
try { CustomiesItemFactory::getInstance()->assertCanRegister('docs:overflow', 32768); }
catch(InvalidArgumentException $e){ show('assertCanRegister(32768)', $e->getMessage()); }

RegistrationGuard::freeze();
try { CustomiesBlockFactory::getInstance()->registerBlock(static fn() => throw new RuntimeException('not called'), 'docs:late'); }
catch(LogicException $e){ show('late registerBlock', $e->getMessage()); }
show('report[registry_frozen]', Diagnostics::report()['registry_frozen']);
```

```text
validate(minecraft:reserved)       Invalid custom identifier 'minecraft:reserved'; use lowercase namespace:name with your own namespace.
validate(MissingNamespace)         Invalid custom identifier 'MissingNamespace'; use lowercase namespace:name with your own namespace.
validate(docs:Upper)               Invalid custom identifier 'docs:Upper'; use lowercase namespace:name with your own namespace.
assertCanRegister(32768)           Item 'docs:overflow' has network ID 32768 outside the signed 16-bit registry range.
late registerBlock                 Cannot register 'docs:late' after Customies startup. Register in onLoad()/onEnable() and restart the server.
report[registry_frozen]            true
```

The factory closure passed to the late `registerBlock()` throws `RuntimeException('not called')`. The output shows the guard's `LogicException` instead, so the closure was never called. In a server, Customies calls `freeze()` itself. The script calls it directly to show the effect.

## Upgrade notes

- Register blocks, items and entities in `onLoad()` or `onEnable()`. Registering from a delayed task, a command or an event after startup now throws. Restart the server after changing definitions; there is no hot reload.
- Use your own lowercase namespace. `minecraft:` identifiers and uppercase letters are rejected.
- Item type IDs must fit in a signed 16-bit range.
- If another plugin changes `StartGamePacket::$blockPalette`, its entries now survive. A custom entry with the same name replaces it.
- If Customies fails to load with "Customies cannot use this host registry API", the host and Customies versions do not match. Update both together.
- Plugins that cached `BlockTranslator` results themselves before Customies registered blocks must not keep using those values.

## Limits and what was not verified

- No Bedrock client was connected. Packet tests round-trip through the host codec only.
- The compatibility matrix hosts (`c963003`, `3bf5c01` and the two protocol heads) were not rebuilt locally. All commands on this page ran against Axolotl 5.51.3 and 5.51.4 (protocol 2225). A 26.50 host (protocol 2193) was not available, so the `26.50 (stable API target)` profile was only checked as a return value.
- The `/customies` command needs a running server and was not exercised. Its code is quoted from the source.
- The server smoke checks in `docs/changes-1.6.0.md` were not repeated. These were packaged plugins on 26.50 and 26.60 fixtures, 73 blocks, 3210 variants and 139 item entries.
- The guard closes registration but does not undo a registration that fails in code outside Customies after publishing.
