<?php
declare(strict_types=1);
namespace customiesdevs\multiversion;

use customiesdevs\customies\item\{ItemComponents, ItemComponentsTrait};
use customiesdevs\customies\item\component as I;
use customiesdevs\customies\item\preset\ItemPresets;
use pocketmine\item\{Food, ItemIdentifier};

/** A food item with components. It travels the same way as the Survey Staff for each client version. */
final class TrailRation extends Food implements ItemComponents {
	use ItemComponentsTrait;

	public function __construct(int $id){
		parent::__construct(new ItemIdentifier($id), 'Trail Ration');
		ItemPresets::basic($this, 'mvshow_trail_ration', 'Trail Ration', 16);
		// Client metadata only; PocketMine's Food base class does the feeding on the server.
		$this->addComponent(new I\FoodComponent(false, $this->getFoodRestore(), I\FoodComponent::MODIFIER_NORMAL));
		$this->addComponent(new I\UseAnimationComponent(I\UseAnimationComponent::ANIMATION_EAT));
		$this->addComponent(new I\UseModifiersComponent(0.35, 1.6));
		$this->addComponent(new I\ItemTagsComponent(['mvshow:rations']));
		$this->addComponent(new I\HoverTextColorComponent('gold'));
		$this->setLore(['Restores 4 hunger.']);
	}

	public function getMaxStackSize(): int { return 16; }
	public function getFoodRestore(): int { return 4; }
	public function getSaturationRestore(): float { return 4.8; }
}
