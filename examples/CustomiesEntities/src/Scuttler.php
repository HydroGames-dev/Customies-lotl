<?php
declare(strict_types=1);

namespace customiesdevs\entities;

use customiesdevs\customies\entity\component as C;
use customiesdevs\customies\entity\CustomiesEntityInterface;
use customiesdevs\customies\entity\CustomiesEntityTrait;
use customiesdevs\customies\entity\EntityDefinition;
use customiesdevs\customies\entity\event\EntityEvent;
use customiesdevs\customies\entity\event\EntityFilter;
use customiesdevs\customies\entity\property\BoolProperty;
use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityRegainHealthEvent;
use pocketmine\nbt\tag\CompoundTag;

/**
 * A hopping crab built on HoppingCreature, a plain Living subclass, with CustomiesEntityTrait added.
 *
 * The trait overrides initEntity(), entityBaseTick() and other Entity methods. This class overrides two of them
 * too, so it imports the trait's versions under aliases and calls them. HoppingCreature's own initEntity(),
 * saveNBT() and entityBaseTick() still run, because the trait calls parent:: for each.
 *
 * Shows: the trait on your own subclass, health and on_ground filters in a damage sensor, minecraft:is_stunned
 * from a group that a timer removes, can_climb, rotation_locked_to_vehicle and a client-synced bool property.
 */
final class Scuttler extends HoppingCreature implements CustomiesEntityInterface, Specimen {
	use CustomiesEntityTrait {
		initEntity as private customiesInitEntity;
		entityBaseTick as private customiesEntityBaseTick;
	}

	public const ID = 'menagerie:scuttler';

	public static function getNetworkTypeId(): string { return self::ID; }
	protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(0.5, 0.7); }
	public function getName(): string { return self::displayName(); }
	public static function displayName(): string { return 'Scuttler'; }

	public static function lore(): array {
		return [
			'Uses CustomiesEntityTrait on its own Living subclass.',
			'Hops around; the hop count is saved by the base class.',
			'Hit on the ground at 4 health or less, it flips over:',
			'stunned for 4 s, no hopping, then it heals 2 points.',
			'Flags: can_climb and rotation_locked_to_vehicle.',
		];
	}

	public static function definition(): EntityDefinition {
		return EntityDefinition::create()
			->addProperty(new BoolProperty('menagerie:flipped', false, clientSync: true))
			->addComponent(new C\HealthComponent(8))
			->addComponent(new C\CollisionBoxComponent(0.7, 0.5))
			->addComponent(new C\TypeFamilyComponent(['scuttler', 'arthropod', 'mob']))
			->addComponent(new C\KnockbackResistanceComponent(0.2))
			->addComponent(new C\CanClimbComponent())
			// Only a flag for the client: Customies has no riding, so nothing sets a vehicle.
			->addComponent(new C\RotationLockedToVehicleComponent())
			->addComponent(new C\DamageSensorComponent([
				new C\DamageSensorTrigger(
					cause: EntityDamageEvent::CAUSE_ENTITY_ATTACK,
					onDamage: 'menagerie:flip',
					filter: EntityFilter::allOf(
						EntityFilter::onGround(),
						EntityFilter::health('<=', 4.0),
						EntityFilter::property('menagerie:flipped', '==', false)
					)
				),
			]))
			->addComponentGroup('menagerie:flipped', [new C\IsStunnedComponent(), new C\TimerComponent(4.0, 'menagerie:right_itself', looping: false)])
			->addEvent('menagerie:flip', EntityEvent::create()->addGroups('menagerie:flipped')->setProperty('menagerie:flipped', true))
			->addEvent('menagerie:right_itself', EntityEvent::create()
				->removeGroups('menagerie:flipped')
				->setProperty('menagerie:flipped', false)
				->run(static fn(Entity $e) => $e->heal(new EntityRegainHealthEvent($e, 2.0, EntityRegainHealthEvent::CAUSE_REGEN))))
			->setSpawnEgg('menagerie_scuttler_egg', 'Spawn ' . self::displayName());
	}

	protected function initEntity(CompoundTag $nbt): void {
		$this->customiesInitEntity($nbt);
		// Runs after the definition is applied, so properties and groups are available. Keeps an entity saved by an
		// older version, before the property existed, consistent with its saved groups.
		if($this->getProperty('menagerie:flipped') !== $this->hasComponentGroup('menagerie:flipped')){
			$this->setProperty('menagerie:flipped', $this->hasComponentGroup('menagerie:flipped'));
		}
	}

	protected function entityBaseTick(int $tickDiff = 1): bool {
		$hasUpdate = $this->customiesEntityBaseTick($tickDiff);
		if($this->isAlive() && !$this->isClosed() && $this->hasComponent('minecraft:is_stunned') && $this->ticksLived % 10 === 0){
			// Legs wave while it lies on its back.
			$this->setRotation($this->location->yaw + 25.0, 0.0);
		}
		return $hasUpdate;
	}

	public function canHop(): bool { return !$this->hasComponent('minecraft:is_stunned'); }
}
