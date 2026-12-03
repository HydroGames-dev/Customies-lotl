<?php
declare(strict_types=1);
// For every client protocol the host accepts, checks what tools/inspect.php reports against expectations worked out
// here independently of ProtocolAdapter: packet order, where custom items travel, the collision form of each example
// block, palette order against that version's own palette file, runtime IDs (offsets or client hashes) and item
// stack round trips. Single-version hosts have one protocol.
// Usage: php -d memory_limit=2G tests/protocols.php /path/to/host [--hashed]
require dirname(__DIR__) . '/tools/bootstrap.php';
require dirname(__DIR__) . '/tools/Inspector.php';
['options' => $options] = multiVersionBootstrap($argv, 'php tests/protocols.php /path/to/host [--hashed]');

use customiesdevs\customies\block\BlockPalette;
use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\item\CustomiesItemFactory;
use customiesdevs\customies\item\ItemComponents;
use customiesdevs\customies\network\BedrockVersion;
use customiesdevs\customies\network\ProtocolRegistry;
use customiesdevs\multiversion\{ClientForms, Content, Shapes, TerraceRamp};
use pocketmine\data\bedrock\BedrockDataFiles;
use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\nbt\LittleEndianNbtSerializer;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\TreeRoot;
use pocketmine\network\mcpe\convert\{BlockStateDictionary, BlockStateDictionaryEntry, BlockTranslator};
use pocketmine\network\mcpe\protocol\ProtocolInfo;
use pocketmine\utils\{Binary, Filesystem};
use pocketmine\world\format\io\GlobalBlockStateHandlers;

function check(bool $ok, string $message): void { if(!$ok){ throw new RuntimeException($message); } }

/** The hashed network ID a client computes: FNV-1a 32 over the little-endian NBT of {name, states sorted by name}. */
function clientHash(string $name, array $states): int {
	ksort($states, SORT_STRING);
	$statesTag = CompoundTag::create();
	foreach($states as $key => $value){ $statesTag->setTag((string) $key, $value); }
	$nbt = CompoundTag::create()->setString(BlockStateData::TAG_NAME, $name)->setTag(BlockStateData::TAG_STATES, $statesTag);
	return Binary::readInt(hash('fnv1a32', (new LittleEndianNbtSerializer())->write(new TreeRoot($nbt)), true));
}

/** Client block name order: FNV-1 64 of the name, then the name. */
function clientSorted(array $names): bool {
	for($i = 1; $i < count($names); ++$i){
		$a = hash('fnv164', $names[$i - 1]); $b = hash('fnv164', $names[$i]);
		if($a > $b || ($a === $b && $names[$i - 1] > $names[$i])){ return false; }
	}
	return true;
}

/**
 * What a client of $version should receive for a definition of $boxes (voxel min/max), worked out from the rules in
 * docs/multi-version.md rather than with ProtocolAdapter.
 */
function expectedCollision(array $boxes, bool $legacy, int $limit, bool $shapeFields): array {
	$boxes = array_map(static fn(array $b): array => array_map('floatval', $b), $boxes);
	$enclose = static function(array $list): array {
		$e = $list[0];
		foreach($list as $b){ for($i = 0; $i < 3; ++$i){ $e[$i] = min($e[$i], $b[$i]); $e[$i + 3] = max($e[$i + 3], $b[$i + 3]); } }
		return $e;
	};
	if($legacy){
		$e = $enclose($boxes);
		$maxY = min($e[4], 16.0);
		$minY = min($e[1], $maxY - 1.0);
		// Geometry origin/size: X mirrored, Z shifted by 8.
		return ['form' => 'origin_size', 'enabled' => true, 'origin' => [8.0 - $e[3], $minY, $e[2] - 8.0], 'size' => [$e[3] - $e[0], $maxY - $minY, $e[5] - $e[2]]];
	}
	if(count($boxes) > $limit){ $boxes = [...array_slice($boxes, 0, $limit - 1), $enclose(array_slice($boxes, $limit - 1))]; }
	return ['form' => 'box_list', 'enabled' => true, 'boxes' => $boxes, 'shape_fields' => $shapeFields];
}

Content::register();
$report = MultiVersionInspector::report();
$factory = CustomiesBlockFactory::getInstance();
$itemFactory = CustomiesItemFactory::getInstance();
$hashed = BlockPalette::usesHashedNetworkIds();
check($hashed === isset($options['hashed']), 'Runs in the requested block network ID mode');
$protocols = ProtocolRegistry::getAcceptedProtocols();
check(array_keys($report['protocols']) === $protocols, 'inspect lists every accepted protocol, oldest first');
check($report['host']['block_dictionaries'] === BlockPalette::getInstance()->getDictionaryCount() && $report['host']['block_dictionaries'] <= count($protocols), 'Protocols that share a palette share one dictionary');

