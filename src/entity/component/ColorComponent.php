<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\block\utils\DyeColor;
use pocketmine\data\bedrock\DyeColorIdMap;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;

/** minecraft:color: the main colour (0-15), read in materials and by the is_color filter. */
class ColorComponent extends IntDataComponent {

	public static function fromDye(DyeColor $color): static {
		return new static(DyeColorIdMap::getInstance()->toId($color));
	}

	public function getName(): string { return 'minecraft:color'; }
	public function getMetadataKey(): int { return EntityMetadataProperties::COLOR; }
	public function isByte(): bool { return true; }
	public function getMinValue(): int { return 0; }
	public function getMaxValue(): int { return 15; }
}
