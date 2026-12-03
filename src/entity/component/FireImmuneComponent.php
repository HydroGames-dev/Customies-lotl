<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:fire_immune: the entity takes no fire, fire-tick or lava damage, and the client shows no flames. */
final class FireImmuneComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:fire_immune'; }
	public function getFlag(): int { return EntityMetadataFlags::FIRE_IMMUNE; }
}
