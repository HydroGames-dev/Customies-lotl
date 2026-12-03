<?php
declare(strict_types=1);

namespace customiesdevs\customies\network;

use customiesdevs\customies\block\BlockPalette;
use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\CustomiesListener;
use customiesdevs\customies\item\CustomiesItemFactory;
use pocketmine\nbt\LittleEndianNbtSerializer;
use pocketmine\nbt\NbtException;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\TreeRoot;
use pocketmine\network\mcpe\protocol\ProtocolInfo;
use Closure;
use function array_map;
use function array_values;
use function base64_decode;
use function base64_encode;
use function basename;
use function count;
use function file_get_contents;
use function file_put_contents;
use function filesize;
use function glob;
use function hash;
use function is_array;
use function is_bool;
use function is_dir;
use function is_int;
use function is_string;
use function json_decode;
use function json_encode;
use function ksort;
use function preg_match;
use function rename;
use function sort;

/**
 * Keeps the client definitions of several servers behind one proxy identical.
 *
 * WaterdogPE (and other Bedrock proxies) forward the StartGame block definitions and the item registry of the first
 * server a player joins only; on a server switch the client keeps them. Every server must therefore send the same
 * custom blocks, items and network IDs, even when servers run different content.
 *
 * Each server writes the definitions it registers itself to `<folder>/<server>.json` and, at startup, adds the
 * definitions of the other files as client-only content: their blocks' palette entries and states (which also move
 * vanilla offset IDs) and their items' registry entries. Item network IDs are then planned over the union of
 * identifiers, so every server that has read the same files sends the same registry. fingerprint() hashes what the
 * client receives; servers behind one proxy must report the same value.
 */
final class NetworkRegistry {

	public const FORMAT = 1;
	/** Bounds for files written by other servers. */
	private const MAX_FILE_BYTES = 16 * 1024 * 1024;
	private const MAX_BLOCKS = 8192;
	private const MAX_STATES = 65536;
	private const MAX_ITEMS = 24000;

	private function __construct() {}

	/**
	 * Hash of the custom data a client receives at login: the protocol, the block network ID mode, the experiments,
	 * every custom block definition and every custom item registry entry. Order-independent.
	 */
	public static function fingerprint(): string {
		$blocks = [];
		foreach(CustomiesBlockFactory::getInstance()->getBlockPaletteEntries() as $entry){
			$blocks[$entry->getName()] = base64_encode($entry->getStates()->getEncodedNbt());
		}
		ksort($blocks, SORT_STRING);
		$items = [];
		foreach(CustomiesItemFactory::getInstance()->getItemTableEntries() as $entry){
			$items[$entry->getStringId()] = [$entry->getNumericId(), $entry->isComponentBased(), $entry->getVersion(), base64_encode($entry->getComponentNbt()->getEncodedNbt())];
		}
		ksort($items, SORT_STRING);
		$experiments = CustomiesListener::EXPERIMENTS;
		ksort($experiments, SORT_STRING);
		return hash('sha256', json_encode([
			'protocol' => ProtocolInfo::CURRENT_PROTOCOL,
			'block_network_ids' => BlockPalette::usesHashedNetworkIds() ? 'hashed' : 'offsets',
			'experiments' => $experiments,
			'blocks' => $blocks,
			'items' => $items
		], JSON_THROW_ON_ERROR));
	}

	/**
	 * Imports the other servers' definitions from $folder, plans item network IDs over all identifiers, writes this
	 * server's file and compares fingerprints. Without a folder it only plans the IDs. Call once, after all content
	 * registered and before clients join.
	 * @param Closure(string): void $warn
	 * @return array{servers: list<string>, imported_blocks: int, imported_items: int, skipped: list<string>, mismatched: list<string>, fingerprint: string}
	 */
	public static function sync(?string $folder, string $serverName, Closure $warn): array {
		$summary = ['servers' => [], 'imported_blocks' => 0, 'imported_items' => 0, 'skipped' => [], 'mismatched' => [], 'fingerprint' => ''];
		$others = [];
		if($folder !== null){
			self::assertServerName($serverName);
			if(!is_dir($folder)){ throw new \InvalidArgumentException("Network registry folder does not exist: $folder"); }
			foreach(self::readFolder($folder, $serverName, $warn) as $name => $data){
				$others[$name] = $data;
				$summary['servers'][] = $name;
			}
			[$summary['imported_blocks'], $summary['imported_items'], $summary['skipped']] = self::import($others, $warn);
		}
		CustomiesItemFactory::getInstance()->planNetworkIds();
		$summary['fingerprint'] = self::fingerprint();
		if($folder !== null){
			try {
				self::write($folder, $serverName, $summary['fingerprint']);
			} catch(\RuntimeException|\JsonException $e){
				$warn($e->getMessage() . '. Other servers will not add this server\'s content.');
			}
			foreach($others as $name => $data){
				if($data['fingerprint'] !== $summary['fingerprint']){ $summary['mismatched'][] = $name; }
			}
		}
		return $summary;
	}

