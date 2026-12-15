<?php
declare(strict_types=1);
namespace customiesdevs\preview;

use customiesdevs\customies\block\TraitBlock;
use customiesdevs\customies\block\component as B;
use customiesdevs\customies\block\properties\Material;
use customiesdevs\customies\block\states\BlockState;
use customiesdevs\customies\item\properties\SoundEvent;
use pocketmine\block\{BlockBreakInfo, BlockIdentifier, BlockTypeInfo};
use pocketmine\item\Item;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\world\Position;

/**
 * A sound board. Each use plays the next of six sounds and remembers its place in a block state.
 * - rime: the six sounds new in Bedrock 1.26.70, or their older fallbacks on 26.60 hosts
 * - echo: six older parrot imitation sounds that SoundEvent only gained with the 1.27.0.20 list
 * Both also name sounds in InstrumentSoundComponent, which is experimental client metadata.
 */
final class ChimeBlock extends TraitBlock {
	public const STATE = 'preview:tone';
	public const KINDS = ['rime' => 'Rime Chime', 'echo' => 'Echo Chime'];

	public function __construct(int $id, private readonly string $kind){
		if(!isset(self::KINDS[$kind])){ throw new \InvalidArgumentException("Unknown chime $kind"); }
		$this->addState(BlockState::range(self::STATE, 0, count(self::sounds($kind)) - 1));
		$this->addComponent(new B\DisplayNameComponent(self::KINDS[$kind]));
		$this->addComponent(new B\GeometryComponent());
		$this->addComponent(new B\MaterialInstancesComponent([new Material('*', 'preview_' . $kind . '_chime')]));
		[$up, $down] = $kind === 'rime'
			? [PreviewSounds::pick(SoundEvent::CRACK), PreviewSounds::pick(SoundEvent::IMITATE_FROSTBITE)]
			: [SoundEvent::IMITATE_POLAR_BEAR, SoundEvent::IMITATE_STRAY];
		$this->addComponent(new B\InstrumentSoundComponent($up, $down));
		$this->addComponent(new B\DestructibleByMiningComponent(0.8));
		$this->addComponent(new B\MapColorComponent($kind === 'rime' ? '#5296c4' : '#24415e'));
		parent::__construct(new BlockIdentifier($id), self::KINDS[$kind], new BlockTypeInfo(new BlockBreakInfo(0.8)));
	}

	/** @return list<SoundEvent> the sounds this chime cycles through on clients of $version (default: the host). */
	public static function sounds(string $kind, ?string $version = null): array {
		return $kind === 'rime' ? PreviewSounds::newSounds($version) : PreviewSounds::OLDER_IMITATIONS;
	}

	public function getKind(): string { return $this->kind; }

	public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []): bool {
		$state = $this->requireState(self::STATE);
		$index = $state->getCurrentValue();
		$sounds = self::sounds($this->kind);
		$position = $this->getPosition();
		PreviewSounds::play(Position::fromObject($position->add(0.5, 0.5, 0.5), $position->getWorld()), $sounds[$index]);
		$player?->sendActionBarMessage(self::KINDS[$this->kind] . ': ' . $sounds[$index]->value . ' (' . ($index + 1) . '/' . count($sounds) . ')');
		$state->setCurrentValue(($index + 1) % count($sounds));
		$this->getPosition()->getWorld()->setBlock($this->getPosition(), $this);
		return true;
	}

	public function asItem(): Item {
		return parent::asItem()->setLore(['Plays: ' . implode(', ', array_map(static fn(SoundEvent $sound): string => $sound->value, self::sounds($this->kind)))]);
	}
}
