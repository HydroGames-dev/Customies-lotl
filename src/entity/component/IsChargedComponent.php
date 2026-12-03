<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:is_charged: marks the entity as charged (q.is_powered). */
final class IsChargedComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:is_charged'; }
	public function getFlag(): int { return EntityMetadataFlags::POWERED; }
}
