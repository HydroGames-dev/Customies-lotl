<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:body_rotation_always_follows_head: keeps the body rotation equal to the head rotation. */
final class BodyRotationAlwaysFollowsHeadComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:body_rotation_always_follows_head'; }
	public function getFlag(): int { return EntityMetadataFlags::BODY_ROTATION_ALWAYS_FOLLOWS_HEAD; }
}
