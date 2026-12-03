<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use InvalidArgumentException;
use function is_finite;
use function mt_getrandmax;
use function mt_rand;
use function round;

/**
 * minecraft:timer: fires an event after a time. The time is fixed, or random in [min, max] seconds when $maxTime is
 * set. A looping timer starts again after firing. Adding the component again (for example by re-adding its group)
 * restarts it. Timers restart from the beginning when the entity loads.
 */
final class TimerComponent implements EventSourceComponent {

	public function __construct(
		private readonly float $time,
		private readonly string $timeDownEvent,
		private readonly bool $looping = true,
		private readonly ?float $maxTime = null
	) {
		if(!is_finite($time) || $time < 0 || ($maxTime !== null && (!is_finite($maxTime) || $maxTime < $time))){
			throw new InvalidArgumentException('minecraft:timer needs a time of 0 or more seconds, with min <= max.');
		}
	}

	public function getName(): string { return 'minecraft:timer'; }
	public function getTime(): float { return $this->time; }
	public function getMaxTime(): ?float { return $this->maxTime; }
	public function isLooping(): bool { return $this->looping; }
	public function getTimeDownEvent(): string { return $this->timeDownEvent; }
	public function getEventNames(): array { return [$this->timeDownEvent]; }

	/** A new countdown in ticks. */
	public function rollTicks(): int {
		$seconds = $this->maxTime === null ? $this->time : $this->time + ($this->maxTime - $this->time) * (mt_rand() / mt_getrandmax());
		return (int) round($seconds * 20);
	}
}
