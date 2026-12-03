<?php
declare(strict_types=1);
namespace customiesdevs\networkprobe;

use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\Customies;
use customiesdevs\customies\item\CustomiesItemFactory;
use customiesdevs\customies\util\Diagnostics;
use customiesdevs\networkexample\NetworkPlugin;
use pocketmine\console\ConsoleCommandSender;
use pocketmine\event\server\DataPacketSendEvent;
use pocketmine\item\Item;
use pocketmine\item\ItemIdentifier;
use pocketmine\item\ItemTypeIds;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\nbt\tag\Tag;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\protocol\ItemRegistryPacket;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\CancelTaskException;
use pocketmine\scheduler\ClosureTask;

/**
 * Test helper for tests/servers.py, not part of the example. Optionally registers extra items (content added to one
 * server later), records the item registry a joining client receives and stops the server once CustomiesNetwork has
 * written its report.
 */
final class NetworkProbe extends PluginBase {
	public function onLoad(): void {
		$input = $this->getServer()->getDataPath() . 'probe-input.json';
		$spec = is_file($input) ? json_decode((string) file_get_contents($input), true, flags: JSON_THROW_ON_ERROR) : [];
		foreach($spec['extra_items'] ?? [] as $identifier){
			$typeId = ItemTypeIds::newId();
			CustomiesItemFactory::getInstance()->registerItem(static fn() => new Item(new ItemIdentifier($typeId), 'Late item'), $identifier);
		}
	}

	protected function onEnable(): void {
		$example = $this->getServer()->getPluginManager()->getPlugin('CustomiesNetwork');
		if(!$example instanceof NetworkPlugin || !$example->isEnabled()){ throw new \RuntimeException('CustomiesNetwork is not enabled'); }
		$this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() use ($example): void {
			if($example->getReport() === null){ return; }
			// The item registry as a joining client receives it, after Customies' packet listener.
			$event = new DataPacketSendEvent([], [ItemRegistryPacket::create(TypeConverter::getInstance()->getItemTypeDictionary()->getEntries())]);
			$event->call();
			$items = [];
			foreach($event->getPackets()[0]->getEntries() as $entry){
				if(!str_starts_with($entry->getStringId(), 'minecraft:')){ $items[$entry->getStringId()] = $entry->getNumericId(); }
			}
			ksort($items, SORT_STRING);
			file_put_contents($this->getServer()->getDataPath() . 'probe.json', json_encode([
				'items' => $items,
				'diagnostics_fingerprint' => Diagnostics::report()['network_fingerprint'],
				'summary' => Customies::getInstance()->getNetworkSummary(),
				'resource_packs' => array_map(static fn($pack) => [$pack->getPackId(), $pack->getPackVersion()], $this->getServer()->getResourcePackManager()->getResourceStack()),
				'force_resources' => $this->getServer()->getResourcePackManager()->resourcePacksRequired(),
				'textures' => self::textures()
			], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
			// The example's console command, as an operator would type it.
			$console = new ConsoleCommandSender($this->getServer(), $this->getServer()->getLanguage());
			$this->getServer()->dispatchCommand($console, 'cnet info');
			$this->getServer()->dispatchCommand($console, 'cnet kit');
			$this->getLogger()->info('NETWORK PROBE DONE');
			$this->getServer()->shutdown();
			throw new CancelTaskException();
		}), 1);
	}

	/**
	 * Texture names the client definitions of this server's own content reference: block materials (permutations
	 * included) and item icons. The test checks them against the resource pack's texture atlases.
	 * @return array{blocks: list<string>, items: list<string>}
	 */
	private static function textures(): array {
		$collect = static function(Tag $tag, ?string $key, ?string $parent, array &$found) use (&$collect): void {
			if($tag instanceof StringTag){
				if($key === 'texture' || $parent === 'textures'){ $found[$tag->getValue()] = true; }
			}elseif($tag instanceof CompoundTag){
				foreach($tag->getValue() as $name => $child){ $collect($child, (string) $name, $key, $found); }
			}elseif($tag instanceof ListTag){
				foreach($tag->getValue() as $child){ $collect($child, null, $key, $found); }
			}
		};
		$blocks = [];
		$blockFactory = CustomiesBlockFactory::getInstance();
		foreach($blockFactory->getBlockPaletteEntries() as $entry){
			if(!$blockFactory->isNetworkOnly($entry->getName())){ $collect($entry->getStates()->getRoot(), null, null, $blocks); }
		}
		$items = [];
		$itemFactory = CustomiesItemFactory::getInstance();
		foreach($itemFactory->getItemTableEntries() as $entry){
			if(!$itemFactory->isNetworkOnly($entry->getStringId())){ $collect($entry->getComponentNbt()->getRoot(), null, null, $items); }
		}
		$blocks = array_keys($blocks);
		$items = array_keys($items);
		sort($blocks, SORT_STRING);
		sort($items, SORT_STRING);
		return ['blocks' => $blocks, 'items' => $items];
	}
}
