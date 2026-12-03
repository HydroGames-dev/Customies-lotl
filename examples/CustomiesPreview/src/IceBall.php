<?php
declare(strict_types=1);
namespace customiesdevs\preview;

use customiesdevs\customies\item\{ItemComponents, ItemComponentsTrait};
use customiesdevs\customies\item\component as I;
use customiesdevs\customies\item\preset\ItemPresets;
use customiesdevs\customies\item\properties\SoundEvent;
use pocketmine\item\{ItemIdentifier, ItemUseResult, Snowball};
use pocketmine\math\Vector3;
use pocketmine\player\Player;

/**
 * A throwable ice ball. PocketMine's Snowball does the throwing; the item adds the 1.26.70 ice_ball.throw sound
 * (plain "throw" on 26.60 hosts) to its use_modifiers metadata and plays it for nearby players.
 */
final class IceBall extends Snowball implements ItemComponents {
	use ItemComponentsTrait;

	public function __construct(int $id){
		parent::__construct(new ItemIdentifier($id), 'Ice Ball');
		ItemPresets::basic($this, 'preview_ice_ball', 'Ice Ball', 16);
		$this->addComponent(new I\ThrowableComponent(true, 1.0, 0.0, 1.5));
		$this->addComponent(new I\ProjectileComponent(0.25, 'minecraft:snowball'));
		$this->addComponent(new I\UseModifiersComponent(startSound: self::throwSound()));
		$this->setLore(['Throw sound: ' . self::throwSound()->value]);
	}

	public static function throwSound(?string $version = null): SoundEvent {
		return PreviewSounds::pick(SoundEvent::ICE_BALL_THROW, $version);
	}

	public function getMaxStackSize(): int { return 16; }

	public function onClickAir(Player $player, Vector3 $directionVector, array &$returnedItems): ItemUseResult {
		$result = parent::onClickAir($player, $directionVector, $returnedItems);
		// Snowball already plays "throw"; add the ice ball sound only where clients know it.
		if($result === ItemUseResult::SUCCESS && self::throwSound() !== SoundEvent::THROW){
			PreviewSounds::play($player->getPosition(), self::throwSound());
		}
		return $result;
	}
}
