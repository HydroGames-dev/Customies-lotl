<?php
declare(strict_types=1);
namespace customiesdevs\multiversionprobe;

use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\network\ProtocolRegistry;
use customiesdevs\customies\util\Diagnostics;
use customiesdevs\multiversion\{Content, SluiceGate};
use pocketmine\event\server\DataPacketSendEvent;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\{BiomeDefinitionListPacket, ItemRegistryPacket, ProtocolInfo, StartGamePacket};
use pocketmine\network\mcpe\protocol\types\{Experiments, LevelSettings};
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;

/**
 * Runs inside a real server with CustomiesMultiVersion loaded. Checks the registered content, the join packets the
 * server's own Customies listener produces for the oldest and newest client protocols, and that every async worker
 * translates an example block state with those protocols' palettes exactly as the main thread does.
 */
final class ServerProbe extends PluginBase {

	private function verify(bool $ok, string $message): void {
		if(!$ok){ throw new \RuntimeException($message); }
	}

	protected function onEnable(): void {
		// Customies freezes registration and installs its worker hook on the first tick; check after that.
		$this->getScheduler()->scheduleDelayedTask(new ClosureTask(fn() => $this->run()), 5);
	}

	private function run(): void {
		$report = Diagnostics::report();
		$this->verify($report['registry_frozen'] && $report['custom_blocks'] === 4 && $report['custom_block_states'] === 7 && $report['custom_item_entries'] === 6, 'Example content is registered: ' . json_encode($report));
		$accepted = ProtocolRegistry::getAcceptedProtocols();
		$protocols = array_values(array_unique([$accepted[0], $accepted[count($accepted) - 1]]));
		foreach($protocols as $protocol){ $this->joinPackets($protocol); }

		$gate = CustomiesBlockFactory::getInstance()->get('mvshow:sluice_gate');
		$this->verify($gate instanceof SluiceGate, 'Sluice gate class');
		$gate->getState(SluiceGate::OPEN)->setCurrentValue(true);
		$gate->getState(SluiceGate::AXIS)->setCurrentValue('z');
		$stateId = $gate->getStateId();
		$expected = [];
		foreach($protocols as $protocol){
			$translator = ProtocolRegistry::getTypeConverter($protocol)->getBlockTranslator();
			$networkId = $translator->internalIdToNetworkId($stateId);
			$data = $translator->getBlockStateDictionary()->generateDataFromStateId($networkId);
			$this->verify($data?->getName() === 'mvshow:sluice_gate', "Main thread translates the gate with protocol $protocol");
			$expected[$protocol] = [$networkId, 'mvshow:sluice_gate', WorkerPaletteProbe::states($data)];
		}
		$pool = $this->getServer()->getAsyncPool();
		$pending = $pool->getSize();
		for($worker = 0; $worker < $pool->getSize(); ++$worker){
			$pool->submitTaskToWorker(new WorkerPaletteProbe($protocols, $stateId, function(array $result) use (&$pending, $expected, $worker, $protocols): void {
				$this->verify($result == $expected, "Async worker $worker translates the open, turned gate like the main thread: expected " . json_encode($expected) . ', got ' . json_encode($result));
				if(--$pending > 0){ return; }
				$versions = implode(' and ', array_map(static fn(int $p): string => "$p (" . ProtocolRegistry::getMinecraftVersion($p) . ')', $protocols));
				$this->getLogger()->info("MULTIVERSION SERVER PASS: 4 blocks, 6 item entries; join packets and every async worker's palette for protocol $versions agree.");
				$this->getServer()->shutdown();
			}), $worker);
		}
	}

	/** The server's registered Customies listener adapts the join packets of a session on $protocol. */
	private function joinPackets(int $protocol): void {
		$converter = ProtocolRegistry::getTypeConverter($protocol);
		$session = (new \ReflectionClass(NetworkSession::class))->newInstanceWithoutConstructor();
		if(property_exists($session, 'protocolId')){ (new \ReflectionProperty($session, 'protocolId'))->setValue($session, $protocol); }
		$start = new StartGamePacket();
		$start->blockPalette = [];
		$start->levelSettings = new LevelSettings();
		$start->levelSettings->experiments = new Experiments([], false);
		$legacyItems = defined(ProtocolInfo::class . '::PROTOCOL_1_21_60') && $protocol < constant(ProtocolInfo::class . '::PROTOCOL_1_21_60');
		if(property_exists($start, 'itemTable')){ $start->itemTable = $converter->getItemTypeDictionary()->getEntries(); }
		$packets = [$start];
		if(!$legacyItems){ $packets[] = ItemRegistryPacket::create($converter->getItemTypeDictionary()->getEntries()); }
		$packets[] = new BiomeDefinitionListPacket();
		$event = new DataPacketSendEvent([$session], $packets);
		$event->call();
		$sent = $event->getPackets();
		$this->verify(!$event->isCancelled(), "Join packets for $protocol are sent");

		$palette = [];
		foreach($sent[0]->blockPalette as $entry){ $palette[$entry->getName()] = $entry->getStates()->getRoot(); }
		$this->verify(array_diff(array_keys(Content::BLOCKS), array_keys($palette)) === [], "StartGame palette for $protocol lists every example block");
		$collision = $palette['mvshow:sluice_gate']->getCompoundTag('components')->getCompoundTag('minecraft:collision_box');
		$legacyCollision = defined(ProtocolInfo::class . '::PROTOCOL_1_21_130') && $protocol < constant(ProtocolInfo::class . '::PROTOCOL_1_21_130');
		$this->verify(($collision->getTag('boxes') === null) === $legacyCollision, "Sluice gate collision for $protocol is " . ($legacyCollision ? 'one origin/size box' : 'a box list'));
		$names = static fn(ItemRegistryPacket $packet): array => array_map(static fn($entry) => $entry->getStringId(), $packet->getEntries());
		if($legacyItems){
			$this->verify(count($sent) === 3 && $sent[2] instanceof ItemRegistryPacket && $names($sent[2]) === array_keys(Content::ITEMS), "Legacy item component packet for $protocol lists the two component items");
			$this->verify(array_diff(array_keys(Content::ITEMS), array_map(static fn($e) => $e->getStringId(), $sent[0]->itemTable)) === [], "StartGame item table for $protocol lists the items");
		}else{
			$this->verify($sent[1] instanceof ItemRegistryPacket && array_diff([...array_keys(Content::BLOCKS), ...array_keys(Content::ITEMS)], $names($sent[1])) === [], "Item registry for $protocol lists every example item and block item");
		}
	}
}
