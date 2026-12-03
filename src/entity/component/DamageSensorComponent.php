<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use InvalidArgumentException;
use function array_filter;
use function array_map;
use function array_values;

/** minecraft:damage_sensor: reacts to incoming damage: cancel it, scale it, or fire an event. */
final class DamageSensorComponent implements EventSourceComponent {

	/** @var list<DamageSensorTrigger> */
	private readonly array $triggers;

	/** @param list<DamageSensorTrigger> $triggers */
	public function __construct(array $triggers) {
		foreach($triggers as $trigger){
			if(!$trigger instanceof DamageSensorTrigger){
				throw new InvalidArgumentException('minecraft:damage_sensor triggers must be DamageSensorTrigger objects.');
			}
		}
		$this->triggers = array_values($triggers);
	}

	public function getName(): string { return 'minecraft:damage_sensor'; }

	/** @return list<DamageSensorTrigger> */
	public function getTriggers(): array { return $this->triggers; }

	public function getEventNames(): array {
		return array_values(array_filter(array_map(static fn(DamageSensorTrigger $t) => $t->getOnDamage(), $this->triggers), static fn(?string $e) => $e !== null));
	}
}
