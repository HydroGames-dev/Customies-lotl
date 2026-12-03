<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:is_stackable: lets other instances collide with this entity on the client. */
final class IsStackableComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:is_stackable'; }
	public function getFlag(): int { return EntityMetadataFlags::STACKABLE; }
}
