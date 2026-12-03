<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use InvalidArgumentException;
use function is_finite;
use function mt_getrandmax;
use function mt_rand;

/**
 * minecraft:attack: melee damage, either fixed or a random value in [min, max]. Sets the attack damage attribute and is
 * used by CustomiesEntityTrait::meleeAttack(); Customies adds no AI that attacks on its own.
 */
final class AttackComponent implements LivingComponent {

	public function __construct(private readonly float $minDamage, private readonly ?float $maxDamage = null) {
		$max = $maxDamage ?? $minDamage;
		if(!is_finite($minDamage) || !is_finite($max) || $minDamage < 0 || $max < $minDamage){
			throw new InvalidArgumentException("minecraft:attack damage must be 0 or more, with min <= max.");
		}
	}

	public function getName(): string { return 'minecraft:attack'; }
	public function getMinDamage(): float { return $this->minDamage; }
	public function getMaxDamage(): float { return $this->maxDamage ?? $this->minDamage; }

	public function rollDamage(): float {
		$max = $this->getMaxDamage();
		return $max === $this->minDamage ? $max : $this->minDamage + ($max - $this->minDamage) * (mt_rand() / mt_getrandmax());
	}
}
