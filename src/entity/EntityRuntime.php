<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity;

use Closure;
use customiesdevs\customies\entity\component\EntityComponent;
use customiesdevs\customies\entity\event\EntityEvent;
use customiesdevs\customies\entity\property\EntityProperty;
use customiesdevs\customies\entity\property\FloatProperty;
use InvalidArgumentException;
use LogicException;
use pocketmine\entity\Entity;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\network\mcpe\protocol\types\entity\PropertySyncData;
use function array_search;
use function array_splice;
use function count;
use function in_array;
use function mt_getrandmax;
use function mt_rand;

/**
 * @internal Per-entity state of a custom entity: property values, active component groups and the components they
 * produce, and the event interpreter. It has no world dependency; CustomiesEntityTrait applies its effects.
 */
final class EntityRuntime {

	/** Root tag of the saved state in the entity NBT. */
	public const TAG_ROOT = 'CustomiesEntity';
	private const TAG_PROPERTIES = 'properties';
	private const TAG_GROUPS = 'component_groups';

	/** Events that trigger each other deeper than this are treated as an infinite loop. */
	public const MAX_EVENT_DEPTH = 32;

	/** @var array<string, int|float|bool|string> */
	private array $values = [];
	/** @var array<string, true> */
	private array $dirty = [];
	/** @var list<string> */
	private array $groups = [];
	/** @var array<string, EntityComponent> */
	private array $components = [];
	/** @var list<EntityProperty> */
	private readonly array $networkProperties;
	/** @var array<string, int> */
	private readonly array $networkIndexes;
	private int $depth = 0;

	/** @phpstan-var (Closure(array<string, EntityComponent>, array<string, EntityComponent>) : void)|null */
	private ?Closure $onComponentsChanged = null;
	/** @phpstan-var (Closure(string, ?object) : bool)|null */
	private ?Closure $beforeEvent = null;

	/** @param object $owner The entity, passed to filters, callbacks and default functions. */
	public function __construct(private readonly EntityDefinition $definition, private readonly object $owner) {
		$this->networkProperties = $definition->getNetworkProperties();
		$indexes = [];
		foreach($this->networkProperties as $index => $property){
			$indexes[$property->getName()] = $index;
		}
		$this->networkIndexes = $indexes;
	}

	/**
	 * @phpstan-param (Closure(array<string, EntityComponent> $added, array<string, EntityComponent> $removed) : void)|null $onComponentsChanged
	 *        Called after each group change. A component replaced by one with the same name is in both lists.
	 * @phpstan-param (Closure(string $event, ?object $other) : bool)|null $beforeEvent Return false to skip the event.
	 */
	public function setHooks(?Closure $onComponentsChanged, ?Closure $beforeEvent): void {
		$this->onComponentsChanged = $onComponentsChanged;
		$this->beforeEvent = $beforeEvent;
	}

	public function getDefinition(): EntityDefinition { return $this->definition; }

	/** Starts a new entity: default property values and the base components. */
	public function initialize(): void {
		foreach($this->definition->getProperties() as $name => $property){
			$this->values[$name] = $property->createDefault($this->owner);
		}
		$this->groups = [];
		$this->rebuildComponents();
		$this->dirty = [];
	}

	/**
	 * Restores saved state, following the game's rules: unknown properties are dropped, a value of the wrong type or
	 * an enum value that no longer exists becomes the default, and numbers are clamped into the current range.
	 * Unknown component groups are dropped.
	 */
	public function load(CompoundTag $tag): void {
		$saved = $tag->getCompoundTag(self::TAG_PROPERTIES);
		foreach($this->definition->getProperties() as $name => $property){
			$savedTag = $saved?->getTag($name);
			$this->values[$name] = ($savedTag !== null ? $property->fromTag($savedTag) : null) ?? $property->createDefault($this->owner);
		}
		$this->groups = [];
		$list = $tag->getListTag(self::TAG_GROUPS);
		if($list !== null){
			foreach($list as $entry){
				if($entry instanceof StringTag && $this->definition->hasComponentGroup($entry->getValue()) && !in_array($entry->getValue(), $this->groups, true)){
					$this->groups[] = $entry->getValue();
				}
			}
		}
		$this->rebuildComponents();
		$this->dirty = [];
	}

