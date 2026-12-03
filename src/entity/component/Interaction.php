<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use Closure;
use InvalidArgumentException;
use pocketmine\item\Item;
use function mb_strlen;

/**
 * One interaction of minecraft:interact. The first interaction whose filter passes handles the tap.
 */
final class Interaction {

	/**
	 * @param string|null $onInteract Event fired on the entity; the player is the "other" entity.
	 * @param Closure|null $filter Receives (entity, player, held item) and returns bool.
	 * @param bool $useItem Consume one of the held item (not in creative).
	 * @param int $hurtItem Durability damage to the held item (not in creative).
	 * @param Item|null $transformToItem Replace one held item with this item (not in creative).
	 * @param string $interactText Text on the touch-screen interact button while the player looks at the entity.
	 * @phpstan-param (Closure(\pocketmine\entity\Entity, \pocketmine\player\Player, Item) : bool)|null $filter
	 */
	public function __construct(
		private readonly ?string $onInteract = null,
		private readonly ?Closure $filter = null,
		private readonly bool $useItem = false,
		private readonly int $hurtItem = 0,
		private readonly ?Item $transformToItem = null,
		private readonly string $interactText = '',
		private readonly bool $swing = true
	) {
		if($hurtItem < 0){
			throw new InvalidArgumentException('minecraft:interact hurt_item must be 0 or more.');
		}
		if(mb_strlen($interactText) > 64){
			throw new InvalidArgumentException('minecraft:interact text must be 64 characters or fewer.');
		}
	}

	public function getOnInteract(): ?string { return $this->onInteract; }
	public function getFilter(): ?Closure { return $this->filter; }
	public function isUseItem(): bool { return $this->useItem; }
	public function getHurtItem(): int { return $this->hurtItem; }
	public function getTransformToItem(): ?Item { return $this->transformToItem === null ? null : clone $this->transformToItem; }
	public function getInteractText(): string { return $this->interactText; }
	public function isSwing(): bool { return $this->swing; }
}
