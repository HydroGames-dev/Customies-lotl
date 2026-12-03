<?php
declare(strict_types=1);

namespace customiesdevs\customies\item;

use Closure;
use customiesdevs\customies\network\ItemNetworkIds;
use customiesdevs\customies\util\NBT;
use customiesdevs\customies\util\RegistrationGuard;
use InvalidArgumentException;
use pocketmine\block\Block;
use pocketmine\data\bedrock\item\BlockItemIdMap;
use pocketmine\data\bedrock\item\SavedItemData;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\protocol\types\CacheableNbt;
use pocketmine\network\mcpe\protocol\types\ItemTypeEntry;
use pocketmine\utils\SingletonTrait;
use pocketmine\world\format\io\GlobalItemDataHandlers;
use ReflectionClass;
use function array_filter;
use function array_values;

final class CustomiesItemFactory {
	use SingletonTrait;

	/** Default values for item_properties */
	private const PROPERTY_DEFAULTS = [
		'allow_off_hand' => false, // Byte
		'can_destroy_in_creative' => true, // Byte
		'damage' => 0, // Int
		'enchantable_slot' => 'none', // String
		'enchantable_value' => 0, // Int
		'foil' => false, // Byte
		'frame_count' => 1, // Int
		'hand_equipped' => false, // Byte
		'liquid_clipped' => false, // Byte
		'max_stack_size' => 64, // Int
		'mining_speed' => 1.0, // Float
		'should_despawn' => true, // Byte
		'stacked_by_data' => false, // Byte
		'use_animation' => 0, // Int
		'use_duration' => 0, // Int
	];

	/** Order in which properties should appear in item_properties */
	private const PROPERTY_ORDER = [
		'allow_off_hand', // Byte
		'can_destroy_in_creative', // Byte
		'creative_category', // Int
		'creative_group', // String
		'damage', // Int
		'enchantable_slot', // String
		'enchantable_value', // Int
		'foil', // Byte
		'frame_count', // Int
		'hand_equipped', // Byte
		'hidden_in_commands', // Byte
		'hover_text_color', // String
		'liquid_clipped', // Byte
		'max_stack_size', // Int
		'minecraft:icon', // Compound|String
		'mining_speed', // Float
		'should_despawn', // Byte
		'stacked_by_data', // Byte
		'use_animation', // Int
		'use_duration', // Int
	];

	/** @var array<string, ItemTypeEntry> */
	private array $itemTableEntries = [];
	/** @var array<string, true> Items other servers behind the proxy register; this server only sends their definitions. */
	private array $networkOnly = [];
	/** @var array<string, int> Network IDs fixed by plan(); other identifiers keep clear of them. */
	private array $plannedIds = [];

	/**
	 * Get a custom item from its identifier. An exception will be thrown if the item is not registered.
	 * 
	 * @param string $identifier The string identifier for the item, usually in the format "namespace:item_name"
	 * @param int $amount The amount of the item to be returned
	 * @return Item The item instance
	 * @throws InvalidArgumentException if the item is not registered
	 */
	public function get(string $identifier, int $amount = 1): Item {
		$item = StringToItemParser::getInstance()->parse($identifier);
		if($item === null){
			throw new InvalidArgumentException("Custom item " . $identifier . " is not registered");
		}
		return $item->setCount($amount);
	}

	/**
	 * Returns all registered item table entries.
	 * 
	 * @return ItemTypeEntry[]
	 */
	public function getItemTableEntries(): array {
		return array_values($this->itemTableEntries);
	}

	/** Whether $identifier is only sent to clients for another server behind the proxy. */
	public function isNetworkOnly(string $identifier): bool {
		return isset($this->networkOnly[$identifier]);
	}

