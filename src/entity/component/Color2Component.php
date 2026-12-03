<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;

/** minecraft:color2: the second texture colour (0-15). */
final class Color2Component extends ColorComponent {

	public function getName(): string { return 'minecraft:color2'; }
	public function getMetadataKey(): int { return EntityMetadataProperties::COLOR_2; }
}
