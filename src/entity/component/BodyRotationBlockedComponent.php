<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:body_rotation_blocked: stops the client turning the body to match the facing direction. */
final class BodyRotationBlockedComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:body_rotation_blocked'; }
	public function getFlag(): int { return EntityMetadataFlags::BODY_ROTATION_BLOCKED; }
}
