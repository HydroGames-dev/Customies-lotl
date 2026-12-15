<?php
declare(strict_types=1);

namespace customiesdevs\customies\block;

use customiesdevs\customies\network\BlockPaletteBuilder;
use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\data\bedrock\block\BlockTypeNames;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\network\mcpe\convert\BlockStateDictionary;
use pocketmine\network\mcpe\convert\BlockStateDictionaryEntry;
use pocketmine\network\mcpe\convert\BlockTranslator;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\utils\AssumptionFailedError;
use pocketmine\utils\SingletonTrait;
use ReflectionProperty;
use RuntimeException;
use function array_keys;
use function count;
use function method_exists;

/**
 * Inserts custom block states into the host's network block state dictionary.
 *
 * Two network ID schemes exist. By default (StartGamePacket::$blockNetworkIdsAreHashes = false) a state's network
 * ID is its offset in the palette, sorted by the FNV-1 64-bit hash of the block name, so every custom block shifts the
 * IDs of states that sort after it. Axolotl 5.52.0 added `network.block-network-ids-are-hashes`; with it enabled the
 * network ID is the FNV-1a 32-bit hash of the state's sorted name/states NBT, which the client also computes for
 * custom blocks. In that mode IDs never shift, and writing sequential offsets would make every block render as the
 * wrong state.
 */
final class BlockPalette {
	use SingletonTrait;

	/** @var BlockStateDictionaryEntry[] keyed by network ID */
	private array $states = [];
	/** @var BlockStateDictionaryEntry[] */
	private array $customStates = [];

	private BlockTranslator $translator;
	private ReflectionProperty $bedrockKnownStates;
	private ReflectionProperty $stateDataToStateIdLookup;
	private ReflectionProperty $idMetaToStateIdLookupCache;
	private ReflectionProperty $fallbackStateId;
	private ReflectionProperty $networkIdCache;

	public function __construct() {
		$this->translator = $instance = TypeConverter::getInstance()->getBlockTranslator();
		$dictionary = $instance->getBlockStateDictionary();
		$this->states = $dictionary->getStates();

		$this->bedrockKnownStates = new ReflectionProperty($dictionary, "states");
		$this->stateDataToStateIdLookup = new ReflectionProperty($dictionary, "stateDataToStateIdLookup");
		$this->idMetaToStateIdLookupCache = new ReflectionProperty($dictionary, "idMetaToStateIdLookupCache");
		$this->fallbackStateId = new ReflectionProperty($instance, "fallbackStateId");
		$this->networkIdCache = new ReflectionProperty($instance, "networkIdCache");
	}

	/**
	 * Whether the host uses FNV-1a state hashes as network block IDs (Axolotl 5.52.0
	 * `network.block-network-ids-are-hashes`). Hosts without the setting always use palette offsets.
	 */
	public static function usesHashedNetworkIds(?BlockStateDictionary $dictionary = null): bool {
		$dictionary ??= TypeConverter::getInstance()->getBlockTranslator()->getBlockStateDictionary();
		return method_exists($dictionary, 'useBlockNetworkIdsHashes') && $dictionary->useBlockNetworkIdsHashes();
	}

	/**
	 * The network ID a client computes for $state in hashed mode: FNV-1a 32-bit over the little-endian NBT of
	 * {name, states} with states sorted by name, as a signed int. `minecraft:unknown` is -2.
	 */
	public static function hashNetworkId(BlockStateDictionaryEntry $state): int {
		if(!method_exists($state, 'getNetworkIdHash')){
			throw new RuntimeException('This host does not support hashed block network IDs');
		}
		return $state->getNetworkIdHash();
	}

	/**
	 * Returns all block states in the palette, keyed by network ID.
	 * @return BlockStateDictionaryEntry[]
	 */
	public function getStates(): array {
		return $this->states;
	}

	/**
	 * Returns all custom block states.
	 * @return BlockStateDictionaryEntry[]
	 */
	public function getCustomStates(): array {
		return $this->customStates;
	}

