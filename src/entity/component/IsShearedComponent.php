<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:is_sheared: marks the entity as sheared (q.is_sheared). */
final class IsShearedComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:is_sheared'; }
	public function getFlag(): int { return EntityMetadataFlags::SHEARED; }
}
