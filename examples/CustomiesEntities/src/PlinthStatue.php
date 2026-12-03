<?php
declare(strict_types=1);

namespace customiesdevs\entities;

use customiesdevs\customies\entity\component as C;
use customiesdevs\customies\entity\CustomiesEntity;
use customiesdevs\customies\entity\EntityDefinition;
use customiesdevs\customies\entity\event\EntityEvent;
use customiesdevs\customies\entity\event\EntityFilter;
use customiesdevs\customies\entity\property\EnumProperty;
use customiesdevs\customies\entity\property\IntProperty;
use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\event\entity\EntityDamageEvent;

/**
 * A posable display statue: a non-living CustomiesEntity, not a mob.
 *
 * Shows: components on a non-living entity (health, physics, nameable, collision and body rotation flags),
 * client-synced int and enum properties that pick the pack's geometry and texture, interactions with and without
 * a filter, a damage sensor that blocks every hit and turns a sneaking player's hit into an event, and an event the
 * plugin cancels unless that player has a permission. Packing adds a group with minecraft:instant_despawn.
 */
final class PlinthStatue extends CustomiesEntity implements Specimen {

	public const ID = 'menagerie:plinth_statue';

	public static function getNetworkTypeId(): string { return self::ID; }
	protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(1.8, 0.8); }
	protected function getInitialDragMultiplier(): float { return 0.0; }
	protected function getInitialGravity(): float { return 0.0; }
	public static function displayName(): string { return 'Plinth Statue'; }

	public static function lore(): array {
		return [
			'Non-living display entity (CustomiesEntity).',
			'Stick: next of 4 poses (int property, picks the geometry).',
			'Gold ingot: gilded. Emerald: jade. Flint: plain stone.',
			'Takes no damage. Sneak-hit with permission to pack it',
			'back into its spawn egg (instant_despawn group).',
		];
	}

	public static function definition(): EntityDefinition {
		return EntityDefinition::create()
			->addProperty(new IntProperty('menagerie:pose', 0, 3, 0, clientSync: true))
			->addProperty(new EnumProperty('menagerie:finish', ['stone', 'gilded', 'jade'], 'stone', clientSync: true))
			->addComponent(new C\HealthComponent(20))
			->addComponent(new C\CollisionBoxComponent(0.8, 1.8))
			->addComponent(new C\PhysicsComponent(hasGravity: false))
			->addComponent(new C\NameableComponent(alwaysShow: true, allowNameTagRenaming: true))
			->addComponent(new C\TypeFamilyComponent(['statue', 'inanimate']))
			->addComponent(new C\BodyRotationBlockedComponent())
			->addComponent(new C\BodyRotationAxisAlignedComponent())
			->addComponent(new C\IsStackableComponent())
			->addComponent(new C\IsCollidableComponent())
			->addComponent(new C\DamageSensorComponent([
				// isSneaking() tests the "other" entity by default: here the attacker.
				new C\DamageSensorTrigger(
					cause: EntityDamageEvent::CAUSE_ENTITY_ATTACK,
					dealsDamage: C\DamageSensorTrigger::DEALS_DAMAGE_NO,
					onDamage: 'menagerie:pack_up',
					filter: EntityFilter::isSneaking()
				),
				new C\DamageSensorTrigger(dealsDamage: C\DamageSensorTrigger::DEALS_DAMAGE_NO),
			]))
			->addComponent(new C\InteractComponent([
				new C\Interaction('menagerie:finish_gilded', EntityFilter::allOf(EntityFilter::holdsItem('minecraft:gold_ingot'), EntityFilter::property('menagerie:finish', '!=', 'gilded')), useItem: true, interactText: 'Gild'),
				new C\Interaction('menagerie:finish_jade', EntityFilter::allOf(EntityFilter::holdsItem('minecraft:emerald'), EntityFilter::property('menagerie:finish', '!=', 'jade')), useItem: true, interactText: 'Inlay jade'),
				new C\Interaction('menagerie:finish_stone', EntityFilter::allOf(EntityFilter::holdsItem('minecraft:flint'), EntityFilter::property('menagerie:finish', '!=', 'stone')), interactText: 'Scrape'),
				// PocketMine runs the held item's own action first: a named name tag renames the statue and is used up
				// before onInteract() sees the hand. An empty-hand interaction would then also fire, so poses need a stick.
				new C\Interaction('menagerie:next_pose', EntityFilter::holdsItem('minecraft:stick'), interactText: 'Change pose'),
			]))
			->addComponentGroup('menagerie:packed', [new C\InstantDespawnComponent()])
			->addEvent('menagerie:next_pose', EntityEvent::create()->setProperty('menagerie:pose', static fn(self $e): int => ($e->getProperty('menagerie:pose') + 1) % 4))
			->addEvent('menagerie:finish_gilded', EntityEvent::create()->setProperty('menagerie:finish', 'gilded'))
			->addEvent('menagerie:finish_jade', EntityEvent::create()->setProperty('menagerie:finish', 'jade'))
			->addEvent('menagerie:finish_stone', EntityEvent::create()->setProperty('menagerie:finish', 'stone'))
			// EntitiesPlugin cancels this unless the attacker has customiesentities.statue.pack.
			->addEvent('menagerie:pack_up', EntityEvent::create()
				->addGroups('menagerie:packed')
				->run(static function(Entity $e): void {
					$e->getWorld()->dropItem($e->getPosition()->add(0, 0.5, 0), Menagerie::spawnEgg(self::class));
				}))
			->setSpawnEgg('menagerie_plinth_statue_egg', 'Spawn ' . self::displayName());
	}
}
