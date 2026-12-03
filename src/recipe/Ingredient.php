<?php
declare(strict_types=1);

namespace customiesdevs\customies\recipe;

use InvalidArgumentException;
use pocketmine\crafting\ExactRecipeIngredient;
use pocketmine\crafting\MetaWildcardRecipeIngredient;
use pocketmine\crafting\RecipeIngredient;
use pocketmine\crafting\TagWildcardRecipeIngredient;
use pocketmine\item\Item;
use function preg_match;
use function strlen;

/**
 * Builds recipe ingredients. A string is an item identifier; use tag() for item tags.
 */
final class Ingredient {

	private function __construct() {}

	/**
	 * Converts an item, an item identifier or an existing ingredient into an ingredient.
	 */
	public static function of(Item|string|RecipeIngredient $value): RecipeIngredient {
		return $value instanceof RecipeIngredient ? $value : self::item($value);
	}

	/**
	 * Accepts exactly this item. The count and NBT (custom name, lore, enchantments) are ignored, as on the client.
	 */
	public static function item(Item|string $item): ExactRecipeIngredient {
		$item = $item instanceof Item ? (clone $item)->setCount(1) : RecipeItem::get($item);
		if($item->isNull()){
			throw new InvalidArgumentException('Recipe ingredients cannot be air');
		}
		// The host compares NBT when the ingredient has any, but the client matches by ID and data only. Lore set in a
		// custom item's constructor would otherwise make the server refuse renamed stacks or stacks with older lore.
		$item->clearNamedTag();
		return new ExactRecipeIngredient($item);
	}

	/**
	 * Accepts any item with this tag, such as `minecraft:planks`. Customies items join the tags listed in
	 * their ItemTagsComponent.
	 */
	public static function tag(string $tag): TagWildcardRecipeIngredient {
		if(strlen($tag) === 0 || strlen($tag) > 256 || preg_match('/\s/', $tag) === 1){
			throw new InvalidArgumentException("Invalid item tag '$tag'");
		}
		return new TagWildcardRecipeIngredient($tag);
	}

	/**
	 * Accepts this item with any damage or data value, for example a worn tool.
	 */
	public static function anyMeta(string $identifier): MetaWildcardRecipeIngredient {
		$item = RecipeItem::get($identifier);
		return new MetaWildcardRecipeIngredient(RecipeItem::savedId($item));
	}
}
