<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;

/** minecraft:is_illager_captain: marks the entity as an illager captain (q.is_illager_captain). */
final class IsIllagerCaptainComponent extends FlagComponent {

	public function getName(): string { return 'minecraft:is_illager_captain'; }
	public function getFlag(): int { return EntityMetadataFlags::ILLAGER_CAPTAIN; }
}
