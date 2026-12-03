<?php
declare(strict_types=1);

namespace customiesdevs\entities;

use customiesdevs\customies\entity\component as C;
use customiesdevs\customies\entity\CustomiesLiving;
use customiesdevs\customies\entity\EntityDefinition;
use customiesdevs\customies\entity\event\EntityEvent;
use customiesdevs\customies\entity\event\EntityFilter;
use customiesdevs\customies\entity\property\EnumProperty;
use pocketmine\block\VanillaBlocks;
use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\item\VanillaItems;

/**
 * A walking seedling that transforms on a timer.
 *
 * Shows: a looping minecraft:timer with a random interval, a sequence whose entries test an enum property (in the
 * order that keeps one step per tick), a client-synced enum the pack uses for textures and bone visibility, and a
 * group that stops movement, blocks body rotation, resists knockback and changes loot once the transformation ends.
 */
final class Sprout extends CustomiesLiving implements Specimen {
	use MobBehaviour;

	public const ID = 'menagerie:sprout';

	public static function getNetworkTypeId(): string { return self::ID; }
	protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(0.6, 0.5); }
	public function getName(): string { return self::displayName(); }
	public static function displayName(): string { return 'Sprout'; }

	public static function lore(): array {
		return [
			'Timer-driven transformation: seedling, bud, bloom.',
			'A looping timer fires every 4-8 s and advances one stage.',
			'The stage is an enum property the pack reads (q.property).',
			'In bloom it roots: no movement, no knockback, 1.4x scale.',
			'Rooted sprouts heal fully and drop a sunflower.',
		];
	}

	public static function definition(): EntityDefinition {
		return EntityDefinition::create()
			->addProperty(new EnumProperty('menagerie:stage', ['seedling', 'bud', 'bloom'], 'seedling', clientSync: true))
			->addComponent(new C\HealthComponent(6))
			->addComponent(new C\CollisionBoxComponent(0.5, 0.6))
			->addComponent(new C\TypeFamilyComponent(['sprout', 'plant', 'mob']))
			->addComponent(new C\MovementComponent(0.1))
			->addComponent(new C\MobEffectImmunityComponent(['poison']))
			->addComponentGroup('menagerie:growing', [new C\TimerComponent(4.0, 'menagerie:grow_tick', looping: true, maxTime: 8.0)])
			->addComponentGroup('menagerie:rooted', [
				new C\MovementComponent(0.0),
				new C\KnockbackResistanceComponent(1.0),
				new C\BodyRotationBlockedComponent(),
				new C\ScaleComponent(1.4),
				new C\HealthComponent(14),
				new C\LootComponent([VanillaBlocks::SUNFLOWER()->asItem(), VanillaItems::WHEAT_SEEDS()->setCount(3)]),
			])
			->addEvent(EntityDefinition::EVENT_ENTITY_SPAWNED, EntityEvent::create()->addGroups('menagerie:growing'))
			// Every sequence entry whose filter passes runs, in order. Testing "bud" before "seedling" keeps the
			// sprout to one stage per timer tick: the seedling entry changes the stage after the bud entry ran.
			->addEvent('menagerie:grow_tick', EntityEvent::sequence(
				EntityEvent::create()
					->filter(EntityFilter::property('menagerie:stage', '==', 'bud'))
					->removeGroups('menagerie:growing')
					->addGroups('menagerie:rooted')
					->setProperty('menagerie:stage', 'bloom')
					->run(static fn(Entity $e) => $e->setHealth($e->getMaxHealth())),
				EntityEvent::create()
					->filter(EntityFilter::property('menagerie:stage', '==', 'seedling'))
					->setProperty('menagerie:stage', 'bud')
			))
			->setSpawnEgg('menagerie_sprout_egg', 'Spawn ' . self::displayName());
	}

	protected function entityBaseTick(int $tickDiff = 1): bool {
		$hasUpdate = parent::entityBaseTick($tickDiff);
		if(!$this->isAlive() || $this->isClosed()){
			return $hasUpdate;
		}
		$this->wander($tickDiff);
		return true;
	}
}
