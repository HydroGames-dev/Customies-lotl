<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:is_tamed: marks the entity as tamed (q.is_tamed). */
final class IsTamedComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:is_tamed'; }
	public function getFlag(): int { return EntityMetadataFlags::TAMED; }
}
