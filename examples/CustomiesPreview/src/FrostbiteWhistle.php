<?php
declare(strict_types=1);
namespace customiesdevs\preview;

use customiesdevs\customies\item\{ItemComponents, ItemComponentsTrait};
use customiesdevs\customies\item\component as I;
use customiesdevs\customies\item\preset\ItemPresets;
use customiesdevs\customies\item\properties\SoundEvent;
use pocketmine\item\{Item, ItemIdentifier, ItemUseResult};
use pocketmine\math\Vector3;
use pocketmine\player\Player;

/** Blows the 1.26.70 frostbite imitation (the stray imitation on 26.60 hosts) once per second. */
final class FrostbiteWhistle extends Item implements ItemComponents {
	use ItemComponentsTrait;

	public const COOLDOWN_TICKS = 20;

	public function __construct(int $id){
		parent::__construct(new ItemIdentifier($id), 'Frostbite Whistle');
		ItemPresets::basic($this, 'preview_frostbite_whistle', 'Frostbite Whistle', 1);
		$this->addComponent(new I\UseModifiersComponent(1.0, 0.0, false, self::sound()));
		$this->addComponent(new I\CooldownComponent('preview:whistle', self::COOLDOWN_TICKS / 20));
		$this->addComponent(new I\InteractButtonComponent('Whistle'));
		$this->setLore(['Sound: ' . self::sound()->value]);
	}

	public static function sound(?string $version = null): SoundEvent {
		return PreviewSounds::pick(SoundEvent::IMITATE_FROSTBITE, $version);
	}

	public function getMaxStackSize(): int { return 1; }
	public function getCooldownTicks(): int { return self::COOLDOWN_TICKS; }
	public function getCooldownTag(): ?string { return 'preview:whistle'; }

	public function onClickAir(Player $player, Vector3 $directionVector, array &$returnedItems): ItemUseResult {
		PreviewSounds::play($player->getPosition(), self::sound());
		return ItemUseResult::SUCCESS;
	}
}
