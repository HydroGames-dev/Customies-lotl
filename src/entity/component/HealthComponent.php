<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use InvalidArgumentException;

/**
 * minecraft:health: the health pool in points (1 point = half a heart). A new entity starts at $value; adding the
 * component later only changes the maximum and lowers current health if it is above it.
 */
final class HealthComponent implements EntityComponent {

	private readonly int $max;

	public function __construct(private readonly int $value, ?int $max = null) {
		$this->max = $max ?? $value;
		if($value < 1 || $this->max < $value){
			throw new InvalidArgumentException("minecraft:health needs 1 <= value <= max, got value $value and max $this->max.");
		}
	}

	public function getName(): string { return 'minecraft:health'; }
	public function getValue(): int { return $this->value; }
	public function getMax(): int { return $this->max; }
}