	public function save(): CompoundTag {
		$properties = CompoundTag::create();
		foreach($this->values as $name => $value){
			$properties->setTag($name, $this->definition->getProperty($name)?->toTag($value) ?? throw new LogicException("Unknown property $name"));
		}
		$groups = [];
		foreach($this->groups as $group){
			$groups[] = new StringTag($group);
		}
		return CompoundTag::create()
			->setTag(self::TAG_PROPERTIES, $properties)
			->setTag(self::TAG_GROUPS, new ListTag($groups, NBT::TAG_String));
	}

	// ---- Properties ----

	/** @return array<string, int|float|bool|string> */
	public function getProperties(): array { return $this->values; }

	public function getProperty(string $name): int|float|bool|string {
		return $this->values[$name] ?? throw new InvalidArgumentException("Entity has no property '$name'.");
	}

	/** Sets a property. The value must have the property's type and be in range. Returns true if it changed. */
	public function setProperty(string $name, int|float|bool|string $value): bool {
		return $this->store($name, $this->requireProperty($name)->validate($value));
	}

	/** Sets a property from a computed value, converting and clamping it like a Molang expression. */
	public function setComputedProperty(string $name, mixed $value): bool {
		$property = $this->requireProperty($name);
		try{
			return $this->store($name, $property->coerce($value));
		}catch(InvalidArgumentException $e){
			throw new InvalidArgumentException("Computed value for entity property '$name' is invalid: " . $e->getMessage(), 0, $e);
		}
	}

	public function resetProperty(string $name): int|float|bool|string {
		$value = $this->requireProperty($name)->createDefault($this->owner);
		$this->store($name, $value);
		return $value;
	}

	/** Values of every client-synced property, for spawn packets. */
	public function getSyncData(): PropertySyncData {
		return $this->encode($this->networkIndexes);
	}

	/** Changed client-synced values since the last call, or null when none changed. */
	public function takeDirtySyncData(): ?PropertySyncData {
		$changed = [];
		foreach($this->dirty as $name => $_){
			if(isset($this->networkIndexes[$name])){
				$changed[$name] = $this->networkIndexes[$name];
			}
		}
		$this->dirty = [];
		return $changed === [] ? null : $this->encode($changed);
	}

	public function clearDirty(): void { $this->dirty = []; }

	/** @param array<string, int> $indexes */
	private function encode(array $indexes): PropertySyncData {
		$ints = [];
		$floats = [];
		foreach($indexes as $name => $index){
			$property = $this->networkProperties[$index];
			$value = $property->toNetwork($this->values[$name]);
			if($property instanceof FloatProperty){
				$floats[$index] = (float) $value;
			}else{
				$ints[$index] = (int) $value;
			}
		}
		return new PropertySyncData($ints, $floats);
	}

	private function requireProperty(string $name): EntityProperty {
		return $this->definition->getProperty($name) ?? throw new InvalidArgumentException("Entity has no property '$name'.");
	}

	private function store(string $name, int|float|bool|string $value): bool {
		if(($this->values[$name] ?? null) === $value){
			return false;
		}
		$this->values[$name] = $value;
		$this->dirty[$name] = true;
		return true;
	}

	// ---- Components and groups ----

	/** @return array<string, EntityComponent> */
	public function getComponents(): array { return $this->components; }
	public function getComponent(string $name): ?EntityComponent { return $this->components[$name] ?? null; }
	public function hasComponent(string $name): bool { return isset($this->components[$name]); }

	/** @return list<string> Active groups in the order they were added. */
	public function getComponentGroups(): array { return $this->groups; }
	public function hasComponentGroup(string $name): bool { return in_array($name, $this->groups, true); }

