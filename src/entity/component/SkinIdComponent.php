<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;

/** minecraft:skin_id: a skin ID, read with q.skin_id. */
final class SkinIdComponent extends IntDataComponent {

	public function getName(): string { return 'minecraft:skin_id'; }
	public function getMetadataKey(): int { return EntityMetadataProperties::SKIN_ID; }
}
