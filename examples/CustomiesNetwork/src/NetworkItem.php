<?php
declare(strict_types=1);
namespace customiesdevs\networkexample;

use customiesdevs\customies\item\component\HandEquippedComponent;
use customiesdevs\customies\item\component\ItemTagsComponent;
use customiesdevs\customies\item\component\RarityComponent;
use customiesdevs\customies\item\ItemComponents;
use customiesdevs\customies\item\ItemComponentsTrait;
use customiesdevs\customies\item\preset\ItemPresets;
use pocketmine\item\Item;
use pocketmine\item\ItemIdentifier;

/** A simple custom item. Its client definition depends only on the constructor arguments, so it is equal on every server. */
final class NetworkItem extends Item implements ItemComponents {
	use ItemComponentsTrait;

	public function __construct(int $typeId, string $identifier, string $name, private readonly int $stack) {
		parent::__construct(new ItemIdentifier($typeId), $name);
		ItemPresets::basic($this, ContentSets::texture($identifier), $name, $stack);
		$this->addComponent(new ItemTagsComponent(['cnet:network_example']));
		if($stack === 1){ $this->addComponent(new HandEquippedComponent()); }
		if($identifier === 'cnet:network_compass' || $identifier === 'cnet:lobby_badge'){ $this->addComponent(new RarityComponent(RarityComponent::UNCOMMON)); }
	}

	public function getMaxStackSize(): int {
		return $this->stack;
	}
}