	/** Adds a group. Adding an active group again re-initializes its components (timers restart). */
	public function addComponentGroup(string $name): void {
		$group = $this->definition->getComponentGroup($name);
		if(!in_array($name, $this->groups, true)){
			$this->groups[] = $name;
		}
		$removed = [];
		foreach($group as $componentName => $component){
			if(isset($this->components[$componentName])){
				$removed[$componentName] = $this->components[$componentName];
			}
			$this->components[$componentName] = $component;
		}
		$this->notify($group, $removed);
	}

	/** Removes a group and every component it lists, even ones the base or another group also define. */
	public function removeComponentGroup(string $name): void {
		$group = $this->definition->getComponentGroup($name);
		$index = array_search($name, $this->groups, true);
		if($index === false){
			return;
		}
		array_splice($this->groups, $index, 1);
		$removed = [];
		foreach($group as $componentName => $_){
			if(isset($this->components[$componentName])){
				$removed[$componentName] = $this->components[$componentName];
				unset($this->components[$componentName]);
			}
		}
		$this->notify([], $removed);
	}

	private function rebuildComponents(): void {
		$components = $this->definition->getComponents();
		foreach($this->groups as $group){
			foreach($this->definition->getComponentGroup($group) as $name => $component){
				$components[$name] = $component;
			}
		}
		$this->components = $components;
	}

	/**
	 * @param array<string, EntityComponent> $added
	 * @param array<string, EntityComponent> $removed
	 */
	private function notify(array $added, array $removed): void {
		if(($added !== [] || $removed !== []) && $this->onComponentsChanged !== null){
			($this->onComponentsChanged)($added, $removed);
		}
	}

	// ---- Events ----

	/**
	 * Runs a definition event. Returns false if the definition has no such event or a listener cancelled it.
	 * @param object|null $other The other entity involved, passed to filters and callbacks.
	 */
	public function trigger(string $name, ?object $other = null): bool {
		$event = $this->definition->getEvent($name);
		if($event === null){
			return false;
		}
		if($this->depth >= self::MAX_EVENT_DEPTH){
			throw new LogicException("Entity event '$name' nested more than " . self::MAX_EVENT_DEPTH . ' levels deep; check for events that trigger each other.');
		}
		if($this->beforeEvent !== null && !($this->beforeEvent)($name, $other)){
			return false;
		}
		++$this->depth;
		try{
			$this->execute($event, $other);
		}finally{
			--$this->depth;
		}
		return true;
	}

	private function execute(EntityEvent $node, ?object $other): void {
		$filter = $node->getFilter();
		if($filter !== null && !$filter($this->owner, $other)){
			return;
		}
		foreach($node->getRemoveGroups() as $group){
			$this->removeComponentGroup($group);
		}
		foreach($node->getAddGroups() as $group){
			$this->addComponentGroup($group);
		}
		foreach($node->getSetProperties() as $name => $value){
			if($value instanceof Closure){
				$this->setComputedProperty($name, $value($this->owner, $other));
			}else{
				$this->setProperty($name, $value);
			}
		}
		foreach($node->getCallbacks() as $callback){
			$callback($this->owner, $other);
		}
		foreach($node->getTriggers() as [$event, $target]){
			if($target === EntityEvent::TARGET_SELF){
				$this->trigger($event, $other);
			}elseif($other instanceof CustomiesEntityInterface){
				$other->triggerEvent($event, $this->owner instanceof Entity ? $this->owner : null);
			}
		}
		foreach($node->getSequence() as $child){
			$this->execute($child, $other);
		}
		$choice = self::pick($node->getRandomize());
		if($choice !== null){
			$this->execute($choice, $other);
		}
	}

	/** @param list<EntityEvent> $options */
	private static function pick(array $options): ?EntityEvent {
		$total = 0.0;
		foreach($options as $option){
			$total += $option->getWeight();
		}
		if($total <= 0.0){
			return null;
		}
		$roll = (mt_rand() / (mt_getrandmax() + 1)) * $total;
		foreach($options as $option){
			$roll -= $option->getWeight();
			if($roll < 0){
				return $option;
			}
		}
		return $options[count($options) - 1];
	}
}
