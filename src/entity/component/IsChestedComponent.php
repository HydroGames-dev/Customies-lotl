<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:is_chested: marks the entity as carrying a chest (q.is_chested). */
final class IsChestedComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:is_chested'; }
	public function getFlag(): int { return EntityMetadataFlags::CHESTED; }
}