	/**
	 * Inserts the provided state in to the correct position of the palette.
	 * @param CompoundTag $state
	 * @param int $meta
	 */
	public function insertState(CompoundTag $state, int $meta = 0): void {
		$this->insertStates([[$state, $meta]]);
	}

	/** @param array<array{CompoundTag, int}> $states */
	public function insertStates(array $states): void {
		$entries = [];
		foreach($states as [$state, $meta]){
			$name = $state->getString(BlockStateData::TAG_NAME, "");
			$properties = $state->getCompoundTag(BlockStateData::TAG_STATES);
			if($name === "" || $properties === null){ throw new RuntimeException("Block states require name and states tags"); }
			$entries[] = new BlockStateDictionaryEntry($name, $properties->getValue(), $meta);
		}
		if($entries === []){ return; }
		$this->rebuildWith($entries);
		array_push($this->customStates, ...$entries);
	}

	/** "name[prop=value,...]" for error messages; raw state properties are binary NBT. */
	private static function describeState(BlockStateDictionaryEntry $state): string {
		$properties = [];
		foreach(BlockStateDictionaryEntry::decodeStateProperties($state->getRawStateProperties()) as $name => $tag){
			$value = $tag->getValue();
			$properties[] = $name . '=' . (is_bool($value) ? ($value ? 'true' : 'false') : (string) $value);
		}
		return $state->getStateName() . '[' . implode(',', $properties) . ']';
	}

	/**
	 * Rebuilds the dictionary with $newStates added. Nothing is written until every ID is assigned, so a hash
	 * collision leaves the palette unchanged.
	 * @param list<BlockStateDictionaryEntry> $newStates
	 */
	private function rebuildWith(array $newStates): void {
		// Group states by block name, keeping the existing order within each block and appending the new states.
		/** @var array<string, BlockStateDictionaryEntry[]> $states */
		$states = [];
		foreach($this->states as $state){
			$states[$state->getStateName()][] = $state;
		}
		foreach($newStates as $newState){ $states[$newState->getStateName()][] = $newState; }

		$dictionary = $this->translator->getBlockStateDictionary();
		$hashed = self::usesHashedNetworkIds($dictionary);
		// As of 1.18.30, offset palettes are sorted using a FNV-1 64-bit hash of the block names. Hashed IDs do not
		// depend on order, but keeping the same order makes both modes iterate identically.
		$names = BlockPaletteBuilder::sortNames(array_keys($states));
		$sortedStates = [];
		$stateId = 0;
		$stateDataToStateIdLookup = [];
		foreach($names as $name){
			$byProperties = [];
			foreach($states[$name] as $state){
				$id = $hashed ? self::hashNetworkId($state) : $stateId++;
				if(isset($sortedStates[$id])){
					$existing = $sortedStates[$id];
					throw new RuntimeException('Block state ' . self::describeState($state) . " has the same network ID hash ($id) as " . self::describeState($existing) . '. Rename the block or one of its states.');
				}
				$sortedStates[$id] = $state;
				$byProperties[$state->getRawStateProperties()] = $id;
			}
			// Like the host: a block with one state maps its name straight to the ID.
			$stateDataToStateIdLookup[$name] = count($states[$name]) === 1 ? $id : $byProperties;
		}
		$fallbackStateId = $stateDataToStateIdLookup[BlockTypeNames::INFO_UPDATE] ??
			throw new AssumptionFailedError(BlockTypeNames::INFO_UPDATE . " should always exist");

		$this->states = $sortedStates;
		$this->bedrockKnownStates->setValue($dictionary, $sortedStates);
		$this->stateDataToStateIdLookup->setValue($dictionary, $stateDataToStateIdLookup);
		$this->idMetaToStateIdLookupCache->setValue($dictionary, null); //set this to null so pm can create a new cache
		// Offset palettes renumber existing blocks, so cached translations refer to the old palette.
		$this->networkIdCache->setValue($this->translator, []);
		$this->fallbackStateId->setValue($this->translator, $fallbackStateId);
	}
}
