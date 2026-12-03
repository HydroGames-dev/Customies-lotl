<?php
declare(strict_types=1);

use customiesdevs\customies\block\BlockPalette;
use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\CustomiesListener;
use customiesdevs\customies\item\CustomiesItemFactory;
use customiesdevs\customies\network\BedrockVersion;
use customiesdevs\customies\network\ProtocolAdapter;
use customiesdevs\customies\network\ProtocolRegistry;
use customiesdevs\multiversion\Content;
use pocketmine\block\Block;
use pocketmine\event\server\DataPacketSendEvent;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\BiomeDefinitionListPacket;
use pocketmine\network\mcpe\protocol\ItemRegistryPacket;
use pocketmine\network\mcpe\protocol\ProtocolInfo;
use pocketmine\network\mcpe\protocol\StartGamePacket;
use pocketmine\network\mcpe\protocol\types\{CacheableNbt, Experiments, GameMode, LevelSettings, NetworkPermissions, ServerTelemetryData, SpawnSettings, BlockPosition, ItemTypeEntry};
use Ramsey\Uuid\Uuid;

/**
 * What each accepted client protocol receives for the example definitions.
 *
 * For every protocol it builds the join packets the host would send, passes them through Customies' real
 * CustomiesListener as a session of that protocol, encodes them with that protocol's codec, decodes the bytes and
 * reads the example definitions back. Palette positions and runtime IDs come from that protocol's TypeConverter.
 */
final class MultiVersionInspector {

	/** @return array<string, mixed> */
	public static function report(): array {
		$listener = new CustomiesListener();
		$protocols = [];
		foreach(ProtocolRegistry::getAcceptedProtocols() as $protocol){
			$protocols[$protocol] = self::protocol($listener, $protocol);
		}
		return [
			'host' => [
				'name' => \pocketmine\VersionInfo::NAME . ' ' . \pocketmine\VersionInfo::BASE_VERSION,
				'network_version' => BedrockVersion::host(),
				'multi_protocol' => ProtocolRegistry::isMultiProtocol(),
				'block_network_ids' => BlockPalette::usesHashedNetworkIds() ? 'hashed' : 'offsets',
				'block_dictionaries' => BlockPalette::getInstance()->getDictionaryCount(),
				'item_dictionaries' => CustomiesItemFactory::getInstance()->getDictionaryCount(),
				'collision_box_limit' => BedrockVersion::getCollisionBoxLimit()
			],
			'definitions' => self::definitions(),
			'protocols' => $protocols
		];
	}

