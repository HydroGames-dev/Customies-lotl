<?php
declare(strict_types=1);
namespace customiesdevs\recipes;

use customiesdevs\customies\item\component\ItemTagsComponent;
use customiesdevs\customies\item\ItemComponents;
use customiesdevs\customies\item\ItemComponentsTrait;
use customiesdevs\customies\item\preset\ItemPresets;
use pocketmine\item\Item;
use pocketmine\item\ItemIdentifier;

/**
 * A plain custom item: icon, name, lore and, for some items, item tags.
 */
final class WorkshopItem extends Item implements ItemComponents {
	use ItemComponentsTrait;

	public function __construct(int $typeId, private readonly string $key) {
		[$name, $lore, $tags] = Workshop::ITEMS[$key];
		parent::__construct(new ItemIdentifier($typeId), $name);
		ItemPresets::basic($this, 'recipes_' . $key, $name);
		if($tags !== []){
			// Customies also adds these tags on the server, so vanilla tag recipes (minecraft:planks) accept the item.
			$this->addComponent(new ItemTagsComponent($tags));
		}
		$this->setLore($lore);
	}

	public function getKey(): string {
		return $this->key;
	}
}
