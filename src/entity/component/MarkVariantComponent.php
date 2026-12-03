<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;

/** minecraft:mark_variant: a second visual variant, read with q.mark_variant. */
final class MarkVariantComponent extends IntDataComponent {

	public function getName(): string { return 'minecraft:mark_variant'; }
	public function getMetadataKey(): int { return EntityMetadataProperties::MARK_VARIANT; }
}
