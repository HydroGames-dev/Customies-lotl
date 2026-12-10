<?php
declare(strict_types=1);
namespace customiesdevs\preview;

use pocketmine\block\inventory\{BlockInventory, BlockInventoryTrait};
use pocketmine\inventory\SimpleInventory;
use pocketmine\world\Position;

/** Server-side contents of a Frost Locker. As a BlockInventory it opens as a container window at the block. */
final class LockerInventory extends SimpleInventory implements BlockInventory {
	use BlockInventoryTrait;

	public const SLOTS = 9;

	public function __construct(Position $holder){
		$this->holder = $holder;
		parent::__construct(self::SLOTS);
	}
}
