<?php
declare(strict_types=1);
namespace customiesdevs\preview;

use pocketmine\block\tile\{Container, ContainerTrait, Nameable, NameableTrait, Tile};
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\world\World;

/**
 * Stores a Frost Locker's items in the world save. The block's BlockEntityComponent is only client metadata;
 * this tile is what keeps the contents. It is not a Spawnable tile, so nothing about it is sent to clients.
 */
final class LockerTile extends Tile implements Container, Nameable {
	use ContainerTrait;
	use NameableTrait;

	/** Save ID written to the world; register it once with TileFactory before worlds load. */
	public const SAVE_ID = 'CustomiesPreviewLocker';

	private LockerInventory $inventory;

	public function __construct(World $world, Vector3 $pos){
		parent::__construct($world, $pos);
		$this->inventory = new LockerInventory($this->position);
	}

	public function readSaveData(CompoundTag $nbt): void {
		$this->loadName($nbt);
		$this->loadItems($nbt);
	}

	protected function writeSaveData(CompoundTag $nbt): void {
		$this->saveName($nbt);
		$this->saveItems($nbt);
	}

	public function close(): void {
		if(!$this->closed){
			$this->inventory->removeAllViewers();
			parent::close();
		}
	}

	public function getInventory(): LockerInventory { return $this->inventory; }
	public function getRealInventory(): LockerInventory { return $this->inventory; }
	public function getDefaultName(): string { return 'Frost Locker'; }
}
