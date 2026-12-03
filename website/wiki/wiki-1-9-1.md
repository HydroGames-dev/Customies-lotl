<!-- title: 1.9.1: Login registries and restarts | description: How Customies 1.9.1 keeps custom items in inventories across restarts: login item-registry repair, name-only block items, earlier registration and the identifier fingerprint. -->
Customies 1.9.1 (2026-11-05, commits `64bf335` and `ebdfb57`) fixes four gaps that could make
custom items disappear from inventories after a server restart, and adds the evidence and tests
needed to check a server. It changes no public signatures; it adds one class,
`network\ItemRegistryBuilder`, one diagnostics field and new checks inside existing methods.

## Summary

| Problem in 1.9.0 | Change in 1.9.1 | Where |
| --- | --- | --- |
| An `ItemRegistryPacket` built before Customies registered its items (an early or cached snapshot) reached the client without the custom entries | The packet listener merges the current custom entries into every outgoing `ItemRegistryPacket`, replacing the packet object instead of changing it | `CustomiesListener`, `network\ItemRegistryBuilder` |
| A snapshot whose numeric IDs clash with Customies entries could not be sent safely | The login that would receive it is cancelled and the player is disconnected with a message; the server keeps running (`ebdfb57`) | `CustomiesListener` |
| A saved custom block item with only its name (no `Block` tag) failed with `No deserializer found` and was replaced by air | A name-only item deserializer is registered for every custom block item, and the block-to-item name map is filled in both directions | `CustomiesItemFactory::registerBlockItem()` |
| Registering an identifier that already had a parser alias failed half-way and left a saved-item deserializer behind | The alias is checked before any global registry is changed | `CustomiesItemFactory::assertCanRegister()` |
| Content registered in `onEnable()` was not known yet when other plugins read inventories | The Showcase (1.4.3) and generated plugins register in `onLoad()`; the guide says the same for your plugins | `ShowcasePlugin`, docs |
| No way to compare which content two starts registered | A `Registry ready` log line with counts and a SHA-256 fingerprint of the sorted identifiers; the same value in `Diagnostics::report()` | `Customies`, `util\Diagnostics` |

The reported symptom was occupied custom slots showing as empty after a restart. The report did not
name the inventory plugin or its saved-data format, so the exact production trigger was never
confirmed. The fixes close each gap that can produce the symptom; the
[restart investigation](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/docs/restart-persistence.md)
records the reasoning.

## What changed and why

### Login item registry repair

The client learns every item's string ID and numeric ID from `ItemRegistryPacket` at login. Customies
adds its entries to the host's `ItemTypeDictionary` when an item is registered, so packets built
after registration already contain them. A packet built earlier, for example one copied or cached
by another plugin while plugins were loading, does not. A client that receives it cannot decode
custom items in inventory packets, and its slots look empty.

`CustomiesListener::onDataPacketSend()` now handles `ItemRegistryPacket` as well as
`StartGamePacket` and `ResourcePackStackPacket`:

1. It reads the packet's entries (`$source`) and the current custom entries
   (`CustomiesItemFactory::getItemTableEntries()`).
2. If either list differs from the last call, it rebuilds the merged list with
   `ItemRegistryBuilder::build($source, $custom)` and caches the inputs and the result.
3. If the packet's entries already equal the merged list, the packet is left alone.
4. Otherwise it creates a new packet with `ItemRegistryPacket::create($merged)`, copies
   `senderSubId` and `recipientSubId` from the original (split-screen subclients), puts the new
   packet at the same index and calls `$event->setPackets()`.

The original packet object is never changed. A cached packet can be shared by many sessions, and
changing it in place would change what every later login receives.

The handler has `@priority HIGHEST`, so it runs after plugins at lower priorities that might replace
the packet list.

`ItemRegistryBuilder::build()` keys every entry by its string ID, base entries first and custom
entries second, so a custom entry replaces a stale entry with the same name (for example one left
from an earlier registration with another numeric ID). Entries that Customies does not own are kept.
It then checks that no numeric ID is used by two names. Running the merge again on its own output
gives the same list, so a packet that passes through twice does not get duplicate definitions.

### Conflicting snapshots cancel the login (ebdfb57)

When a snapshot contains a foreign entry whose numeric ID equals a custom entry's ID, there is no
correct registry to send. In `64bf335` the `UnexpectedValueException` from `build()` escaped into the
server's event loop. `ebdfb57` catches it, cancels the event and disconnects each target session:

