<?php
declare(strict_types=1);
namespace customiesdevs\entitytest;

use customiesdevs\customies\entity\component as C;
use customiesdevs\customies\entity\CustomiesEntityFactory;
use customiesdevs\customies\entity\CustomiesLiving;
use customiesdevs\customies\entity\CustomiesSpawnEgg;
use customiesdevs\customies\entity\EntityDefinition;
use customiesdevs\customies\entity\EntityRuntime;
use customiesdevs\customies\entity\event\CustomiesEntityTriggerEvent;
use customiesdevs\customies\entity\event\EntityEvent;
use customiesdevs\customies\entity\property\BoolProperty;
use customiesdevs\customies\entity\property\EnumProperty;
use customiesdevs\customies\entity\property\FloatProperty;
use customiesdevs\customies\entity\property\IntProperty;
use customiesdevs\customies\item\CustomiesItemFactory;
use pocketmine\entity\Attribute;
use pocketmine\entity\Entity;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;
use pocketmine\network\mcpe\protocol\types\entity\IntMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\LongMetadataProperty;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\ChunkLoader;
use pocketmine\world\World;

final class EntityProbe extends \pocketmine\plugin\PluginBase {
	private int $cycle;

	private function verify(bool $ok, string $message): void { if(!$ok){ throw new \RuntimeException("ENTITY FAIL: $message"); } }

	protected function onEnable(): void {
		$file = $this->getServer()->getDataPath() . '/entity-cycle.json';
		$this->cycle = is_file($file) ? json_decode(file_get_contents($file), flags: JSON_THROW_ON_ERROR) : 0;
		$factory = CustomiesEntityFactory::getInstance();
		$factory->registerEntity(ProbeMob::class, 'probe:mob', definition: EntityDefinition::create()
			->addProperty(new EnumProperty('probe:mood', ['calm', 'angry', 'sleepy'], 'calm', clientSync: true))
			->addProperty(new IntProperty('probe:spawns', 0, 100))
			->addProperty(new IntProperty('probe:hits', 0, 100, clientSync: true))
			->addProperty(new FloatProperty('probe:size', 0.0, 4.0, clientSync: true, defaultFunc: static fn(Entity $e) => 1.25))
			->addProperty(new BoolProperty('probe:grown', clientSync: true))
			->addComponent(new C\HealthComponent(40))
			->addComponent(new C\CollisionBoxComponent(0.6, 1.8))
			->addComponent(new C\PhysicsComponent(hasGravity: false))
			->addComponent(new C\TypeFamilyComponent(['mob', 'probe']))
			->addComponent(new C\DamageSensorComponent([
				new C\DamageSensorTrigger(cause: EntityDamageEvent::CAUSE_FALL, dealsDamage: C\DamageSensorTrigger::DEALS_DAMAGE_NO, onDamage: 'probe:hurt_fall'),
				new C\DamageSensorTrigger(cause: EntityDamageEvent::CAUSE_MAGIC, damageMultiplier: 0.5, onDamage: 'probe:hit'),
			]))
			->addComponent(new C\LootComponent([VanillaItems::BONE()->setCount(2)]))
			->addComponent(new C\ExperienceRewardComponent(7))
			->addComponent(new C\NameableComponent(alwaysShow: true))
			->addComponent(new C\VariantComponent(3))
			->addComponent(new C\FireImmuneComponent())
			->addComponentGroup('probe:baby', [new C\IsBabyComponent(), new C\ScaleComponent(0.5), new C\HealthComponent(10), new C\TimerComponent(0.25, 'probe:grow', false)])
			->addComponentGroup('probe:adult', [new C\ScaleComponent(1.5), new C\HealthComponent(40), new C\MovementComponent(0.35), new C\MarkVariantComponent(2)])
			->addEvent(EntityDefinition::EVENT_ENTITY_SPAWNED, EntityEvent::sequence(
				EntityEvent::create()->addGroups('probe:baby'),
				EntityEvent::create()->setProperty('probe:spawns', static fn(ProbeMob $e) => $e->getProperty('probe:spawns') + 1)
			))
			->addEvent('probe:grow', EntityEvent::create()->removeGroups('probe:baby')->addGroups('probe:adult')->setProperty('probe:grown', true)->setProperty('probe:mood', 'angry'))
			->addEvent('probe:hit', EntityEvent::create()->setProperty('probe:hits', static fn(ProbeMob $e) => $e->getProperty('probe:hits') + 1))
			->addEvent('probe:hurt_fall', EntityEvent::create()->setProperty('probe:mood', 'sleepy'))
			->addEvent('probe:blocked', EntityEvent::create()->setProperty('probe:mood', 'angry'))
			->setSpawnEgg('probe_mob_spawn_egg'));
		$factory->registerEntity(ProbeDisplay::class, 'probe:display', definition: EntityDefinition::create()
			->addComponent(new C\TransientComponent())
			->addComponent(new C\PhysicsComponent(hasGravity: false, hasCollision: false))
			->addComponent(new C\IsStackableComponent()));
		$this->getServer()->getPluginManager()->registerEvent(CustomiesEntityTriggerEvent::class, static function(CustomiesEntityTriggerEvent $event): void {
			if($event->getDefinitionEvent() === 'probe:blocked'){ $event->cancel(); }
		}, \pocketmine\event\EventPriority::NORMAL, $this);
		// Run after Customies has frozen registration on the first tick.
		$this->getScheduler()->scheduleDelayedTask(new ClosureTask(fn() => $this->start()), 2);
	}

