<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use Closure;
use InvalidArgumentException;
use function array_map;
use function array_values;
use function is_array;
use function is_string;

/**
 * minecraft:environment_sensor: each trigger fires its event on every check where its filter returns true, like the
 * game's sensor (which usually has its event remove the sensor's group). Filters are PHP closures; see EntityFilter
 * for ready-made ones.
 */
final class EnvironmentSensorComponent implements EventSourceComponent {

	/** @var list<array{Closure, string}> */
	private readonly array $triggers;

	/**
	 * @param list<array{Closure, string}> $triggers [filter, event] pairs. Filters receive the entity.
	 * @param int $intervalTicks Ticks between checks; 1 matches the game.
	 */
	public function __construct(array $triggers, private readonly int $intervalTicks = 1) {
		foreach($triggers as $trigger){
			if(!is_array($trigger) || !($trigger[0] ?? null) instanceof Closure || !is_string($trigger[1] ?? null)){
				throw new InvalidArgumentException('minecraft:environment_sensor triggers must be [Closure filter, string event] pairs.');
			}
		}
		if($intervalTicks < 1){
			throw new InvalidArgumentException('minecraft:environment_sensor interval must be at least 1 tick.');
		}
		$this->triggers = array_values($triggers);
	}

	public function getName(): string { return 'minecraft:environment_sensor'; }

	/** @return list<array{Closure, string}> */
	public function getTriggers(): array { return $this->triggers; }

	public function getIntervalTicks(): int { return $this->intervalTicks; }

	public function getEventNames(): array { return array_map(static fn(array $t) => $t[1], $this->triggers); }
}