```php
}catch(\UnexpectedValueException $e){
	// A malformed plugin snapshot must not crash the server's event loop.
	$event->cancel();
	foreach($event->getTargets() as $target){
		$target->disconnect($e->getMessage(), 'Custom item registry conflict. Please contact the server administrator.');
	}
	return;
}
```

The first argument is the reason the host logs; the second is the text the player sees. The cached
merge is not updated, so the next login is checked again.

### Name-only block items

PocketMine stores a block item as its name, meta, a `Block` tag with the block state, and optional
NBT. Some inventory plugins keep only the name. In 1.9.0 a custom block item had no deserializer for
the bare name, so `SavedItemData('demo:block')` threw
`UnsupportedItemTypeException: No deserializer found for ID demo:block` and
`Item::safeNbtDeserialize()` turned the stack into air.

`registerBlockItem()` now maps the identifier to the block's default item:

```php
// Some plugin inventories retain only Name/meta/NBT instead of a Block tag.
// Native full block-state data still goes through the block deserializer.
GlobalItemDataHandlers::getDeserializer()->map($identifier, static fn() => $block->asItem());
```

Full data with a `Block` tag still goes through the block-state deserializer, so the saved state is
kept. A name-only item comes back in the block's default state.

It also fills `BlockItemIdMap::$blockToItemId` (by reflection) as well as `$itemToBlockId`, so
`lookupItemId('demo:block')` and `lookupBlockId('demo:block')` both return the identifier.
`RuntimeCompatibility::getContractErrors()` now checks that both properties exist on the host.

### Parser alias check

`registerItem()` used to map the serializer and deserializer first and register the
`StringToItemParser` alias last. If the alias already existed (two content plugins with the same
identifier, or a plugin that registers the alias itself), the alias call threw after the deserializer
was published. A plugin that caught the exception kept running with half a registration.

`assertCanRegister()`, which runs before anything global changes, now rejects the identifier first:

```php
if(StringToItemParser::getInstance()->parse($identifier) !== null){
	throw new InvalidArgumentException("Item '$identifier' already has a parser alias. Check duplicate content plugins before registering it.");
}
```

Block registration calls `assertCanRegister()` through `registerBlockItem()`, so it gets the same check.

### Register content in onLoad()

PocketMine calls every plugin's `onLoad()` before any `onEnable()`, and loads worlds between the two
phases. Content registered in `onEnable()` is missing when a world, or a plugin that enables earlier,
reads an inventory that contains it. Showcase 1.4.3 moves registration to `onLoad()` and keeps event
listeners in `onEnable()`; the authoring and migration tools generate the same split.

```php
public function onLoad(): void {
	$this->saveDefaultConfig();
	foreach(ShowcaseBlock::PLAYABLE as $specimen){ $this->registerBlock($specimen, $specimen); }
	// ... items and laboratory specimens ...
}

protected function onEnable(): void {
	$this->getServer()->getPluginManager()->registerEvents($this,$this);
	// ...
}
```

Source: [`ShowcasePlugin.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/examples/CustomiesShowcase/src/ShowcasePlugin.php).
Registration stays open until the first server tick (see below), so `onEnable()` still works for
content that no saved inventory or world refers to, but `onLoad()` is the safe default.

### Startup log and identifier fingerprint

Customies freezes registration in a task scheduled with a 0-tick delay, which runs on the first tick
after startup. 1.9.1 logs a summary at the same point:

```text
Registry ready: <blocks> blocks, <item entries> item entries; identifiers <64 hex characters>
```

With Showcase 1.5.0 or later and the restart test's probe plugin installed, the probe expects 75
blocks and 143 item entries. The numbers come from `Diagnostics::report()`: `custom_blocks` is the number of registered custom
blocks and `custom_item_entries` the number of item table entries, which includes block items.
`identifier_fingerprint` is

```php
hash('sha256', json_encode($identifiers, JSON_THROW_ON_ERROR))
```

where `$identifiers` is the list of item table string IDs sorted with `SORT_STRING`. It leaves out
numeric IDs, so a different registration order or type-ID allocation gives the same fingerprint, and
it covers only identifiers: two starts with the same fingerprint can still differ in components or
resource packs.

## How it works

### Startup order

| Phase | What runs | Customies state |
| --- | --- | --- |
| Plugin load | Each plugin's `onLoad()`; content plugins register blocks and items | Registration open |
| World load | Default worlds are loaded and their chunks may be read (after `load: STARTUP` plugins enable, before the default `load: POSTWORLD` plugins enable) | Content registered in `onLoad()` is known |
| Plugin enable | Each plugin's `onEnable()`; `Customies::onEnable()` registers `CustomiesListener` and schedules the 0-tick task | Registration still open |
| First tick | `addWorkerInitHook()`, `RegistrationGuard::freeze()`, `Registry ready` log | Registration closed; later calls throw |
| Login | `StartGamePacket`, `ItemRegistryPacket`, inventories | Listener rewrites the palette, experiments and item registry |

The comment in [`src/Customies.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/src/Customies.php)
above the 0-tick task still says plugins should register "in onEnable()"; the guide and this release
recommend `onLoad()`.

