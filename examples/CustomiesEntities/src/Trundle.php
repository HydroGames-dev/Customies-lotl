<?php
declare(strict_types=1);

namespace customiesdevs\entities;

use customiesdevs\customies\entity\component as C;
use customiesdevs\customies\entity\CustomiesLiving;
use customiesdevs\customies\entity\EntityDefinition;
use customiesdevs\customies\entity\event\EntityEvent;
use customiesdevs\customies\entity\event\EntityFilter;
use customiesdevs\customies\entity\property\BoolProperty;
use customiesdevs\customies\entity\property\FloatProperty;
use pocketmine\block\VanillaBlocks;
use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\item\VanillaItems;
use function mt_rand;

/**
 * A pack animal that players tame, harness and load.
 *
 * Shows: minecraft:skin_id picked by weighted randomize, taming with a server-only float property whose default
 * comes from a closure (defaultFunc), a randomize entry with no actions as the "nothing happens" chance, the tamed,
 * saddled and chested flags added by interactions, a sneaking filter, a damage sensor that spooks it (out of
 * control, faster, then a timer settles it), and calm/spooked groups that swap minecraft:movement.
 */
final class Trundle extends CustomiesLiving implements Specimen {
	use MobBehaviour;

	public const ID = 'menagerie:trundle';

