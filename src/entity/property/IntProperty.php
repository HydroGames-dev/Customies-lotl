<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\property;

use Closure;
use InvalidArgumentException;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\Tag;
use function is_bool;
use function is_float;
use function is_int;
use function is_numeric;
use function max;
use function min;
use function round;

/** "type": "int" with "range": [min, max]. */
final class IntProperty extends EntityProperty {

	/** @phpstan-param (Closure(\pocketmine\entity\Entity) : (int|float|bool|string))|null $defaultFunc */
	public function __construct(
		string $name,
		private readonly int $min,
		private readonly int $max,
		private readonly int $default = 0,
		bool $clientSync = false,
		?Closure $defaultFunc = null
	) {
		parent::__construct($name, $clientSync, $defaultFunc);
		if($min > $max){
			throw new InvalidArgumentException("Int property '$name' has range [$min, $max] with min above max.");
		}
		if($default < $min || $default > $max){
			throw new InvalidArgumentException("Int property '$name' default $default is outside its range [$min, $max].");
		}
	}

	public function getMin(): int { return $this->min; }
	public function getMax(): int { return $this->max; }
	public function getTypeId(): int { return self::TYPE_INT; }
	public function getDefault(): int { return $this->default; }

	public function validate(mixed $value): int {
		if(!is_int($value)){
			throw new InvalidArgumentException("Int property '{$this->getName()}' needs an int, got " . self::describe($value) . '.');
		}
		if($value < $this->min || $value > $this->max){
			throw new InvalidArgumentException("Int property '{$this->getName()}' value $value is outside [$this->min, $this->max].");
		}
		return $value;
	}

	public function coerce(mixed $value): int {
		if(is_bool($value)){
			$value = $value ? 1 : 0;
		}elseif(is_float($value) || (!is_int($value) && is_numeric($value))){
			$value = (int) round((float) $value);
		}
		if(!is_int($value)){
			throw new InvalidArgumentException('expected a number, got ' . self::describe($value));
		}
		return max($this->min, min($this->max, $value));
	}

	public function toNetwork(int|float|bool|string $value): int { return (int) $value; }

	public function toTag(int|float|bool|string $value): Tag { return new IntTag((int) $value); }

	public function fromTag(Tag $tag): ?int {
		return $tag instanceof IntTag ? max($this->min, min($this->max, $tag->getValue())) : null;
	}

	protected function writeDefinition(CompoundTag $tag): void {
		$tag->setInt('min', $this->min)->setInt('max', $this->max);
	}
}