	/**
	 * Validate before changing any global registries. Block registration uses this too. $networkId is checked when
	 * given; Customies chooses network IDs itself (see ItemNetworkIds). @internal
	 */
	public function assertCanRegister(string $identifier, ?int $networkId = null): void {
		RegistrationGuard::assertOpen($identifier);
		RegistrationGuard::validateIdentifier($identifier);
		if(StringToItemParser::getInstance()->parse($identifier) !== null){
			throw new InvalidArgumentException("Item '$identifier' already has a parser alias. Check duplicate content plugins before registering it.");
		}
		if($networkId !== null && ($networkId < -32768 || $networkId > 32767)){
			throw new InvalidArgumentException("Item '$identifier' has network ID $networkId outside the signed 16-bit registry range.");
		}
		foreach(TypeConverter::getInstance()->getItemTypeDictionary()->getEntries() as $entry){
			if($entry->getStringId() === $identifier || $entry->getNumericId() === $networkId){
				throw new InvalidArgumentException("Item '$identifier' conflicts with registered item '{$entry->getStringId()}' (network ID {$entry->getNumericId()}). Allocate a unique type ID.");
			}
		}
	}

	/** The network ID $identifier gets now: its planned ID, else its hash slot or the next free one. */
	private function allocateNetworkId(string $identifier): int {
		$dictionary = TypeConverter::getInstance()->getItemTypeDictionary();
		$planned = $this->plannedIds[$identifier] ?? null;
		$reserved = array_flip($this->plannedIds);
		return ItemNetworkIds::next($planned ?? ItemNetworkIds::preferred($identifier), static function(int $id) use ($dictionary, $reserved, $identifier): bool {
			if(isset($reserved[$id]) && $reserved[$id] !== $identifier){ return true; }
			try {
				$dictionary->fromIntId($id);
				return true;
			} catch(\InvalidArgumentException){
				return false;
			}
		});
	}

	/**
	 * Reassigns every custom network ID from the sorted set of custom identifiers (see ItemNetworkIds::plan()), so
	 * servers with the same content send the same IDs whatever order it registered in. Customies calls this once at
	 * startup, before any client joins; workers receive the result. Returns identifier => network ID. @internal
	 * @param array<string, int>|null $plan a plan computed elsewhere (async workers), or null to compute it here
	 * @return array<string, int>
	 */
	public function planNetworkIds(?array $plan = null): array {
		if($plan === null){
			$vanilla = [];
			foreach(TypeConverter::getInstance()->getItemTypeDictionary()->getEntries() as $entry){
				if(!isset($this->itemTableEntries[$entry->getStringId()])){ $vanilla[$entry->getNumericId()] = true; }
			}
			$plan = ItemNetworkIds::plan(array_keys($this->itemTableEntries), static fn(int $id): bool => isset($vanilla[$id]));
		}
		$this->plannedIds = $plan;
		$replacements = [];
		foreach($this->itemTableEntries as $identifier => $entry){
			$id = $plan[$identifier] ?? null;
			if($id === null || $id === $entry->getNumericId()){ continue; }
			$replacements[$identifier] = self::withNetworkId($entry, $id);
		}
		if($replacements !== []){
			$this->replaceInDictionary($replacements);
			foreach($replacements as $identifier => $entry){ $this->itemTableEntries[$identifier] = $entry; }
		}
		return $plan;
	}

	/**
	 * Adds the client definition of an item another server behind the proxy registers. Players never hold it here;
	 * it is sent so that a client which joins this server first knows the item on the others. @internal
	 */
	public function registerNetworkItem(string $identifier, bool $componentBased, int $version, CompoundTag $nbt): void {
		RegistrationGuard::validateIdentifier($identifier);
		if(isset($this->itemTableEntries[$identifier])){ throw new InvalidArgumentException("Item already registered: " . $identifier); }
		$entry = self::withNetworkId(new ItemTypeEntry($identifier, 0, $componentBased, $version, new CacheableNbt($nbt)), $this->allocateNetworkId($identifier));
		$this->replaceInDictionary([$identifier => $entry]);
		$this->itemTableEntries[$identifier] = $entry;
		$this->networkOnly[$identifier] = true;
	}

	/** A copy of $entry under network ID $id; component NBT carries the ID too. */
	private static function withNetworkId(ItemTypeEntry $entry, int $id): ItemTypeEntry {
		$nbt = $entry->getComponentNbt()->getRoot();
		if($nbt->getTag('id') !== null){
			$nbt = clone $nbt;
			$nbt->setInt('id', $id);
		}
		return new ItemTypeEntry($entry->getStringId(), $id, $entry->isComponentBased(), $entry->getVersion(), new CacheableNbt($nbt));
	}

