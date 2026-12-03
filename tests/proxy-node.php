<?php
declare(strict_types=1);
// One server behind a proxy, in its own process (registries are process-wide). Used by tests/proxy.php.
// Usage: php tests/proxy-node.php /path/to/host '<json spec>' /path/to/output.json
[, $root, $specJson, $output] = $argv + [null, null, null, null];
require $root . '/vendor/autoload.php';
spl_autoload_register(static function(string $class): void {
	$prefix = 'customiesdevs\\customies\\';
	if(str_starts_with($class, $prefix)){ require __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php'; }
});

use customiesdevs\customies\block\BlockPalette;
use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\block\TraitBlock;
use customiesdevs\customies\block\traits\ConnectionTrait;
use customiesdevs\customies\block\traits\PlacementDirectionTrait;
use customiesdevs\customies\CustomiesListener;
use customiesdevs\customies\item\CustomiesItemFactory;
use customiesdevs\customies\item\ItemComponents;
use customiesdevs\customies\item\ItemComponentsTrait;
use customiesdevs\customies\item\component\MaxStackSizeComponent;
use customiesdevs\customies\network\NetworkRegistry;
use customiesdevs\customies\util\Diagnostics;
use pocketmine\block\{BlockBreakInfo, BlockIdentifier, BlockTypeIds, BlockTypeInfo, Opaque};
use pocketmine\event\server\DataPacketSendEvent;
use pocketmine\item\{Item, ItemIdentifier, ItemTypeIds};
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\protocol\ItemRegistryPacket;

/** @var array{name: string, folder: ?string, hashed: bool, reverse: bool, shift: int, content: list<string>} $spec */
$spec = json_decode($specJson, true, flags: JSON_THROW_ON_ERROR);
if($spec['hashed']){ TypeConverter::setInstance(new TypeConverter(true)); }

final class ProxyItem extends Item implements ItemComponents {
	use ItemComponentsTrait;
	public function __construct(ItemIdentifier $id, string $name, int $stack){
		parent::__construct($id, $name);
		$this->addComponent(new MaxStackSizeComponent($stack));
	}
}
final class ProxyConnectionBlock extends TraitBlock {
	public function __construct(int $id){
		$this->addTrait(ConnectionTrait::cardinal());
		parent::__construct(new BlockIdentifier($id), 'Proxy lamp', new BlockTypeInfo(BlockBreakInfo::instant()));
	}
}
final class ProxyDirectionBlock extends TraitBlock {
	public function __construct(int $id){
		$this->addTrait(PlacementDirectionTrait::cardinal());
		parent::__construct(new BlockIdentifier($id), 'Proxy tile', new BlockTypeInfo(BlockBreakInfo::instant()));
	}
}

// Other plugins that add items or blocks first move PocketMine's type IDs.
for($i = 0; $i < $spec['shift']; ++$i){ ItemTypeIds::newId(); BlockTypeIds::newId(); }

$items = CustomiesItemFactory::getInstance();
$blocks = CustomiesBlockFactory::getInstance();
$content = [
	// Two identifiers with the same preferred network ID slot (11840).
	'proxy:item_1' => static fn() => $items->registerItem(static fn() => new Item(new ItemIdentifier(ItemTypeIds::newId()), 'Item 1'), 'proxy:item_1'),
	'proxy:item_360' => static fn() => $items->registerItem(static fn() => new Item(new ItemIdentifier(ItemTypeIds::newId()), 'Item 360'), 'proxy:item_360'),
	'proxy:wand' => static fn() => $items->registerItem(static fn() => new ProxyItem(new ItemIdentifier(ItemTypeIds::newId()), 'Wand', 1), 'proxy:wand'),
	// The same identifier with a different definition, as a misconfigured server would send it.
	'proxy:wand@16' => static fn() => $items->registerItem(static fn() => new ProxyItem(new ItemIdentifier(ItemTypeIds::newId()), 'Wand', 16), 'proxy:wand'),
	'proxy:lamp' => static function() use ($blocks): void { $id = BlockTypeIds::newId(); $blocks->registerBlock(static fn() => new ProxyConnectionBlock($id), 'proxy:lamp'); },
	'proxy:pillar' => static function() use ($blocks): void { $id = BlockTypeIds::newId(); $blocks->registerBlock(static fn() => new Opaque(new BlockIdentifier($id), 'Pillar', new BlockTypeInfo(BlockBreakInfo::instant())), 'proxy:pillar'); },
	// Content only one server registers.
	'proxy:a_tile' => static function() use ($blocks): void { $id = BlockTypeIds::newId(); $blocks->registerBlock(static fn() => new ProxyDirectionBlock($id), 'proxy:a_tile'); },
	'proxy:a_gem' => static fn() => $items->registerItem(static fn() => new ProxyItem(new ItemIdentifier(ItemTypeIds::newId()), 'Gem', 8), 'proxy:a_gem'),
	'proxy:b_rune' => static fn() => $items->registerItem(static fn() => new Item(new ItemIdentifier(ItemTypeIds::newId()), 'Rune'), 'proxy:b_rune'),
	'proxy:b_slab' => static function() use ($blocks): void { $id = BlockTypeIds::newId(); $blocks->registerBlock(static fn() => new Opaque(new BlockIdentifier($id), 'Slab', new BlockTypeInfo(BlockBreakInfo::instant())), 'proxy:b_slab'); },
];
$order = $spec['reverse'] ? array_reverse($spec['content']) : $spec['content'];
foreach($order as $key){ ($content[$key])(); }

$warnings = [];
$summary = NetworkRegistry::sync($spec['folder'], $spec['name'], static function(string $message) use (&$warnings): void { $warnings[] = $message; });

// What a client receives: the item registry as the listener rewrites it and the custom block definitions.
$listener = new CustomiesListener();
$event = new DataPacketSendEvent([], [ItemRegistryPacket::create(TypeConverter::getInstance()->getItemTypeDictionary()->getEntries())]);
$listener->onDataPacketSend($event);
$sentItems = [];
foreach($event->getPackets()[0]->getEntries() as $entry){
	if(str_starts_with($entry->getStringId(), 'proxy:')){ $sentItems[$entry->getStringId()] = [$entry->getNumericId(), base64_encode($entry->getComponentNbt()->getEncodedNbt())]; }
}
ksort($sentItems);
$sentBlocks = [];
foreach($blocks->getBlockPaletteEntries() as $entry){ $sentBlocks[$entry->getName()] = base64_encode($entry->getStates()->getEncodedNbt()); }
ksort($sentBlocks);
// Every state's network ID, vanilla included: in offset mode custom blocks move vanilla IDs.
$palette = [];
foreach(BlockPalette::getInstance()->getStates() as $networkId => $state){ $palette[] = $networkId . '=' . $state->getStateName() . $state->getRawStateProperties(); }
$custom = [];
foreach(BlockPalette::getInstance()->getStates() as $networkId => $state){
	if(str_starts_with($state->getStateName(), 'proxy:')){ $custom[$state->getStateName() . bin2hex($state->getRawStateProperties())] = $networkId; }
}
ksort($custom);
$networkOnly = ['blocks' => [], 'items' => []];
foreach($sentBlocks as $name => $_){ if($blocks->isNetworkOnly($name)){ $networkOnly['blocks'][] = $name; } }
foreach($sentItems as $name => $_){ if($items->isNetworkOnly($name)){ $networkOnly['items'][] = $name; } }
$typeIds = [];
foreach($sentItems as $name => $_){ if(!$items->isNetworkOnly($name)){ $typeIds[$name] = $items->get($name)->getTypeId(); } }

file_put_contents($output, json_encode([
	'summary' => $summary,
	'warnings' => $warnings,
	'items' => $sentItems,
	'blocks' => $sentBlocks,
	'palette' => hash('sha256', implode("\n", $palette)),
	'custom_states' => $custom,
	'network_only' => $networkOnly,
	'inspect' => array_combine(array_keys($sentBlocks), array_map(static fn(string $name): array => Diagnostics::inspect($name), array_keys($sentBlocks))),
	'type_ids' => $typeIds,
	'hashed' => BlockPalette::usesHashedNetworkIds()
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
