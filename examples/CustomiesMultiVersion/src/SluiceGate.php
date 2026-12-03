<?php
declare(strict_types=1);
namespace customiesdevs\multiversion;

use customiesdevs\customies\block\component as B;
use customiesdevs\customies\block\permutations\BlockPermutation;
use customiesdevs\customies\block\states\BlockState;
use pocketmine\block\{Block, BlockBreakInfo, BlockIdentifier, BlockTypeInfo};
use pocketmine\item\Item;
use pocketmine\math\{Axis, Facing, Vector3};
use pocketmine\player\Player;
use pocketmine\world\BlockTransaction;

/**
 * States and permutations. Two custom states give four palette entries; one permutation turns the gate, another opens
 * it and carries its own collision_box. Customies converts the collision of the base components and of every
 * permutation for each client version. The open gate shows the cost of the legacy form: one box enclosing both posts
 * also covers the gap between them, so clients before 1.21.130 predict a wall where the server lets players through.
 */
final class SluiceGate extends ExampleBlock {
	public const OPEN = 'mvshow:open';
	/** x: the panel spans the X axis and blocks movement along Z. */
	public const AXIS = 'mvshow:axis';

	public function __construct(int $id){
		$this->addState(BlockState::bool(self::OPEN));
		$this->addState(new BlockState(self::AXIS, ['x', 'z']));
		$this->addCommonComponents('Sluice Gate', 'geometry.mvshow.sluice_gate_closed', 'mvshow_sluice_gate', new Vector3(16, 16, 16));
		$this->addComponent(Shapes::component(Shapes::SLUICE_GATE_CLOSED));
		$this->addPermutation(new BlockPermutation("q.block_state('" . self::AXIS . "') == 'z'", new B\TransformationComponent(new Vector3(0, 90, 0))));
		$this->addPermutation(new BlockPermutation("q.block_state('" . self::OPEN . "')", new B\GeometryComponent('geometry.mvshow.sluice_gate_open'), [
			Shapes::component(Shapes::SLUICE_GATE_OPEN)
		]));
		parent::__construct(new BlockIdentifier($id), 'Sluice Gate', new BlockTypeInfo(new BlockBreakInfo(0.8)));
	}

	public function isOpen(): bool {
		return $this->getState(self::OPEN)->getCurrentValue();
	}

	public function getShape(): array {
		$shape = $this->isOpen() ? Shapes::SLUICE_GATE_OPEN : Shapes::SLUICE_GATE_CLOSED;
		return $this->getState(self::AXIS)->getCurrentValue() === 'z' ? Shapes::quarterTurn($shape) : $shape;
	}

	public function place(BlockTransaction $tx, Item $item, Block $blockReplace, Block $blockClicked, int $face, Vector3 $clickVector, ?Player $player = null): bool {
		if($player !== null){
			$this->getState(self::AXIS)->setCurrentValue(self::axisFacing($player->getHorizontalFacing()));
		}
		return parent::place($tx, $item, $blockReplace, $blockClicked, $face, $clickVector, $player);
	}

	/** The closed panel faces a player looking towards $facing, like a fence gate. */
	public static function axisFacing(int $facing): string {
		return Facing::axis($facing) === Axis::Z ? 'x' : 'z';
	}

	public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []): bool {
		$this->getState(self::OPEN)->setCurrentValue(!$this->isOpen());
		$this->getPosition()->getWorld()->setBlock($this->getPosition(), $this);
		return true;
	}
}
