<?php
declare(strict_types=1);

namespace customiesdevs\entities;

use customiesdevs\customies\entity\CustomiesEntityFactory;
use customiesdevs\customies\entity\CustomiesEntityInterface;
use InvalidArgumentException;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\entity\Entity;
use pocketmine\entity\Living;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\TextFormat;
use function array_keys;
use function count;
use function filter_var;
use function implode;
use function is_bool;
use function is_int;
use function is_subclass_of;
use function max;
use function min;
use function number_format;
use function strtolower;
use const FILTER_VALIDATE_INT;

final class EntitiesPlugin extends PluginBase {

	protected function onEnable(): void {
		$this->saveDefaultConfig();
		// Entities register in onEnable(); Customies closes registration once the server has started.
		Menagerie::registerAll();
		$limit = $this->getConfig()->get('max-mosslings-per-world', 24);
		$this->getServer()->getPluginManager()->registerEvents(new MenagerieRules(is_int($limit) ? max(1, $limit) : 24), $this);
		$this->getLogger()->info('Registered ' . count(Menagerie::ENTITIES) . ' example entities. Install CustomiesEntities.mcpack; /menagerie kit gives every spawn egg.');
	}

	public function onCommand(CommandSender $sender, Command $command, string $label, array $args): bool {
		$action = strtolower($args[0] ?? 'list');
		try{
			return match($action){
				'list' => $this->listEntities($sender),
				'info' => $this->info($sender, $args[1] ?? ''),
				'egg' => $this->giveEgg($sender, $args[1] ?? '', $args[2] ?? '1'),
				'kit' => $this->kit($sender),
				'spawn' => $this->spawn($sender, $args[1] ?? ''),
				'inspect' => $this->inspect($sender),
				default => false,
			};
		}catch(InvalidArgumentException $e){
			$sender->sendMessage(TextFormat::RED . $e->getMessage() . '. Use /menagerie list.');
			return true;
		}
	}

	private function listEntities(CommandSender $sender): bool {
		$sender->sendMessage(TextFormat::AQUA . count(Menagerie::ENTITIES) . ' example entities:');
		foreach(Menagerie::ENTITIES as $class){
			$kind = is_subclass_of($class, Living::class) ? 'mob' : 'object';
			$sender->sendMessage(TextFormat::WHITE . $class::getNetworkTypeId() . TextFormat::GRAY . " ($kind) " . $class::lore()[0]);
		}
		return true;
	}

	private function info(CommandSender $sender, string $name): bool {
		$class = Menagerie::find($name);
		$sender->sendMessage(TextFormat::AQUA . $class::displayName() . TextFormat::GRAY . ' ' . $class::getNetworkTypeId());
		foreach($class::lore() as $line){
			$sender->sendMessage(TextFormat::GRAY . '- ' . $line);
		}
		return true;
	}

	private function giveEgg(CommandSender $sender, string $name, string $amount): bool {
		if(!$sender instanceof Player){
			$sender->sendMessage('Run this in game.');
			return true;
		}
		$count = filter_var($amount, FILTER_VALIDATE_INT);
		$egg = Menagerie::spawnEgg(Menagerie::find($name), $count === false ? 1 : max(1, min(64, $count)));
		foreach($sender->getInventory()->addItem($egg) as $leftover){
			$sender->getWorld()->dropItem($sender->getLocation(), $leftover);
		}
		return true;
	}

	private function kit(CommandSender $sender): bool {
		if(!$sender instanceof Player){
			$sender->sendMessage('Run this in game.');
			return true;
		}
		foreach(Menagerie::ENTITIES as $class){
			$sender->getInventory()->addItem(Menagerie::spawnEgg($class));
		}
		$sender->sendMessage('Gave one spawn egg of each example entity (full slots are skipped).');
		return true;
	}

	private function spawn(CommandSender $sender, string $name): bool {
		if(!$sender instanceof Player){
			$sender->sendMessage('Run this in game.');
			return true;
		}
		$class = Menagerie::find($name);
		$location = $sender->getLocation();
		CustomiesEntityFactory::getInstance()->createEntity($class::getNetworkTypeId(), $sender->getWorld(), $location->asVector3(), $location->yaw)->spawnToAll();
		return true;
	}

	/** Shows the state of the nearest example entity within 6 blocks. */
	private function inspect(CommandSender $sender): bool {
		if(!$sender instanceof Player){
			$sender->sendMessage('Run this in game.');
			return true;
		}
		$nearest = null;
		$best = 36.0;
		foreach($sender->getWorld()->getNearbyEntities($sender->getBoundingBox()->expandedCopy(6, 6, 6), $sender) as $entity){
			$distance = $entity->getPosition()->distanceSquared($sender->getPosition());
			if($entity instanceof CustomiesEntityInterface && $distance <= $best){
				$best = $distance;
				$nearest = $entity;
			}
		}
		if(!$nearest instanceof Entity || !$nearest instanceof CustomiesEntityInterface){
			$sender->sendMessage('No example entity within 6 blocks.');
			return true;
		}
		$properties = [];
		foreach($nearest->getProperties() as $property => $value){
			$properties[] = $property . '=' . (is_bool($value) ? ($value ? 'true' : 'false') : (string) $value);
		}
		$sender->sendMessage(TextFormat::AQUA . $nearest::getNetworkTypeId() . TextFormat::GRAY . ' health ' . number_format($nearest->getHealth(), 1) . '/' . $nearest->getMaxHealth());
		$sender->sendMessage('Groups: ' . (implode(', ', $nearest->getComponentGroups()) ?: 'none'));
		$sender->sendMessage('Properties: ' . (implode(', ', $properties) ?: 'none'));
		$sender->sendMessage('Components: ' . implode(', ', array_keys($nearest->getComponents())));
		return true;
	}
}
