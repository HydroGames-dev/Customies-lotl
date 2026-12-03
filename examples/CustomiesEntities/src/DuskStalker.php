<?php
declare(strict_types=1);

namespace customiesdevs\entities;

use customiesdevs\customies\entity\component as C;
use customiesdevs\customies\entity\CustomiesLiving;
use customiesdevs\customies\entity\EntityDefinition;
use customiesdevs\customies\entity\event\EntityEvent;
use customiesdevs\customies\entity\event\EntityFilter;
use customiesdevs\customies\entity\property\BoolProperty;
use customiesdevs\customies\entity\property\EnumProperty;
use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\event\entity\EntityDamageEvent;

/**
 * A hostile night hunter that burns in daylight.
 *
 * Shows: minecraft:burns_in_daylight inside a group so an event can take it away, an environment sensor with
 * time-of-day, water and nearest-player filters, server-only enum and bool properties, groups that swap movement,
 * attack and variant together, a random_chance leader with the illager captain flag, a damage sensor that halves
 * burning damage for leaders, and nameable with renaming turned off.
 */
final class DuskStalker extends CustomiesLiving implements Specimen {
	use MobBehaviour;

	public const ID = 'menagerie:dusk_stalker';

	public static function getNetworkTypeId(): string { return self::ID; }
	protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(1.9, 0.6); }
	public function getName(): string { return self::displayName(); }
	public static function displayName(): string { return 'Dusk Stalker'; }

	public static function lore(): array {
		return [
			'Hostile at night: prowls (variant 1) when a player is near.',
			'Burns in daylight; by day it lurks (variant 0).',
			'Water douses it: no burning for 10 s (group removed).',
			'1 in 5 is a leader: crest, 30 health, half burn damage.',
			'Its name cannot be changed with a name tag.',
		];
	}

	public static function definition(): EntityDefinition {
		return EntityDefinition::create()
			// Server-only properties: the pack sees the variant and captain flag instead.
			->addProperty(new EnumProperty('menagerie:mood', ['lurking', 'prowling', 'doused'], 'lurking'))
			->addProperty(new BoolProperty('menagerie:leader', false))
			->addComponent(new C\HealthComponent(20))
			->addComponent(new C\CollisionBoxComponent(0.6, 1.9))
			->addComponent(new C\TypeFamilyComponent(['stalker', 'monster', 'mob']))
			->addComponent(new C\NameableComponent(alwaysShow: false, allowNameTagRenaming: false))
			->addComponent(new C\ExperienceRewardComponent(6))
			->addComponent(new C\IsHiddenWhenInvisibleComponent())
			->addComponent(new C\DamageSensorComponent([
				new C\DamageSensorTrigger(
					cause: EntityDamageEvent::CAUSE_FIRE_TICK,
					filter: EntityFilter::allOf(EntityFilter::onFire(), EntityFilter::property('menagerie:leader', '==', true)),
					damageMultiplier: 0.5
				),
			]))
			->addComponent(new C\EnvironmentSensorComponent([
				[EntityFilter::allOf(EntityFilter::inWater(), EntityFilter::noneOf(EntityFilter::hasComponentGroup('menagerie:soaked'))), 'menagerie:douse'],
				[EntityFilter::allOf(
					EntityFilter::isDaytime(false),
					EntityFilter::distanceToNearestPlayer('<=', 24.0),
					EntityFilter::property('menagerie:mood', '==', 'lurking')
				), 'menagerie:prowl'],
				[EntityFilter::allOf(EntityFilter::isDaytime(), EntityFilter::property('menagerie:mood', '==', 'prowling')), 'menagerie:lurk'],
			], intervalTicks: 10))
			->addComponentGroup('menagerie:lurking', [new C\MovementComponent(0.18), new C\AttackComponent(3.0), new C\VariantComponent(0)])
			->addComponentGroup('menagerie:prowling', [new C\MovementComponent(0.3), new C\AttackComponent(4.0, 6.0), new C\VariantComponent(1)])
			->addComponentGroup('menagerie:dry_skin', [new C\BurnsInDaylightComponent()])
			->addComponentGroup('menagerie:soaked', [new C\TimerComponent(10.0, 'menagerie:dry', looping: false)])
			->addComponentGroup('menagerie:leader', [
				new C\IsIllagerCaptainComponent(),
				new C\ScaleComponent(1.15),
				new C\HealthComponent(30),
				new C\KnockbackResistanceComponent(0.5),
			])
			->addEvent(EntityDefinition::EVENT_ENTITY_SPAWNED, EntityEvent::sequence(
				EntityEvent::create()->addGroups('menagerie:lurking', 'menagerie:dry_skin'),
				// A group added at spawn only raises the maximum health, so the leader heals to it.
				EntityEvent::create()
					->filter(EntityFilter::randomChance(5))
					->addGroups('menagerie:leader')
					->setProperty('menagerie:leader', true)
					->run(static fn(Entity $e) => $e->setHealth($e->getMaxHealth()))
			))
			->addEvent('menagerie:prowl', EntityEvent::create()
				->removeGroups('menagerie:lurking')
				->addGroups('menagerie:prowling')
				->setProperty('menagerie:mood', 'prowling'))
			->addEvent('menagerie:lurk', EntityEvent::create()
				->removeGroups('menagerie:prowling')
				->addGroups('menagerie:lurking')
				->setProperty('menagerie:mood', 'lurking'))
			->addEvent('menagerie:douse', EntityEvent::create()
				->removeGroups('menagerie:dry_skin', 'menagerie:prowling')
				->addGroups('menagerie:soaked', 'menagerie:lurking')
				->setProperty('menagerie:mood', 'doused')
				->run(static fn(Entity $e) => $e->extinguish()))
			->addEvent('menagerie:dry', EntityEvent::create()
				->removeGroups('menagerie:soaked')
				->addGroups('menagerie:dry_skin')
				->setProperty('menagerie:mood', 'lurking'))
			// Triggered by a puffcap this stalker hits.
			->addEvent('menagerie:spored', EntityEvent::create()
				->filter(EntityFilter::property('menagerie:mood', '==', 'prowling'))
				->trigger('menagerie:lurk'))
			->setSpawnEgg('menagerie_dusk_stalker_egg', 'Spawn ' . self::displayName());
	}

	protected function entityBaseTick(int $tickDiff = 1): bool {
		$hasUpdate = parent::entityBaseTick($tickDiff);
		if(!$this->isAlive() || $this->isClosed()){
			return $hasUpdate;
		}
		if($this->hasComponentGroup('menagerie:prowling')){
			$this->hunt($tickDiff, 16.0);
		}else{
			$this->wander($tickDiff);
		}
		return true;
	}
}
