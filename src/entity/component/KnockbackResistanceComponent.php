<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use InvalidArgumentException;
use function is_finite;

/** minecraft:knockback_resistance: chance from 0 to 1 to ignore melee knockback. */
final class KnockbackResistanceComponent implements LivingComponent {

	public function __construct(private readonly float $value) {
		if(!is_finite($value) || $value < 0 || $value > 1){
			throw new InvalidArgumentException("minecraft:knockback_resistance value must be from 0 to 1, got $value.");
		}
	}

	public function getName(): string { return 'minecraft:knockback_resistance'; }
	public function getValue(): float { return $this->value; }
}
