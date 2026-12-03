<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use Closure;
use InvalidArgumentException;
use pocketmine\entity\Entity;
use pocketmine\item\Item;
use function array_map;
use function array_values;

/**
 * minecraft:loot: items dropped on death. Servers have no loot table files, so pass the items, or a closure that
 * returns them for each death.
 */
final class LootComponent implements LivingComponent {

	/** @var list<Item>|Closure */
	private readonly array|Closure $drops;

	/**
	 * @param list<Item>|Closure $drops
	 * @phpstan-param list<Item>|Closure(Entity) : list<Item> $drops
	 */
	public function __construct(array|Closure $drops) {
		if(!$drops instanceof Closure){
			foreach($drops as $drop){
				if(!$drop instanceof Item){
					throw new InvalidArgumentException('minecraft:loot drops must be Item objects.');
				}
			}
			$drops = array_values($drops);
		}
		$this->drops = $drops;
	}

	public function getName(): string { return 'minecraft:loot'; }

	/** @return list<Item> */
	public function getDrops(Entity $entity): array {
		if($this->drops instanceof Closure){
			$items = ($this->drops)($entity);
			foreach($items as $item){
				if(!$item instanceof Item){
					throw new InvalidArgumentException('minecraft:loot closure must return Item objects.');
				}
			}
			return array_values($items);
		}
		return array_map(static fn(Item $item) => clone $item, $this->drops);
	}
}
