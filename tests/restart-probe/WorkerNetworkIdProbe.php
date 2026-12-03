<?php
declare(strict_types=1);
namespace customiesdevs\restarttest;

use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\block\TraitBlock;
use customiesdevs\customies\block\traits\PlacementDirectionTrait;
use customiesdevs\customies\item\CustomiesItemFactory;
use pocketmine\block\{BlockIdentifier, BlockTypeIds, BlockTypeInfo, BlockBreakInfo, VanillaBlocks};
use pocketmine\item\{Item, ItemIdentifier, ItemTypeIds};
use pocketmine\nbt\tag\{CompoundTag, ListTag};

/** Reports how an async worker, which encodes chunks for clients, translates one block state. */
final class WorkerNetworkIdProbe extends \pocketmine\scheduler\AsyncTask {
	public function __construct(private int $stateId, \Closure $done){ $this->storeLocal('done', $done); }
	public function onRun(): void {
		$this->setResult([\pocketmine\network\mcpe\convert\TypeConverter::getInstance()->getBlockTranslator()->internalIdToNetworkId($this->stateId), \customiesdevs\customies\block\BlockPalette::usesHashedNetworkIds()]);
	}
	public function onCompletion(): void { ($this->fetchLocal('done'))($this->getResult()); }
}