	/**
	 * Registers the item to the item factory and assigns it an ID. It also updates the required mappings and stores the
	 * item components if present.
	 * 
	 * @param Closure $itemFunc A closure that returns an instance of the item to be registered
	 * @param string $identifier The string identifier for the item, usually in the format "namespace:item_name"
	 * @param CreativeInventoryInfo $creativeInfo Creative inventory information for the item. Default set to `Equipment` Category.
	 * @throws InvalidArgumentException if the closure does not return an Item instance
	 */
	public function registerItem(
		Closure $itemFunc, 
		string $identifier, 
		CreativeInventoryInfo $creativeInfo = new CreativeInventoryInfo(CreativeInventoryInfo::CATEGORY_EQUIPMENT)
	): void {
		RegistrationGuard::assertOpen($identifier);
		RegistrationGuard::validateIdentifier($identifier);
		if(isset($this->itemTableEntries[$identifier])){ throw new InvalidArgumentException("Item already registered: " . $identifier); }
		$item = $itemFunc();
		if(!$item instanceof Item){
			throw new InvalidArgumentException("Class returned from closure is not a Item");
		}
		$this->assertCanRegister($identifier);
		// The client's ID comes from the identifier, not PocketMine's type ID, so it is the same on every server.
		$itemId = $this->allocateNetworkId($identifier);
		// Build before mapping, so malformed component data cannot leave a half-registered item.
		$nbt = $this->createItemNbt($item, $identifier, $itemId, $creativeInfo);

		GlobalItemDataHandlers::getDeserializer()->map($identifier, fn() => clone $item);
		GlobalItemDataHandlers::getSerializer()->map($item, fn() => new SavedItemData($identifier));
		StringToItemParser::getInstance()->register($identifier, fn() => clone $item);

		// Adding item components
		$componentBased = $item instanceof ItemComponents;
		// Registers the item to creative inventory
		CreativeInventoryInfo::registerCreativeInfo($item, $creativeInfo);
		// Create the NBT data for the item
		$entry = new ItemTypeEntry(
			$identifier,
			$itemId,
			$componentBased,
			$componentBased ? 1 : 0,
			new CacheableNbt($nbt)
		);
		$this->replaceInDictionary([$identifier => $entry]);
		$this->itemTableEntries[$identifier] = $entry;
	}

	/**
	 * Creates the CompoundTag for an item, including components and default properties.
	 */
	private function createItemNbt(Item $item, string $identifier, int $itemId, CreativeInventoryInfo $creativeInfo): CompoundTag {
		// Initialize item_properties with defaults
		$propertiesTag = CompoundTag::create();
		foreach(self::PROPERTY_DEFAULTS as $name => $default){
			$propertiesTag->setTag($name, NBT::getTagType($default));
		}
		// Set creative info
		$propertiesTag->setTag('creative_category', NBT::getTagType((int) $creativeInfo->getNumericCategory()));
		$propertiesTag->setTag('creative_group', NBT::getTagType((string) $creativeInfo->getGroup()));
		$propertiesTag->setByte("hidden_in_commands", 2);
		$tags = [];
		$componentsTag = CompoundTag::create();
		// Process each component
		if($item instanceof ItemComponents){
			foreach($item->getComponents() as $component){
				$name = $component->getName();
				$value = $component->getValue();
				$tag = NBT::getTagType($value) ?? throw new InvalidArgumentException("Component '$name' has an unsupported NBT value.");
				// Icon goes to item_properties
				if($name === 'minecraft:icon'){
					$propertiesTag->setTag('minecraft:icon', $tag);
					continue;
				}
				// Tags go to item_tags
				if($name === 'minecraft:tags'){
					$tags = $value['tags'] ?? [];
					$componentsTag->setTag('minecraft:tags', $tag);
					continue;
				}
				// Components with property mappings also update item_properties
				$mapping = $component->getPropertyMapping();
				if($mapping !== null){
					foreach($mapping as $prop => $propValue){
						if($prop === "use_duration"){
							$propertiesTag->setTag("use_duration", NBT::getTagType((int) round($propValue * 20)));
							continue;
						}
						$propertiesTag->setTag($prop, NBT::getTagType($propValue));
					}
				}
				// All components go to components tag
				$componentsTag->setTag($name, $tag);
			}
		}
		$propertiesTag = NBT::sortCompoundTag($propertiesTag, self::PROPERTY_ORDER);
		$components = CompoundTag::create()
			->setTag('item_properties', $propertiesTag)
			->setTag('item_tags', new ListTag(array_map(static fn(string $tag) => new StringTag($tag), array_values($tags))))
			->merge($componentsTag);

		return CompoundTag::create()
			->setTag('components', $components)
			->setInt('id', $itemId)
			->setString('name', $identifier);
	}

