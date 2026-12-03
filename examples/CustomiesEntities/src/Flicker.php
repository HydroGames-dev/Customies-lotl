<?php
declare(strict_types=1);

namespace customiesdevs\entities;

use customiesdevs\customies\entity\component as C;
use customiesdevs\customies\entity\CustomiesEntity;
use customiesdevs\customies\entity\EntityDefinition;
use customiesdevs\customies\entity\event\EntityEvent;
use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\world\particle\HappyVillagerParticle;
use pocketmine\world\sound\PopSound;
use function cos;
use function deg2rad;
use function sin;

/**
 * An entity that exists for one tick: a placeable effect.
 *
 * Shows: minecraft:instant_despawn in the base components and a minecraft:entity_spawned event with a run()
 * callback. The spawn event runs while the entity is created, before its first tick, so the particles appear and
 * the entity is removed on that first tick.
 */
final class Flicker extends CustomiesEntity implements Specimen {

	public const ID = 'menagerie:flicker';

	public static function getNetworkTypeId(): string { return self::ID; }
	protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(0.2, 0.2); }
	protected function getInitialDragMultiplier(): float { return 0.0; }
	protected function getInitialGravity(): float { return 0.0; }
	public static function displayName(): string { return 'Flicker'; }

	public static function lore(): array {
		return [
			'Lives for one tick: instant_despawn is a base component.',
			'Its entity_spawned event runs a PHP callback that leaves',
			'a ring of particles and a sound where the egg was used.',
			'Use it as a template for fire-and-forget effects.',
		];
	}

	public static function definition(): EntityDefinition {
		return EntityDefinition::create()
			->addComponent(new C\InstantDespawnComponent())
			->addComponent(new C\CollisionBoxComponent(0.2, 0.2))
			->addComponent(new C\PhysicsComponent(hasGravity: false, hasCollision: false))
			->addEvent(EntityDefinition::EVENT_ENTITY_SPAWNED, EntityEvent::create()->run(static function(Entity $e): void {
				$world = $e->getWorld();
				$centre = $e->getPosition()->add(0, 0.5, 0);
				for($angle = 0; $angle < 360; $angle += 30){
					$world->addParticle($centre->add(sin(deg2rad($angle)) * 0.8, 0, cos(deg2rad($angle)) * 0.8), new HappyVillagerParticle());
				}
				$world->addSound($centre, new PopSound());
			}))
			->setSpawnEgg('menagerie_flicker_egg', 'Spawn ' . self::displayName());
	}
}
