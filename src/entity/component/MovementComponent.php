<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use InvalidArgumentException;
use function is_finite;

/** minecraft:movement: the base movement speed attribute. Customies does not add AI; your code moves the entity. */
final class MovementComponent implements LivingComponent {

	public function __construct(private readonly float $value) {
		if(!is_finite($value) || $value < 0){
			throw new InvalidArgumentException("minecraft:movement value must be 0 or more, got $value.");
		}
	}

	public function getName(): string { return 'minecraft:movement'; }
	public function getValue(): float { return $this->value; }
}
