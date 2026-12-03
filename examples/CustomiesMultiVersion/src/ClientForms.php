<?php
declare(strict_types=1);
namespace customiesdevs\multiversion;

use customiesdevs\customies\network\BedrockVersion;
use customiesdevs\customies\network\ProtocolRegistry;

/**
 * Which definition formats a client protocol receives, from the same BedrockVersion gates CustomiesListener uses.
 * tools/inspect.php shows the packets themselves; tests/protocols.php checks that both agree.
 */
final class ClientForms {
	public const ITEMS_REGISTRY = 'item_registry_packet';
	public const ITEMS_LEGACY = 'start_game_and_legacy_components';
	public const COLLISION_LIST = 'box_list';
	public const COLLISION_LEGACY = 'origin_size';

	private function __construct() {}

	/**
	 * @return array{protocol: int, version: string, item_definitions: string, collision: string, collision_box_limit: int, voxel_shape_fields: bool}
	 */
	public static function describe(int $protocol): array {
		try{
			$version = ProtocolRegistry::getMinecraftVersion($protocol);
		}catch(\InvalidArgumentException){
			// Same fallback as CustomiesListener: a protocol the host does not name is treated as the host's version.
			$version = BedrockVersion::host();
		}
		return [
			'protocol' => $protocol,
			'version' => $version,
			'item_definitions' => BedrockVersion::supports('item_registry_packet', $version) ? self::ITEMS_REGISTRY : self::ITEMS_LEGACY,
			'collision' => BedrockVersion::supports('collision_box_list', $version) ? self::COLLISION_LIST : self::COLLISION_LEGACY,
			// Content is built for the host's limit; an older client on a newer host gets its own, lower limit.
			'collision_box_limit' => min(BedrockVersion::getCollisionBoxLimit($version), BedrockVersion::getCollisionBoxLimit()),
			// Only 1.26.70 hosts add these fields, and only 1.26.70 clients keep them.
			'voxel_shape_fields' => BedrockVersion::supports('collision_box_shape') && BedrockVersion::supports('collision_box_shape', $version)
		];
	}

	/** @return list<string> */
	public static function lines(int $protocol): array {
		$forms = self::describe($protocol);
		$range = ProtocolRegistry::getAcceptedProtocols();
		$oldest = ProtocolRegistry::getMinecraftVersion($range[0]);
		$newest = ProtocolRegistry::getMinecraftVersion($range[count($range) - 1]);
		return [
			"Protocol {$forms['protocol']} is Bedrock {$forms['version']}. This server accepts " . count($range) . ' protocol' . (count($range) === 1 ? '' : 's') .
				' (' . ($oldest === $newest ? $oldest : "$oldest to $newest") . ').',
			$forms['item_definitions'] === self::ITEMS_REGISTRY
				? 'Items: custom item definitions arrive in the item registry packet.'
				: 'Items: custom items are listed in the StartGame item table; their components follow in the legacy item component packet.',
			$forms['collision'] === self::COLLISION_LIST
				? "Collision: box lists of up to {$forms['collision_box_limit']} boxes" . ($forms['voxel_shape_fields'] ? ', with the 1.26.70 shape fields.' : '.')
				: 'Collision: one origin/size box per block. Several boxes become the box that encloses them, cut at 16 pixels.'
		];
	}
}
