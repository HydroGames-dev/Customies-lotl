<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:out_of_control: marks the entity as out of control (q.out_of_control). */
final class OutOfControlComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:out_of_control'; }
	public function getFlag(): int { return EntityMetadataFlags::OUT_OF_CONTROL; }
}
