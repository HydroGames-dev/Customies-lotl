<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:renders_when_invisible: keeps rendering the entity while it is invisible. */
final class RendersWhenInvisibleComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:renders_when_invisible'; }
	public function getFlag(): int { return EntityMetadataFlags::RENDER_WHEN_INVISIBLE; }
}
