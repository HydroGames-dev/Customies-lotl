<?php
declare(strict_types=1);
namespace customiesdevs\recipes;

use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\item\CreativeInventoryInfo;
use customiesdevs\customies\item\CustomiesItemFactory;
use pocketmine\block\BlockTypeIds;
use pocketmine\item\ItemTypeIds;

/**
 * Every item and block of the Moonstone Workshop, with the lore that explains which recipe feature it demonstrates.
 */
final class Workshop {
	public const PREFIX = 'recipes:';

	/** Crafting tag of the Alchemy Bench. Recipes with this tag appear only there. */
	public const ALCHEMY = 'recipes:alchemy';
	/** Crafting tag of the Jeweller's Table. Recipes with this tag appear only there. */
	public const JEWELLERY = 'recipes:jewellery';

	/**
	 * Item key => [display name, lore, item tags].
	 * @var array<string, array{string, list<string>, list<string>}>
	 */
	public const ITEMS = [
		'raw_moonstone' => ['Raw Moonstone', [
			'Smelts into Moonstone in a furnace or a blast furnace.',
			'Shows furnace() with two furnace tags at once.',
		], []],
		'moonstone' => ['Moonstone', [
			'The workshop gem. Nine make a Block of Moonstone (shaped 3x3).',
			'Stonecutter: one Moonstone gives 4 Moonstone Dust.',
		], []],
		'moonstone_dust' => ['Moonstone Dust', [
			'Four dust make one Moonstone: shapeless, one Item with a count of 4.',
			'Brewing: Awkward Potion to Slow Falling (brewingPotion).',
			'Brewing: Murky Tonic to Moonlight Tonic (brewingMix).',
			'Recipe file: smelts into light blue stained glass (minecraft:stained_glass:3).',
		], []],
		'glowcap' => ['Glowcap', [
			'Cook it in a furnace, smoker, campfire or soul campfire.',
			'Shows furnace() with four furnace tags at once.',
			'Recipe file: lengthens Night Vision potions at a brewing stand.',
		], []],
		'roasted_glowcap' => ['Roasted Glowcap', [
			'Brewing: Awkward Potion to Night Vision.',
			'One brewingPotion() call covers potion, splash and lingering.',
		], []],
		'cloud_pollen' => ['Cloud Pollen', [
			'Alchemy Bench only (shapeless recipe with the recipes:alchemy tag).',
			'Brewing: splash potion to lingering potion, same effect (brewingContainer).',
			'Recipe file: potion to splash potion (minecraft:recipe_brewing_container).',
		], []],
		'driftwood_plank' => ['Driftwood Plank', [
			'Carries the minecraft:planks item tag (ItemTagsComponent).',
			'Vanilla recipes for sticks, crafting tables and chests accept it.',
			'Made from any log and sand: shapeless with Ingredient::tag().',
		], ['minecraft:planks', 'recipes:driftwood']],
		'murky_tonic' => ['Murky Tonic', [
			'Alchemy Bench only, from a recipe file with comments.',
			'Three bottles, a glowcap and a water bucket; the bucket comes back empty.',
			'Brewing: add Moonstone Dust for Moonlight Tonic (brewingMix).',
		], []],
		'moonlight_tonic' => ['Moonlight Tonic', [
			'Brewed from Murky Tonic and Moonstone Dust.',
			'Shows brewingMix(): one item becomes another item.',
		], []],
		'moonstone_ring' => ['Moonstone Ring', [
			"Jeweller's Table only (shaped recipe with the recipes:jewellery tag).",
			'The server refuses this recipe at any other table or in the inventory.',
		], []],
		'gilded_ring' => ['Gilded Moonstone Ring', [
			'A Moonstone Ring and a gold ingot, registered with the smithing_table tag.',
			'The smithing screen of current clients uses template recipes,',
			'so this shapeless smithing recipe may not show there.',
		], []],
		'moonstone_amulet' => ['Moonstone Amulet', [
			"Jeweller's Table only, from a shaped recipe file.",
			'The file also has priority, group, unlock and an unused key.',
		], []],
		'moonstone_lens' => ['Moonstone Lens', [
			"Craft it at the Alchemy Bench or the Jeweller's Table.",
			'One recipe file with both table tags registers one recipe per tag.',
		], []],
		'jewel_case' => ['Jewel Case', [
			"Jeweller's Table only, from a recipe file.",
			'Its lining is minecraft:wool:4 (yellow wool, Bedrock data form);',
			'its shears use data -1, so shears of any wear are accepted.',
		], []],
		'prospector_charm' => ['Prospector\'s Charm', [
			'Crafting table, from a shapeless recipe file.',
			'Takes an iron pickaxe with data 32767: any wear is accepted,',
			'and yellow wool written as {"item": "minecraft:wool", "data": 4}.',
		], []],
		'star_chart' => ['Star Chart', [
			'Cartography table: paper and Moonstone Dust.',
			'Shapeless recipe with the cartography_table tag.',
		], []],
	];

	/**
	 * Block key => [display name, lore, crafting table tags or null for a plain block].
	 * @var array<string, array{string, list<string>, list<string>|null}>
	 */
	public const BLOCKS = [
		'moonstone_block' => ['Block of Moonstone', [
			'Nine Moonstone in a 3x3 grid make one (shaped).',
			'A shapeless recipe turns it back into nine Moonstone.',
			'Stonecutter: one block gives Moonstone Bricks.',
		], null],
		'moonstone_bricks' => ['Moonstone Bricks', [
			'Stonecutter from a Block of Moonstone (stonecutter()).',
			'Shaped: four blocks in a square give 4 bricks (a result count).',
		], null],
		'alchemy_bench' => ['Alchemy Bench', [
			'Custom crafting table with the tag recipes:alchemy.',
			'Shows and crafts only alchemy recipes; vanilla recipes are refused here.',
			'Recipe: planks tag, and flint and steel of any wear (Ingredient::anyMeta).',
		], [self::ALCHEMY]],
		'jewellers_table' => ['Jeweller\'s Table', [
			'Custom crafting table with the tags recipes:jewellery and crafting_table.',
			'Crafts jewellery recipes and, because of crafting_table, every vanilla recipe.',
			'Recipe: shaped with the minecraft:planks item tag.',
		], [self::JEWELLERY, 'crafting_table']],
	];

	public static function registerContent(): void {
		$items = CustomiesItemFactory::getInstance();
		foreach(self::ITEMS as $key => $_){
			$id = ItemTypeIds::newId();
			$items->registerItem(static fn() => new WorkshopItem($id, $key), self::PREFIX . $key, new CreativeInventoryInfo(CreativeInventoryInfo::CATEGORY_ITEMS));
		}
		$blocks = CustomiesBlockFactory::getInstance();
		foreach(self::BLOCKS as $key => $_){
			$id = BlockTypeIds::newId();
			$blocks->registerBlock(static fn() => new WorkshopBlock($id, $key), self::PREFIX . $key, new CreativeInventoryInfo(CreativeInventoryInfo::CATEGORY_CONSTRUCTION));
		}
	}

	/**
	 * @return list<string> Every item and block identifier, items first.
	 */
	public static function identifiers(): array {
		return array_map(static fn(string $key) => self::PREFIX . $key, [...array_keys(self::ITEMS), ...array_keys(self::BLOCKS)]);
	}
}
