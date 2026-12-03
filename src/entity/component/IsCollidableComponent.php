<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:is_collidable: lets other mobs collide with this entity on the client. */
final class IsCollidableComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:is_collidable'; }
	public function getFlag(): int { return EntityMetadataFlags::COLLIDABLE; }
}