	/**
	 * Maps custom entries into the host's ItemTypeDictionary, replacing earlier mappings of the same identifiers. All
	 * old IDs are released before new ones are claimed, so two entries can swap IDs.
	 * @param array<string, ItemTypeEntry> $entries identifier => entry
	 */
	private function replaceInDictionary(array $entries): void {
		$dictionary = TypeConverter::getInstance()->getItemTypeDictionary();
		$reflection = new ReflectionClass($dictionary);
		$intToString = $reflection->getProperty("intToStringIdMap");
		$stringToInt = $reflection->getProperty("stringToIntMap");
		$itemTypes = $reflection->getProperty("itemTypes");
		/** @var array<int, string> $intToStringValue */
		$intToStringValue = $intToString->getValue($dictionary);
		/** @var array<string, int> $stringToIntValue */
		$stringToIntValue = $stringToInt->getValue($dictionary);
		/** @var ItemTypeEntry[] $itemTypesValue */
		$itemTypesValue = $itemTypes->getValue($dictionary);

		foreach($entries as $identifier => $entry){
			$old = $stringToIntValue[$identifier] ?? null;
			if($old !== null && ($intToStringValue[$old] ?? null) === $identifier){ unset($intToStringValue[$old]); }
		}
		foreach($entries as $identifier => $entry){
			$intToStringValue[$entry->getNumericId()] = $identifier;
			$stringToIntValue[$identifier] = $entry->getNumericId();
		}
		$itemTypesValue = array_values(array_filter($itemTypesValue, static fn(ItemTypeEntry $e): bool => !isset($entries[$e->getStringId()])));
		foreach($entries as $entry){ $itemTypesValue[] = $entry; }

		$intToString->setValue($dictionary, $intToStringValue);
		$stringToInt->setValue($dictionary, $stringToIntValue);
		$itemTypes->setValue($dictionary, $itemTypesValue);
	}

	/**
	 * Registers the required mappings for the block to become an item that can be placed etc. It is assigned an ID that
	 * correlates to its block ID.
	 * @param string $identifier The string identifier for the block item, usually in the format "namespace:block_name"
	 * @param Block $block The block instance to be registered as an item
	 */
	public function registerBlockItem(string $identifier, Block $block): void {
		if(isset($this->itemTableEntries[$identifier])){ throw new InvalidArgumentException("Item already registered: " . $identifier); }
		$this->assertCanRegister($identifier);
		$itemId = $this->allocateNetworkId($identifier);
		// Some plugin inventories retain only Name/meta/NBT instead of a Block tag.
		// Native full block-state data still goes through the block deserializer.
		GlobalItemDataHandlers::getDeserializer()->map($identifier, static fn() => $block->asItem());
		StringToItemParser::getInstance()->registerBlock($identifier, fn() => clone $block);
		$entry = new ItemTypeEntry($identifier, $itemId, false, 2, new CacheableNbt(CompoundTag::create()));

		$this->replaceInDictionary([$identifier => $entry]);
		$this->itemTableEntries[$identifier] = $entry;

		$blockItemIdMap = BlockItemIdMap::getInstance();
		$reflection = new ReflectionClass($blockItemIdMap);

		$itemToBlockId = $reflection->getProperty("itemToBlockId");
		 /** @var array<string, string> $itemToBlockIdValue */
		$itemToBlockIdValue = $itemToBlockId->getValue($blockItemIdMap);
		$itemToBlockId->setValue($blockItemIdMap, $itemToBlockIdValue + [$identifier => $identifier]);
		$blockToItemId = $reflection->getProperty("blockToItemId");
		$blockToItemId->setValue($blockItemIdMap, $blockToItemId->getValue($blockItemIdMap) + [$identifier => $identifier]);
	}
}
