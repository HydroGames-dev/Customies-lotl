<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity;

use customiesdevs\customies\entity\component\EntityComponent;
use customiesdevs\customies\entity\component\EventSourceComponent;
use customiesdevs\customies\entity\component\LivingComponent;
use customiesdevs\customies\entity\event\EntityEvent;
use customiesdevs\customies\entity\property\EntityProperty;
use customiesdevs\customies\item\CreativeInventoryInfo;
use InvalidArgumentException;
use LogicException;
use function array_filter;
use function array_values;
use function count;
use function ksort;
use function preg_match;
use const SORT_STRING;

/**
 * The server-side definition of a custom entity type, mirroring a behavior pack minecraft:entity file: description
 * properties, base components, component groups and events. Build it, then pass it to
 * CustomiesEntityFactory::registerEntity(). It cannot change after registration.
 *
 * The entity class must use {@see CustomiesEntityTrait} (or extend {@see CustomiesEntity} / {@see CustomiesLiving}).
 * Resource pack files (client entity, geometry, textures, render controllers, animations) are still needed on the
 * client; the definition only drives the server and the data it sends.
 */
final class EntityDefinition {

	/** Fired once when a new entity is created; not when a saved entity loads. */
	public const EVENT_ENTITY_SPAWNED = 'minecraft:entity_spawned';

	/** @var array<string, EntityProperty> */
	private array $properties = [];
	/** @var array<string, EntityComponent> */
	private array $components = [];
	/** @var array<string, array<string, EntityComponent>> */
	private array $groups = [];
	/** @var array<string, EntityEvent> */
	private array $events = [];
	private bool $summonable = true;
	private ?string $spawnEggTexture = null;
	private ?string $spawnEggName = null;
	private ?CreativeInventoryInfo $spawnEggCreativeInfo = null;
	private bool $frozen = false;

	public static function create(): self { return new self(); }

	public function addProperty(EntityProperty $property): self {
		$this->assertMutable();
		$name = $property->getName();
		if(isset($this->properties[$name])){
			throw new InvalidArgumentException("Entity property '$name' is defined twice.");
		}
		if(count($this->properties) >= EntityProperty::MAX_PER_ENTITY){
			throw new InvalidArgumentException('An entity type can have at most ' . EntityProperty::MAX_PER_ENTITY . ' properties.');
		}
		$this->properties[$name] = $property;
		return $this;
	}

	/** Adds a base component, always present unless a removed group took it away. */
	public function addComponent(EntityComponent $component): self {
		$this->assertMutable();
		$this->components[self::checkComponentName($component)] = $component;
		return $this;
	}

	/** @param list<EntityComponent> $components */
	public function addComponentGroup(string $name, array $components): self {
		$this->assertMutable();
		if(preg_match('/^[A-Za-z0-9_.:\/-]{1,128}$/D', $name) !== 1){
			throw new InvalidArgumentException("Component group name '$name' must be 1-128 letters, digits, '_', '.', ':', '/' or '-'.");
		}
		if(isset($this->groups[$name])){
			throw new InvalidArgumentException("Component group '$name' is defined twice.");
		}
		$group = [];
		foreach($components as $component){
			if(!$component instanceof EntityComponent){
				throw new InvalidArgumentException("Component group '$name' must contain EntityComponent objects.");
			}
			$group[self::checkComponentName($component)] = $component;
		}
		$this->groups[$name] = $group;
		return $this;
	}

	public function addEvent(string $name, EntityEvent $event): self {
		$this->assertMutable();
		if(preg_match('/^[A-Za-z0-9_.:\/-]{1,128}$/D', $name) !== 1){
			throw new InvalidArgumentException("Event name '$name' must be 1-128 letters, digits, '_', '.', ':', '/' or '-'.");
		}
		if(isset($this->events[$name])){
			throw new InvalidArgumentException("Event '$name' is defined twice.");
		}
		$this->events[$name] = $event;
		return $this;
	}

	/** is_summonable in the actor identifier list. Defaults to true. */
	public function setSummonable(bool $summonable): self {
		$this->assertMutable();
		$this->summonable = $summonable;
		return $this;
	}

	/**
	 * Registers a spawn egg item "<entity id>_spawn_egg" with this icon (a key in item_texture.json).
	 */
	public function setSpawnEgg(string $texture, ?string $displayName = null, ?CreativeInventoryInfo $creativeInfo = null): self {
		$this->assertMutable();
		if($texture === ''){
			throw new InvalidArgumentException('Spawn egg texture cannot be empty.');
		}
		$this->spawnEggTexture = $texture;
		$this->spawnEggName = $displayName;
		$this->spawnEggCreativeInfo = $creativeInfo;
		return $this;
	}

