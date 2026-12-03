<?php
declare(strict_types=1);

namespace customiesdevs\customies\block;

use customiesdevs\customies\network\BlockPaletteBuilder;
use customiesdevs\customies\network\ProtocolRegistry;
use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\data\bedrock\block\BlockTypeNames;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\network\mcpe\convert\BlockStateDictionary;
use pocketmine\network\mcpe\convert\BlockStateDictionaryEntry;
use pocketmine\network\mcpe\convert\BlockTranslator;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\utils\AssumptionFailedError;
use pocketmine\utils\SingletonTrait;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use function array_keys;
use function array_push;
use function count;
use function method_exists;
use function property_exists;
use function spl_object_id;

/**
 * Inserts custom block states into every block state dictionary the host uses.
 *
 * Two network ID schemes exist. By default (StartGamePacket::$blockNetworkIdsAreHashes = false) a state's network
 * ID is its offset in the palette, sorted by the FNV-1 64-bit hash of the block name, so every custom block shifts the
 * IDs of states that sort after it. Axolotl 5.52.0 added `network.block-network-ids-are-hashes`; with it enabled the
 * network ID is the FNV-1a 32-bit hash of the state's sorted name/states NBT, which the client also computes for
 * custom blocks. In that mode IDs never shift, and writing sequential offsets would make every block render as the
 * wrong state.
 *
 * Multi-protocol hosts keep one dictionary per client palette and store older palettes under current block names;
 * offset palettes are sorted by the names their clients use, not by the current names.
 */
final class BlockPalette {
	use SingletonTrait;

	/** @var list<BlockStateDictionaryEntry> */
	private array $customStates = [];
	/**
	 * Per dictionary: its translator, the host's vanilla states in host order and their network names.
	 * @var array<int, array{translator: BlockTranslator, vanilla: list<BlockStateDictionaryEntry>, names: list<string>}>
	 */
	private array $targets = [];

	private ReflectionProperty $states;
	private ReflectionProperty $stateDataToStateIdLookup;
	private ReflectionProperty $idMetaToStateIdLookupCache;
	private ReflectionProperty $fallbackStateId;
	private ReflectionProperty $networkIdCache;
	/** Multi-protocol hosts keep the original state of upgraded entries; null for current-only hosts. */
	private ?ReflectionProperty $oldBlockStateData;
	private ?ReflectionProperty $addedPropertyDefaults;
	private bool $entryTakesOldState;

