<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use Closure;
use InvalidArgumentException;
use function in_array;
use function is_finite;

/**
 * One trigger of minecraft:damage_sensor. The first trigger whose cause and filter match is used.
 */
final class DamageSensorTrigger {

	public const DEALS_DAMAGE_YES = 'yes';
	public const DEALS_DAMAGE_NO = 'no';
	/** The damage is cancelled, but knockback, fire and other effects of the hit still apply. */
	public const DEALS_DAMAGE_NO_BUT_SIDE_EFFECTS_APPLY = 'no_but_side_effects_apply';

	/**
	 * @param int|null $cause An EntityDamageEvent::CAUSE_* constant, or null for any cause.
	 * @param Closure|null $filter Receives (entity, damaging entity or null, damage event) and returns bool.
	 * @param string|null $onDamage Event fired on the entity when the trigger matches.
	 * @phpstan-param (Closure(\pocketmine\entity\Entity, ?\pocketmine\entity\Entity, \pocketmine\event\entity\EntityDamageEvent) : bool)|null $filter
	 */
	public function __construct(
		private readonly ?int $cause = null,
		private readonly string $dealsDamage = self::DEALS_DAMAGE_YES,
		private readonly ?string $onDamage = null,
		private readonly ?Closure $filter = null,
		private readonly float $damageMultiplier = 1.0,
		private readonly float $damageModifier = 0.0
	) {
		if(!in_array($dealsDamage, [self::DEALS_DAMAGE_YES, self::DEALS_DAMAGE_NO, self::DEALS_DAMAGE_NO_BUT_SIDE_EFFECTS_APPLY], true)){
			throw new InvalidArgumentException("damage_sensor deals_damage must be yes, no or no_but_side_effects_apply, got '$dealsDamage'.");
		}
		if(!is_finite($damageMultiplier) || $damageMultiplier < 0 || !is_finite($damageModifier)){
			throw new InvalidArgumentException('damage_sensor multiplier must be 0 or more and the modifier finite.');
		}
	}

	public function getCause(): ?int { return $this->cause; }
	public function getDealsDamage(): string { return $this->dealsDamage; }
	public function getOnDamage(): ?string { return $this->onDamage; }
	public function getFilter(): ?Closure { return $this->filter; }
	public function getDamageMultiplier(): float { return $this->damageMultiplier; }
	public function getDamageModifier(): float { return $this->damageModifier; }
}
