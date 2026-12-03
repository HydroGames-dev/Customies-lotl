<?php
declare(strict_types=1);
namespace customiesdevs\recipes;

use customiesdevs\customies\block\component\BlockComponents;
use customiesdevs\customies\block\component\BlockComponentsTrait;
use customiesdevs\customies\block\component\CraftingTableComponent;
use customiesdevs\customies\block\component\DestructibleByMiningComponent;
use customiesdevs\customies\block\component\DisplayNameComponent;
use customiesdevs\customies\block\component\GeometryComponent;
use customiesdevs\customies\block\component\MapColorComponent;
use customiesdevs\customies\block\component\MaterialInstancesComponent;
use customiesdevs\customies\block\properties\Material;
use pocketmine\block\BlockBreakInfo;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\inventory\CraftingTableInventory;
use pocketmine\block\Opaque;
use pocketmine\item\Item;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

/**
 * A full cube. Blocks with crafting tags are custom crafting tables: they send a CraftingTableComponent and open a
 * crafting window when used.
 */
final class WorkshopBlock extends Opaque implements BlockComponents {
	use BlockComponentsTrait;

	/** Break time in seconds without tools; the client and the server use the same value. */
	private const HARDNESS = ['moonstone_block' => 1.5, 'moonstone_bricks' => 1.5, 'alchemy_bench' => 2.5, 'jewellers_table' => 2.5];

	public function __construct(int $typeId, private readonly string $key) {
		[$name, , $craftingTags] = Workshop::BLOCKS[$key];
		$hardness = self::HARDNESS[$key];
		parent::__construct(new BlockIdentifier($typeId), $name, new BlockTypeInfo(new BlockBreakInfo($hardness)));
		$texture = 'recipes_' . $key;
		$this->addComponent(new GeometryComponent());
		$this->addComponent(new MaterialInstancesComponent($craftingTags === null ? [new Material(Material::TARGET_ALL, $texture)] : [
			new Material(Material::TARGET_ALL, $texture . '_side'),
			new Material(Material::TARGET_UP, $texture . '_top'),
			new Material(Material::TARGET_DOWN, $texture . '_bottom'),
		]));
		$this->addComponent(new DisplayNameComponent($name));
		$this->addComponent(new DestructibleByMiningComponent($hardness));
		$this->addComponent(new MapColorComponent($craftingTags === null ? '#9fb8d6' : '#7a5a3a'));
		if($craftingTags !== null){
			// The client shows recipes whose tag is in this list. Customies' RecipeListener applies the same rule on
			// the server when a player crafts.
			$this->addComponent(new CraftingTableComponent($craftingTags, $name));
		}
	}

	public function isCraftingStation(): bool {
		return Workshop::BLOCKS[$this->key][2] !== null;
	}

	public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []): bool {
		if(!$this->isCraftingStation()){
			return parent::onInteract($item, $face, $clickVector, $player, $returnedItems);
		}
		$player?->setCurrentWindow(new CraftingTableInventory($this->position));
		return true;
	}

	public function asItem(): Item {
		return parent::asItem()->setLore(Workshop::BLOCKS[$this->key][1]);
	}

	public function getKey(): string {
		return $this->key;
	}
}
