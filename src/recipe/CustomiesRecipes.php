<?php
declare(strict_types=1);

namespace customiesdevs\customies\recipe;

use InvalidArgumentException;
use pocketmine\crafting\CraftingManager;
use pocketmine\crafting\CraftingRecipe;
use pocketmine\crafting\ExactRecipeIngredient;
use pocketmine\crafting\FurnaceRecipe;
use pocketmine\crafting\FurnaceType;
use pocketmine\crafting\MetaWildcardRecipeIngredient;
use pocketmine\crafting\PotionContainerChangeRecipe;
use pocketmine\crafting\PotionTypeRecipe;
use pocketmine\crafting\RecipeIngredient;
use pocketmine\crafting\ShapedRecipe;
use pocketmine\crafting\ShapelessRecipe;
use pocketmine\crafting\ShapelessRecipeType;
use pocketmine\item\Item;
use pocketmine\item\PotionType;
use pocketmine\Server;
use pocketmine\utils\SingletonTrait;
use WeakMap;
use function array_keys;
use function array_map;
use function array_values;
use function count;
use function get_debug_type;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function preg_match;
use function strlen;

/**
 * Registers crafting, furnace and brewing recipes that use custom items, item tags and custom crafting tables.
 *
 * Every method registers the recipe immediately. Register recipes in onEnable(): the client receives the recipe
 * list when it joins, so players already online see new recipes after they rejoin.
 */
final class CustomiesRecipes {
	use SingletonTrait;

	public const CRAFTING_TABLE = 'crafting_table';
	public const STONECUTTER = 'stonecutter';
	public const CARTOGRAPHY_TABLE = 'cartography_table';
	public const SMITHING_TABLE = 'smithing_table';
	public const BREWING_STAND = 'brewing_stand';

	/** Furnace recipe tags and the furnaces they belong to. */
	public const FURNACE_TAGS = [
		'furnace' => FurnaceType::FURNACE,
		'blast_furnace' => FurnaceType::BLAST_FURNACE,
		'smoker' => FurnaceType::SMOKER,
		'campfire' => FurnaceType::CAMPFIRE,
		'soul_campfire' => FurnaceType::SOUL_CAMPFIRE,
	];

	/** Shapeless recipe tags handled by a vanilla station other than the crafting table. */
	private const SHAPELESS_TYPES = [
		self::STONECUTTER => ShapelessRecipeType::STONECUTTER,
		self::CARTOGRAPHY_TABLE => ShapelessRecipeType::CARTOGRAPHY,
		self::SMITHING_TABLE => ShapelessRecipeType::SMITHING,
	];

	public const POTION_CONTAINERS = ['minecraft:potion', 'minecraft:splash_potion', 'minecraft:lingering_potion'];

	/** @var WeakMap<CraftingRecipe, string> Crafting recipes for a custom crafting table, by table tag. */
	private WeakMap $tableTags;
	/** @var array<string, true> */
	private array $identifiers = [];

	public function __construct(private ?CraftingManager $manager = null) {
		$this->tableTags = new WeakMap();
	}

	public function getCraftingManager(): CraftingManager {
		return $this->manager ?? Server::getInstance()->getCraftingManager();
	}

	/**
	 * Registers a shaped crafting recipe.
	 *
	 * @param list<string> $pattern Up to three rows of up to three characters; a space is an empty slot.
	 * @param array<string, Item|string|RecipeIngredient> $key The ingredient for each pattern character.
	 * @param Item|string|list<Item|string> $result One or more result items.
	 * @param string $tag `crafting_table`, or the tag of a custom crafting table (see CraftingTableComponent).
	 */
	public function shaped(array $pattern, array $key, Item|string|array $result, string $tag = self::CRAFTING_TABLE): ShapedRecipe {
		$this->assertCraftingTag($tag, 'Shaped recipes');
		$ingredients = [];
		foreach($key as $symbol => $value){
			$ingredients[(string) $symbol] = Ingredient::of($value);
		}
		try{
			$recipe = new ShapedRecipe(array_values($pattern), $ingredients, self::results($result));
		}catch(\TypeError $e){
			throw new InvalidArgumentException('Invalid shaped recipe: ' . $e->getMessage(), 0, $e);
		}
		$this->tagRecipe($recipe, $tag);
		$this->getCraftingManager()->registerShapedRecipe($recipe);
		return $recipe;
	}