	/** The file this server writes: its own blocks and items, without content imported from others. @return array<string, mixed> */
	public static function export(string $serverName, string $fingerprint): array {
		$serializer = new LittleEndianNbtSerializer();
		$blocks = [];
		$blockFactory = CustomiesBlockFactory::getInstance();
		foreach($blockFactory->getBlockPaletteEntries() as $entry){
			$definition = $blockFactory->getNetworkDefinition($entry->getName());
			if($definition === null){ continue; }
			[$root, $states] = $definition;
			$blocks[] = [
				'name' => $entry->getName(),
				'definition' => base64_encode($serializer->write(new TreeRoot($root))),
				'states' => array_map(static fn(CompoundTag $state): string => base64_encode($serializer->write(new TreeRoot($state))), $states)
			];
		}
		$items = [];
		$itemFactory = CustomiesItemFactory::getInstance();
		foreach($itemFactory->getItemTableEntries() as $entry){
			if($itemFactory->isNetworkOnly($entry->getStringId())){ continue; }
			$items[] = [
				'name' => $entry->getStringId(),
				'component_based' => $entry->isComponentBased(),
				'version' => $entry->getVersion(),
				'nbt' => base64_encode($serializer->write(new TreeRoot($entry->getComponentNbt()->getRoot())))
			];
		}
		return [
			'format' => self::FORMAT,
			'server' => $serverName,
			'protocol' => ProtocolInfo::CURRENT_PROTOCOL,
			'minecraft' => ProtocolInfo::MINECRAFT_VERSION_NETWORK,
			'block_network_ids' => BlockPalette::usesHashedNetworkIds() ? 'hashed' : 'offsets',
			'fingerprint' => $fingerprint,
			'blocks' => $blocks,
			'items' => $items
		];
	}

