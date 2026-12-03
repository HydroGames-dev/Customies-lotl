<?php
declare(strict_types=1);
namespace customiesdevs\recipes;

use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\item\CustomiesItemFactory;
use customiesdevs\customies\recipe\CustomiesRecipes;
use customiesdevs\customies\recipe\RecipeLoadResult;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;

final class RecipesPlugin extends PluginBase {
	private int $phpRecipes = 0;
	private ?RecipeLoadResult $files = null;

	public function onLoad(): void {
		// Items and blocks register in onLoad(), so they exist before worlds and player inventories load.
		Workshop::registerContent();
	}

	protected function onEnable(): void {
		// Recipes register in onEnable(), after every item and block: players receive the recipe list when they join.
		$recipes = CustomiesRecipes::getInstance();
		$this->phpRecipes = RecipeBook::countRecipes(RecipeBook::register($recipes));
		$this->files = RecipeBook::loadFiles($recipes, $this->getResourcePath('recipes'));
		foreach($this->files->getSkipped() as $identifier => $reason){
			$this->getLogger()->warning("Recipe $identifier was not loaded: $reason");
		}
		$this->getLogger()->info($this->phpRecipes . ' recipes registered in PHP; recipe files: ' . $this->files->count() . ' loaded, ' . count($this->files->getSkipped()) . ' skipped');
	}

	public function getPhpRecipeCount(): int {
		return $this->phpRecipes;
	}

	public function getFileResult(): ?RecipeLoadResult {
		return $this->files;
	}

	public function onCommand(CommandSender $sender, Command $command, string $label, array $args): bool {
		$action = strtolower($args[0] ?? 'list');
		if($action === 'list'){
			$sender->sendMessage('[Recipes] ' . $this->phpRecipes . ' PHP recipes, ' . ($this->files?->count() ?? 0) . ' recipe files loaded, ' . count($this->files?->getSkipped() ?? []) . ' skipped');
			foreach($this->files?->getSkipped() ?? [] as $identifier => $reason){
				$sender->sendMessage("- $identifier: $reason");
			}
			$sender->sendMessage('/crecipes kit gives one of every workshop item and both crafting tables.');
			return true;
		}
		if($action === 'kit'){
			if(!$sender instanceof Player){
				$sender->sendMessage('Run /crecipes kit in game.');
				return true;
			}
			$given = 0;
			foreach(Workshop::identifiers() as $identifier){
				$key = substr($identifier, strlen(Workshop::PREFIX));
				$item = isset(Workshop::BLOCKS[$key]) ? CustomiesBlockFactory::getInstance()->get($identifier)->asItem() : CustomiesItemFactory::getInstance()->get($identifier);
				if(!$sender->getInventory()->canAddItem($item)){
					$sender->sendMessage('Inventory full: stopped before ' . $item->getName() . '.');
					break;
				}
				$sender->getInventory()->addItem($item);
				++$given;
			}
			$sender->sendMessage("Gave $given workshop items. Place the Alchemy Bench and the Jeweller's Table to see their recipes.");
			return true;
		}
		return false;
	}
}