	/** @return array<int, \pocketmine\network\mcpe\protocol\types\entity\MetadataProperty> what a spawn packet would send */
	private function metadata(Entity $e): array {
		return (new \ReflectionMethod($e, 'getAllNetworkData'))->invoke($e);
	}
	private function flags(Entity $e): int {
		$flags = $this->metadata($e)[EntityMetadataProperties::FLAGS] ?? null;
		return $flags instanceof LongMetadataProperty ? $flags->getValue() : 0;
	}
	private function intData(Entity $e, int $key): ?int {
		$value = $this->metadata($e)[$key] ?? null;
		return $value instanceof IntMetadataProperty ? $value->getValue() : null;
	}
	private function runtime(Entity $e): EntityRuntime {
		$property = new \ReflectionProperty(CustomiesLiving::class, 'customiesRuntime');
		return $property->getValue($e);
	}

	private function start(): void {
		$world = $this->getServer()->getWorldManager()->getDefaultWorld();
		$this->verify($world !== null, 'default world');
		$world->registerChunkLoader(new class implements ChunkLoader {}, 0, 0);
		if($world->loadChunk(0, 0) === null){ $world->setChunk(0, 0, new \pocketmine\world\format\Chunk([], true)); }
		if($this->cycle === 0){
			$this->firstRun($world);
		}else{
			$this->afterRestart($world);
		}
	}

