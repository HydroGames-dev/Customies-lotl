<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:can_fly: marks the entity as able to fly (q.can_fly). */
final class CanFlyComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:can_fly'; }
	public function getFlag(): int { return EntityMetadataFlags::CAN_FLY; }
}