### From registration to the client

1. `registerItem()` or `registerBlock()` validates the identifier and numeric ID
   (`assertCanRegister()`), then maps the serializer, deserializer and parser alias, and adds an
   `ItemTypeEntry` to the host's item type dictionary and to `CustomiesItemFactory`'s item table.
2. For a block, `registerBlockItem()` additionally maps the name-only deserializer and both
   `BlockItemIdMap` directions.
3. When a packet batch is sent, `DataPacketSendEvent` reaches `CustomiesListener`. An
   `ItemRegistryPacket` in the batch is compared with the merged list and replaced if it differs.
4. The client decodes inventory and creative packets using the numeric IDs it received.
5. On the next start, numeric IDs can differ (they come from `ItemTypeIds::newId()` and
   `BlockTypeIds::newId()`). Saved items use string names, so they load as long as the same
   identifiers are registered before the inventory is read.

## API reference

All signatures are from `feat/ai-made`; none of them changed after 1.9.1 on that branch.

### network\ItemRegistryBuilder (new)

[`src/network/ItemRegistryBuilder.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/src/network/ItemRegistryBuilder.php),
`final class`.

```php
/**
 * @param list<ItemTypeEntry> $base
 * @param list<ItemTypeEntry> $custom
 * @return list<ItemTypeEntry>
 */
public static function build(array $base, array $custom): array
```

| Parameter | Meaning |
| --- | --- |
| `$base` | Entries of the packet being sent (vanilla, other plugins, possibly stale custom entries) |
| `$custom` | Customies entries, from `CustomiesItemFactory::getItemTableEntries()` |

Returns the union keyed by string ID, in first-seen order, where a later entry with the same string ID
replaces the earlier one. Throws `\UnexpectedValueException` when two different string IDs share a
numeric ID:

```text
Item registry ID <id> conflicts between '<first name>' and '<second name>'. Check content plugin registration; the login registry cannot be sent safely.
```

It does not change the host's runtime IDs and does not touch the packet.

### CustomiesListener (changed)

```php
/** @priority HIGHEST */
public function onDataPacketSend(DataPacketSendEvent $event): void
```

New behavior for `ItemRegistryPacket`, as described above: merge, replace the packet object when the
entries differ, keep `senderSubId` and `recipientSubId`, cancel and disconnect on a numeric ID
conflict. The merged list is cached and rebuilt only when the incoming entries or the custom entries
change. `StartGamePacket` and `ResourcePackStackPacket` handling is unchanged.

### item\CustomiesItemFactory (changed)

| Method | Signature | 1.9.1 change |
| --- | --- | --- |
| `assertCanRegister` | `public function assertCanRegister(string $identifier, int $networkId): void` | Marked `@internal`. Now throws `InvalidArgumentException` "Item '<id>' already has a parser alias. Check duplicate content plugins before registering it." before any registry changes. Other checks: registration open, identifier format, network ID in -32768..32767, no clash with the item type dictionary |
| `registerItem` | `public function registerItem(Closure $itemFunc, string $identifier, CreativeInventoryInfo $creativeInfo = new CreativeInventoryInfo(CreativeInventoryInfo::CATEGORY_EQUIPMENT)): void` | Fails before publishing anything when the alias exists |
| `registerBlockItem` | `public function registerBlockItem(string $identifier, Block $block): void` | Maps a name-only deserializer returning `$block->asItem()`; adds `blockToItemId` next to `itemToBlockId` in `BlockItemIdMap` |
| `getItemTableEntries` | `public function getItemTableEntries(): array` | Unchanged; returns `list<ItemTypeEntry>` and is used for the merge and the fingerprint |

### util\Diagnostics (changed)

```php
public static function report(): array
```

Adds `identifier_fingerprint` (string, 64 hex characters). Other keys: everything from
`RuntimeCompatibility::describe()`, plus `host`, `registry_frozen`, `custom_blocks`,
`custom_block_states`, `custom_item_entries` and `custom_entities`. `tools/doctor.php` prints this
array. On `feat/waterdog-proxy` (unreleased) the report also gains `network_fingerprint`,
`network_only_blocks` and `network_only_items`; see [WaterdogPE proxy](wiki-proxy.html).

### network\RuntimeCompatibility (changed)

`getContractErrors(): array` now requires the private properties `itemToBlockId` and `blockToItemId`
on `pocketmine\data\bedrock\item\BlockItemIdMap`. A host without them makes
`assertCompatible()` throw at startup instead of failing later.

### Customies (changed)

The 0-tick task logs `Registry ready: {custom_blocks} blocks, {custom_item_entries} item entries; identifiers {identifier_fingerprint}`
through the plugin logger. No command was added.

## Tools and tests

| Command | What it checks |
| --- | --- |
| `php tests/restarts.php /path/to/host` | 16 fresh PHP processes against one saved inventory (details below) |
| `python3 tests/restart-server.py /path/to/host --php php --cycles 12` | Real server restarts with the Showcase and a probe plugin; starts PocketMine on port 19265 |

### tests/restarts.php and tests/restart-fixture.php

[`tests/restarts.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/tests/restarts.php)
starts [`tests/restart-fixture.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/tests/restart-fixture.php)
16 times with `proc_open()`, each as a new PHP process, so no singleton, serializer or cache survives
between passes. All passes share a temporary directory
(`sys_get_temp_dir()/customies-restarts-<16 hex>`) holding `inventory.nbt` and `ids.json`; both files
and the directory are removed at the end.

Each pass:

- takes an `ItemRegistryPacket` snapshot before registering anything, with subclient IDs 1 and 2;
- burns `cycle * 3` item and block type IDs and reverses the registration order on odd cycles, then
  checks that the runtime IDs differ from the previous pass;
- registers two items and a block with a cardinal placement trait;
- on the first pass writes an inventory with sparse slots, counts, names, lore, nested typed tags and
  a placed block state; on later passes reads it back and checks every value;
- checks the name-only `SavedItemData` fallback, the inventory and registry packet codecs, the merge of
  the early snapshot (subclient IDs kept, foreign entries kept, stale definitions replaced, same-size
  cache invalidation, no duplicates), a conflicting snapshot (`build()` throws; the event is cancelled
  and the packet is untouched) and that a failed alias registration leaves no deserializer behind.

Output on success:

```text
Restart regression passed: 16 fresh processes; changed type IDs/order; saved slots/NBT/states, block-item fallback, stale registry packets and wire inventory round trips.
```

A missing or wrong host path throws `InvalidArgumentException: Usage: php tests/restarts.php /path/to/host`.
A failing pass throws `RuntimeException` with that pass's output. The test passed on Axolotl 5.51.3,
5.51.4 (dev), 5.52.0 and the `bedrock-1.26.70` branch for this page.

### tests/restart-server.py

[`tests/restart-server.py`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/tests/restart-server.py)
builds the library and Showcase PHARs (`examples/CustomiesShowcase/tools/build.php`) and a probe PHAR,
then starts a real server `--cycles` times against one isolated data directory
(`customies-server-restarts-*` in the system temp directory, kept for review). The probe places a
chest with custom items and a custom block, writes a synthetic player's inventory through
`DatFilePlayerDataProvider`, sends a stale registry through a real `DataPacketSendEvent`, and checks
the counts and that the fingerprint does not change between cycles. Each cycle must exit with status
0, print `RESTART PASS <cycle>:`, and contain neither `CRITICAL` nor `item will be replaced by AIR`.

It writes `server-port=19265` into `server.properties` and has no option to change it. The full
option list is on [Tools and tests](wiki-tools.html). It was not run for this page because it starts
PocketMine servers.

Later changes: 1.10.0 raised the expected Showcase counts from 142 items / 74 blocks to 143 / 75.
1.11.0 split the probe into `tests/restart-probe/` (one class per file), added `--hashed-ids` and an
async worker check; see [1.11.0](wiki-1-11.html).

## Worked example

The script below was run with PHP 8.4 against Axolotl 5.51.4 (dev, protocol 2225) and the
`feat/ai-made` sources, outside a server. A shared bootstrap loads the host's Composer autoloader and
the Customies `src/` directory, and `show()` prints a label and a JSON value.

```php
// A plugin that copies the item registry before content is registered (an "early snapshot").
$early = ItemRegistryPacket::create(TypeConverter::getInstance()->getItemTypeDictionary()->getEntries());
$early->senderSubId = 0; $early->recipientSubId = 1;

// Content registration, as a content plugin does in onLoad().
$wandId = ItemTypeIds::newId();
CustomiesItemFactory::getInstance()->registerItem(static fn() => new Item(new ItemIdentifier($wandId), 'Demo wand'), 'demo:wand');
$blockId = BlockTypeIds::newId();
CustomiesBlockFactory::getInstance()->registerBlock(static fn() => new Opaque(new BlockIdentifier($blockId), 'Demo block', new BlockTypeInfo(BlockBreakInfo::instant())), 'demo:block');

// 1. The listener repairs the early snapshot without touching it.
$listener = new CustomiesListener();
$event = new DataPacketSendEvent([], [$early]);
$listener->onDataPacketSend($event);
$sent = $event->getPackets()[0];
show('early snapshot entries / sent entries', [count($early->getEntries()), count($sent->getEntries())]);
show('sent packet is a new object', $sent !== $early);
show('subclient routing kept', [$sent->senderSubId, $sent->recipientSubId]);
$names = array_map(static fn(ItemTypeEntry $e) => $e->getStringId(), $sent->getEntries());
show('sent packet contains', array_values(array_intersect($names, ['demo:wand', 'demo:block'])));

// 2. ItemRegistryBuilder::build(): later entries win by string ID, foreign entries stay.
$nbt = new CacheableNbt(CompoundTag::create());
$foreign = new ItemTypeEntry('other:gem', -30000, false, 0, $nbt);
$stale = new ItemTypeEntry('demo:wand', 30000, false, 0, $nbt);
$merged = ItemRegistryBuilder::build([$foreign, $stale], CustomiesItemFactory::getInstance()->getItemTableEntries());
show('build(): merged string => numeric IDs', array_combine(array_map(static fn($e) => $e->getStringId(), $merged), array_map(static fn($e) => $e->getNumericId(), $merged)));
try{
	ItemRegistryBuilder::build([new ItemTypeEntry('other:clash', $wandId, false, 0, $nbt)], CustomiesItemFactory::getInstance()->getItemTableEntries());
}catch(UnexpectedValueException $e){
	show('build() conflict', $e->getMessage());
}

// 3. A conflicting snapshot cancels the send instead of throwing into the event loop.
$conflict = new DataPacketSendEvent([], [ItemRegistryPacket::create([new ItemTypeEntry('other:clash', $wandId, false, 0, $nbt)])]);
$listener->onDataPacketSend($conflict);
show('conflicting snapshot: event cancelled', $conflict->isCancelled());

// 4. Name-only saved block item (no Block tag) and both block/item map directions.
$item = GlobalItemDataHandlers::getDeserializer()->deserializeType(new SavedItemData('demo:block'));
show('SavedItemData("demo:block") gives block', $item->getBlock()->getName());
show('BlockItemIdMap item->block / block->item', [BlockItemIdMap::getInstance()->lookupBlockId('demo:block'), BlockItemIdMap::getInstance()->lookupItemId('demo:block')]);

// 5. A parser alias that already exists is rejected before anything is published.
StringToItemParser::getInstance()->register('demo:taken', static fn() => VanillaItems::STICK());
try{
	CustomiesItemFactory::getInstance()->registerItem(static fn() => new Item(new ItemIdentifier(ItemTypeIds::newId()), 'Taken'), 'demo:taken');
}catch(InvalidArgumentException $e){
	show('alias conflict', $e->getMessage());
}
show('deserializer left behind for demo:taken', GlobalItemDataHandlers::getDeserializer()->getDeserializerForId('demo:taken') !== null);

// 6. Counts and identifier fingerprint.
$report = Diagnostics::report();
show('custom_blocks / custom_item_entries', [$report['custom_blocks'], $report['custom_item_entries']]);
show('identifier_fingerprint', $report['identifier_fingerprint']);
$ids = array_map(static fn($e) => $e->getStringId(), CustomiesItemFactory::getInstance()->getItemTableEntries());
sort($ids, SORT_STRING);
show('sha256(json_encode(sorted identifiers))', hash('sha256', json_encode($ids, JSON_THROW_ON_ERROR)));
```

Output:

```text
early snapshot entries / sent entries        [2081,2083]
sent packet is a new object                  true
subclient routing kept                       [0,1]
sent packet contains                         ["demo:wand","demo:block"]
build(): merged string => numeric IDs        {"other:gem":-30000,"demo:wand":20328,"demo:block":10877}
build() conflict                             Item registry ID 20328 conflicts between 'other:clash' and 'demo:wand'. Check content plugin registration; the login registry cannot be sent safely.
conflicting snapshot: event cancelled        true
SavedItemData("demo:block") gives block      Demo block
BlockItemIdMap item->block / block->item     ["demo:block","demo:block"]
alias conflict                               Item 'demo:taken' already has a parser alias. Check duplicate content plugins before registering it.
deserializer left behind for demo:taken      false
custom_blocks / custom_item_entries          [1,2]
identifier_fingerprint                       0bab37d217f5122e804bffe3f6c4a297f5241398cecf67f9e979c86bf7d1c313
sha256(json_encode(sorted identifiers))      0bab37d217f5122e804bffe3f6c4a297f5241398cecf67f9e979c86bf7d1c313
```

Step by step:

1. The snapshot had 2081 vanilla entries. The listener sent a new packet with 2083: the wand and
   the block item were added. The original packet still has 2081 entries.
2. The stale `demo:wand` entry with ID 30000 was replaced by the registered one (20328); the
   foreign `other:gem` entry was kept. The numeric IDs come from `newId()` and depend on what was
   allocated before, so they are not stable between server versions or plugin sets.
3. A foreign name on the wand's numeric ID cannot be merged, so the send is cancelled. With no
   network sessions in the test, nobody is disconnected.
4. A bare name now loads the custom block item, and both map directions resolve.
5. The alias error appears before any mapping is made, so no deserializer is left for `demo:taken`.
6. One block and two item table entries (the wand and the block item). The fingerprint equals the
   SHA-256 of `["demo:block","demo:wand"]`.

The same steps against the 1.9.0 sources (commit `98857cd`) print:

```text
early snapshot sent with                     []
SavedItemData("demo:block")                  pocketmine\data\bedrock\item\UnsupportedItemTypeException: No deserializer found for ID demo:block
alias conflict                               InvalidArgumentException: Alias "demo:taken" is already registered
deserializer left behind for demo:taken      true
```

## Upgrading from 1.9.0

- Replace the Customies PHAR and restart. The target stays Axolotl API 5.51.0 / protocol 2225.
- Move block and item registration in your content plugins to `onLoad()`, keep listeners and
  world work in `onEnable()`, and declare `depend: [Customies-Axolotl]` in `plugin.yml`. A storage or
  GUI plugin that reads inventories with your items must depend on your content plugin.
- Allocate one `ItemTypeIds::newId()` or `BlockTypeIds::newId()` per definition and capture the
  integer in the factory closure. Keep identifiers and state names stable between restarts.
- Store inventories with `Item::nbtSerialize()` and `Item::nbtDeserialize()`. Numeric type IDs,
  network IDs and PHP `serialize()` output are not durable.
- `Item::safeNbtDeserialize()` logs a failure and returns air. An inventory plugin should keep the
  original data on failure instead of saving the empty result. Customies cannot restore items that
  another plugin already overwrote.
- Code that registered an item whose identifier another plugin had already registered as a parser
  alias now gets the new exception message, before any registry changes.

To check an affected server: keep a copy of the player and plugin data, update, restart fully, compare
the `Registry ready` counts and fingerprint between a good and a bad start, and look for earlier
startup exceptions and `item will be replaced by AIR` lines in the log.

## Limits and what was not verified

- No Bedrock client was connected. That the client renders the repaired inventories is inferred from
  the packet contents, not observed.
- The reporter's inventory plugin and logs were not available, so the original trigger is not
  confirmed. The 1.9.0 failures above are controlled reproductions of the individual gaps.
- `tests/restart-server.py` was not run for this page (it starts servers on a fixed port). The
  changelog records 12 cycles on Axolotl stable and six on 5.51.0 at release time.
- A name-only block item always comes back in the block's default state; per-stack state needs the
  full `Block` tag.
- The fingerprint compares identifier sets only. It does not cover components, textures or the
  resource pack.
