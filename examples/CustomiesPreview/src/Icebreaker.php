<?php
declare(strict_types=1);
namespace customiesdevs\preview;

use customiesdevs\customies\item\{ItemComponents, ItemComponentsTrait};
use customiesdevs\customies\item\component as I;
use customiesdevs\customies\item\preset\ItemPresets;
use customiesdevs\customies\item\properties\SoundEvent;
use pocketmine\item\{ItemIdentifier, Sword, ToolTier};

/**
 * A short ice axe used as a weapon. Its client metadata names three 1.26.70 sounds (older ones on 26.60 hosts):
 * a critical hit cracks, and the durability sensor plays a frostbite conversion at 100 durability left and a
 * zombie conversion at 20. PocketMine's Sword handles damage and wear.
 */
final class Icebreaker extends Sword implements ItemComponents {
	use ItemComponentsTrait;

	public const THRESHOLDS = [100 => 'CONVERT_TO_FROSTBITE', 20 => 'CONVERT_TO_ZOMBIE'];

	public function __construct(int $id){
		parent::__construct(new ItemIdentifier($id), 'Icebreaker', ToolTier::IRON);
		ItemPresets::basic($this, 'preview_icebreaker', 'Icebreaker', 1);
		$this->addComponent(new I\HandEquippedComponent());
		$this->addComponent(new I\DurabilityComponent($this->getMaxDurability()));
		$this->addComponent(new I\DamageComponent($this->getAttackPoints()));
		$this->addComponent(new I\SwingSoundsComponent(critical: PreviewSounds::pick(SoundEvent::CRACK)));
		$thresholds = [];
		foreach(self::THRESHOLDS as $durability => $sound){
			$thresholds[] = ['durability' => $durability, 'sound_event' => PreviewSounds::pick(constant(SoundEvent::class . '::' . $sound))];
		}
		$this->addComponent(new I\DurabilitySensorComponent($thresholds));
		$this->setLore(['Critical hit: ' . PreviewSounds::pick(SoundEvent::CRACK)->value, 'Wear warnings at 100 and 20 durability']);
	}
}
