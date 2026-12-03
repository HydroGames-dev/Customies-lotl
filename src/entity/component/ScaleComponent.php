<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use InvalidArgumentException;
use function is_finite;

/** minecraft:scale: visual and hitbox size multiplier. */
final class ScaleComponent implements EntityComponent {

	public function __construct(private readonly float $value) {
		if(!is_finite($value) || $value <= 0 || $value > 64){
			throw new InvalidArgumentException("minecraft:scale value must be above 0 and at most 64, got $value.");
		}
	}

	public function getName(): string { return 'minecraft:scale'; }
	public function getValue(): float { return $this->value; }
}
