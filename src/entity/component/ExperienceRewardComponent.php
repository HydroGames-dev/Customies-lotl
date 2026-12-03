<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use Closure;
use InvalidArgumentException;
use pocketmine\entity\Entity;
use function is_int;
use function max;

/** minecraft:experience_reward: experience dropped on death, fixed or computed per death. */
final class ExperienceRewardComponent implements LivingComponent {

	/** @phpstan-param int|Closure(Entity) : int $onDeath */
	public function __construct(private readonly int|Closure $onDeath) {
		if(is_int($onDeath) && $onDeath < 0){
			throw new InvalidArgumentException('minecraft:experience_reward must be 0 or more.');
		}
	}

	public function getName(): string { return 'minecraft:experience_reward'; }

	public function getOnDeath(Entity $entity): int {
		return is_int($this->onDeath) ? $this->onDeath : max(0, ($this->onDeath)($entity));
	}
}
