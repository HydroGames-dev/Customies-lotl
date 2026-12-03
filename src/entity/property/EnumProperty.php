<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\property;

use Closure;
use InvalidArgumentException;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\nbt\tag\Tag;
use function array_flip;
use function array_map;
use function array_values;
use function count;
use function is_string;
use function preg_match;

/**
 * "type": "enum" with "values". The value is saved as its string, so reordering the values list keeps saved data;
 * the network sends its index in the list.
 */
final class EnumProperty extends EntityProperty {

	/** Bedrock content-log limits for enum properties. */
	public const MAX_VALUES = 16;
	public const MAX_VALUE_LENGTH = 32;

	/** @var list<string> */
	private readonly array $values;
	/** @var array<string, int> */
	private readonly array $indexes;
	private readonly string $default;

	/**
	 * @param list<string> $values 1-16 values; each 1-32 characters, a letter followed by letters, digits or underscores.
	 * @param string|null $default Defaults to the first value.
	 * @phpstan-param (Closure(\pocketmine\entity\Entity) : (int|float|bool|string))|null $defaultFunc
	 */
	public function __construct(string $name, array $values, ?string $default = null, bool $clientSync = false, ?Closure $defaultFunc = null) {
		parent::__construct($name, $clientSync, $defaultFunc);
		$values = array_values($values);
		if(count($values) === 0 || count($values) > self::MAX_VALUES){
			throw new InvalidArgumentException("Enum property '$name' needs 1-" . self::MAX_VALUES . ' values.');
		}
		foreach($values as $value){
			if(!is_string($value) || preg_match('/^[A-Za-z][A-Za-z0-9_]{0,' . (self::MAX_VALUE_LENGTH - 1) . '}$/D', $value) !== 1){
				throw new InvalidArgumentException("Enum property '$name' value " . self::describe($value) . ' must be 1-32 characters: a letter, then letters, digits or underscores.');
			}
		}
		$indexes = array_flip($values);
		if(count($indexes) !== count($values)){
			throw new InvalidArgumentException("Enum property '$name' lists a value more than once.");
		}
		$default ??= $values[0];
		if(!isset($indexes[$default])){
			throw new InvalidArgumentException("Enum property '$name' default '$default' is not one of its values.");
		}
		$this->values = $values;
		$this->indexes = $indexes;
		$this->default = $default;
	}

	/** @return list<string> */
	public function getValues(): array { return $this->values; }
	public function getTypeId(): int { return self::TYPE_ENUM; }
	public function getDefault(): string { return $this->default; }

	public function validate(mixed $value): string {
		if(!is_string($value) || !isset($this->indexes[$value])){
			throw new InvalidArgumentException("Enum property '{$this->getName()}' value " . self::describe($value) . ' is not one of: ' . implode(', ', $this->values) . '.');
		}
		return $value;
	}

	public function coerce(mixed $value): string {
		if(!is_string($value) || !isset($this->indexes[$value])){
			throw new InvalidArgumentException('expected one of ' . implode(', ', $this->values) . ', got ' . self::describe($value));
		}
		return $value;
	}

	public function toNetwork(int|float|bool|string $value): int { return $this->indexes[(string) $value]; }

	public function toTag(int|float|bool|string $value): Tag { return new StringTag((string) $value); }

	public function fromTag(Tag $tag): ?string {
		return $tag instanceof StringTag && isset($this->indexes[$tag->getValue()]) ? $tag->getValue() : null;
	}

	protected function writeDefinition(CompoundTag $tag): void {
		$tag->setTag('enum', new ListTag(array_map(static fn(string $v) => new StringTag($v), $this->values)));
	}
}
