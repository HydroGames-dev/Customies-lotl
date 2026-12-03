<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity;

use customiesdevs\customies\item\ItemComponents;
use customiesdevs\customies\item\ItemComponentsTrait;
use pocketmine\entity\Entity;
use pocketmine\item\ItemIdentifier;
use pocketmine\item\SpawnEgg;
use pocketmine\math\Vector3;
use pocketmine\world\World;

/** The spawn egg item registered for an entity definition with setSpawnEgg(). */
final class CustomiesSpawnEgg extends SpawnEgg implements ItemComponents {
	use ItemComponentsTrait;

	public function __construct(ItemIdentifier $identifier, string $name, private readonly string $entityIdentifier, string $texture) {
		parent::__construct($identifier, $name);
		$this->initComponent($texture, $name);
	}

	public function getEntityIdentifier(): string { return $this->entityIdentifier; }

	protected function createEntity(World $world, Vector3 $pos, float $yaw, float $pitch): Entity {
		return CustomiesEntityFactory::getInstance()->createEntity($this->entityIdentifier, $world, $pos, $yaw, $pitch);
	}
}
