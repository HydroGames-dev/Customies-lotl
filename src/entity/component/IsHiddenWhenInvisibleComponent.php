<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:is_hidden_when_invisible: hides the entity from hostile mobs while invisible. */
final class IsHiddenWhenInvisibleComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:is_hidden_when_invisible'; }
	public function getFlag(): int { return EntityMetadataFlags::HIDDEN_WHEN_INVISIBLE; }
}