	public static function getNetworkTypeId(): string { return self::ID; }
	protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(1.4, 1.2); }
	public function getName(): string { return self::displayName(); }
	public static function displayName(): string { return 'Trundle'; }

	public static function lore(): array {
		return [
			'Pack animal with 3 coats (skin_id, weights 2:2:1).',
			'Apples raise trust by 0.25; each has a 1 in 4 tame chance.',
			'Tamed: leather fits a harness (saddled), chests load it.',
			'Sneak and tap to unpack the chest. Hits spook it for 3 s.',
			'Trust is a server-only float with a random default.',
		];
	}

	public static function definition(): EntityDefinition {
		$tamed = EntityFilter::hasComponent('minecraft:is_tamed');
		return EntityDefinition::create()
			->addProperty(new FloatProperty('menagerie:trust', 0.0, 1.0, 0.0, defaultFunc: static fn(Entity $e): float => mt_rand(0, 30) / 100))
			->addProperty(new BoolProperty('menagerie:tame', false, clientSync: true))
			->addComponent(new C\HealthComponent(24))
			->addComponent(new C\CollisionBoxComponent(1.2, 1.4))
			->addComponent(new C\TypeFamilyComponent(['trundle', 'animal', 'mob']))
			->addComponent(new C\NameableComponent(alwaysShow: false, allowNameTagRenaming: true))
			->addComponent(new C\CanPowerJumpComponent())
			->addComponent(new C\LootComponent([VanillaItems::LEATHER()->setCount(2)]))
			->addComponent(new C\DamageSensorComponent([
				new C\DamageSensorTrigger(cause: EntityDamageEvent::CAUSE_ENTITY_ATTACK, onDamage: 'menagerie:spook'),
			]))
			->addComponent(new C\InteractComponent([
				new C\Interaction(
					onInteract: 'menagerie:offer_apple',
					filter: EntityFilter::allOf(EntityFilter::holdsItem('minecraft:apple'), EntityFilter::property('menagerie:tame', '==', false)),
					useItem: true,
					interactText: 'Offer apple'
				),
				new C\Interaction(
					onInteract: 'menagerie:fit_harness',
					filter: EntityFilter::allOf(EntityFilter::holdsItem('minecraft:leather'), $tamed, EntityFilter::noneOf(EntityFilter::hasComponentGroup('menagerie:harnessed'))),
					useItem: true,
					interactText: 'Fit harness'
				),
				new C\Interaction(
					onInteract: 'menagerie:fit_chest',
					filter: EntityFilter::allOf(EntityFilter::holdsItem('minecraft:chest'), $tamed, EntityFilter::noneOf(EntityFilter::hasComponentGroup('menagerie:chested'))),
					useItem: true,
					interactText: 'Attach chest'
				),
				new C\Interaction(
					onInteract: 'menagerie:unpack',
					filter: EntityFilter::allOf(EntityFilter::isSneaking(), EntityFilter::hasComponentGroup('menagerie:chested')),
					interactText: 'Unpack chest'
				),
			]))
			->addComponentGroup('menagerie:coat_0', [new C\SkinIdComponent(0)])
			->addComponentGroup('menagerie:coat_1', [new C\SkinIdComponent(1)])
			->addComponentGroup('menagerie:coat_2', [new C\SkinIdComponent(2)])
			->addComponentGroup('menagerie:calm', [new C\MovementComponent(0.18)])
			->addComponentGroup('menagerie:spooked', [new C\OutOfControlComponent(), new C\MovementComponent(0.4), new C\TimerComponent(3.0, 'menagerie:settle', looping: false)])
			->addComponentGroup('menagerie:tamed', [new C\IsTamedComponent()])
			->addComponentGroup('menagerie:harnessed', [new C\IsSaddledComponent()])
			->addComponentGroup('menagerie:chested', [new C\IsChestedComponent()])
			->addEvent(EntityDefinition::EVENT_ENTITY_SPAWNED, EntityEvent::sequence(
				EntityEvent::create()->addGroups('menagerie:calm'),
				EntityEvent::randomize(
					EntityEvent::create()->weight(2)->addGroups('menagerie:coat_0'),
					EntityEvent::create()->weight(2)->addGroups('menagerie:coat_1'),
					EntityEvent::create()->weight(1)->addGroups('menagerie:coat_2')
				)
			))
			->addEvent('menagerie:offer_apple', EntityEvent::sequence(
				EntityEvent::create()->setProperty('menagerie:trust', static fn(self $e): float => $e->getProperty('menagerie:trust') + 0.25),
				EntityEvent::create()->filter(EntityFilter::property('menagerie:trust', '>=', 1.0))->trigger('menagerie:tame'),
				// One in four: tame now. The empty entry (weight 3) is the "not yet" outcome.
				EntityEvent::create()
					->filter(EntityFilter::property('menagerie:trust', '<', 1.0))
					->withRandomize(
						EntityEvent::create()->weight(1)->trigger('menagerie:tame'),
						EntityEvent::create()->weight(3)
					)
			))
			->addEvent('menagerie:tame', EntityEvent::create()
				->addGroups('menagerie:tamed')
				->setProperty('menagerie:tame', true)
				->setProperty('menagerie:trust', 1.0))
			->addEvent('menagerie:fit_harness', EntityEvent::create()->addGroups('menagerie:harnessed'))
			->addEvent('menagerie:fit_chest', EntityEvent::create()->addGroups('menagerie:chested'))
			->addEvent('menagerie:unpack', EntityEvent::create()
				->removeGroups('menagerie:chested')
				->run(static function(Entity $e): void {
					$e->getWorld()->dropItem($e->getPosition()->add(0, 1, 0), VanillaBlocks::CHEST()->asItem());
				}))
			->addEvent('menagerie:spook', EntityEvent::create()
				->filter(EntityFilter::noneOf(EntityFilter::hasComponentGroup('menagerie:spooked')))
				->removeGroups('menagerie:calm')
				->addGroups('menagerie:spooked'))
			->addEvent('menagerie:settle', EntityEvent::create()->removeGroups('menagerie:spooked')->addGroups('menagerie:calm'))
			->setSpawnEgg('menagerie_trundle_egg', 'Spawn ' . self::displayName());
	}

	protected function entityBaseTick(int $tickDiff = 1): bool {
		$hasUpdate = parent::entityBaseTick($tickDiff);
		if(!$this->isAlive() || $this->isClosed()){
			return $hasUpdate;
		}
		$this->wander($tickDiff, restless: $this->hasComponent('minecraft:out_of_control'));
		return true;
	}
}