	/** @return array<string, EntityProperty> */
	public function getProperties(): array { return $this->properties; }
	public function hasProperty(string $name): bool { return isset($this->properties[$name]); }
	public function getProperty(string $name): ?EntityProperty { return $this->properties[$name] ?? null; }

	/**
	 * Client-synced properties in network order (sorted by name). The index in this list is the property's index in
	 * PropertySyncData.
	 * @return list<EntityProperty>
	 */
	public function getNetworkProperties(): array {
		$synced = array_filter($this->properties, static fn(EntityProperty $p) => $p->isClientSync());
		ksort($synced, SORT_STRING);
		return array_values($synced);
	}

	/** @return array<string, EntityComponent> */
	public function getComponents(): array { return $this->components; }
	/** @return array<string, array<string, EntityComponent>> */
	public function getComponentGroups(): array { return $this->groups; }
	public function hasComponentGroup(string $name): bool { return isset($this->groups[$name]); }
	/** @return array<string, EntityComponent> */
	public function getComponentGroup(string $name): array {
		return $this->groups[$name] ?? throw new InvalidArgumentException("Unknown component group '$name'.");
	}
	/** @return array<string, EntityEvent> */
	public function getEvents(): array { return $this->events; }
	public function hasEvent(string $name): bool { return isset($this->events[$name]); }
	public function getEvent(string $name): ?EntityEvent { return $this->events[$name] ?? null; }
	public function isSummonable(): bool { return $this->summonable; }
	public function hasSpawnEgg(): bool { return $this->spawnEggTexture !== null; }
	public function getSpawnEggTexture(): ?string { return $this->spawnEggTexture; }
	public function getSpawnEggName(): ?string { return $this->spawnEggName; }
	public function getSpawnEggCreativeInfo(): CreativeInventoryInfo {
		return $this->spawnEggCreativeInfo ?? new CreativeInventoryInfo(CreativeInventoryInfo::CATEGORY_NATURE, CreativeInventoryInfo::GROUP_MOB_EGG);
	}

	/**
	 * Every component name the definition can ever give the entity. Customies only manages entity state (scale,
	 * metadata flags and so on) for these names, so a definition that never uses a component leaves that state to the
	 * entity class.
	 * @return array<string, EntityComponent> name => first component seen with that name
	 */
	public function getManagedComponents(): array {
		$all = $this->components;
		foreach($this->groups as $group){
			$all += $group;
		}
		return $all;
	}

	public function usesLivingComponents(): bool {
		foreach($this->getManagedComponents() as $component){
			if($component instanceof LivingComponent){
				return true;
			}
		}
		return false;
	}

	public function isFrozen(): bool { return $this->frozen; }

	/** @internal Validates cross references and locks the definition. Called by the factory at registration. */
	public function freeze(): void {
		if($this->frozen){
			return;
		}
		$events = $this->events;
		foreach($events as $name => $event){
			$this->validateEvent($name, $event);
		}
		$sources = $this->components;
		foreach($this->groups as $group){
			foreach($group as $component){ $sources[] = $component; }
		}
		foreach($sources as $component){
			if($component instanceof EventSourceComponent){
				foreach($component->getEventNames() as $eventName){
					if(!isset($this->events[$eventName])){
						throw new InvalidArgumentException("Component {$component->getName()} fires unknown event '$eventName'.");
					}
				}
			}
		}
		$this->frozen = true;
	}

	private function validateEvent(string $root, EntityEvent $event): void {
		foreach([...$event->getAddGroups(), ...$event->getRemoveGroups()] as $group){
			if(!isset($this->groups[$group])){
				throw new InvalidArgumentException("Event '$root' uses unknown component group '$group'.");
			}
		}
		foreach($event->getSetProperties() as $property => $value){
			$definition = $this->properties[$property] ?? throw new InvalidArgumentException("Event '$root' sets unknown property '$property'.");
			if(!$value instanceof \Closure){
				$definition->validate($value);
			}
		}
		foreach($event->getTriggers() as [$name, $target]){
			if($target === EntityEvent::TARGET_SELF && !isset($this->events[$name])){
				throw new InvalidArgumentException("Event '$root' triggers unknown event '$name'.");
			}
		}
		foreach([...$event->getSequence(), ...$event->getRandomize()] as $child){
			$this->validateEvent($root, $child);
		}
	}

	private function assertMutable(): void {
		if($this->frozen){
			throw new LogicException('An entity definition cannot change after it is registered.');
		}
	}

	private static function checkComponentName(EntityComponent $component): string {
		$name = $component->getName();
		if(preg_match('/^[a-z0-9_.-]+:[a-z0-9_.\/-]+$/D', $name) !== 1){
			throw new InvalidArgumentException("Entity component name '$name' must be namespace:name in lowercase.");
		}
		return $name;
	}
}