	public function __construct() {
		$this->states = new ReflectionProperty(BlockStateDictionary::class, "states");
		$this->stateDataToStateIdLookup = new ReflectionProperty(BlockStateDictionary::class, "stateDataToStateIdLookup");
		$this->idMetaToStateIdLookupCache = new ReflectionProperty(BlockStateDictionary::class, "idMetaToStateIdLookupCache");
		$this->fallbackStateId = new ReflectionProperty(BlockTranslator::class, "fallbackStateId");
		$this->networkIdCache = new ReflectionProperty(BlockTranslator::class, "networkIdCache");
		$this->oldBlockStateData = property_exists(BlockStateDictionaryEntry::class, "oldBlockStateData") ? new ReflectionProperty(BlockStateDictionaryEntry::class, "oldBlockStateData") : null;
		$this->addedPropertyDefaults = property_exists(BlockStateDictionary::class, "addedPropertyDefaults") ? new ReflectionProperty(BlockStateDictionary::class, "addedPropertyDefaults") : null;
		$this->entryTakesOldState = (new ReflectionMethod(BlockStateDictionaryEntry::class, "__construct"))->getNumberOfParameters() >= 4;
		ProtocolRegistry::onEveryTypeConverter(fn(TypeConverter $converter) => $this->attach($converter->getBlockTranslator()));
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
	 * Returns all block states in the current protocol's palette, keyed by network ID.
	 * @return BlockStateDictionaryEntry[]
	 */
	public function getStates(): array {
		return TypeConverter::getInstance()->getBlockTranslator()->getBlockStateDictionary()->getStates();
	}

	/**
	 * Returns all custom block states.
	 * @return BlockStateDictionaryEntry[]
	 */
	public function getCustomStates(): array {
		return $this->customStates;
	}

	/** Number of distinct block state dictionaries carrying the custom states. */
	public function getDictionaryCount(): int {
		return count($this->targets);
	}

	/**
	 * Inserts the provided state in to the correct position of the palette.
	 */
	public function insertState(CompoundTag $state, int $meta = 0): void {
		$this->insertStates([[$state, $meta]]);
	}

	/**
	 * Adds states to every dictionary. IDs are assigned in all dictionaries before anything is written, so a hash
	 * collision in any of them leaves every palette unchanged.
	 * @param array<array{CompoundTag, int}> $states
	 */
	public function insertStates(array $states): void {
		$entries = [];
		foreach($states as [$state, $meta]){
			$name = $state->getString(BlockStateData::TAG_NAME, "");
			$properties = $state->getCompoundTag(BlockStateData::TAG_STATES);
			if($name === "" || $properties === null){ throw new RuntimeException("Block states require name and states tags"); }
			// Custom states are identical in every client version, so they never carry an older form.
			$entries[] = $this->entryTakesOldState
				? new BlockStateDictionaryEntry($name, $properties->getValue(), $meta, null)
				: new BlockStateDictionaryEntry($name, $properties->getValue(), $meta);
		}
		if($entries === []){ return; }
		$custom = [...$this->customStates, ...$entries];
		$plans = [];
		foreach($this->targets as $target){
			$plans[] = $this->plan($target, $custom);
		}
		$this->customStates = $custom;
		foreach($plans as $plan){
			$this->apply($plan);
		}
	}

	private function attach(BlockTranslator $translator): void {
		$dictionary = $translator->getBlockStateDictionary();
		$key = spl_object_id($dictionary);
		if(isset($this->targets[$key])){ return; }
		$vanilla = [];
		$names = [];
		foreach($dictionary->getStates() as $state){
			$vanilla[] = $state;
			/** @var BlockStateData|null $old */
			$old = $this->oldBlockStateData?->getValue($state);
			$names[] = $old?->getName() ?? $state->getStateName();
		}
		$this->targets[$key] = ['translator' => $translator, 'vanilla' => $vanilla, 'names' => $names];
		if($this->customStates !== []){
			$this->apply($this->plan($this->targets[$key], $this->customStates));
		}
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
	 * Assigns network IDs for one dictionary without changing it.
	 * @param array{translator: BlockTranslator, vanilla: list<BlockStateDictionaryEntry>, names: list<string>} $target
	 * @param list<BlockStateDictionaryEntry> $custom
	 * @return array{translator: BlockTranslator, states: array<int, BlockStateDictionaryEntry>, lookup: mixed}
	 */
	private function plan(array $target, array $custom): array {
		// Group states by the name the client sees, keeping the host's order inside each group, then sort the
		// groups as the client does. Custom names never collide with vanilla names.
		/** @var array<string, list<BlockStateDictionaryEntry>> $groups */
		$groups = [];
		foreach($target['vanilla'] as $i => $state){
			$groups[$target['names'][$i]][] = $state;
		}
		foreach($custom as $state){
			$groups[$state->getStateName()][] = $state;
		}
		$translator = $target['translator'];
		$dictionary = $translator->getBlockStateDictionary();
		$hashed = self::usesHashedNetworkIds($dictionary);
		// Hashed IDs do not depend on order, but keeping the same order makes both modes iterate identically.
		$keyed = [];
		$offset = 0;
		foreach(BlockPaletteBuilder::sortNames(array_keys($groups)) as $name){
			foreach($groups[$name] as $state){
				$id = $hashed ? self::hashNetworkId($state) : $offset++;
				if(isset($keyed[$id])){
					$existing = $keyed[$id];
					throw new RuntimeException('Block state ' . self::describeState($state) . " has the same network ID hash ($id) as " . self::describeState($existing) . '. Rename the block or one of its states.');
				}
				$keyed[$id] = $state;
			}
		}
		// Let the host build its own lookup table (including aliases such as NG's skull fallbacks) from the keyed
		// states. Host constructors use the array keys as IDs, so a hash-keyed array yields a hash-keyed lookup.
		$rebuilt = $this->addedPropertyDefaults === null
			? new BlockStateDictionary($keyed)
			: new BlockStateDictionary($keyed, $this->addedPropertyDefaults->getValue($dictionary));
		return ['translator' => $translator, 'states' => $keyed, 'lookup' => $this->stateDataToStateIdLookup->getValue($rebuilt)];
	}

	/** @param array{translator: BlockTranslator, states: array<int, BlockStateDictionaryEntry>, lookup: mixed} $plan */
	private function apply(array $plan): void {
		$translator = $plan['translator'];
		$dictionary = $translator->getBlockStateDictionary();
		// Move the new order and lookup into the dictionary that item translators and chunk encoders already reference.
		$this->states->setValue($dictionary, $plan['states']);
		$this->stateDataToStateIdLookup->setValue($dictionary, $plan['lookup']);
		$this->idMetaToStateIdLookupCache->setValue($dictionary, null); // rebuilt lazily by the host
		// Offset palettes renumber existing blocks, so cached translations refer to the old palette.
		$this->networkIdCache->setValue($translator, []);
		$this->fallbackStateId->setValue($translator, $dictionary->lookupStateIdFromData(BlockStateData::current(BlockTypeNames::INFO_UPDATE, [])) ??
			throw new AssumptionFailedError(BlockTypeNames::INFO_UPDATE . " should always exist")
		);
	}
}
