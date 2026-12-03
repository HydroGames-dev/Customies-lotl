<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use InvalidArgumentException;

/**
 * An integer dummy component: while present it sets one actor metadata value, which resource packs read with a query
 * such as q.variant. The value is reset to 0 when the component is removed.
 */
abstract class IntDataComponent implements EntityComponent {

	public function __construct(private readonly int $value) {
		if($value < $this->getMinValue() || $value > $this->getMaxValue()){
			throw new InvalidArgumentException("{$this->getName()} value $value is outside [{$this->getMinValue()}, {$this->getMaxValue()}].");
		}
	}

	public function getValue(): int { return $this->value; }

	/** One of the {@see \pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties} constants. */
	abstract public function getMetadataKey(): int;

	/** True when the metadata value is a byte rather than an int. */
	public function isByte(): bool { return false; }

	public function getMinValue(): int { return -2147483648; }

	public function getMaxValue(): int { return 2147483647; }
}