	private function firstRun(World $world): void {
		$mob = CustomiesEntityFactory::getInstance()->createEntity('probe:mob', $world, new Vector3(0.5, 80, 0.5));
		$this->verify($mob instanceof ProbeMob, 'factory creates the registered class');
		$mob->spawnToAll();
		$this->verify($mob->getComponentGroups() === ['probe:baby'], 'entity_spawned added the baby group');
		$this->verify($mob->getProperty('probe:spawns') === 1 && $mob->getProperty('probe:size') === 1.25, 'spawn event and default function ran');
		$this->verify(abs($mob->getScale() - 0.5) < 1e-6 && abs($mob->getSize()->getHeight() - 0.9) < 1e-6 && abs($mob->getSize()->getWidth() - 0.3) < 1e-6, 'collision box scaled by the baby group');
		$this->verify($mob->getMaxHealth() === 10 && abs($mob->getHealth() - 10.0) < 1e-6, 'a new entity starts at the active health value');
		$this->verify(($this->flags($mob) >> EntityMetadataFlags::BABY & 1) === 1 && ($this->flags($mob) >> EntityMetadataFlags::FIRE_IMMUNE & 1) === 1, 'baby and fire immune flags sent');
		$this->verify($this->intData($mob, EntityMetadataProperties::VARIANT) === 3, 'variant sent');
		$this->verify(!$mob->hasGravity() && $mob->isFireProof() && $mob->hasFamily('probe') && $mob->isNameTagAlwaysVisible(), 'physics, fire immunity, families and nameable applied');
		$this->verify(count($mob->getDrops()) === 1 && $mob->getDrops()[0]->getCount() === 2 && $mob->getXpDropAmount() === 7, 'loot and experience');
		$sync = $this->runtime($mob)->getSyncData();
		// Network order is by name: grown, hits, mood, size.
		$this->verify($sync->getIntProperties() === [0 => 0, 1 => 0, 2 => 0] && $sync->getFloatProperties() === [3 => 1.25], 'spawn packet property values');
		$this->verify((new \ReflectionMethod($mob, 'sendSpawnPacket'))->getDeclaringClass()->getName() === CustomiesLiving::class, 'spawn packet includes property values');

		$egg = CustomiesItemFactory::getInstance()->get('probe:mob_spawn_egg');
		$this->verify($egg instanceof CustomiesSpawnEgg, 'spawn egg registered');
		$eggMob = (new \ReflectionMethod($egg, 'createEntity'))->invoke($egg, $world, new Vector3(3.5, 80, 3.5), 0.0, 0.0);
		$this->verify($eggMob instanceof ProbeMob && $eggMob->getProperty('probe:spawns') === 1, 'spawn egg creates the entity and runs its spawn event');
		$this->verify($eggMob->getPickedItem() instanceof CustomiesSpawnEgg, 'pick block gives the spawn egg');
		$eggMob->close();

		$display = CustomiesEntityFactory::getInstance()->createEntity('probe:display', $world, new Vector3(1.5, 80, 1.5));
		$display->spawnToAll();
		$this->verify(!$display->canSaveWithChunk() && !$display->hasGravity() && $display->keepMovement, 'transient and physics components on a non-living entity');
		$this->verify(($this->flags($display) >> EntityMetadataFlags::STACKABLE & 1) === 1 && ($this->flags($display) >> EntityMetadataFlags::HAS_COLLISION & 1) === 0, 'stackable flag and no collision sent');

		$this->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($mob, $world): void {
			$this->verify($mob->getComponentGroups() === ['probe:adult'], 'the timer fired the grow event');
			$this->verify($mob->getProperty('probe:grown') === true && $mob->getProperty('probe:mood') === 'angry', 'grow event set properties');
			$this->verify(abs($mob->getScale() - 1.5) < 1e-6 && abs($mob->getSize()->getHeight() - 2.7) < 1e-6, 'adult scale applied to the collision box');
			$this->verify($mob->getMaxHealth() === 40 && abs($mob->getHealth() - 10.0) < 1e-6, 'adding a health component raises the maximum but not current health');
			$this->verify(abs($mob->getAttributeMap()->get(Attribute::MOVEMENT_SPEED)->getValue() - 0.35) < 1e-6, 'movement attribute');
			$this->verify(($this->flags($mob) >> EntityMetadataFlags::BABY & 1) === 0 && $this->intData($mob, EntityMetadataProperties::MARK_VARIANT) === 2, 'baby flag cleared and mark variant sent');
			$this->verify($this->runtime($mob)->takeDirtySyncData() === null, 'changed properties were flushed to viewers on the tick');

			$fall = new EntityDamageEvent($mob, EntityDamageEvent::CAUSE_FALL, 5);
			$mob->attack($fall);
			$this->verify($fall->isCancelled() && abs($mob->getHealth() - 10.0) < 1e-6 && $mob->getProperty('probe:mood') === 'sleepy', 'damage sensor cancels fall damage and fires its event');
			$magic = new EntityDamageEvent($mob, EntityDamageEvent::CAUSE_MAGIC, 4);
			$mob->attack($magic);
			$this->verify(!$magic->isCancelled() && abs($mob->getHealth() - 8.0) < 1e-6 && $mob->getProperty('probe:hits') === 1, 'damage sensor halves damage and fires its event');
			$weaker = new EntityDamageEvent($mob, EntityDamageEvent::CAUSE_MAGIC, 2);
			$mob->attack($weaker);
			$this->verify($weaker->isCancelled() && abs($mob->getHealth() - 8.0) < 1e-6 && $mob->getProperty('probe:hits') === 1, 'a weaker hit in the hurt cooldown is cancelled without firing the damage sensor');
			$this->verify($mob->triggerEvent('probe:hit') && $mob->getProperty('probe:hits') === 2, 'events can be triggered from code');
			$this->verify(!$mob->triggerEvent('probe:blocked') && $mob->getProperty('probe:mood') === 'sleepy', 'CustomiesEntityTriggerEvent can cancel an event');
			$mob->setProperty('probe:mood', 'calm');
			$mob->setHealth(35.0);
			$world->save(true);
			file_put_contents($this->getServer()->getDataPath() . '/entity-cycle.json', json_encode(1));
			$this->getLogger()->info('ENTITY PASS 0: spawn event, groups, timer, components, metadata, damage sensor, spawn egg and property sync');
			$this->getServer()->shutdown();
		}), 10);
	}

	private function afterRestart(World $world): void {
		$mobs = array_values(array_filter($world->getChunkEntities(0, 0), static fn(Entity $e) => $e instanceof ProbeMob));
		$displays = array_filter($world->getChunkEntities(0, 0), static fn(Entity $e) => $e instanceof ProbeDisplay);
		$this->verify(count($mobs) === 1, 'the mob was saved and loaded (found ' . count($mobs) . ')');
		$this->verify(count($displays) === 0, 'transient entities are not saved');
		$mob = $mobs[0];
		$this->verify($mob->getComponentGroups() === ['probe:adult'], 'active groups persist');
		$this->verify($mob->getProperties() === ['probe:mood' => 'calm', 'probe:spawns' => 1, 'probe:hits' => 2, 'probe:size' => 1.25, 'probe:grown' => true], 'properties persist and the spawn event does not run again: ' . json_encode($mob->getProperties()));
		$this->verify(abs($mob->getHealth() - 35.0) < 1e-6 && $mob->getMaxHealth() === 40, 'saved health above the default maximum is kept');
		$this->verify(abs($mob->getScale() - 1.5) < 1e-6 && abs($mob->getSize()->getHeight() - 2.7) < 1e-6, 'component state is rebuilt on load');
		$this->verify($this->intData($mob, EntityMetadataProperties::MARK_VARIANT) === 2, 'metadata rebuilt on load');
		file_put_contents($this->getServer()->getDataPath() . '/entity-cycle.json', json_encode(2));
		$this->getLogger()->info('ENTITY PASS 1: saved properties, groups, health and component state after a restart; transient entity dropped');
		$this->getServer()->shutdown();
	}
}
