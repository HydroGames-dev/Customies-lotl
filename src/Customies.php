<?php
declare(strict_types=1);

namespace customiesdevs\customies;

use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\network\NetworkRegistry;
use customiesdevs\customies\network\ProxyDetector;
use customiesdevs\customies\network\RuntimeCompatibility;
use customiesdevs\customies\util\RegistrationGuard;
use customiesdevs\customies\util\Diagnostics;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\utils\SingletonTrait;

final class Customies extends PluginBase {
	use SingletonTrait;

	/** @var array{servers: list<string>, imported_blocks: int, imported_items: int, skipped: list<string>, mismatched: list<string>, fingerprint: string}|null */
	private ?array $network = null;

	public function onLoad(): void {
		RuntimeCompatibility::assertCompatible();
		self::setInstance($this);
		$this->saveDefaultConfig();
	}

	/** The result of the startup network registry sync, or null before startup completes. */
	public function getNetworkSummary(): ?array {
		return $this->network;
	}

	protected function onEnable(): void {
		$runtime = RuntimeCompatibility::describe();
		$this->getLogger()->info("Host protocol {$runtime['protocol']} / {$runtime['minecraft']}: {$runtime['profile']}");
		if(str_starts_with($runtime['profile'], 'unverified')){
			$this->getLogger()->warning('Registry contracts match, but this protocol has not been regression-tested. Use tools/doctor.php against the matching host source when reporting problems.');
		}
		$this->getServer()->getPluginManager()->registerEvents(new CustomiesListener(), $this);
		$folder = trim((string) $this->getConfig()->getNested('network-registry.folder', ''));
		$folder = $folder === '' ? null : rtrim($folder, '/\\');
		$serverName = trim((string) $this->getConfig()->getNested('network-registry.server-name', ''));
		if($serverName === ''){
			$serverName = preg_replace('/[^A-Za-z0-9_.-]/', '-', (string) gethostname()) . '-' . $this->getServer()->getPort();
		}
		$this->getServer()->getPluginManager()->registerEvents(new ProxyDetector(function(string $proxy): void {
			$fingerprint = $this->network['fingerprint'] ?? NetworkRegistry::fingerprint();
			$this->getLogger()->info("Players join through $proxy. It forwards only the first server's custom definitions, so every server behind it must log the same network fingerprint ($fingerprint)." . ($this->network !== null && $this->network['servers'] === [] ? ' Servers with different content need network-registry.folder in config.yml.' : ''));
		}), $this);

		$this->getScheduler()->scheduleDelayedTask(new ClosureTask(function () use ($folder, $serverName): void {
			// This task is scheduled with a 0-tick delay so it runs as soon as the server has started. Plugins should
			// register their custom blocks, items and entities in onLoad() before this is executed
			// Add other servers' definitions and fix item network IDs before workers copy the palette.
			$warn = fn(string $message) => $this->getLogger()->warning($message);
			try {
				$this->network = NetworkRegistry::sync($folder, $serverName, $warn);
			} catch(\InvalidArgumentException $e){
				$this->getLogger()->error('Network registry disabled: ' . $e->getMessage());
				$folder = null;
				$this->network = NetworkRegistry::sync(null, $serverName, $warn);
			}
			CustomiesBlockFactory::getInstance()->addWorkerInitHook();
			RegistrationGuard::freeze();
			$report = Diagnostics::report();
			$this->getLogger()->info("Registry ready: {$report['custom_blocks']} blocks, {$report['custom_item_entries']} item entries; identifiers {$report['identifier_fingerprint']}");
			$network = $this->network;
			if($folder !== null){
				$this->getLogger()->info("Network registry: this server is \"$serverName\"; added {$network['imported_blocks']} blocks and {$network['imported_items']} items from " . count($network['servers']) . ' other server(s).');
				if($network['mismatched'] !== []){
					$this->getLogger()->warning('These servers last started without this server\'s current content or with different definitions: ' . implode(', ', $network['mismatched']) . '. Restart them, and fix any "Cannot add" warning, until every server logs the same network fingerprint.');
				}
			}
			$this->getLogger()->info("Network fingerprint {$network['fingerprint']}. Servers behind one proxy must all show the same value.");
		}), 0);
	}

}
