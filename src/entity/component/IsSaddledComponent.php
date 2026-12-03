<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:is_saddled: marks the entity as saddled (q.is_saddled). */
final class IsSaddledComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:is_saddled'; }
	public function getFlag(): int { return EntityMetadataFlags::SADDLED; }
}
