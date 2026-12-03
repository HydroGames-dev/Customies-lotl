<?php
declare(strict_types=1);

namespace customiesdevs\customies\item\component;

final class ProjectileComponent implements ItemComponent {

	public const ENTITY_ARROW = "minecraft:arrow<>";
	public const ENTITY_WINDCHARGE = "minecraft:wind_charge_projectile<>";
	/** Any negative minimum critical power disables critical hits (the item format default from 1.26.70). */
	public const NO_CRITICAL_HITS = -1.0;

	private float $minimumCriticalPower;
	private string $projectileEntity;

	/**
	 * Projectile Component compels the item to shoot, similarly to an arrow. 
	 * Items with projectile component can be shot from dispensers or used as ammunition for items with the shooter item component. 
	 * Additionally, this component sets the entity that is spawned for items that also contain the throwable component.
	 * @param float $minimumCriticalPower Minimum launch power (0-1) the shooter must reach for a critical hit. Negative
	 * values, such as self::NO_CRITICAL_HITS, disable critical hits. The value is always sent, so the item format default
	 * change in 1.26.70 (0 to -1) does not change existing items.
	 * @param string $projectileEntity Which entity is to be fired as a projectile
	 */
	public function __construct(float $minimumCriticalPower, string $projectileEntity) {
		$this->minimumCriticalPower = $minimumCriticalPower;
		$this->projectileEntity = $projectileEntity;
	}

	public function getName(): string {
		return 'minecraft:projectile';
	}

	public function getValue(): array {
		return [
			"minimum_critical_power" => $this->minimumCriticalPower,
			"projectile_entity" => $this->projectileEntity
		];
	}

	public function getPropertyMapping(): ?array {
		return null;
	}
}