	public static function assertServerName(string $name): void {
		if(preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,63}$/D', $name) !== 1){
			throw new \InvalidArgumentException("Network registry server name \"$name\" must be 1-64 letters, digits, '.', '_' or '-'.");
		}
	}

	private static function write(string $folder, string $serverName, string $fingerprint): void {
		$target = $folder . '/' . $serverName . '.json';
		$temporary = $target . '.' . getmypid() . '.tmp';
		if(file_put_contents($temporary, json_encode(self::export($serverName, $fingerprint), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)) === false || !rename($temporary, $target)){
			throw new \RuntimeException("Cannot write the network registry file $target");
		}
	}

	/**
	 * Other servers' files, by server name in sorted order. Unreadable, foreign-protocol or mismatched-mode files are
	 * skipped with a warning.
	 * @param Closure(string): void $warn
	 * @return array<string, array{fingerprint: string, blocks: list<array{name: string, definition: CompoundTag, states: list<CompoundTag>}>, items: list<array{name: string, component_based: bool, version: int, nbt: CompoundTag}>}>
	 */
	private static function readFolder(string $folder, string $serverName, Closure $warn): array {
		$files = glob($folder . '/*.json') ?: [];
		sort($files, SORT_STRING);
		$hashed = BlockPalette::usesHashedNetworkIds() ? 'hashed' : 'offsets';
		$result = [];
		foreach($files as $file){
			$name = basename($file, '.json');
			if($name === $serverName){ continue; }
			try {
				$data = self::parse($file);
			} catch(\InvalidArgumentException|\JsonException|NbtException $e){
				$warn("Ignoring network registry file " . basename($file) . ": " . $e->getMessage());
				continue;
			}
			if($data['server'] !== $name){
				$warn("Ignoring network registry file " . basename($file) . ": it names server \"{$data['server']}\"");
				continue;
			}
			if($data['protocol'] !== ProtocolInfo::CURRENT_PROTOCOL){
				$warn("Ignoring server $name: it runs protocol {$data['protocol']}, this server " . ProtocolInfo::CURRENT_PROTOCOL . ". Servers behind one proxy need the same Minecraft version.");
				continue;
			}
			if($data['block_network_ids'] !== $hashed){
				$warn("Server $name uses $data[block_network_ids] block network IDs, this server $hashed. WaterdogPE refuses to switch players between them; set network.block-network-ids-are-hashes the same on every server.");
			}
			$result[$name] = $data;
		}
		return $result;
	}

	/**
	 * @return array{server: string, protocol: int, block_network_ids: string, fingerprint: string, blocks: list<array{name: string, definition: CompoundTag, states: list<CompoundTag>}>, items: list<array{name: string, component_based: bool, version: int, nbt: CompoundTag}>}
	 */
	public static function parse(string $file): array {
		$size = filesize($file);
		if($size === false || $size > self::MAX_FILE_BYTES){ throw new \InvalidArgumentException('file is missing or larger than 16 MiB'); }
		$data = json_decode((string) file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
		if(!is_array($data) || ($data['format'] ?? null) !== self::FORMAT){ throw new \InvalidArgumentException('unknown format; update Customies on every server'); }
		foreach(['server' => 'is_string', 'protocol' => 'is_int', 'block_network_ids' => 'is_string', 'fingerprint' => 'is_string', 'blocks' => 'is_array', 'items' => 'is_array'] as $key => $check){
			if(!isset($data[$key]) || !$check($data[$key])){ throw new \InvalidArgumentException("field \"$key\" is missing or has the wrong type"); }
		}
		if(count($data['blocks']) > self::MAX_BLOCKS || count($data['items']) > self::MAX_ITEMS){ throw new \InvalidArgumentException('too many blocks or items'); }
		$serializer = new LittleEndianNbtSerializer();
		$decode = static function(mixed $value) use ($serializer): CompoundTag {
			$bytes = is_string($value) ? base64_decode($value, true) : false;
			if($bytes === false){ throw new \InvalidArgumentException('invalid base64 NBT'); }
			return $serializer->read($bytes)->mustGetCompoundTag();
		};
		$blocks = [];
		$states = 0;
		foreach($data['blocks'] as $block){
			if(!is_array($block) || !is_string($block['name'] ?? null) || !is_array($block['states'] ?? null) || $block['states'] === []){ throw new \InvalidArgumentException('invalid block entry'); }
			$states += count($block['states']);
			if($states > self::MAX_STATES){ throw new \InvalidArgumentException('too many block states'); }
			$blocks[] = ['name' => $block['name'], 'definition' => $decode($block['definition'] ?? null), 'states' => array_map($decode, array_values($block['states']))];
		}
		$items = [];
		foreach($data['items'] as $item){
			if(!is_array($item) || !is_string($item['name'] ?? null) || !is_bool($item['component_based'] ?? null) || !is_int($item['version'] ?? null)){ throw new \InvalidArgumentException('invalid item entry'); }
			$items[] = ['name' => $item['name'], 'component_based' => $item['component_based'], 'version' => $item['version'], 'nbt' => $decode($item['nbt'] ?? null)];
		}
		return ['server' => $data['server'], 'protocol' => $data['protocol'], 'block_network_ids' => $data['block_network_ids'], 'fingerprint' => $data['fingerprint'], 'blocks' => $blocks, 'items' => $items];
	}

	/**
	 * Adds blocks and items this server does not register. When several servers define the same identifier, the
	 * first server in name order wins; a server always keeps its own definition.
	 * @param array<string, array{blocks: list<array{name: string, definition: CompoundTag, states: list<CompoundTag>}>, items: list<array{name: string, component_based: bool, version: int, nbt: CompoundTag}>}> $others
	 * @param Closure(string): void $warn
	 * @return array{int, int, list<string>}
	 */
	private static function import(array $others, Closure $warn): array {
		$blockFactory = CustomiesBlockFactory::getInstance();
		$itemFactory = CustomiesItemFactory::getInstance();
		$known = [];
		foreach($blockFactory->getBlockPaletteEntries() as $entry){ $known['block:' . $entry->getName()] = true; }
		foreach($itemFactory->getItemTableEntries() as $entry){ $known['item:' . $entry->getStringId()] = true; }
		$blocks = 0;
		$items = 0;
		$skipped = [];
		foreach($others as $server => $data){
			foreach($data['blocks'] as $block){
				if(isset($known['block:' . $block['name']])){ continue; }
				try {
					$blockFactory->registerNetworkBlock($block['name'], $block['definition'], $block['states']);
				} catch(\InvalidArgumentException|\RuntimeException $e){
					$warn("Cannot add block {$block['name']} from server $server: " . $e->getMessage());
					$skipped[] = $block['name'];
					continue;
				}
				$known['block:' . $block['name']] = true;
				++$blocks;
			}
			foreach($data['items'] as $item){
				if(isset($known['item:' . $item['name']])){ continue; }
				try {
					$itemFactory->registerNetworkItem($item['name'], $item['component_based'], $item['version'], $item['nbt']);
				} catch(\InvalidArgumentException|\RuntimeException $e){
					$warn("Cannot add item {$item['name']} from server $server: " . $e->getMessage());
					$skipped[] = $item['name'];
					continue;
				}
				$known['item:' . $item['name']] = true;
				++$items;
			}
		}
		return [$blocks, $items, $skipped];
	}
}
