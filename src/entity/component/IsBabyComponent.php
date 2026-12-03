<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:is_baby: marks the entity as a baby (q.is_baby). */
final class IsBabyComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:is_baby'; }
	public function getFlag(): int { return EntityMetadataFlags::BABY; }
}
