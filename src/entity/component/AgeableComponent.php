<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use InvalidArgumentException;
use function is_finite;
use function is_string;

/**
 * minecraft:ageable: fires the grow-up event after $duration seconds. Feeding one of $feedItems (by identifier, such as
 * "minecraft:wheat") skips that fraction of the duration. Put it in the baby group, with the grow-up event removing it.
 */
final class AgeableComponent implements EventSourceComponent {

	/**
	 * @param array<string, float> $feedItems identifier => fraction of the duration (0-1) that one item skips
	 */
	public function __construct(
		private readonly float $duration,
		private readonly string $growUpEvent,
		private readonly array $feedItems = []
	) {
		if(!is_finite($duration) || $duration <= 0){
			throw new InvalidArgumentException('minecraft:ageable duration must be above 0 seconds.');
		}
		foreach($feedItems as $item => $growth){
			if(!is_string($item) || !is_finite($growth) || $growth <= 0 || $growth > 1){
				throw new InvalidArgumentException('minecraft:ageable feed items map identifiers to a growth fraction above 0 and at most 1.');
			}
		}
	}

	public function getName(): string { return 'minecraft:ageable'; }
	public function getDuration(): float { return $this->duration; }
	public function getGrowUpEvent(): string { return $this->growUpEvent; }
	/** @return array<string, float> */
	public function getFeedItems(): array { return $this->feedItems; }
	public function getEventNames(): array { return [$this->growUpEvent]; }
}