// Thresholds from the host's own protocol constants (absent on single-version hosts, whose one client is current).
$itemsFrom = defined(ProtocolInfo::class . '::PROTOCOL_1_21_60') ? constant(ProtocolInfo::class . '::PROTOCOL_1_21_60') : 0;
$listsFrom = defined(ProtocolInfo::class . '::PROTOCOL_1_21_130') ? constant(ProtocolInfo::class . '::PROTOCOL_1_21_130') : 0;
$host1_26_70 = version_compare(BedrockVersion::host(), '1.26.70', '>=');
$definitions = [
	'mvshow:survey_marker' => ['default' => Shapes::SURVEY_MARKER],
	'mvshow:trellis_planter' => ['default' => Shapes::TRELLIS_PLANTER],
	'mvshow:sluice_gate' => ['default' => Shapes::SLUICE_GATE_CLOSED, "q.block_state('mvshow:open')" => Shapes::SLUICE_GATE_OPEN],
	'mvshow:terrace_ramp' => ['default' => Shapes::terrace(TerraceRamp::steps())]
];
$paths = ProtocolRegistry::isMultiProtocol() ? (new ReflectionClassConstant(BlockTranslator::class, 'PATHS'))->getValue() : null;
$oldState = property_exists(BlockStateDictionaryEntry::class, 'oldBlockStateData') ? new ReflectionProperty(BlockStateDictionaryEntry::class, 'oldBlockStateData') : null;
$networkName = static fn(BlockStateDictionaryEntry $entry): string => $oldState?->getValue($entry)?->getName() ?? $entry->getStateName();
$customNames = array_flip(array_keys(Content::BLOCKS));
$legacyItemClients = $legacyCollisionClients = $checkedStates = 0;

