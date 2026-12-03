<?php
declare(strict_types=1);
namespace customiesdevs\networkexample;

use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\item\CustomiesItemFactory;
use pocketmine\block\BlockTypeIds;
use pocketmine\item\ItemTypeIds;

/**
 * The example's three content sets. Shared entries are defined once and registered identically by every server that
 * uses them, so they get the same definitions and network IDs everywhere. tools/generate_assets.py reads this file to
 * draw a texture for every entry.
 */
final class ContentSets {
	public const SETS = ['lobby', 'survival', 'minigames'];
	private const ALL = ['lobby', 'survival', 'minigames'];

	/** Blocks: identifier => [display name, sets that register it]. */
	public const BLOCKS = [
		'cnet:hub_stone' => ['Hub Stone', self::ALL],
		'cnet:route_sign' => ['Route Sign', self::ALL],
		'cnet:welcome_lamp' => ['Welcome Lamp', ['lobby']],
		'cnet:amber_ore' => ['Amber Ore', ['survival']],
		'cnet:moss_brick' => ['Moss Brick', ['survival']],
		'cnet:score_panel' => ['Score Panel', ['minigames']],
		'cnet:arena_barrier' => ['Arena Barrier', ['minigames']],
	];

	/** Items: identifier => [display name, maximum stack size, sets that register it]. */
	public const ITEMS = [
		'cnet:travel_ticket' => ['Travel Ticket', 16, self::ALL],
		'cnet:network_compass' => ['Network Compass', 1, self::ALL],
		'cnet:confetti' => ['Confetti', 64, ['lobby', 'minigames']],
		'cnet:lobby_badge' => ['Lobby Badge', 1, ['lobby']],
		'cnet:amber_shard' => ['Amber Shard', 64, ['survival']],
		'cnet:camp_ration' => ['Camp Ration', 16, ['survival']],
		'cnet:team_flag' => ['Team Flag', 1, ['minigames']],
	];

	private function __construct() {}

	/** @return list<string> block identifiers $set registers */
	public static function blocks(string $set): array {
		return array_keys(array_filter(self::BLOCKS, static fn(array $block): bool => in_array($set, $block[1], true)));
	}

	/** @return list<string> item identifiers $set registers (block items are added by Customies) */
	public static function items(string $set): array {
		return array_keys(array_filter(self::ITEMS, static fn(array $item): bool => in_array($set, $item[2], true)));
	}

	/**
	 * Registers $set with Customies. Call from onLoad(): worlds and inventories that contain this content are read
	 * before onEnable().
	 */
	public static function register(string $set): void {
		if(!in_array($set, self::SETS, true)){ throw new \InvalidArgumentException("Unknown content set \"$set\""); }
		foreach(self::blocks($set) as $identifier){
			$typeId = BlockTypeIds::newId();
			$name = self::BLOCKS[$identifier][0];
			CustomiesBlockFactory::getInstance()->registerBlock(static fn() => new NetworkBlock($typeId, $identifier, $name), $identifier);
		}
		foreach(self::items($set) as $identifier){
			$typeId = ItemTypeIds::newId();
			[$name, $stack] = self::ITEMS[$identifier];
			CustomiesItemFactory::getInstance()->registerItem(static fn() => new NetworkItem($typeId, $identifier, $name, $stack), $identifier);
		}
	}

	/** The texture name an identifier uses in the resource pack. */
	public static function texture(string $identifier): string {
		return 'cnet_' . substr($identifier, strlen('cnet:'));
	}
}
