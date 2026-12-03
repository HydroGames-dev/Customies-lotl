<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:is_ignited: marks the entity as ignited (q.is_ignited). */
final class IsIgnitedComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:is_ignited'; }
	public function getFlag(): int { return EntityMetadataFlags::IGNITED; }
}