	/**
	 * Registers a shapeless recipe. An item with a count of N counts as N ingredients.
	 *
	 * @param list<Item|string|RecipeIngredient> $ingredients At most nine.
	 * @param Item|string|list<Item|string> $result One or more result items.
	 * @param string $tag `crafting_table`, `stonecutter`, `cartography_table`, `smithing_table`, or the tag of a
	 *                    custom crafting table.
	 */
	public function shapeless(array $ingredients, Item|string|array $result, string $tag = self::CRAFTING_TABLE): ShapelessRecipe {
		$type = self::SHAPELESS_TYPES[$tag] ?? null;
		if($type === null){
			$this->assertCraftingTag($tag, 'Shapeless recipes');
		}
		$list = [];
		foreach($ingredients as $value){
			$repeat = $value instanceof Item ? $value->getCount() : 1;
			$ingredient = Ingredient::of($value);
			for($i = 0; $i < $repeat; ++$i){
				$list[] = $ingredient;
			}
		}
		if($list === []){
			throw new InvalidArgumentException('Shapeless recipes need at least one ingredient');
		}
		$recipe = new ShapelessRecipe($list, self::results($result), $type ?? ShapelessRecipeType::CRAFTING);
		if($type === null){
			$this->tagRecipe($recipe, $tag);
		}
		$this->getCraftingManager()->registerShapelessRecipe($recipe);
		return $recipe;
	}

	/**
	 * Registers a stonecutter recipe: one input item becomes the result.
	 */
	public function stonecutter(Item|string|RecipeIngredient $input, Item|string $result): ShapelessRecipe {
		return $this->shapeless([$input instanceof Item ? (clone $input)->setCount(1) : $input], $result, self::STONECUTTER);
	}

	/**
	 * Registers a smelting recipe in one or more furnaces.
	 *
	 * @param string|list<string> $tags Any of `furnace`, `blast_furnace`, `smoker`, `campfire` and `soul_campfire`.
	 * @return list<FurnaceRecipe>
	 */
	public function furnace(Item|string|RecipeIngredient $input, Item|string $result, string|array $tags = 'furnace'): array {
		$tags = is_string($tags) ? [$tags] : $tags;
		if($tags === []){
			throw new InvalidArgumentException('Furnace recipes need at least one tag');
		}
		$ingredient = Ingredient::of($input);
		$output = self::results($result);
		if(count($output) !== 1){
			throw new InvalidArgumentException('Furnace recipes have exactly one result');
		}
		$types = [];
		foreach($tags as $tag){
			$types[] = self::FURNACE_TAGS[$tag] ?? throw new InvalidArgumentException("Unknown furnace tag '$tag'; use one of " . implode(', ', array_keys(self::FURNACE_TAGS)));
		}
		$recipes = [];
		foreach($types as $type){
			$recipe = new FurnaceRecipe($output[0], $ingredient);
			$this->getCraftingManager()->getFurnaceRecipeManager($type)->register($recipe);
			$recipes[] = $recipe;
		}
		return $recipes;
	}

	/**
	 * Registers a brewing recipe from one item to another, such as one potion to another.
	 */
	public function brewingMix(Item|string|RecipeIngredient $input, Item|string|RecipeIngredient $reagent, Item|string $output): PotionTypeRecipe {
		$input = self::brewingIngredient($input, 'input');
		$recipe = new PotionTypeRecipe($input, self::brewingIngredient($reagent, 'reagent'), self::results($output)[0]);
		$this->getCraftingManager()->registerPotionTypeRecipe($recipe);
		return $recipe;
	}

	/**
	 * Registers a brewing recipe between potion types, for normal, splash and lingering potions, as Bedrock's
	 * `minecraft:recipe_brewing_mix` does.
	 *
	 * @return list<PotionTypeRecipe>
	 */
	public function brewingPotion(PotionType $input, Item|string|RecipeIngredient $reagent, PotionType $output): array {
		$recipes = [];
		foreach(self::POTION_CONTAINERS as $container){
			$recipes[] = $this->brewingMix(RecipeItem::potion($container, $input), $reagent, RecipeItem::potion($container, $output));
		}
		return $recipes;
	}

	/**
	 * Registers a brewing recipe that changes the container and keeps the potion type, such as potion to splash
	 * potion with gunpowder.
	 */
	public function brewingContainer(string $input, Item|string|RecipeIngredient $reagent, string $output): PotionContainerChangeRecipe {
		$inputId = RecipeItem::savedId(RecipeItem::get($input));
		$outputId = RecipeItem::savedId(RecipeItem::get($output));
		$recipe = new PotionContainerChangeRecipe($inputId, self::brewingIngredient($reagent, 'reagent'), $outputId);
		$this->getCraftingManager()->registerPotionContainerChangeRecipe($recipe);
		return $recipe;
	}

