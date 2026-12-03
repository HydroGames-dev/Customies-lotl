<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;

/** minecraft:variant: a per-type visual variant, read with q.variant. */
final class VariantComponent extends IntDataComponent {

	public function getName(): string { return 'minecraft:variant'; }
	public function getMetadataKey(): int { return EntityMetadataProperties::VARIANT; }
}
