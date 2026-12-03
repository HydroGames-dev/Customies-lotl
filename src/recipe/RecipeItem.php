<?php
declare(strict_types=1);

namespace customiesdevs\customies\recipe;

use InvalidArgumentException;
use pocketmine\data\bedrock\block\BlockStateDeserializeException;
use pocketmine\data\bedrock\item\ItemTypeDeserializeException;
use pocketmine\data\bedrock\PotionTypeIdMap;
use pocketmine\data\SavedDataLoadingException;
use pocketmine\item\Item;
use pocketmine\item\PotionType;
use pocketmine\item\StringToItemParser;
use pocketmine\world\format\io\GlobalItemDataHandlers;
use function count;
use function ctype_digit;
use function explode;
use function implode;
use function str_contains;
use function str_replace;
use function str_starts_with;
use function strlen;
use function strtolower;
use function substr;
use function trim;

/**
 * Finds items by Bedrock identifier for recipes: vanilla items, Customies items and custom block items.
 */
final class RecipeItem {

	public const POTION_TYPE_PREFIX = 'minecraft:potion_type:';

	/** Bedrock potion type names that differ from PocketMine's names, after underscores are removed. */
	private const POTION_ALIASES = ['speed' => 'swiftness', 'decay' => 'wither'];

	private function __construct() {}

	/**
	 * Returns the item with this identifier. A trailing `:<data>` selects a legacy data value, as Bedrock recipe
	 * files allow (`minecraft:wool:4`).
	 *
	 * @throws InvalidArgumentException if the identifier does not name a known item
	 */
	public static function get(string $identifier, int $count = 1): Item {
		return self::tryGet($identifier, $count) ?? throw new InvalidArgumentException("Unknown item '$identifier'");
	}

	/**
	 * Returns the item with this identifier, or null if the server does not know it.
	 */
	public static function tryGet(string $identifier, int $count = 1, int $data = 0): ?Item {
		if($count < 1 || $count > 255){
			throw new InvalidArgumentException("Item count for '$identifier' must be 1-255, got $count");
		}
		[$identifier, $data] = self::splitData(trim($identifier), $data);
		if($identifier === ''){
			return null;
		}
		$item = null;
		if($data === 0){
			$item = StringToItemParser::getInstance()->parse($identifier);
		}
		if($item === null && str_contains($identifier, ':')){
			try{
				$stack = GlobalItemDataHandlers::getUpgrader()->upgradeItemTypeDataString($identifier, $data, $count, null);
				$item = GlobalItemDataHandlers::getDeserializer()->deserializeStack($stack);
			}catch(SavedDataLoadingException|ItemTypeDeserializeException|BlockStateDeserializeException){
				return null;
			}
		}
		if($item === null || $item->isNull()){
			return null;
		}
		return $item->setCount($count);
	}

	/**
	 * Returns the potion type for a Bedrock name such as `awkward`, `long_nightvision` or
	 * `minecraft:potion_type:strong_healing`, or null if there is none.
	 */
	public static function potionType(string $name): ?PotionType {
		$name = strtolower(trim($name));
		if(str_starts_with($name, self::POTION_TYPE_PREFIX)){
			$name = substr($name, strlen(self::POTION_TYPE_PREFIX));
		}
		$prefix = '';
		foreach(['long_', 'strong_'] as $modifier){
			if(str_starts_with($name, $modifier)){
				$prefix = $modifier;
				$name = substr($name, strlen($modifier));
				break;
			}
		}
		$base = str_replace('_', '', $name);
		$wanted = str_replace('_', '', $prefix) . (self::POTION_ALIASES[$base] ?? $base);
		foreach(PotionType::cases() as $type){
			if(str_replace('_', '', strtolower($type->name)) === $wanted){
				return $type;
			}
		}
		return null;
	}

	/**
	 * Returns a potion container (`minecraft:potion`, `minecraft:splash_potion` or `minecraft:lingering_potion`)
	 * holding this potion type.
	 */
	public static function potion(string $container, PotionType $type): Item {
		$item = self::tryGet($container, 1, PotionTypeIdMap::getInstance()->toId($type));
		return $item ?? throw new InvalidArgumentException("Unknown potion container '$container'");
	}

	/**
	 * Returns the Bedrock identifier the server saves this item with.
	 */
	public static function savedId(Item $item): string {
		return GlobalItemDataHandlers::getSerializer()->serializeType($item)->getName();
	}

	/**
	 * @return array{string, int}
	 */
	private static function splitData(string $identifier, int $data): array {
		$parts = explode(':', $identifier);
		if(count($parts) === 3 && $parts[2] !== '' && ctype_digit($parts[2])){
			if($data !== 0){
				throw new InvalidArgumentException("Item '$identifier' gives a data value twice");
			}
			[$identifier, $data] = [implode(':', [$parts[0], $parts[1]]), (int) $parts[2]];
		}
		if($data < 0 || $data > 32767){
			throw new InvalidArgumentException("Data value for '$identifier' must be 0-32767, got $data");
		}
		return [$identifier, $data];
	}
}