	/**
	 * Returns the crafting table tag of a crafting recipe: the custom tag it was registered with, or
	 * `crafting_table`.
	 */
	public function getTableTag(CraftingRecipe $recipe): string {
		return $this->tableTags[$recipe] ?? self::CRAFTING_TABLE;
	}

	/**
	 * Returns true when any registered recipe belongs to a custom crafting table.
	 */
	public function hasCustomTables(): bool {
		return count($this->tableTags) > 0;
	}

	/**
	 * Loads one Bedrock behavior pack recipe file from a string.
	 */
	public function loadJson(string $json, string $source = 'recipe'): RecipeLoadResult {
		return (new BedrockRecipeLoader($this))->load($json, $source);
	}

	/**
	 * Loads one Bedrock behavior pack recipe file.
	 */
	public function loadFile(string $path): RecipeLoadResult {
		return (new BedrockRecipeLoader($this))->loadFile($path);
	}

	/**
	 * Loads every `.json` file in a directory and its subdirectories, in name order, like a behavior pack's
	 * `recipes` folder.
	 */
	public function loadDirectory(string $path): RecipeLoadResult {
		return (new BedrockRecipeLoader($this))->loadDirectory($path);
	}

	/**
	 * @internal Reserves a Bedrock recipe identifier. Identifiers are unique, as in a behavior pack.
	 */
	public function claimIdentifier(string $identifier): void {
		if(isset($this->identifiers[$identifier])){
			throw new InvalidArgumentException("Recipe '$identifier' is already registered");
		}
		$this->identifiers[$identifier] = true;
	}

	/**
	 * @internal Frees an identifier whose recipe failed to register.
	 */
	public function releaseIdentifier(string $identifier): void {
		unset($this->identifiers[$identifier]);
	}

	/**
	 * Returns true if the tag can be used by a crafting recipe on a custom crafting table.
	 */
	public static function isValidTableTag(string $tag): bool {
		return strlen($tag) > 0 && strlen($tag) <= 64 && preg_match('/^[A-Za-z0-9_.:\-]+$/', $tag) === 1;
	}

	private function assertCraftingTag(string $tag, string $kind): void {
		if(isset(self::SHAPELESS_TYPES[$tag]) || isset(self::FURNACE_TAGS[$tag]) || $tag === self::BREWING_STAND){
			throw new InvalidArgumentException("$kind cannot use the '$tag' tag");
		}
		if(!self::isValidTableTag($tag)){
			throw new InvalidArgumentException("Invalid crafting table tag '$tag': use 1-64 letters, digits, '_', '-', '.' or ':'");
		}
	}

	private function tagRecipe(CraftingRecipe $recipe, string $tag): void {
		if($tag !== self::CRAFTING_TABLE){
			$this->tableTags[$recipe] = $tag;
		}
	}

	/**
	 * @param Item|string|list<Item|string> $result
	 * @return list<Item>
	 */
	private static function results(Item|string|array $result): array {
		$list = is_array($result) ? $result : [$result];
		if($list === []){
			throw new InvalidArgumentException('A recipe needs at least one result');
		}
		return array_values(array_map(static function(mixed $item): Item {
			if(is_string($item)){
				return RecipeItem::get($item);
			}
			if(!$item instanceof Item){
				throw new InvalidArgumentException('Recipe results must be items or item identifiers, got ' . get_debug_type($item));
			}
			if($item->isNull()){
				throw new InvalidArgumentException('Recipe results cannot be air');
			}
			return clone $item;
		}, $list));
	}

	/**
	 * The client receives brewing ingredients as exact item IDs, so item tags cannot be sent.
	 */
	private static function brewingIngredient(Item|string|RecipeIngredient $value, string $role): RecipeIngredient {
		$ingredient = Ingredient::of($value);
		if(!$ingredient instanceof ExactRecipeIngredient && !$ingredient instanceof MetaWildcardRecipeIngredient){
			throw new InvalidArgumentException("The brewing $role must be an item, not an item tag");
		}
		return $ingredient;
	}

	/**
	 * @internal
	 * @return list<string>
	 */
	public static function furnaceTagNames(): array {
		return array_keys(self::FURNACE_TAGS);
	}

	/**
	 * @internal
	 */
	public static function isShapelessStation(string $tag): bool {
		return isset(self::SHAPELESS_TYPES[$tag]);
	}

	/**
	 * @internal
	 */
	public static function isKnownStation(string $tag): bool {
		return in_array($tag, [self::CRAFTING_TABLE, self::BREWING_STAND], true) || isset(self::SHAPELESS_TYPES[$tag]) || isset(self::FURNACE_TAGS[$tag]);
	}
}
