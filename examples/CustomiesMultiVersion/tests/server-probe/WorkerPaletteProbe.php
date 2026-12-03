<?php
declare(strict_types=1);
namespace customiesdevs\multiversionprobe;

use customiesdevs\customies\network\ProtocolRegistry;
use pocketmine\scheduler\AsyncTask;

/**
 * Translates one block state with the given client protocols' palettes inside an async worker, where chunks are
 * encoded. A multi-version host creates those palettes in the worker on first use; Customies must insert its states
 * there too, or the worker sends the wrong block.
 */
final class WorkerPaletteProbe extends AsyncTask {
	private string $protocols;

	/** @param list<int> $protocols */
	public function __construct(array $protocols, private int $stateId, \Closure $done){
		$this->protocols = json_encode($protocols, JSON_THROW_ON_ERROR);
		$this->storeLocal('done', $done);
	}

	public function onRun(): void {
		$result = [];
		foreach(json_decode($this->protocols, true, flags: JSON_THROW_ON_ERROR) as $protocol){
			$translator = ProtocolRegistry::getTypeConverter($protocol)->getBlockTranslator();
			$networkId = $translator->internalIdToNetworkId($this->stateId);
			$data = $translator->getBlockStateDictionary()->generateDataFromStateId($networkId);
			$result[$protocol] = [$networkId, $data?->getName(), $data === null ? null : self::states($data)];
		}
		$this->setResult($result);
	}

	/** @return array<string, mixed> */
	public static function states(\pocketmine\data\bedrock\block\BlockStateData $data): array {
		$states = array_map(static fn($tag) => $tag->getValue(), $data->getStates());
		ksort($states);
		return $states;
	}

	public function onCompletion(): void {
		($this->fetchLocal('done'))($this->getResult());
	}
}
