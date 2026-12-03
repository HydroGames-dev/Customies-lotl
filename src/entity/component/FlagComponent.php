<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

/**
 * A "bit" dummy component: while present it sets one actor metadata flag, which resource packs read with a query such
 * as q.is_baby. The flag is cleared when the component is removed.
 */
abstract class FlagComponent implements EntityComponent {

	/** One of the {@see \pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags} constants. */
	abstract public function getFlag(): int;
}
