<?php
declare(strict_types=1);
namespace customiesdevs\networkexample;

use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\Customies;
use customiesdevs\customies\item\CustomiesItemFactory;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\plugin\DisablePluginException;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\CancelTaskException;
use pocketmine\scheduler\ClosureTask;

final class NetworkPlugin extends PluginBase {
	public const REPORT_FILE = 'network-report.json';

	private ?string $contentSet = null;
	/** @var array<string, mixed>|null */
	private ?array $report = null;

	public function onLoad(): void {
		$this->saveDefaultConfig();
		$set = strtolower(trim((string) $this->getConfig()->get('content-set', '')));
		if(!in_array($set, ContentSets::SETS, true)){
			$this->getLogger()->error('content-set in config.yml must be one of ' . implode(', ', ContentSets::SETS) . ', not "' . $set . '". Nothing was registered.');
			return;
		}
		// Register in onLoad(): worlds and player inventories that contain this content are read before onEnable().
		ContentSets::register($set);
		$this->contentSet = $set;
	}

	protected function onEnable(): void {
		if($this->contentSet === null){ throw new DisablePluginException(); }
		// Customies adds the other servers' content and fixes item network IDs in a task that runs once the server has
		// started. Wait for it, then record what clients receive.
		$this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function(): void {
			$summary = Customies::getInstance()->getNetworkSummary();
			if($summary === null){ return; }
			$this->writeReport($summary);
			throw new CancelTaskException();
		}), 1);
	}

	/** What this server sends clients, or null until Customies has finished its startup sync. @return array<string, mixed>|null */
	public function getReport(): ?array {
		return $this->report;
	}

	public function getContentSet(): ?string {
		return $this->contentSet;
	}

	/** @param array{servers: list<string>, imported_blocks: int, imported_items: int, skipped: list<string>, mismatched: list<string>, fingerprint: string} $summary */
	private function writeReport(array $summary): void {
		$serverName = trim((string) Customies::getInstance()->getConfig()->getNested('network-registry.server-name', ''));
		$report = NetworkReport::build((string) $this->contentSet, $serverName === '' ? null : $serverName, $summary);
		$target = $this->getDataFolder() . self::REPORT_FILE;
		$temporary = $target . '.tmp';
		if(file_put_contents($temporary, json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n") === false || !rename($temporary, $target)){
			$this->getLogger()->warning("Cannot write $target");
		}
		$this->report = $report;
		$clientOnlyBlocks = count(array_filter($report['blocks'], static fn(array $block): bool => $block['client_only']));
		$clientOnlyItems = count(array_filter($report['items'], static fn(array $item): bool => $item['client_only']));
		$this->getLogger()->info(sprintf(
			'Content set %s: %d blocks and %d items of its own, %d blocks and %d items of other servers sent as client-only content. Compare %s across servers with tools/check_network.py.',
			$this->contentSet, count($report['blocks']) - $clientOnlyBlocks, count($report['items']) - $clientOnlyItems, $clientOnlyBlocks, $clientOnlyItems, self::REPORT_FILE
		));
	}

	public function onCommand(CommandSender $sender, Command $command, string $label, array $args): bool {
		$action = strtolower($args[0] ?? 'info');
		if($action === 'info'){
			$report = $this->report;
			if($report === null){ $sender->sendMessage('Customies has not finished starting yet.'); return true; }
			$sender->sendMessage("Content set {$this->contentSet}, {$report['block_network_ids']} block network IDs, protocol {$report['protocol']}");
			$sender->sendMessage("Network fingerprint {$report['network_fingerprint']}");
			$sender->sendMessage('Other servers in the registry folder: ' . ($report['registry']['other_servers'] === [] ? 'none' : implode(', ', $report['registry']['other_servers'])));
			return true;
		}
		if($action === 'kit'){
			if(!$sender instanceof Player){ $sender->sendMessage('Run /cnet kit in game.'); return true; }
			// Only this server's own content: other servers' blocks and items have no PHP class here.
			$items = [];
			foreach(ContentSets::blocks((string) $this->contentSet) as $identifier){ $items[] = CustomiesBlockFactory::getInstance()->get($identifier)->asItem(); }
			foreach(ContentSets::items((string) $this->contentSet) as $identifier){ $items[] = CustomiesItemFactory::getInstance()->get($identifier); }
			foreach($items as $item){
				if($sender->getInventory()->canAddItem($item)){ $sender->getInventory()->addItem($item); }
			}
			$sender->sendMessage('Added ' . count($items) . ' example blocks and items of the ' . $this->contentSet . ' set. Join another server first, switch here and check that they show their own names and textures.');
			return true;
		}
		return false;
	}
}
