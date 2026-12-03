<?php
declare(strict_types=1);

namespace customiesdevs\entities;

use customiesdevs\customies\entity\component as C;
use customiesdevs\customies\entity\CustomiesEntity;
use customiesdevs\customies\entity\EntityDefinition;
use customiesdevs\customies\entity\event\EntityEvent;
use customiesdevs\customies\entity\event\EntityFilter;
use customiesdevs\customies\entity\property\FloatProperty;
use customiesdevs\customies\entity\property\IntProperty;
use pocketmine\entity\EntitySizeInfo;

/**
 * A short-lived floating marker.
 *
 * Shows: minecraft:transient (never saved), physics without gravity or collision, renders_when_invisible, a
 * looping timer in the base components, a server-only int countdown and a client-synced float computed from it, and
 * a sequence entry that adds an instant_despawn group when the countdown reaches zero.
 */
final class Waypoint extends CustomiesEntity implements Specimen {

	public const ID = 'menagerie:waypoint';
	public const LIFETIME = 30;

	public static function getNetworkTypeId(): string { return self::ID; }
	protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(0.5, 0.5); }
	protected function getInitialDragMultiplier(): float { return 0.0; }
	protected function getInitialGravity(): float { return 0.0; }
	public static function displayName(): string { return 'Waypoint'; }

	public static function lore(): array {
		return [
			'Transient marker: never saved, gone after a restart.',
			'No gravity, no collision, rendered even when invisible.',
			'A 1 s looping timer counts ttl down from 30 (int,',
			'server only) and dims its glow (float, client-synced).',
			'At 0 an instant_despawn group removes it.',
		];
	}

	public static function definition(): EntityDefinition {
		return EntityDefinition::create()
			->addProperty(new FloatProperty('menagerie:glow', 0.0, 1.0, 1.0, clientSync: true))
			->addProperty(new IntProperty('menagerie:ttl', 0, 600, self::LIFETIME))
			->addComponent(new C\TransientComponent())
			->addComponent(new C\PhysicsComponent(hasGravity: false, hasCollision: false))
			->addComponent(new C\CollisionBoxComponent(0.5, 0.5))
			->addComponent(new C\RendersWhenInvisibleComponent())
			->addComponent(new C\TypeFamilyComponent(['marker', 'inanimate']))
			->addComponent(new C\TimerComponent(1.0, 'menagerie:pulse', looping: true))
			->addComponentGroup('menagerie:expired', [new C\InstantDespawnComponent()])
			->addEvent('menagerie:pulse', EntityEvent::sequence(
				// Properties are set in the order given, so the glow closure sees the new ttl.
				EntityEvent::create()
					->setProperty('menagerie:ttl', static fn(self $e): int => $e->getProperty('menagerie:ttl') - 1)
					->setProperty('menagerie:glow', static fn(self $e): float => $e->getProperty('menagerie:ttl') / self::LIFETIME),
				EntityEvent::create()
					->filter(EntityFilter::property('menagerie:ttl', '<=', 0))
					->addGroups('menagerie:expired')
			))
			->setSpawnEgg('menagerie_waypoint_egg', 'Spawn ' . self::displayName());
	}
}
