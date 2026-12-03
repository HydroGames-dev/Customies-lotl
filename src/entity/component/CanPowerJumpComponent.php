<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:can_power_jump: lets a ridden entity power jump (q.can_power_jump). */
final class CanPowerJumpComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:can_power_jump'; }
	public function getFlag(): int { return EntityMetadataFlags::CAN_POWER_JUMP; }
}
