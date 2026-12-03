<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\event;

use Closure;
use InvalidArgumentException;
use function array_values;
use function count;
use function is_finite;

/**
 * An event response, like an entry under "events" in a behavior pack. Nodes nest without limit.
 *
 * When a node runs, it checks its filter, then in this order: removes component groups, adds component groups, sets
 * properties, calls the run() callback, triggers other events, runs every sequence entry whose filter passes, and
 * finally picks one randomize entry by weight.
 *
 * Filters, run() callbacks and property closures receive (Entity $entity, ?Entity $other), where $other is the entity
 * involved in the interaction (the attacker, the player who tapped, or the entity that triggered the event).
 */
final class EntityEvent {

	public const TARGET_SELF = 'self';
	public const TARGET_OTHER = 'other';

	private ?Closure $filter = null;
	/** @var list<string> */
	private array $add = [];
	/** @var list<string> */
	private array $remove = [];
	/** @var array<string, int|float|bool|string|Closure> */
	private array $setProperties = [];
	/** @var list<array{string, string}> */
	private array $triggers = [];
	/** @var list<Closure> */
	private array $callbacks = [];
	/** @var list<EntityEvent> */
	private array $sequence = [];
	/** @var list<EntityEvent> */
	private array $randomize = [];
	private float $weight = 1.0;

	public static function create(): self { return new self(); }

	/** Runs every entry whose filter passes, in order. */
	public static function sequence(EntityEvent ...$entries): self {
		return (new self())->withSequence(...$entries);
	}

	/** Runs one entry, picked by weight (default 1). Entries with no actions act as "do nothing" chances. */
	public static function randomize(EntityEvent ...$entries): self {
		return (new self())->withRandomize(...$entries);
	}

	/**
	 * The node runs only when this returns true.
	 * @phpstan-param Closure(\pocketmine\entity\Entity, ?\pocketmine\entity\Entity) : bool $filter
	 */
	public function filter(Closure $filter): self { $this->filter = $filter; return $this; }

	public function addGroups(string ...$groups): self { $this->add = [...$this->add, ...array_values($groups)]; return $this; }

	public function removeGroups(string ...$groups): self { $this->remove = [...$this->remove, ...array_values($groups)]; return $this; }

	/**
	 * Sets a property. A direct value must have the right type and be in range; a closure's result is converted and
	 * clamped like a Molang expression.
	 * @phpstan-param int|float|bool|string|Closure(\pocketmine\entity\Entity, ?\pocketmine\entity\Entity) : (int|float|bool|string) $value
	 */
	public function setProperty(string $name, int|float|bool|string|Closure $value): self {
		$this->setProperties[$name] = $value;
		return $this;
	}

	/** Triggers another event on this entity, or on the other entity when it is a custom entity. */
	public function trigger(string $event, string $target = self::TARGET_SELF): self {
		if($target !== self::TARGET_SELF && $target !== self::TARGET_OTHER){
			throw new InvalidArgumentException("Event trigger target must be 'self' or 'other', got '$target'.");
		}
		$this->triggers[] = [$event, $target];
		return $this;
	}

	/**
	 * PHP code run as part of the event, for anything the data-driven actions cannot express.
	 * @phpstan-param Closure(\pocketmine\entity\Entity, ?\pocketmine\entity\Entity) : void $callback
	 */
	public function run(Closure $callback): self { $this->callbacks[] = $callback; return $this; }

	public function withSequence(EntityEvent ...$entries): self { $this->sequence = [...$this->sequence, ...array_values($entries)]; return $this; }

	public function withRandomize(EntityEvent ...$entries): self { $this->randomize = [...$this->randomize, ...array_values($entries)]; return $this; }

	/** Relative chance of this node inside a randomize list. */
	public function weight(float $weight): self {
		if(!is_finite($weight) || $weight < 0){
			throw new InvalidArgumentException('Randomize weight must be 0 or more.');
		}
		$this->weight = $weight;
		return $this;
	}

	public function getFilter(): ?Closure { return $this->filter; }
	/** @return list<string> */
	public function getAddGroups(): array { return $this->add; }
	/** @return list<string> */
	public function getRemoveGroups(): array { return $this->remove; }
	/** @return array<string, int|float|bool|string|Closure> */
	public function getSetProperties(): array { return $this->setProperties; }
	/** @return list<array{string, string}> */
	public function getTriggers(): array { return $this->triggers; }
	/** @return list<Closure> */
	public function getCallbacks(): array { return $this->callbacks; }
	/** @return list<EntityEvent> */
	public function getSequence(): array { return $this->sequence; }
	/** @return list<EntityEvent> */
	public function getRandomize(): array { return $this->randomize; }
	public function getWeight(): float { return $this->weight; }

	public function isEmpty(): bool {
		return $this->add === [] && $this->remove === [] && $this->setProperties === [] && $this->triggers === []
			&& $this->callbacks === [] && $this->sequence === [] && count($this->randomize) === 0;
	}
}