	/**
	 * The host's definitions before any per-version conversion.
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	private static function definitions(): array {
		$definitions = [];
		foreach(CustomiesBlockFactory::getInstance()->getBlockPaletteEntries() as $entry){
			if(isset(Content::BLOCKS[$entry->getName()])){
				$definitions[$entry->getName()] = self::collisions($entry->getStates()->getRoot());
			}
		}
		return $definitions;
	}

	/** @return array<string, mixed> */
	private static function protocol(CustomiesListener $listener, int $protocol): array {
		$converter = ProtocolRegistry::getTypeConverter($protocol);
		$version = ProtocolRegistry::getMinecraftVersion($protocol);
		$dictionary = $converter->getItemTypeDictionary();
		// The host's own rule for where the item table travels: StartGame before 1.21.60, the item registry after.
		$hostSendsTable = defined(ProtocolInfo::class . '::PROTOCOL_1_21_60') && $protocol < constant(ProtocolInfo::class . '::PROTOCOL_1_21_60');
		$session = (new ReflectionClass(NetworkSession::class))->newInstanceWithoutConstructor();
		if(property_exists($session, 'protocolId')){ (new ReflectionProperty($session, 'protocolId'))->setValue($session, $protocol); }
		$packets = [self::startGame($dictionary->getEntries())];
		if(!$hostSendsTable){ $packets[] = ItemRegistryPacket::create($dictionary->getEntries()); }
		$packets[] = new BiomeDefinitionListPacket();
		$event = new DataPacketSendEvent([$session], $packets);
		$listener->onDataPacketSend($event);
		if($event->isCancelled()){ throw new RuntimeException("Join packets for protocol $protocol were cancelled"); }

		$sequence = [];
		$startGame = null;
		$registry = null;
		$legacy = null;
		foreach($event->getPackets() as $i => $packet){
			$name = (new ReflectionClass($packet))->getShortName();
			if($packet instanceof StartGamePacket){
				$startGame = packetRead(StartGamePacket::class, packetWrite($packet, $protocol), $protocol);
			}elseif($packet instanceof ItemRegistryPacket){
				$decoded = packetRead(ItemRegistryPacket::class, packetWrite($packet, $protocol), $protocol);
				// A registry packet after the biome definitions is the legacy item component packet.
				if($i > 0 && $event->getPackets()[$i - 1] instanceof BiomeDefinitionListPacket){
					$legacy = $decoded;
					$name .= ' (legacy item components)';
				}else{
					$registry = $decoded;
				}
			}
			$sequence[] = $name;
		}
		if($startGame === null){ throw new RuntimeException("No StartGamePacket for protocol $protocol"); }

		$blocks = array_fill_keys(array_keys(Content::BLOCKS), []);
		foreach($startGame->blockPalette as $entry){
			if(isset(Content::BLOCKS[$entry->getName()])){
				$blocks[$entry->getName()]['collision'] = self::collisions($entry->getStates()->getRoot());
			}
		}
		$translator = $converter->getBlockTranslator();
		$states = $translator->getBlockStateDictionary()->getStates();
		$positions = array_flip(array_keys($states));
		foreach(Content::BLOCKS as $identifier => $_){
			foreach(CustomiesBlockFactory::getInstance()->get($identifier)->generateStatePermutations() as $block){
				$runtime = $translator->internalIdToNetworkId($block->getStateId());
				$blocks[$identifier]['states'][] = ['state' => self::stateLabel($block), 'position' => $positions[$runtime] ?? null, 'runtime_id' => $runtime];
			}
			usort($blocks[$identifier]['states'], static fn(array $a, array $b): int => $a['position'] <=> $b['position']);
		}

		$items = [];
		// Protocols from 1.21.60 have no item table in StartGame; their decoder leaves the property unset.
		$table = property_exists($startGame, 'itemTable') && (new ReflectionProperty($startGame, 'itemTable'))->isInitialized($startGame) ? self::byName($startGame->itemTable) : [];
		$registryEntries = $registry === null ? [] : self::byName($registry->getEntries());
		$legacyEntries = $legacy === null ? [] : self::byName($legacy->getEntries());
		foreach(CustomiesItemFactory::getInstance()->getItemTableEntries() as $entry){
			$name = $entry->getStringId();
			$received = $registryEntries[$name] ?? $table[$name] ?? null;
			$components = $registryEntries[$name] ?? $legacyEntries[$name] ?? null;
			$items[$name] = [
				'network_id' => $received?->getNumericId(),
				'block_item' => isset(Content::BLOCKS[$name]),
				'item_registry_packet' => isset($registryEntries[$name]),
				'start_game_item_table' => isset($table[$name]),
				'legacy_component_packet' => isset($legacyEntries[$name]),
				// Legacy component packet entries carry component NBT only; registry entries say whether they have components.
				'components' => isset($legacyEntries[$name]) || ($components?->isComponentBased() ?? false) ? self::componentNames($components) : []
			];
		}
		return [
			'version' => $version,
			'packets' => $sequence,
			'palette_states' => count($states),
			'custom_states' => count(BlockPalette::getInstance()->getCustomStates()),
			'blocks' => $blocks,
			'items' => $items
		];
	}

	/**
	 * One row per protocol, from the decoded packets: where custom items travel, the collision form and palette size.
	 * @param array<string, mixed> $report
	 * @return list<array{protocol: int, version: string, items: string, collision: string, palette: int}>
	 */
	public static function summary(array $report): array {
		$rows = [];
		foreach($report['protocols'] as $protocol => $data){
			$legacyItems = array_filter($data['items'], static fn(array $item): bool => $item['legacy_component_packet']) !== [];
			$forms = array_merge(...array_map(static fn(array $block): array => array_values($block['collision']), array_values($data['blocks'])));
			$legacyCollision = array_filter($forms, static fn(array $form): bool => $form['form'] === 'origin_size') !== [];
			$most = max(array_map(static fn(array $form): int => count($form['boxes'] ?? []), $forms));
			$shape = array_filter($forms, static fn(array $form): bool => $form['shape_fields'] ?? false) !== [];
			$rows[] = [
				'protocol' => $protocol,
				'version' => $data['version'],
				'items' => $legacyItems ? 'StartGame item table + legacy component packet' : 'item registry packet',
				'collision' => $legacyCollision ? 'one origin/size box' : "box lists, up to $most boxes" . ($shape ? ' + shape fields' : ''),
				'palette' => $data['palette_states']
			];
		}
		return $rows;
	}

	/** @param list<array{protocol: int, version: string, items: string, collision: string, palette: int}> $rows */
	public static function markdown(array $rows): string {
		$lines = ['| Protocol | Bedrock | Custom item definitions | Example block collision | Palette states |', '| --- | --- | --- | --- | --- |'];
		foreach($rows as $row){
			$lines[] = "| {$row['protocol']} | {$row['version']} | {$row['items']} | {$row['collision']} | {$row['palette']} |";
		}
		return implode("\n", $lines) . "\n";
	}

