<?php
declare(strict_types=1);

namespace customiesdevs\entities;

use customiesdevs\customies\entity\CustomiesEntityFactory;
use customiesdevs\customies\item\CustomiesItemFactory;
use InvalidArgumentException;
use pocketmine\entity\Entity;
use pocketmine\inventory\CreativeInventory;
use pocketmine\item\Item;
use pocketmine\utils\TextFormat;
use function array_map;
use function strtolower;
use function substr;

/**
 * The example entity types and the code that registers them.
 */
final class Menagerie {

	/** @var list<class-string<Entity&Specimen>> */
	public const ENTITIES = [
		Mossling::class,
		EmberWisp::class,
		PrismBeetle::class,
		Sprout::class,
		Puffcap::class,
		DuskStalker::class,
		Trundle::class,
		Scuttler::class,
		PlinthStatue::class,
		Waypoint::class,
		Flicker::class,
	];

	/**
	 * Registers every entity type with its definition and spawn egg. Call it from onEnable(), before the server
	 * finishes starting.
	 */
	public static function registerAll(): void {
		$factory = CustomiesEntityFactory::getInstance();
		foreach(self::ENTITIES as $class){
			$factory->registerEntity($class, $class::getNetworkTypeId(), definition: $class::definition());
		}
		self::addLoreToCreativeEggs();
	}

	/** @return class-string<Entity&Specimen> */
	public static function find(string $name): string {
		$name = strtolower($name);
		foreach(self::ENTITIES as $class){
			$id = $class::getNetworkTypeId();
			if($name === $id || $name === substr($id, 10)){
				return $class;
			}
		}
		throw new InvalidArgumentException("Unknown entity '$name'");
	}

	/**
	 * The spawn egg item, with the entity's lore.
	 * @param class-string<Entity&Specimen> $class
	 */
	public static function spawnEgg(string $class, int $count = 1): Item {
		$egg = CustomiesItemFactory::getInstance()->get(CustomiesEntityFactory::spawnEggIdentifier($class::getNetworkTypeId()), $count);
		return $egg->setLore(self::loreLines($class));
	}

	/**
	 * @param class-string<Entity&Specimen> $class
	 * @return list<string>
	 */
	public static function loreLines(string $class): array {
		return array_map(static fn(string $line) => TextFormat::RESET . TextFormat::GRAY . $line, $class::lore());
	}

	/**
	 * Customies adds each spawn egg to the creative inventory without lore. Replace each entry with a copy that has
	 * the entity's lore, in the same category and group.
	 */
	private static function addLoreToCreativeEggs(): void {
		$creative = CreativeInventory::getInstance();
		foreach(self::ENTITIES as $class){
			$plain = CustomiesItemFactory::getInstance()->get(CustomiesEntityFactory::spawnEggIdentifier($class::getNetworkTypeId()));
			$index = $creative->getItemIndex($plain);
			$entry = $creative->getEntry($index);
			if($entry === null){
				continue;
			}
			$creative->remove($plain);
			$creative->add(self::spawnEgg($class), $entry->getCategory(), $entry->getGroup());
		}
	}
}
