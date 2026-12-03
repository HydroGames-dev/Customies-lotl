<?php
declare(strict_types=1);
namespace customiesdevs\previewtest;

use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\scheduler\AsyncTask;

/**
 * Reports how an async worker, which encodes chunks for clients, sees block states: the network ID it sends and the
 * PHP class it builds. Converted classes only load there if their namespaces are on the server's class loader.
 */
final class WorkerStateProbe extends AsyncTask {
	private string $stateIds;

	/** @param list<int> $stateIds */
	public function __construct(array $stateIds, \Closure $done){
		$this->stateIds = json_encode($stateIds, JSON_THROW_ON_ERROR);
		$this->storeLocal('done', $done);
	}

	public function onRun(): void {
		$translator = TypeConverter::getInstance()->getBlockTranslator();
		$result = [];
		foreach(json_decode($this->stateIds, true, flags: JSON_THROW_ON_ERROR) as $stateId){
			$result[$stateId] = [$translator->internalIdToNetworkId($stateId), get_class(RuntimeBlockStateRegistry::getInstance()->fromStateId($stateId))];
		}
		$this->setResult($result);
	}

	public function onCompletion(): void { ($this->fetchLocal('done'))($this->getResult()); }
}
