<?php
declare(strict_types=1);

namespace customiesdevs\entities;

use customiesdevs\customies\entity\component as C;
use customiesdevs\customies\entity\CustomiesEntityFactory;
use customiesdevs\customies\entity\CustomiesLiving;
use customiesdevs\customies\entity\EntityDefinition;
use customiesdevs\customies\entity\event\EntityEvent;
use customiesdevs\customies\entity\event\EntityFilter;
use customiesdevs\customies\entity\property\FloatProperty;
use customiesdevs\customies\entity\property\IntProperty;
use pocketmine\block\VanillaBlocks;
use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\item\VanillaItems;
use function mt_rand;

/**
 * A passive grazer that grows from baby to adult, can be sheared, and has litters.
 *
 * Shows: minecraft:ageable with feed items, groups that replace base components (baby health and scale) and
 * groups whose removal takes base components with them (the adult group re-adds health), a float property the
 * pack reads, a server-only int property, loot and experience computed by closures, interactions that damage or
 * use the held item, a cancellable event (the plugin caps mosslings per world) and a probability filter (twins).
 */
final class Mossling extends CustomiesLiving implements Specimen {
	use MobBehaviour;

	public const ID = 'menagerie:mossling';

	public static function getNetworkTypeId(): string { return self::ID; }
	protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(0.7, 0.6); }
	public function getName(): string { return self::displayName(); }
	public static function displayName(): string { return 'Mossling'; }

	public static function lore(): array {
		return [
			'Passive. Spawns as a baby (3 in 4) or an adult.',
			'Ageable: grows up after 60 s; wheat skips 25%, seeds 10%.',
			'Shears: moss property 1.0 -> 0.0, regrows after 30 s.',
			'Bone meal: expecting group (pregnant flag), then 1-2 babies.',
			'Litters stop at the per-world cap (event cancelled).',
		];
	}

	public static function definition(): EntityDefinition {
		$notExpecting = EntityFilter::noneOf(EntityFilter::hasComponentGroup('menagerie:expecting'));
		$notSheared = EntityFilter::noneOf(EntityFilter::hasComponentGroup('menagerie:sheared'));
		return EntityDefinition::create()
			// Client-synced float: the pack hides the moss layer when it drops below 0.5.
			->addProperty(new FloatProperty('menagerie:moss', 0.0, 1.0, 1.0, clientSync: true))
			// Server-only int: never sent to clients, still saved with the entity.
			->addProperty(new IntProperty('menagerie:litters', 0, 8))
			->addComponent(new C\HealthComponent(12))
			->addComponent(new C\CollisionBoxComponent(0.6, 0.7))
			->addComponent(new C\TypeFamilyComponent(['mossling', 'animal', 'mob']))
			->addComponent(new C\MovementComponent(0.2))
			->addComponent(new C\NameableComponent())
			->addComponent(new C\CanClimbComponent())
			->addComponent(new C\LootComponent(static fn(self $e): array => $e->getProperty('menagerie:moss') >= 0.5
				? [VanillaBlocks::VINES()->asItem()->setCount(2)]
				: [VanillaItems::WHEAT_SEEDS()]))
			->addComponent(new C\ExperienceRewardComponent(static fn(self $e): int => $e->hasComponentGroup('menagerie:baby') ? 0 : mt_rand(1, 3)))
			->addComponent(new C\InteractComponent([
				new C\Interaction(
					onInteract: 'menagerie:shear',
					filter: EntityFilter::allOf(
						EntityFilter::holdsItem('minecraft:shears'),
						EntityFilter::noneOf(EntityFilter::hasComponent('minecraft:is_baby')),
						EntityFilter::property('menagerie:moss', '>=', 1.0),
						$notExpecting
					),
					hurtItem: 1,
					interactText: 'Shear'
				),
				new C\Interaction(
					onInteract: 'menagerie:conceive',
					filter: EntityFilter::allOf(
						EntityFilter::holdsItem('minecraft:bone_meal'),
						EntityFilter::hasComponentGroup('menagerie:adult'),
						$notExpecting,
						$notSheared
					),
					useItem: true,
					interactText: 'Feed bone meal'
				),
			]))
			// Replaces the base health and scale while active. Removing the group removes minecraft:health
			// completely, so the adult group defines it again.
			->addComponentGroup('menagerie:baby', [
				new C\IsBabyComponent(),
				new C\ScaleComponent(0.5),
				new C\HealthComponent(6),
				new C\AgeableComponent(60.0, 'menagerie:grow_up', ['minecraft:wheat' => 0.25, 'minecraft:wheat_seeds' => 0.1]),
			])
			->addComponentGroup('menagerie:adult', [new C\ScaleComponent(1.0), new C\HealthComponent(12, 16)])
			// Only one minecraft:timer can be active, so shearing and litters exclude each other in their filters.
			->addComponentGroup('menagerie:sheared', [new C\IsShearedComponent(), new C\TimerComponent(30.0, 'menagerie:regrow', looping: false)])
			->addComponentGroup('menagerie:expecting', [new C\IsPregnantComponent(), new C\TimerComponent(8.0, 'menagerie:give_birth', looping: false, maxTime: 12.0)])
			->addEvent(EntityDefinition::EVENT_ENTITY_SPAWNED, EntityEvent::randomize(
				EntityEvent::create()->weight(3)->addGroups('menagerie:baby'),
				EntityEvent::create()->weight(1)->addGroups('menagerie:adult')
			))
			->addEvent('menagerie:grow_up', EntityEvent::create()->removeGroups('menagerie:baby')->addGroups('menagerie:adult'))
			->addEvent('menagerie:become_baby', EntityEvent::create()->removeGroups('menagerie:adult')->addGroups('menagerie:baby'))
			->addEvent('menagerie:shear', EntityEvent::create()
				->addGroups('menagerie:sheared')
				->setProperty('menagerie:moss', 0.0)
				->run(static function(Entity $e): void {
					$e->getWorld()->dropItem($e->getPosition()->add(0, 0.5, 0), VanillaBlocks::VINES()->asItem()->setCount(mt_rand(1, 2)));
				}))
			->addEvent('menagerie:regrow', EntityEvent::create()->removeGroups('menagerie:sheared')->setProperty('menagerie:moss', 1.0))
			->addEvent('menagerie:conceive', EntityEvent::create()->addGroups('menagerie:expecting'))
			->addEvent('menagerie:give_birth', EntityEvent::sequence(
				EntityEvent::create()
					->removeGroups('menagerie:expecting')
					->setProperty('menagerie:litters', static fn(self $e): int => $e->getProperty('menagerie:litters') + 1)
					->run(static fn(self $e) => self::spawnBaby($e)),
				EntityEvent::create()->filter(EntityFilter::probability(0.25))->run(static fn(self $e) => self::spawnBaby($e))
			))
			->setSpawnEgg('menagerie_mossling_egg', 'Spawn ' . self::displayName());
	}

	/** Spawns a baby next to $parent. The spawn event may roll an adult, so the baby event switches it back. */
	public static function spawnBaby(Entity $parent): self {
		$baby = CustomiesEntityFactory::getInstance()->createEntity(self::ID, $parent->getWorld(), $parent->getPosition()->add(mt_rand(-4, 4) / 10, 0, mt_rand(-4, 4) / 10), (float) mt_rand(0, 359));
		if(!$baby instanceof self){
			throw new \LogicException(self::ID . ' is registered with another class');
		}
		if(!$baby->hasComponentGroup('menagerie:baby')){
			$baby->triggerEvent('menagerie:become_baby');
		}
		$baby->spawnToAll();
		return $baby;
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
