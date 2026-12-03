<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\property;

use Closure;
use InvalidArgumentException;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\Tag;
use function is_bool;
use function is_finite;
use function is_float;
use function is_int;
use function is_numeric;
use function max;
use function min;

/** "type": "float" with "range": [min, max]. Values are stored and sent as 32-bit floats. */
final class FloatProperty extends EntityProperty {

	/** @phpstan-param (Closure(\pocketmine\entity\Entity) : (int|float|bool|string))|null $defaultFunc */
	public function __construct(
		string $name,
		private readonly float $min,
		private readonly float $max,
		private readonly float $default = 0.0,
		bool $clientSync = false,
		?Closure $defaultFunc = null
	) {
		parent::__construct($name, $clientSync, $defaultFunc);
		if(!is_finite($min) || !is_finite($max) || $min > $max){
			throw new InvalidArgumentException("Float property '$name' needs a finite range with min <= max.");
		}
		if(!is_finite($default) || $default < $min || $default > $max){
			throw new InvalidArgumentException("Float property '$name' default $default is outside its range [$min, $max].");
		}
	}

	public function getMin(): float { return $this->min; }
	public function getMax(): float { return $this->max; }
	public function getTypeId(): int { return self::TYPE_FLOAT; }
	public function getDefault(): float { return $this->default; }

	public function validate(mixed $value): float {
		if(!is_float($value) && !is_int($value)){
			throw new InvalidArgumentException("Float property '{$this->getName()}' needs a number, got " . self::describe($value) . '.');
		}
		$value = (float) $value;
		if(!is_finite($value) || $value < $this->min || $value > $this->max){
			throw new InvalidArgumentException("Float property '{$this->getName()}' value $value is outside [$this->min, $this->max].");
		}
		return $value;
	}

	public function coerce(mixed $value): float {
		if(is_bool($value)){
			$value = $value ? 1.0 : 0.0;
		}
		if(!is_int($value) && !is_float($value) && !is_numeric($value)){
			throw new InvalidArgumentException('expected a number, got ' . self::describe($value));
		}
		$value = (float) $value;
		if(!is_finite($value)){
			throw new InvalidArgumentException('expected a finite number');
		}
		return max($this->min, min($this->max, $value));
	}

	public function toNetwork(int|float|bool|string $value): float { return (float) $value; }

	public function toTag(int|float|bool|string $value): Tag { return new FloatTag((float) $value); }

	public function fromTag(Tag $tag): ?float {
		if(!$tag instanceof FloatTag || !is_finite($tag->getValue())){
			return null;
		}
		return max($this->min, min($this->max, $tag->getValue()));
	}

	protected function writeDefinition(CompoundTag $tag): void {
		$tag->setFloat('min', $this->min)->setFloat('max', $this->max);
	}
}
