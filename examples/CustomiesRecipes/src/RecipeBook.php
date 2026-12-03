<?php
declare(strict_types=1);
namespace customiesdevs\recipes;

use customiesdevs\customies\recipe\CustomiesRecipes;
use customiesdevs\customies\recipe\Ingredient;
use customiesdevs\customies\recipe\RecipeItem;
use customiesdevs\customies\recipe\RecipeLoadResult;
use pocketmine\crafting\FurnaceRecipe;
use pocketmine\crafting\PotionContainerChangeRecipe;
use pocketmine\crafting\PotionTypeRecipe;
use pocketmine\crafting\ShapedRecipe;
use pocketmine\crafting\ShapelessRecipe;
use pocketmine\item\PotionType;

/**
 * Every recipe of the Moonstone Workshop that is written in PHP. The recipe files in resources/recipes add the rest.
 */
final class RecipeBook {

	/**
	 * Registers the PHP recipes, one of each kind CustomiesRecipes supports.
	 *
	 * @return array<string, ShapedRecipe|ShapelessRecipe|PotionTypeRecipe|PotionContainerChangeRecipe|list<FurnaceRecipe>|list<PotionTypeRecipe>>
	 */
	public static function register(CustomiesRecipes $recipes): array {
		$r = [];

		// Shaped recipes at the crafting table (and at the Jeweller's Table, which also has the crafting_table tag).
		$r['moonstone_block'] = $recipes->shaped(
			['MMM', 'MMM', 'MMM'],
			['M' => 'recipes:moonstone'],
			'recipes:moonstone_block'
		);
		// A result with a count: four blocks give four bricks.
		$r['moonstone_bricks'] = $recipes->shaped(
			['BB', 'BB'],
			['B' => 'recipes:moonstone_block'],
			RecipeItem::get('recipes:moonstone_bricks', 4)
		);
		// An item tag ingredient (any planks, including Driftwood Planks) and an any-damage ingredient.
		$r['alchemy_bench'] = $recipes->shaped(
			['GMG', 'PFP', 'PPP'],
			[
				'G' => 'minecraft:glass_bottle',
				'M' => 'recipes:moonstone',
				'F' => Ingredient::anyMeta('minecraft:flint_and_steel'),
				'P' => Ingredient::tag('minecraft:planks'),
			],
			'recipes:alchemy_bench'
		);
		$r['jewellers_table'] = $recipes->shaped(
			['IMI', 'PPP', 'P P'],
			['I' => 'minecraft:gold_ingot', 'M' => 'recipes:moonstone', 'P' => Ingredient::tag('minecraft:planks')],
			'recipes:jewellers_table'
		);

		// Shapeless recipes. An Item with a count of 4 stands for four ingredients.
		$r['moonstone_from_dust'] = $recipes->shapeless(
			[RecipeItem::get('recipes:moonstone_dust', 4)],
			'recipes:moonstone'
		);
		$r['moonstone_from_block'] = $recipes->shapeless(
			['recipes:moonstone_block'],
			RecipeItem::get('recipes:moonstone', 9)
		);
		$r['driftwood_plank'] = $recipes->shapeless(
			[Ingredient::tag('minecraft:logs'), 'minecraft:sand'],
			RecipeItem::get('recipes:driftwood_plank', 4)
		);

		// Stonecutter: one input item, one result each. Two recipes for one input give the player a choice.
		$r['cut_bricks'] = $recipes->stonecutter('recipes:moonstone_block', 'recipes:moonstone_bricks');
		$r['cut_dust'] = $recipes->stonecutter('recipes:moonstone', RecipeItem::get('recipes:moonstone_dust', 4));

		// Shapeless recipes for the other vanilla stations.
		$r['star_chart'] = $recipes->shapeless(['minecraft:paper', 'recipes:moonstone_dust'], 'recipes:star_chart', CustomiesRecipes::CARTOGRAPHY_TABLE);
		$r['gilded_ring'] = $recipes->shapeless(['recipes:moonstone_ring', 'minecraft:gold_ingot'], 'recipes:gilded_ring', CustomiesRecipes::SMITHING_TABLE);

		// Furnaces: one call registers the recipe in every furnace it names.
		$r['smelt_moonstone'] = $recipes->furnace('recipes:raw_moonstone', 'recipes:moonstone', ['furnace', 'blast_furnace']);
		$r['roast_glowcap'] = $recipes->furnace('recipes:glowcap', 'recipes:roasted_glowcap', ['furnace', 'smoker', 'campfire', 'soul_campfire']);

		// Brewing. brewingPotion() registers the potion, splash and lingering forms.
		$r['brew_night_vision'] = $recipes->brewingPotion(PotionType::AWKWARD, 'recipes:roasted_glowcap', PotionType::NIGHT_VISION);
		$r['brew_slow_falling'] = $recipes->brewingPotion(PotionType::AWKWARD, 'recipes:moonstone_dust', PotionType::SLOW_FALLING);
		$r['brew_moonlight_tonic'] = $recipes->brewingMix('recipes:murky_tonic', 'recipes:moonstone_dust', 'recipes:moonlight_tonic');
		$r['brew_lingering'] = $recipes->brewingContainer('minecraft:splash_potion', 'recipes:cloud_pollen', 'minecraft:lingering_potion');

		// Station-only recipes: the last argument is the tag of a custom crafting table.
		$r['cloud_pollen'] = $recipes->shapeless(
			['recipes:glowcap', 'minecraft:sugar'],
			RecipeItem::get('recipes:cloud_pollen', 2),
			Workshop::ALCHEMY
		);
		$r['moonstone_ring'] = $recipes->shaped(
			[' N ', 'NMN', ' N '],
			['N' => 'minecraft:gold_nugget', 'M' => 'recipes:moonstone'],
			'recipes:moonstone_ring',
			Workshop::JEWELLERY
		);

		return $r;
	}

	/**
	 * Loads the behavior pack style recipe files. Unsupported recipes are listed in the result, not thrown.
	 */
	public static function loadFiles(CustomiesRecipes $recipes, string $directory): RecipeLoadResult {
		return $recipes->loadDirectory($directory);
	}

	/**
	 * Counts registered recipe objects: a furnace or brewingPotion() call registers several.
	 *
	 * @param array<string, object|list<object>> $registered
	 */
	public static function countRecipes(array $registered): int {
		$count = 0;
		foreach($registered as $entry){
			$count += is_array($entry) ? count($entry) : 1;
		}
		return $count;
	}
}
