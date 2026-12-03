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

/** Reports how an async worker, which encodes chunks for clients, translates block states and custom items. */
final class WorkerNetworkIdProbe extends \pocketmine\scheduler\AsyncTask {
	public function __construct(private int $stateId, private int $vanillaStateId, \Closure $done){ $this->storeLocal('done', $done); }
	public function onRun(): void {
		$this->setResult(self::snapshot($this->stateId, $this->vanillaStateId));
	}
	public function onCompletion(): void { ($this->fetchLocal('done'))($this->getResult()); }

	/**
	 * The same on the main thread and every worker when they agree: network IDs of a custom and a vanilla state, the
	 * block ID mode, a hash of the whole palette (custom blocks imported from other servers move vanilla offsets) and
	 * the network IDs of custom items known in this thread.
	 * @return array{int, int, bool, string, array<string, int>}
	 */
	public static function snapshot(int $stateId, int $vanillaStateId): array {
		$converter = \pocketmine\network\mcpe\convert\TypeConverter::getInstance();
		$translator = $converter->getBlockTranslator();
		$palette = [];
		foreach($translator->getBlockStateDictionary()->getStates() as $networkId => $state){ $palette[] = $networkId . '=' . $state->getStateName() . $state->getRawStateProperties(); }
		$items = [];
		foreach($converter->getItemTypeDictionary()->getEntries() as $entry){
			if(str_contains($entry->getStringId(), ':') && !str_starts_with($entry->getStringId(), 'minecraft:')){ $items[$entry->getStringId()] = $entry->getNumericId(); }
		}
		ksort($items);
		return [$translator->internalIdToNetworkId($stateId), $translator->internalIdToNetworkId($vanillaStateId), \customiesdevs\customies\block\BlockPalette::usesHashedNetworkIds(), hash('sha256', implode("\n", $palette)), $items];
	}
}