foreach($protocols as $protocol){
	$data = $report['protocols'][$protocol];
	$version = ProtocolRegistry::getMinecraftVersion($protocol);
	check($data['version'] === $version, "$protocol: version");
	$legacyItems = $protocol < $itemsFrom;
	$legacyCollision = $protocol < $listsFrom;
	$client1_26_70 = version_compare($version, '1.26.70', '>=');
	$legacyItemClients += (int) $legacyItems;
	$legacyCollisionClients += (int) $legacyCollision;

	// The gates CustomiesListener uses agree with the host's protocol numbers.
	$forms = ClientForms::describe($protocol);
	check(($forms['item_definitions'] === ClientForms::ITEMS_LEGACY) === $legacyItems && ($forms['collision'] === ClientForms::COLLISION_LEGACY) === $legacyCollision, "$version: item_registry_packet and collision_box_list gates match the host's protocol thresholds");
	check($data['packets'] === ($legacyItems ? ['StartGamePacket', 'BiomeDefinitionListPacket', 'ItemRegistryPacket (legacy item components)'] : ['StartGamePacket', 'ItemRegistryPacket', 'BiomeDefinitionListPacket']), "$version: join packet order");

	// Collision as decoded from that protocol's StartGamePacket.
	$limit = min($client1_26_70 ? 32 : 16, $host1_26_70 ? 32 : 16);
	foreach($definitions as $name => $definition){
		check(array_keys($data['blocks'][$name]['collision']) === array_keys($definition), "$version: $name sets collision on the same permutations");
		foreach($definition as $key => $boxes){
			check($data['blocks'][$name]['collision'][$key] === expectedCollision($boxes, $legacyCollision, $limit, $host1_26_70 && $client1_26_70), "$version: $name ($key) collision form");
		}
	}

	// Palette: vanilla states in the client's order (its own palette file), custom states where the client's sort puts them.
	$converter = ProtocolRegistry::getTypeConverter($protocol);
	$dictionary = $converter->getBlockTranslator()->getBlockStateDictionary();
	$states = $dictionary->getStates();
	$files = [BedrockDataFiles::CANONICAL_BLOCK_STATES_NBT, BedrockDataFiles::BLOCK_STATE_META_MAP_JSON];
	if($paths !== null){
		$files = [str_replace('.nbt', $paths[$protocol][BlockTranslator::CANONICAL_BLOCK_STATES_PATH] . '.nbt', $files[0]), str_replace('.json', $paths[$protocol][BlockTranslator::BLOCK_STATE_META_MAP_PATH] . '.json', $files[1])];
	}
	$reference = array_values(BlockStateDictionary::loadFromString(Filesystem::fileGetContents($files[0]), Filesystem::fileGetContents($files[1]))->getStates());
	$vanilla = array_values(array_filter($states, static fn(BlockStateDictionaryEntry $s): bool => !isset($customNames[$s->getStateName()])));
	check(count($vanilla) === count($reference) && count($states) === count($vanilla) + 7 && $data['palette_states'] === count($states), "$version: every vanilla state plus the 7 example states");
	foreach($reference as $i => $expected){
		if($networkName($vanilla[$i]) !== $networkName($expected) || $vanilla[$i]->getRawStateProperties() !== $expected->getRawStateProperties()){
			throw new RuntimeException("$version: vanilla state $i moved");
		}
	}
	$groups = [];
	foreach($states as $state){ $name = $networkName($state); if(end($groups) !== $name){ $groups[] = $name; } }
	check(count($groups) === count(array_unique($groups)) && clientSorted($groups), "$version: block names are contiguous and in client sort order");

	// Runtime IDs: each reported state resolves to that block state; offsets equal positions, hashes equal the client's.
	$keys = array_keys($states);
	foreach(Content::BLOCKS as $name => $_){
		$expectedStates = [];
		foreach($factory->get($name)->generateStatePermutations() as $block){
			$expectedStates[] = GlobalBlockStateHandlers::getSerializer()->serialize($block->getStateId())->getStates();
		}
		$reported = $data['blocks'][$name]['states'];
		check(count($reported) === count($expectedStates), "$version: $name reports every state");
		foreach($reported as $state){
			$stateData = $dictionary->generateDataFromStateId($state['runtime_id']);
			check($stateData !== null && $stateData->getName() === $name && in_array($stateData->getStates(), $expectedStates, false), "$version: $name {$state['state']} resolves to its own state");
			check($keys[$state['position']] === $state['runtime_id'], "$version: $name position is its index in palette order");
			check($hashed ? $state['runtime_id'] === clientHash($name, $stateData->getStates()) : $state['runtime_id'] === $state['position'], "$version: $name runtime ID is the " . ($hashed ? 'client hash' : 'palette offset'));
			++$checkedStates;
		}
	}

	// Items: where each definition travels, its components, and stack round trips in this protocol's dictionary.
	foreach($itemFactory->getItemTableEntries() as $entry){
		$name = $entry->getStringId();
		$item = isset(Content::BLOCKS[$name]) ? $factory->get($name)->asItem() : $itemFactory->get($name);
		$reported = $data['items'][$name];
		check($reported['network_id'] === $entry->getNumericId() && $reported['block_item'] === isset(Content::BLOCKS[$name]), "$version: $name keeps network ID {$entry->getNumericId()}");
		check($reported['item_registry_packet'] === !$legacyItems && $reported['start_game_item_table'] === $legacyItems, "$version: $name travels in the " . ($legacyItems ? 'StartGame item table' : 'item registry packet'));
		check($reported['legacy_component_packet'] === ($legacyItems && $item instanceof ItemComponents), "$version: only component items are in the legacy component packet");
		$components = $item instanceof ItemComponents ? array_keys($item->getComponents()) : [];
		sort($components);
		check($reported['components'] === $components, "$version: $name components arrive intact");
		$net = $converter->coreItemStackToNet($item);
		check($net->getId() === $entry->getNumericId() && $converter->netItemStackToCore($net)->equalsExact($item), "$version: $name stacks round-trip");
	}
}

if(ProtocolRegistry::isMultiProtocol()){
	check($legacyItemClients > 0 && $legacyCollisionClients > 0, 'The host accepts clients that need both legacy forms');
	// The README table is this output; regenerate it with tools/inspect.php --markdown when the host changes.
	$readme = file_get_contents(dirname(__DIR__) . '/README.md');
	check(str_contains($readme, MultiVersionInspector::markdown(MultiVersionInspector::summary($report))), 'README protocol table matches tools/inspect.php --markdown');
}
printf("PASS: %d protocol%s (%s to %s), %s IDs: packet order, item paths (%d legacy), collision forms (%d legacy), client palette order, %d state runtime IDs and item round trips match inspect.%s",
	count($protocols), count($protocols) === 1 ? '' : 's', ProtocolRegistry::getMinecraftVersion($protocols[0]), ProtocolRegistry::getMinecraftVersion(end($protocols)),
	$hashed ? 'hashed' : 'offset', $legacyItemClients, $legacyCollisionClients, $checkedStates, PHP_EOL);
