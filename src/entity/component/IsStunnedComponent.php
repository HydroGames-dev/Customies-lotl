<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:is_stunned: marks the entity as stunned (q.is_stunned). */
final class IsStunnedComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:is_stunned'; }
	public function getFlag(): int { return EntityMetadataFlags::STUNNED; }
}
