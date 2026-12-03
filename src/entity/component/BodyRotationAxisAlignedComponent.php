<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:body_rotation_axis_aligned: aligns the body to the nearest cardinal direction. */
final class BodyRotationAxisAlignedComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:body_rotation_axis_aligned'; }
	public function getFlag(): int { return EntityMetadataFlags::ROTATION_AXIS_ALIGNED; }
}
