<?php
declare(strict_types=1);
namespace customiesdevs\preview;

use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\item\CustomiesItemFactory;
use pocketmine\block\tile\TileFactory;
use pocketmine\command\{Command, CommandSender};
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;

final class PreviewPlugin extends PluginBase {
	public function onLoad(): void {
		// Converted classes keep the converter's namespaces. Adding them to the server's class loader (not a local
		// spl_autoload_register) lets async workers load them when they rebuild the block registry.
		foreach(PreviewContent::convertedNamespaces($this->getFile() . 'converted') as $namespace => $directory){
			$this->getServer()->getLoader()->addPath($namespace, $directory);
		}
		TileFactory::getInstance()->register(LockerTile::class, [LockerTile::SAVE_ID, 'preview:frost_locker']);
		// Register in onLoad(): worlds and player inventories load before onEnable().
		PreviewContent::register();
	}

	protected function onEnable(): void {
		foreach(VersionReport::lines() as $line){ $this->getLogger()->info($line); }
	}

	public function onCommand(CommandSender $sender, Command $command, string $label, array $args): bool {
		$action = strtolower($args[0] ?? 'report');
		if($action === 'report'){
			foreach(VersionReport::lines() as $line){ $sender->sendMessage($line); }
			return true;
		}
		if(!$sender instanceof Player){ $sender->sendMessage('This action needs an in-game player.'); return true; }
		$identifiers = $action === 'kit' ? [...PreviewContent::BLOCKS, ...PreviewContent::ITEMS] : ($action === 'give' ? ['preview:' . str_replace('preview:', '', $args[1] ?? '')] : []);
		if($identifiers === []){ return false; }
		foreach($identifiers as $identifier){
			$item = match(true){
				in_array($identifier, PreviewContent::BLOCKS, true) => CustomiesBlockFactory::getInstance()->get($identifier)->asItem(),
				in_array($identifier, PreviewContent::ITEMS, true) => CustomiesItemFactory::getInstance()->get($identifier),
				default => null
			};
			if($item === null){ $sender->sendMessage('Unknown specimen ' . $identifier . '. Choose one of: ' . implode(', ', [...PreviewContent::BLOCKS, ...PreviewContent::ITEMS])); return true; }
			if(!$sender->getInventory()->canAddItem($item)){ $sender->sendMessage('Inventory full: skipped ' . $item->getName()); continue; }
			$sender->getInventory()->addItem($item);
		}
		return true;
	}
}
