<?php
declare(strict_types=1);
namespace customiesdevs\multiversion;

use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\item\CustomiesItemFactory;
use customiesdevs\customies\network\BedrockVersion;
use customiesdevs\customies\network\ProtocolRegistry;
use pocketmine\command\{Command, CommandSender};
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;

final class MultiVersionPlugin extends PluginBase {

	public function onLoad(): void {
		// Register in onLoad(), before worlds and inventories load and before Customies snapshots blocks for workers.
		Content::register();
	}

	protected function onEnable(): void {
		$protocols = ProtocolRegistry::getAcceptedProtocols();
		$oldest = ProtocolRegistry::getMinecraftVersion($protocols[0]);
		$newest = ProtocolRegistry::getMinecraftVersion($protocols[count($protocols) - 1]);
		$this->getLogger()->info(sprintf('Registered %d blocks and %d items for %d client protocol%s (Bedrock %s).',
			count(Content::BLOCKS), count(Content::ITEMS), count($protocols), count($protocols) === 1 ? '' : 's', $oldest === $newest ? $oldest : "$oldest to $newest"));
		foreach(self::packWarnings($oldest) as $warning){
			$this->getLogger()->warning($warning);
		}
	}

	/** @return list<string> */
	public static function packWarnings(string $oldestClient): array {
		if(BedrockVersion::isAtLeast(Content::PACK_MIN_ENGINE_VERSION, $oldestClient)){ return []; }
		// Only the declared version is compared here; how an older client treats the pack was not tested with a client.
		return ['The resource pack declares min_engine_version ' . Content::PACK_MIN_ENGINE_VERSION . ", newer than the oldest client this server accepts ($oldestClient). " .
			'Lower Content::PACK_MIN_ENGINE_VERSION and run tools/generate_assets.py to cover those clients.'];
	}

	public function onCommand(CommandSender $sender, Command $command, string $label, array $args): bool {
		if(!$sender instanceof Player){
			$sender->sendMessage('Run this command in game.');
			return true;
		}
		switch($args[0] ?? ''){
			case 'kit':
				$items = [];
				foreach(Content::BLOCKS as $identifier => $_){ $items[] = CustomiesBlockFactory::getInstance()->get($identifier)->asItem()->setCount(16); }
				foreach(Content::ITEMS as $identifier => $_){ $items[] = CustomiesItemFactory::getInstance()->get($identifier); }
				foreach($sender->getInventory()->addItem(...$items) as $left){
					$sender->sendMessage('No room for ' . $left->getName());
				}
				return true;
			case 'client':
				foreach(ClientForms::lines(ProtocolRegistry::getSessionProtocol($sender->getNetworkSession())) as $line){
					$sender->sendMessage($line);
				}
				return true;
		}
		return false;
	}
}
