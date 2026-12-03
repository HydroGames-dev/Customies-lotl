<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\property;

use Closure;
use InvalidArgumentException;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\Tag;
use function is_string;
use function preg_match;
use function str_starts_with;

/**
 * An entity property: a typed, named value tracked for each entity instance, like a block state. Mirrors the
 * "properties" object in a behavior pack's minecraft:entity description.
 *
 * Properties with clientSync are sent to clients, where resource packs read them with q.property('<name>').
 * Every property is saved with the entity, whether or not it is synced.
 */
abstract class EntityProperty {

	/** Bedrock content-log limit for the number of properties per entity type. */
	public const MAX_PER_ENTITY = 32;

	/** Network type IDs used in SyncActorPropertyPacket definitions. */
	public const TYPE_INT = 0;
	public const TYPE_FLOAT = 1;
	public const TYPE_BOOL = 2;
	public const TYPE_ENUM = 3;

	/**
	 * @param Closure|null $defaultFunc Optional replacement for a Molang default: called once when a new entity is
	 *        created (or loaded without a saved value), with the entity as its only argument. Its result is converted
	 *        to the property type and clamped into range, as the game does with Molang default expressions.
	 * @phpstan-param (Closure(\pocketmine\entity\Entity) : (int|float|bool|string))|null $defaultFunc
	 */
	public function __construct(
		private readonly string $name,
		private readonly bool $clientSync,
		private readonly ?Closure $defaultFunc
	) {
		if(preg_match('/^[a-z0-9_.-]+:[a-z0-9_.\/-]+$/D', $name) !== 1){
			throw new InvalidArgumentException("Entity property name '$name' must be namespace:name in lowercase.");
		}
		if(str_starts_with($name, 'minecraft:')){
			throw new InvalidArgumentException("Entity property '$name' uses the reserved minecraft namespace.");
		}
	}

	public function getName(): string { return $this->name; }

	public function isClientSync(): bool { return $this->clientSync; }

	/** Network type ID: one of the TYPE_* constants. */
	abstract public function getTypeId(): int;

	/** The static default, used when there is no default function. */
	abstract public function getDefault(): int|float|bool|string;

	/** Validates an explicitly set value. Throws if it has the wrong type or is out of range. */
	abstract public function validate(mixed $value): int|float|bool|string;

	/** Converts a computed value (from a closure) to this type, clamping numbers into range. */
	abstract public function coerce(mixed $value): int|float|bool|string;

	/** Converts a value to the integer or float sent in PropertySyncData. */
	abstract public function toNetwork(int|float|bool|string $value): int|float;

	abstract public function toTag(int|float|bool|string $value): Tag;

	/** Reads a saved tag. Returns null when the tag type no longer matches, so the default is used instead. */
	abstract public function fromTag(Tag $tag): int|float|bool|string|null;

	/** Adds the type-specific fields of the SyncActorPropertyPacket definition. */
	abstract protected function writeDefinition(CompoundTag $tag): void;

	/** @internal Definition entry for SyncActorPropertyPacket. */
	final public function toDefinitionTag(): CompoundTag {
		$tag = CompoundTag::create()->setString('name', $this->name)->setInt('type', $this->getTypeId());
		$this->writeDefinition($tag);
		return $tag;
	}

	/** Returns the starting value for a new entity. */
	final public function createDefault(object $entity): int|float|bool|string {
		if($this->defaultFunc === null){
			return $this->getDefault();
		}
		$value = ($this->defaultFunc)($entity);
		try{
			return $this->coerce($value);
		}catch(InvalidArgumentException $e){
			throw new InvalidArgumentException("Default function for entity property '$this->name' returned an invalid value: " . $e->getMessage(), 0, $e);
		}
	}

	protected static function describe(mixed $value): string {
		return is_string($value) ? "'$value'" : get_debug_type($value);
	}
}
