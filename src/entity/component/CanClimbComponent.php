<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:can_climb: lets the entity climb ladders (q.can_climb). */
final class CanClimbComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:can_climb'; }
	public function getFlag(): int { return EntityMetadataFlags::CAN_CLIMB; }
}
