<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:is_pregnant: marks the entity as pregnant (q.is_pregnant). */
final class IsPregnantComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:is_pregnant'; }
	public function getFlag(): int { return EntityMetadataFlags::PREGNANT; }
}
