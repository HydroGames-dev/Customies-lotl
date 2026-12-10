<?php
declare(strict_types=1);
namespace customiesdevs\preview;

use pocketmine\form\{Form, FormValidationException};
use pocketmine\inventory\Inventory;
use pocketmine\item\Item;
use pocketmine\player\Player;

/**
 * The PHP-side menu a Frost Locker opens on Bedrock 1.26.70 hosts, where the client is told not to open its own
 * container screen (show_ui_on_interaction: false). Every action runs on the server.
 */
final class LockerMenu implements Form {
	public const BUTTONS = ['Open the locker', 'Store the held stack', 'Take everything', 'Close'];

	public function __construct(private readonly LockerTile $tile) {}

	public function jsonSerialize(): array {
		return self::describe($this->tile->getInventory());
	}

	/** The form JSON for a locker's contents. Separate from the tile so it can be checked without a world. */
	public static function describe(Inventory $locker): array {
		$lines = [];
		foreach($locker->getContents() as $item){ $lines[] = $item->getCount() . ' x ' . $item->getName(); }
		return [
			'type' => 'form',
			'title' => 'Frost Locker',
			'content' => count($lines) . '/' . $locker->getSize() . ' slots used' . ($lines === [] ? '' : ":\n" . implode("\n", $lines)),
			'buttons' => array_map(static fn(string $text): array => ['text' => $text], self::BUTTONS)
		];
	}

	public function handleResponse(Player $player, $data): void {
		if($data === null){ return; }
		if(!is_int($data) || !isset(self::BUTTONS[$data])){ throw new FormValidationException('Unknown Frost Locker button ' . json_encode($data)); }
		if($this->tile->isClosed()){ return; }
		$locker = $this->tile->getInventory();
		switch($data){
			case 0:
				$player->setCurrentWindow($locker);
				break;
			case 1:
				$held = $player->getInventory()->getItemInHand();
				$player->getInventory()->setItemInHand(self::store($locker, $held));
				$player->sendActionBarMessage('Stored ' . ($held->getCount() - $player->getInventory()->getItemInHand()->getCount()) . ' x ' . $held->getName());
				break;
			case 2:
				$player->sendActionBarMessage('Took ' . self::takeAll($locker, $player->getInventory()) . ' items');
				break;
		}
	}

	/** Moves as much of $held into the locker as fits and returns what is left (air when all of it fit). */
	public static function store(Inventory $locker, Item $held): Item {
		if($held->isNull()){ return $held; }
		$leftover = $locker->addItem($held);
		$count = array_sum(array_map(static fn(Item $item): int => $item->getCount(), $leftover));
		return $count === 0 ? \pocketmine\item\VanillaItems::AIR() : (clone $held)->setCount($count);
	}

	/** Moves every stack that fits from the locker into $target. Returns the number of items moved. */
	public static function takeAll(Inventory $locker, Inventory $target): int {
		$moved = 0;
		foreach($locker->getContents() as $slot => $item){
			$leftover = $target->addItem($item);
			$left = array_sum(array_map(static fn(Item $rest): int => $rest->getCount(), $leftover));
			$moved += $item->getCount() - $left;
			$locker->setItem($slot, $left === 0 ? \pocketmine\item\VanillaItems::AIR() : (clone $item)->setCount($left));
		}
		return $moved;
	}
}
