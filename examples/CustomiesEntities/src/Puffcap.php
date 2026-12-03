<?php
declare(strict_types=1);

namespace customiesdevs\entities;

use customiesdevs\customies\entity\component as C;
use customiesdevs\customies\entity\CustomiesLiving;
use customiesdevs\customies\entity\EntityDefinition;
use customiesdevs\customies\entity\event\EntityEvent;
use customiesdevs\customies\entity\event\EntityFilter;
use customiesdevs\customies\entity\property\BoolProperty;
use customiesdevs\customies\entity\property\IntProperty;
use pocketmine\block\VanillaBlocks;
use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;

/**
 * A mushroom creature driven by damage and taps.
 *
 * Shows: a damage sensor with all three deals_damage modes, a multiplier, a modifier, per-cause triggers and a
 * property filter; interactions that replace the held item (bowl to stew), damage it (shears) or need an empty
 * hand (a custom closure filter); client-synced bool properties; an event that triggers an event on the other
 * entity (EntityEvent::trigger(..., 'other')) when a monster hits it.
 */
final class Puffcap extends CustomiesLiving implements Specimen {
	use MobBehaviour;

	public const ID = 'menagerie:puffcap';

	public static function getNetworkTypeId(): string { return self::ID; }
	protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(0.9, 0.8); }
	public function getName(): string { return self::displayName(); }
	public static function displayName(): string { return 'Puffcap'; }

	public static function lore(): array {
		return [
			'Damage sensor: no fall damage, projectiles deal double.',
			'A melee hit puffs it up instead of hurting it (5 s);',
			'while puffed, hits deal 1 less and are counted.',
			'Monsters that hit it are spored (event on the attacker).',
			'Bowl: mushroom stew. Shears: trim. Empty hand: poke.',
		];
	}

	public static function definition(): EntityDefinition {
		return EntityDefinition::create()
			->addProperty(new BoolProperty('menagerie:puffed', false, clientSync: true))
			->addProperty(new BoolProperty('menagerie:spores', true, clientSync: true))
			->addProperty(new IntProperty('menagerie:strikes', 0, 9999))
			->addComponent(new C\HealthComponent(16))
			->addComponent(new C\CollisionBoxComponent(0.8, 0.9))
			->addComponent(new C\TypeFamilyComponent(['puffcap', 'fungus', 'mob']))
			->addComponent(new C\MovementComponent(0.12))
			// The first trigger whose cause and filter match is used.
			->addComponent(new C\DamageSensorComponent([
				new C\DamageSensorTrigger(cause: EntityDamageEvent::CAUSE_FALL, dealsDamage: C\DamageSensorTrigger::DEALS_DAMAGE_NO),
				new C\DamageSensorTrigger(cause: EntityDamageEvent::CAUSE_PROJECTILE, damageMultiplier: 2.0),
				new C\DamageSensorTrigger(
					cause: EntityDamageEvent::CAUSE_ENTITY_ATTACK,
					dealsDamage: C\DamageSensorTrigger::DEALS_DAMAGE_NO_BUT_SIDE_EFFECTS_APPLY,
					onDamage: 'menagerie:puff',
					filter: EntityFilter::property('menagerie:puffed', '==', false)
				),
				new C\DamageSensorTrigger(cause: EntityDamageEvent::CAUSE_ENTITY_ATTACK, onDamage: 'menagerie:struck', damageModifier: -1.0),
			]))
			->addComponent(new C\InteractComponent([
				new C\Interaction(
					onInteract: 'menagerie:harvest_stew',
					filter: EntityFilter::allOf(EntityFilter::holdsItem('minecraft:bowl'), EntityFilter::property('menagerie:spores', '==', true)),
					transformToItem: VanillaItems::MUSHROOM_STEW(),
					interactText: 'Fill bowl'
				),
				new C\Interaction(
					onInteract: 'menagerie:trim',
					filter: EntityFilter::allOf(EntityFilter::holdsItem('minecraft:shears'), EntityFilter::property('menagerie:spores', '==', true)),
					hurtItem: 2,
					interactText: 'Trim cap'
				),
				new C\Interaction(
					onInteract: 'menagerie:poke',
					filter: static fn(Entity $self, Player $player, Item $held): bool => $held->isNull(),
					interactText: 'Poke'
				),
			]))
			->addComponentGroup('menagerie:puffed', [
				new C\ScaleComponent(1.5),
				new C\KnockbackResistanceComponent(1.0),
				new C\IsChargedComponent(),
				new C\TimerComponent(5.0, 'menagerie:deflate', looping: false),
			])
			->addEvent('menagerie:puff', EntityEvent::sequence(
				EntityEvent::create()
					->addGroups('menagerie:puffed')
					->setProperty('menagerie:puffed', true)
					->setProperty('menagerie:strikes', static fn(self $e): int => $e->getProperty('menagerie:strikes') + 1),
				EntityEvent::create()
					->filter(EntityFilter::isFamily('monster', EntityFilter::SUBJECT_OTHER))
					->trigger('menagerie:spored', EntityEvent::TARGET_OTHER)
			))
			->addEvent('menagerie:struck', EntityEvent::create()->setProperty('menagerie:strikes', static fn(self $e): int => $e->getProperty('menagerie:strikes') + 1))
			->addEvent('menagerie:deflate', EntityEvent::create()
				->removeGroups('menagerie:puffed')
				->setProperty('menagerie:puffed', false)
				->setProperty('menagerie:spores', true))
			->addEvent('menagerie:harvest_stew', EntityEvent::create()->setProperty('menagerie:spores', false))
			->addEvent('menagerie:trim', EntityEvent::create()
				->setProperty('menagerie:spores', false)
				->run(static function(Entity $e): void {
					$e->getWorld()->dropItem($e->getPosition()->add(0, 0.8, 0), VanillaBlocks::BROWN_MUSHROOM()->asItem()->setCount(2));
				}))
			// A tap with an empty hand acts like a hit: the player is passed on as the other entity.
			->addEvent('menagerie:poke', EntityEvent::create()->trigger('menagerie:puff'))
			->setSpawnEgg('menagerie_puffcap_egg', 'Spawn ' . self::displayName());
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
