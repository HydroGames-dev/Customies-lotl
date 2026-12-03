<?php
declare(strict_types=1);
namespace customiesdevs\networkexample;

use customiesdevs\customies\block\BlockPalette;
use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\item\CustomiesItemFactory;
use customiesdevs\customies\util\Diagnostics;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\protocol\ProtocolInfo;

/**
 * What this server sends clients for custom content, written to network-report.json at startup so that
 * tools/check_network.py can compare the servers behind one proxy. Only public Customies and PocketMine APIs are used.
 */
final class NetworkReport {
	public const FORMAT = 1;

	private function __construct() {}

	/**
	 * @param array{servers: list<string>, imported_blocks: int, imported_items: int, skipped: list<string>, mismatched: list<string>, fingerprint: string} $summary Customies::getNetworkSummary()
	 * @return array<string, mixed>
	 */
	public static function build(string $contentSet, ?string $serverName, array $summary): array {
		$diagnostics = Diagnostics::report();
		$blockFactory = CustomiesBlockFactory::getInstance();
		$itemFactory = CustomiesItemFactory::getInstance();

		// Network ID of every block state, as the client and the chunk encoder see them.
		$dictionary = TypeConverter::getInstance()->getBlockTranslator()->getBlockStateDictionary();
		$stateIds = [];
		$palette = [];
		foreach($dictionary->getStates() as $networkId => $state){
			$palette[] = $networkId . '=' . $state->getStateName() . bin2hex($state->getRawStateProperties());
			if(!str_starts_with($state->getStateName(), 'minecraft:')){
				$properties = [];
				foreach($state->generateStateData()->getStates() as $name => $tag){ $properties[] = $name . '=' . $tag->getValue(); }
				sort($properties, SORT_STRING);
				$stateIds[$state->getStateName()][implode(',', $properties)] = $networkId;
			}
		}

		$blocks = [];
		foreach($blockFactory->getBlockPaletteEntries() as $entry){
			$name = $entry->getName();
			$states = $stateIds[$name] ?? [];
			ksort($states, SORT_STRING);
			$blocks[$name] = [
				'block_id' => $entry->getStates()->getRoot()->getCompoundTag('vanilla_block_data')?->getInt('block_id'),
				'definition' => hash('sha256', $entry->getStates()->getEncodedNbt()),
				'states' => $states,
				'client_only' => $blockFactory->isNetworkOnly($name)
			];
		}
		ksort($blocks, SORT_STRING);

		$items = [];
		foreach($itemFactory->getItemTableEntries() as $entry){
			$items[$entry->getStringId()] = [
				'id' => $entry->getNumericId(),
				'definition' => hash('sha256', $entry->getComponentNbt()->getEncodedNbt()),
				'client_only' => $itemFactory->isNetworkOnly($entry->getStringId())
			];
		}
		ksort($items, SORT_STRING);

		return [
			'format' => self::FORMAT,
			'server' => $serverName,
			'content_set' => $contentSet,
			'protocol' => ProtocolInfo::CURRENT_PROTOCOL,
			'minecraft' => ProtocolInfo::MINECRAFT_VERSION_NETWORK,
			'block_network_ids' => BlockPalette::usesHashedNetworkIds() ? 'hashed' : 'offsets',
			'network_fingerprint' => $diagnostics['network_fingerprint'],
			'registry' => [
				'other_servers' => $summary['servers'],
				'imported_blocks' => $summary['imported_blocks'],
				'imported_items' => $summary['imported_items'],
				'skipped' => $summary['skipped'],
				'mismatched' => $summary['mismatched']
			],
			'palette' => hash('sha256', implode("\n", $palette)),
			'blocks' => $blocks,
			'items' => $items
		];
	}
}
