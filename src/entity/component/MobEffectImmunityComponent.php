<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use InvalidArgumentException;
use pocketmine\entity\effect\Effect;
use pocketmine\entity\effect\StringToEffectParser;
use function array_map;
use function array_values;
use function in_array;

/** minecraft:mob_effect_immunity: effects (by name, such as "poison") that cannot be applied to the entity. */
final class MobEffectImmunityComponent implements LivingComponent {

	/** @var list<string> */
	private readonly array $effectNames;
	/** @var list<Effect> */
	private readonly array $effects;

	/** @param list<string> $mobEffects */
	public function __construct(array $mobEffects) {
		$this->effectNames = array_values($mobEffects);
		$this->effects = array_map(static fn(string $name) => StringToEffectParser::getInstance()->parse($name)
			?? throw new InvalidArgumentException("minecraft:mob_effect_immunity has unknown effect '$name'."), $this->effectNames);
	}

	public function getName(): string { return 'minecraft:mob_effect_immunity'; }

	/** @return list<string> */
	public function getEffectNames(): array { return $this->effectNames; }

	public function isImmuneTo(Effect $effect): bool { return in_array($effect, $this->effects, true); }
}
