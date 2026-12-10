<?php

namespace customiesdevs\customies\block\component;

use customiesdevs\customies\network\BedrockVersion;

final class BlockEntityComponent implements BlockComponent {

	private bool $dynamicProperties;
	private ?int $slotCount = null;
	private bool $entityStorage;
	private ?string $containerTitle;
	private bool $showUiOnInteraction;

	/**
	 * Client metadata; implement authoritative Tile/inventory/entity persistence separately in PHP.
	 * @param bool $dynamicProperties Advertise per-block dynamic property metadata.
	 * The container (slot count, title, showUiOnInteraction) was experimental on 26.60 and is released in 26.70.
	 * Customies enables Upcoming Creator Features for every client, so both versions accept it.
	 * @param int|null $slotCount Optional container slot count, from 1 to 54.
	 * @param bool $entityStorage Experimental entity storage metadata (Upcoming Creator Features on 26.60 and 26.70).
	 * @param string|null $containerTitle Literal/localization title, 1-256 characters; requires a container.
	 * @param bool $showUiOnInteraction False stops the client opening the container screen when the block is used;
	 *                                  requires a container. Sent to Bedrock 1.26.70 and later clients only.
	 */
	public function __construct(bool $dynamicProperties = false, ?int $slotCount = null, bool $entityStorage = false, ?string $containerTitle = null, bool $showUiOnInteraction = true){
		$this->dynamicProperties = $dynamicProperties;
		if($containerTitle !== null && ($slotCount === null || !mb_check_encoding($containerTitle, 'UTF-8') || mb_strlen($containerTitle, 'UTF-8') < 1 || mb_strlen($containerTitle, 'UTF-8') > 256)){
			throw new \InvalidArgumentException('Container title requires a container and 1-256 UTF-8 characters');
		}
		if(!$showUiOnInteraction && $slotCount === null){
			throw new \InvalidArgumentException('showUiOnInteraction requires a container');
		}
		$this->entityStorage = $entityStorage;
		$this->containerTitle = $containerTitle;
		$this->showUiOnInteraction = $showUiOnInteraction;
		if($slotCount !== null){
			if($slotCount < 1 || $slotCount > 54){
				throw new \InvalidArgumentException("Block entity container slot count must be between 1 and 54, got {$slotCount}");
			}
			$this->slotCount = $slotCount;
		}
	}

	public function getName(): string {
		return 'minecraft:block_entity';
	}

	public function getValue(): array {
		return $this->getValueFor(BedrockVersion::host());
	}

	/**
	 * The networked form for clients on $version. `show_ui_on_interaction` is sent only when false, and only to
	 * 1.26.70 and later clients; earlier clients always open the container screen.
	 */
	public function getValueFor(string $version): array {
		$value = [
			"dynamic_properties" => $this->dynamicProperties
		];
		if($this->entityStorage){ $value['entity_storage'] = true; }
		if($this->slotCount !== null){
			$value["container"] = [
				"slot_count" => $this->slotCount
			];
			if($this->containerTitle !== null){ $value['container']['title'] = $this->containerTitle; }
			if(!$this->showUiOnInteraction && BedrockVersion::supports('container_show_ui', $version)){
				$value['container']['show_ui_on_interaction'] = false;
			}
		}
		return $value;
	}

	public function hasContainer(): bool {
		return $this->slotCount !== null;
	}
}
