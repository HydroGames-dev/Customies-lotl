<?php
declare(strict_types=1);

namespace customiesdevs\customies\util;

use customiesdevs\customies\block\BlockPalette;
use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\block\states\BlockStates;
use customiesdevs\customies\entity\CustomiesEntityFactory;
use customiesdevs\customies\item\CustomiesItemFactory;
use customiesdevs\customies\network\NetworkRegistry;
use customiesdevs\customies\network\RuntimeCompatibility;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\Tag;

final class Diagnostics {

	/** Read-only support information; no player data, paths, tokens or network requests. @return array<string, mixed> */
	public static function report(): array {
		$blocks = CustomiesBlockFactory::getInstance()->getBlockPaletteEntries();
		$identifiers = array_map(static fn($entry): string => $entry->getStringId(), CustomiesItemFactory::getInstance()->getItemTableEntries());
		sort($identifiers, SORT_STRING);
		return RuntimeCompatibility::describe() + [
			'host' => \pocketmine\VersionInfo::NAME . ' ' . \pocketmine\VersionInfo::BASE_VERSION,
			'registry_frozen' => RegistrationGuard::isFrozen(),
			'custom_blocks' => count($blocks),
			'custom_block_states' => $blocks === [] ? 0 : count(BlockPalette::getInstance()->getCustomStates()),
			'custom_item_entries' => count(CustomiesItemFactory::getInstance()->getItemTableEntries()),
			'identifier_fingerprint' => hash('sha256', json_encode($identifiers, JSON_THROW_ON_ERROR)),
			'custom_entities' => count(CustomiesEntityFactory::getInstance()->getRegisteredIdentifiers()),
			// What a client receives at login; servers behind one proxy (WaterdogPE) must report the same value.
			'network_fingerprint' => NetworkRegistry::fingerprint(),
			'network_only_blocks' => count(array_filter($blocks, static fn($entry): bool => CustomiesBlockFactory::getInstance()->isNetworkOnly($entry->getName()))),
			'network_only_items' => count(array_filter(CustomiesItemFactory::getInstance()->getItemTableEntries(), static fn($entry): bool => CustomiesItemFactory::getInstance()->isNetworkOnly($entry->getStringId())))
		];
	}

	/** @return array<string, mixed> */
	public static function inspect(string $identifier): array {
		$blocks = CustomiesBlockFactory::getInstance();
		foreach($blocks->getBlockPaletteEntries() as $entry){
			if($entry->getName() !== $identifier){ continue; }
			$states = [];
			if($blocks->isNetworkOnly($identifier)){
				// Another server's block: only its definition is known here, so read the states from it.
				$properties = $entry->getStates()->getRoot()->getListTag('properties');
				foreach($properties === null ? [] : $properties->getValue() as $property){
					if(!$property instanceof CompoundTag){ continue; }
					$values = $property->getListTag('enum');
					$states[$property->getString('name')] = $values === null ? [] : array_map(static fn(Tag $value): mixed => $value->getValue(), $values->getValue());
				}
				return ['kind' => 'block', 'identifier' => $identifier, 'network_only' => true, 'class' => null, 'states' => $states, 'registry_nbt_bytes' => strlen($entry->getStates()->getEncodedNbt())];
			}
			$block = $blocks->get($identifier);
			if($block instanceof BlockStates){
				foreach($block->getStates() as $state){ $states[$state->getName()] = $state->getValues(); }
			}
			return ['kind' => 'block', 'identifier' => $identifier, 'network_only' => false, 'class' => get_class($block), 'states' => $states, 'registry_nbt_bytes' => strlen($entry->getStates()->getEncodedNbt())];
		}
		$items = CustomiesItemFactory::getInstance();
		foreach($items->getItemTableEntries() as $entry){
			if($entry->getStringId() === $identifier){
				return ['kind' => 'item', 'identifier' => $identifier, 'network_only' => $items->isNetworkOnly($identifier), 'network_id' => $entry->getNumericId(), 'component_based' => $entry->isComponentBased(), 'registry_version' => $entry->getVersion(), 'registry_nbt_bytes' => strlen($entry->getComponentNbt()->getEncodedNbt())];
			}
		}
		throw new \InvalidArgumentException("No Customies block or item registered as '$identifier'.");
	}
}