	/**
	 * What ProtocolAdapter makes of the host's definitions for a client version the host does not accept. No packets.
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public static function hypothetical(string $version): array {
		$result = [];
		foreach(ProtocolAdapter::adaptBlockPalette(CustomiesBlockFactory::getInstance()->getBlockPaletteEntries(), $version) as $entry){
			if(isset(Content::BLOCKS[$entry->getName()])){ $result[$entry->getName()] = self::collisions($entry->getStates()->getRoot()); }
		}
		return $result;
	}

	/**
	 * Collision of the base components ("default") and of every permutation that sets one, keyed by condition.
	 * @return array<string, array<string, mixed>>
	 */
	public static function collisions(CompoundTag $root): array {
		$forms = [];
		$base = $root->getCompoundTag('components')?->getCompoundTag('minecraft:collision_box');
		if($base !== null){ $forms['default'] = self::collisionForm($base); }
		foreach($root->getListTag('permutations') ?? [] as $permutation){
			$collision = $permutation instanceof CompoundTag ? $permutation->getCompoundTag('components')?->getCompoundTag('minecraft:collision_box') : null;
			if($collision !== null){ $forms[$permutation->getString('condition')] = self::collisionForm($collision); }
		}
		return $forms;
	}

	/** @return array<string, mixed> */
	private static function collisionForm(CompoundTag $collision): array {
		$floats = static fn(ListTag $list): array => array_map(static fn($tag) => $tag->getValue(), $list->getValue());
		$enabled = $collision->getByte('enabled', 1) !== 0;
		if($collision->getTag('boxes') === null){
			return ['form' => 'origin_size', 'enabled' => $enabled, 'origin' => $floats($collision->getListTag('origin')), 'size' => $floats($collision->getListTag('size'))];
		}
		$boxes = [];
		foreach($collision->getListTag('boxes') as $box){
			$boxes[] = array_map(static fn(string $key): float => $box->getFloat($key), ['minX', 'minY', 'minZ', 'maxX', 'maxY', 'maxZ']);
		}
		return ['form' => 'box_list', 'enabled' => $enabled, 'boxes' => $boxes, 'shape_fields' => $collision->getTag('shape') !== null || $collision->getTag('useVoxelShapes') !== null];
	}

	/** @return list<string> */
	private static function componentNames(ItemTypeEntry $entry): array {
		$components = $entry->getComponentNbt()->getRoot()->getCompoundTag('components');
		$names = [];
		foreach($components?->getValue() ?? [] as $name => $_){
			if(str_starts_with($name, 'minecraft:')){ $names[] = $name; }
		}
		if($components?->getCompoundTag('item_properties')?->getTag('minecraft:icon') !== null){ $names[] = 'minecraft:icon'; }
		sort($names);
		return $names;
	}

	private static function stateLabel(Block $block): string {
		$parts = [];
		foreach($block instanceof \customiesdevs\customies\block\states\BlockStates ? $block->getStates() : [] as $state){
			$value = $state->getCurrentValue();
			$parts[] = substr($state->getName(), strpos($state->getName(), ':') + 1) . '=' . (is_bool($value) ? ($value ? 'true' : 'false') : $value);
		}
		return $parts === [] ? '(no states)' : implode(',', $parts);
	}

	/**
	 * @param list<ItemTypeEntry> $entries
	 * @return array<string, ItemTypeEntry>
	 */
	private static function byName(array $entries): array {
		$byName = [];
		foreach($entries as $entry){ $byName[$entry->getStringId()] = $entry; }
		return $byName;
	}

	/** @param list<ItemTypeEntry> $itemTable */
	private static function startGame(array $itemTable): StartGamePacket {
		$settings = new LevelSettings();
		$settings->seed = 0;
		$settings->spawnSettings = new SpawnSettings(0, '', 0);
		$settings->worldGamemode = GameMode::SURVIVAL;
		$settings->difficulty = 1;
		$settings->spawnPosition = new BlockPosition(0, 64, 0);
		$settings->rainLevel = 0.0;
		$settings->lightningLevel = 0.0;
		$settings->commandsEnabled = true;
		$settings->experiments = new Experiments([], false);
		return testCreate(StartGamePacket::class, [
			'playerGamemode' => GameMode::SURVIVAL, 'playerPosition' => new Vector3(0, 64, 0),
			'playerActorProperties' => new CacheableNbt(CompoundTag::create()), 'levelSettings' => $settings,
			'playerMovementSettings' => testMovementSettings(), 'worldTemplateId' => Uuid::fromString(Uuid::NIL),
			'networkPermissions' => new NetworkPermissions(false), 'serverTelemetryData' => new ServerTelemetryData('', '', '', ''),
			'blockPalette' => [], 'itemTable' => $itemTable
		]);
	}
}
