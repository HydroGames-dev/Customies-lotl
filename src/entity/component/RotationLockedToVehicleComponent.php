<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:rotation_locked_to_vehicle: matches the rotation of the vehicle the entity rides. */
final class RotationLockedToVehicleComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:rotation_locked_to_vehicle'; }
	public function getFlag(): int { return EntityMetadataFlags::ROTATION_LOCKED_TO_VEHICLE; }
}
