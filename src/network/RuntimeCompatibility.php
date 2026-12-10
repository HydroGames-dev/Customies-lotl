<?php
declare(strict_types=1);

namespace customiesdevs\customies\network;

use pocketmine\network\mcpe\protocol\ProtocolInfo;
use pocketmine\network\mcpe\protocol\types\ItemTypeEntry;

/** Checks the host contracts Customies actually mutates; does not negotiate protocols. */
final class RuntimeCompatibility {

	/** API/codec regression targets; Minecraft rendering is a separate check. */
	public static function getProfile(int $protocol): string {
		return match($protocol){
			2259 => '26.70 (Axolotl 5.53.0 and later, release target)',
			2225 => '26.60 (Axolotl 5.51.0 to 5.52.x, still supported)',
			default => 'unverified host protocol'
		};
	}

	/** @return list<string> */
	public static function getContractErrors(): array {
		$errors = [];
		$properties = [
			\pocketmine\network\mcpe\convert\BlockStateDictionary::class => ['states', 'stateDataToStateIdLookup', 'idMetaToStateIdLookupCache'],
			\pocketmine\network\mcpe\convert\BlockTranslator::class => ['fallbackStateId', 'networkIdCache'],
			\pocketmine\network\mcpe\protocol\serializer\ItemTypeDictionary::class => ['intToStringIdMap', 'stringToIntMap', 'itemTypes'],
			\pocketmine\data\bedrock\item\BlockItemIdMap::class => ['itemToBlockId', 'blockToItemId'],
			\pocketmine\network\mcpe\protocol\StartGamePacket::class => ['blockPalette', 'levelSettings'],
			\pocketmine\network\mcpe\protocol\ResourcePackStackPacket::class => ['experiments']
		];
		foreach($properties as $class => $names){
			if(!class_exists($class)){ $errors[] = "Missing host class $class"; continue; }
			foreach($names as $name){
				if(!(new \ReflectionClass($class))->hasProperty($name)){ $errors[] = "Missing host field $class::\$$name"; }
			}
		}
		$dictionary = \pocketmine\network\mcpe\convert\BlockStateDictionary::class;
		if(class_exists($dictionary) && method_exists($dictionary, 'useBlockNetworkIdsHashes') && !method_exists(\pocketmine\network\mcpe\convert\BlockStateDictionaryEntry::class, 'getNetworkIdHash')){
			$errors[] = 'Host supports hashed block network IDs but BlockStateDictionaryEntry::getNetworkIdHash() is missing';
		}
		$constructor = class_exists(ItemTypeEntry::class) ? (new \ReflectionClass(ItemTypeEntry::class))->getConstructor() : null;
		if($constructor === null || $constructor->getNumberOfRequiredParameters() !== 5 || $constructor->getNumberOfParameters() !== 5){
			$errors[] = 'ItemTypeEntry requires an unsupported registry adapter';
		}
		return $errors;
	}

	public static function assertCompatible(): void {
		$errors = self::getContractErrors();
		if($errors !== []){
			throw new \RuntimeException('Customies cannot use this host registry API: ' . implode('; ', $errors) . '. Update Axolotl and Customies together.');
		}
	}

	/**
	 * "hashed" when the host sends FNV-1a state hashes as block network IDs (Axolotl 5.52.0
	 * `network.block-network-ids-are-hashes`), "offsets" for sorted palette offsets.
	 */
	public static function blockNetworkIdMode(): string {
		$converter = \pocketmine\network\mcpe\convert\TypeConverter::getInstance();
		return \customiesdevs\customies\block\BlockPalette::usesHashedNetworkIds($converter->getBlockTranslator()->getBlockStateDictionary()) ? 'hashed' : 'offsets';
	}

	/** @return array<string, mixed> */
	public static function describe(): array {
		$packages = [];
		if(class_exists(\Composer\InstalledVersions::class)){
			foreach(['axolotl-pm/bedrock-protocol', 'axolotl-pm/bedrock-data', 'axolotl-pm/bedrock-block-upgrade-schema', 'axolotl-pm/bedrock-item-upgrade-schema'] as $package){
				if(\Composer\InstalledVersions::isInstalled($package)){
					$packages[$package] = ['version' => \Composer\InstalledVersions::getPrettyVersion($package), 'reference' => \Composer\InstalledVersions::getReference($package)];
				}
			}
		}
		return [
			'php' => PHP_VERSION,
			'protocol' => ProtocolInfo::CURRENT_PROTOCOL,
			'minecraft' => ProtocolInfo::MINECRAFT_VERSION_NETWORK,
			'profile' => self::getProfile(ProtocolInfo::CURRENT_PROTOCOL),
			'bedrock_features' => BedrockVersion::describe(),
			'block_network_ids' => self::blockNetworkIdMode(),
			'contract_errors' => self::getContractErrors(),
			'packages' => $packages,
			'client_validation' => 'In-game rendering and prediction must be tested separately; Customies uses the host protocol.'
		];
	}
}
