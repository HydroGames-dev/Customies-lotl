<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\property;

use Closure;
use InvalidArgumentException;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\Tag;
use function is_bool;
use function is_float;
use function is_int;

/** "type": "bool". Sent to clients as 0 or 1. */
final class BoolProperty extends EntityProperty {

	/** @phpstan-param (Closure(\pocketmine\entity\Entity) : (int|float|bool|string))|null $defaultFunc */
	public function __construct(
		string $name,
		private readonly bool $default = false,
		bool $clientSync = false,
		?Closure $defaultFunc = null
	) {
		parent::__construct($name, $clientSync, $defaultFunc);
	}

	public function getTypeId(): int { return self::TYPE_BOOL; }
	public function getDefault(): bool { return $this->default; }

	public function validate(mixed $value): bool {
		if(!is_bool($value)){
			throw new InvalidArgumentException("Bool property '{$this->getName()}' needs a bool, got " . self::describe($value) . '.');
		}
		return $value;
	}

	public function coerce(mixed $value): bool {
		if(is_bool($value)){
			return $value;
		}
		if(is_int($value) || is_float($value)){
			return $value != 0;
		}
		throw new InvalidArgumentException('expected a bool or number, got ' . self::describe($value));
	}

	public function toNetwork(int|float|bool|string $value): int { return $value === true ? 1 : 0; }

	public function toTag(int|float|bool|string $value): Tag { return new ByteTag($value === true ? 1 : 0); }

	public function fromTag(Tag $tag): ?bool {
		return $tag instanceof ByteTag ? $tag->getValue() !== 0 : null;
	}

	protected function writeDefinition(CompoundTag $tag): void {}
}
