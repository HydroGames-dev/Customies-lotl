<?php
declare(strict_types=1);

namespace customiesdevs\customies\recipe;

use customiesdevs\customies\block\component\BlockComponents;
use customiesdevs\customies\block\component\CraftingTableComponent;
use pocketmine\block\Block;
use pocketmine\block\inventory\CraftingTableInventory;
use pocketmine\crafting\CraftingRecipe;
use pocketmine\crafting\ShapedRecipe;
use pocketmine\crafting\ShapelessRecipe;
use pocketmine\crafting\ShapelessRecipeType;
use pocketmine\event\inventory\CraftItemEvent;
use pocketmine\event\Listener;
use pocketmine\event\server\DataPacketSendEvent;
use pocketmine\inventory\Inventory;
use pocketmine\network\mcpe\cache\CraftingDataCache;
use pocketmine\network\mcpe\protocol\CraftingDataPacket;
use pocketmine\network\mcpe\protocol\types\recipe\CraftingRecipeBlockName;
use pocketmine\network\mcpe\protocol\types\recipe\ShapedRecipe as ProtocolShapedRecipe;
use pocketmine\network\mcpe\protocol\types\recipe\ShapelessRecipe as ProtocolShapelessRecipe;
use WeakMap;
use function array_values;
use function in_array;
use function is_array;
use function is_string;

/**
 * Sends custom crafting table recipes with their table tag and checks the table when a player crafts.
 *
 * @internal
 */
final class RecipeListener implements Listener {

	/** @var WeakMap<CraftingDataPacket, CraftingDataPacket> */
	private WeakMap $rewritten;

	public function __construct() {
		$this->rewritten = new WeakMap();
	}

	/** @priority HIGHEST */
	public function onDataPacketSend(DataPacketSendEvent $event): void {
		$recipes = CustomiesRecipes::getInstance();
		if(!$recipes->hasCustomTables()){
			return;
		}
		$packets = $event->getPackets();
		$changed = false;
		foreach($packets as $index => $packet){
			if($packet instanceof CraftingDataPacket){
				// The host caches one packet per recipe set and rebuilds it when recipes change.
				$packets[$index] = $this->rewritten[$packet] ??= self::withTableTags($packet, $recipes);
				$changed = true;
			}
		}
		if($changed){
			$event->setPackets($packets);
		}
	}

	/**
	 * Crafting recipes for custom tables can only be crafted at a table with that tag, and a custom table only
	 * crafts the recipes for its tags, as on a Bedrock server.
	 *
	 * @priority LOWEST
	 */
	public function onCraft(CraftItemEvent $event): void {
		$recipe = $event->getRecipe();
		if(!self::isTableRecipe($recipe)){
			return;
		}
		$tag = CustomiesRecipes::getInstance()->getTableTag($recipe);
		if(!in_array($tag, self::stationTags($event->getPlayer()->getCurrentWindow()), true)){
			$event->cancel();
		}
	}

	/**
	 * Returns a copy of the packet in which custom table recipes carry their table tag.
	 */
	public static function withTableTags(CraftingDataPacket $packet, CustomiesRecipes $recipes): CraftingDataPacket {
		$tags = [];
		foreach($recipes->getCraftingManager()->getCraftingRecipeIndex() as $index => $recipe){
			$tag = $recipes->getTableTag($recipe);
			if($tag !== CustomiesRecipes::CRAFTING_TABLE){
				$tags[$index + CraftingDataCache::RECIPE_ID_OFFSET] = $tag;
			}
		}
		$copy = clone $packet;
		foreach($copy->shapedRecipes as $i => $entry){
			$tag = $tags[$entry->getRecipeNetId()] ?? null;
			if($tag !== null && $entry->getBlockName() === CraftingRecipeBlockName::CRAFTING_TABLE){
				$copy->shapedRecipes[$i] = new ProtocolShapedRecipe($entry->getRecipeId(), $entry->getInput(), $entry->getOutput(), $entry->getUuid(), $tag, $entry->getPriority(), $entry->isSymmetric(), $entry->getUnlockingRequirement(), $entry->getRecipeNetId());
			}
		}
		foreach($copy->shapelessRecipes as $i => $entry){
			$tag = $tags[$entry->getRecipeNetId()] ?? null;
			if($tag !== null && $entry->getBlockName() === CraftingRecipeBlockName::CRAFTING_TABLE){
				$copy->shapelessRecipes[$i] = new ProtocolShapelessRecipe($entry->getRecipeId(), $entry->getInputs(), $entry->getOutputs(), $entry->getUuid(), $tag, $entry->getPriority(), $entry->getUnlockingRequirement(), $entry->getRecipeNetId());
			}
		}
		return $copy;
	}

	/**
	 * Returns the recipe tags a player can craft with this window open. With no crafting table open, players use
	 * their inventory grid, which crafts `crafting_table` recipes.
	 *
	 * @return list<string>
	 */
	public static function stationTags(?Inventory $window): array {
		if($window instanceof CraftingTableInventory){
			$holder = $window->getHolder();
			if($holder->isValid()){
				return self::blockTags($holder->getWorld()->getBlock($holder));
			}
		}
		return [CustomiesRecipes::CRAFTING_TABLE];
	}

	/**
	 * Returns the recipe tags a crafting table block accepts: the tags of its CraftingTableComponent, or
	 * `crafting_table` for any other block.
	 *
	 * @return list<string>
	 */
	public static function blockTags(Block $block): array {
		if($block instanceof BlockComponents){
			$component = $block->getComponent('minecraft:crafting_table');
			if($component instanceof CraftingTableComponent){
				$tags = $component->getValue()['crafting_tags'] ?? [];
				$list = [];
				foreach(is_array($tags) ? $tags : [] as $tag){
					if(is_string($tag)){
						$list[] = $tag;
					}
				}
				return array_values($list);
			}
		}
		return [CustomiesRecipes::CRAFTING_TABLE];
	}

	public static function isTableRecipe(CraftingRecipe $recipe): bool {
		return $recipe instanceof ShapedRecipe || ($recipe instanceof ShapelessRecipe && $recipe->getType() === ShapelessRecipeType::CRAFTING);
	}
}
