<?php
declare(strict_types=1);
namespace customiesdevs\preview;

use customiesdevs\customies\block\TraitBlock;
use customiesdevs\customies\block\component as B;
use customiesdevs\customies\block\preset\BlockPresets;
use customiesdevs\customies\block\properties\Material;
use customiesdevs\customies\network\BedrockVersion;
use pocketmine\block\{BlockBreakInfo, BlockIdentifier, BlockTypeInfo};
use pocketmine\item\Item;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

/**
 * A nine-slot container whose screen is opened by PHP, not by the client.
 *
 * The block declares a container with showUiOnInteraction: false. Customies sends that field only to Bedrock
 * 1.26.70 and later clients (gate container_show_ui); there, using the block opens a PHP form menu. 26.60 clients
 * never receive the field, so on 26.60 hosts using the block opens the server's inventory window directly, the way
 * PocketMine opens a chest. The items live in LockerTile either way.
 */
final class FrostLocker extends TraitBlock {
	public const MODE_MENU = 'menu';
	public const MODE_INVENTORY = 'inventory';

	public function __construct(int $id){
		BlockPresets::cardinal($this, 180);
		$this->addComponent(new B\DisplayNameComponent('Frost Locker'));
		$this->addComponent(new B\GeometryComponent());
		$this->addComponent(new B\MaterialInstancesComponent([
			new Material('*', 'preview_frost_locker_side'),
			new Material('up', 'preview_frost_locker_top'),
			new Material('down', 'preview_frost_locker_top'),
			new Material('north', 'preview_frost_locker_front')
		]));
		$this->addComponent(self::blockEntity());
		$this->addComponent(new B\DestructibleByMiningComponent(2.5));
		$this->addComponent(new B\MapColorComponent('#24415e'));
		parent::__construct(new BlockIdentifier($id, LockerTile::class), 'Frost Locker', new BlockTypeInfo(new BlockBreakInfo(2.5)));
	}

	/** Client metadata: a titled 9-slot container whose screen the client must not open by itself. */
	public static function blockEntity(): B\BlockEntityComponent {
		return new B\BlockEntityComponent(false, LockerInventory::SLOTS, false, 'Frost Locker', showUiOnInteraction: false);
	}

	/** What using the block opens for clients on $version (default: the host). */
	public static function interactionMode(?string $version = null): string {
		return BedrockVersion::supports('container_show_ui', $version) ? self::MODE_MENU : self::MODE_INVENTORY;
	}

	public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []): bool {
		if($player === null){ return false; }
		$tile = $this->getPosition()->getWorld()->getTile($this->getPosition());
		if(!$tile instanceof LockerTile){ return false; }
		if(self::interactionMode() === self::MODE_MENU){
			$player->sendForm(new LockerMenu($tile));
		}else{
			$player->setCurrentWindow($tile->getInventory());
		}
		return true;
	}

	public function asItem(): Item {
		return parent::asItem()->setLore(['Use: ' . (self::interactionMode() === self::MODE_MENU ? 'PHP menu (1.26.70 hides the client screen)' : 'server inventory window (26.60)')]);
	}
}
