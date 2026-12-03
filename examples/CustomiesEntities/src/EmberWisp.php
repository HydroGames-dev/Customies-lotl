<?php
declare(strict_types=1);

namespace customiesdevs\entities;

use customiesdevs\customies\entity\component as C;
use customiesdevs\customies\entity\CustomiesLiving;
use customiesdevs\customies\entity\EntityDefinition;
use customiesdevs\customies\entity\event\EntityEvent;
use customiesdevs\customies\entity\event\EntityFilter;
use customiesdevs\customies\entity\property\IntProperty;
use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;
use pocketmine\world\particle\SmokeParticle;
use function mt_rand;
use function sin;

/**
 * A hostile flying spark.
 *
 * Shows: minecraft:attack used by meleeAttack(), fire and effect immunity, no-gravity physics, can_fly and
 * body rotation flags, a client-synced int property that rises with each hit, a group that replaces the attack
 * component and is removed again by a timer, re-adding an active group to restore a component, an environment
 * sensor that quenches it in water, and minecraft:instant_despawn added by a group.
 */
final class EmberWisp extends CustomiesLiving implements Specimen {
	use MobBehaviour;

	public const ID = 'menagerie:ember_wisp';

	public static function getNetworkTypeId(): string { return self::ID; }
	protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(0.6, 0.6); }
	public function getName(): string { return self::displayName(); }
	public static function displayName(): string { return 'Ember Wisp'; }

	public static function lore(): array {
		return [
			'Hostile flier: chases survival players and strikes (2-4).',
			'Each hit raises heat (int property 0-3, shown by the pack).',
			'At heat 3 it flares: attack 4-6 and 1.25x scale for 6 s.',
			'Water quenches it: stunned for 2 s, then it despawns.',
			'Immune to fire, poison, wither and slowness.',
		];
	}

	public static function definition(): EntityDefinition {
		return EntityDefinition::create()
			->addProperty(new IntProperty('menagerie:heat', 0, 3, 0, clientSync: true))
			->addComponent(new C\HealthComponent(10))
			->addComponent(new C\CollisionBoxComponent(0.6, 0.6))
			->addComponent(new C\PhysicsComponent(hasGravity: false))
			->addComponent(new C\MovementComponent(0.25))
			->addComponent(new C\FireImmuneComponent())
			->addComponent(new C\KnockbackResistanceComponent(0.3))
			->addComponent(new C\MobEffectImmunityComponent(['poison', 'wither', 'slowness']))
			->addComponent(new C\TypeFamilyComponent(['wisp', 'monster', 'mob']))
			->addComponent(new C\ExperienceRewardComponent(5))
			->addComponent(new C\LootComponent([VanillaItems::GLOWSTONE_DUST()->setCount(2)]))
			->addComponent(new C\CanFlyComponent())
			->addComponent(new C\BodyRotationAlwaysFollowsHeadComponent())
			->addComponent(new C\EnvironmentSensorComponent([
				[EntityFilter::anyOf(EntityFilter::inWater(), EntityFilter::isUnderwater()), 'menagerie:quench'],
			], intervalTicks: 5))
			->addComponentGroup('menagerie:burning', [new C\IsIgnitedComponent(), new C\AttackComponent(2.0, 4.0)])
			// Replaces minecraft:attack from the burning group while active.
			->addComponentGroup('menagerie:flaring', [new C\AttackComponent(4.0, 6.0), new C\ScaleComponent(1.25), new C\TimerComponent(6.0, 'menagerie:cool', looping: false)])
			->addComponentGroup('menagerie:sputtering', [new C\IsStunnedComponent(), new C\MovementComponent(0.0), new C\TimerComponent(2.0, 'menagerie:fizzle', looping: false)])
			->addComponentGroup('menagerie:gone', [new C\InstantDespawnComponent()])
			->addEvent(EntityDefinition::EVENT_ENTITY_SPAWNED, EntityEvent::create()->addGroups('menagerie:burning'))
			// Fired from entityBaseTick() after a successful meleeAttack(); $other is the player that was hit.
			->addEvent('menagerie:landed_hit', EntityEvent::sequence(
				EntityEvent::create()
					->setProperty('menagerie:heat', static fn(self $e): int => $e->getProperty('menagerie:heat') + 1)
					->run(static fn(Entity $e, ?Entity $victim) => $victim?->setOnFire(2)),
				EntityEvent::create()
					->filter(EntityFilter::allOf(
						EntityFilter::property('menagerie:heat', '>=', 3),
						EntityFilter::noneOf(EntityFilter::hasComponentGroup('menagerie:flaring'))
					))
					->addGroups('menagerie:flaring')
			))
			// Removing "flaring" removes minecraft:attack entirely; adding the active "burning" group again
			// re-initializes it, which brings the 2-4 attack back.
			->addEvent('menagerie:cool', EntityEvent::create()
				->removeGroups('menagerie:flaring')
				->addGroups('menagerie:burning')
				->setProperty('menagerie:heat', 0))
			->addEvent('menagerie:quench', EntityEvent::create()
				->filter(EntityFilter::noneOf(EntityFilter::hasComponentGroup('menagerie:sputtering')))
				->removeGroups('menagerie:burning', 'menagerie:flaring')
				->addGroups('menagerie:sputtering')
				->setProperty('menagerie:heat', 0))
			->addEvent('menagerie:fizzle', EntityEvent::create()
				->addGroups('menagerie:gone')
				->run(static function(Entity $e): void {
					for($i = 0; $i < 8; ++$i){
						$e->getWorld()->addParticle($e->getPosition()->add(mt_rand(-3, 3) / 10, 0.3, mt_rand(-3, 3) / 10), new SmokeParticle());
					}
				}))
			// Triggered on this wisp by a puffcap it hits (EntityEvent::trigger(..., 'other')).
			->addEvent('menagerie:spored', EntityEvent::create()
				->filter(EntityFilter::hasComponentGroup('menagerie:flaring'))
				->trigger('menagerie:cool'))
			->setSpawnEgg('menagerie_ember_wisp_egg', 'Spawn ' . self::displayName());
	}

	protected function entityBaseTick(int $tickDiff = 1): bool {
		$hasUpdate = parent::entityBaseTick($tickDiff);
		if(!$this->isAlive() || $this->isClosed()){
			return $hasUpdate;
		}
		if(!$this->hasComponent('minecraft:is_stunned')){
			$victim = $this->hunt($tickDiff, 12.0, flying: true);
			if($victim !== null){
				$this->triggerEvent('menagerie:landed_hit', $victim);
			}elseif($this->motion->lengthSquared() < 0.0001){
				// Hover: a slow bob while idle.
				$this->setMotion(new Vector3(0.0, sin($this->ticksLived / 10) * 0.02, 0.0));
			}
		}
		return true;
	}
}
