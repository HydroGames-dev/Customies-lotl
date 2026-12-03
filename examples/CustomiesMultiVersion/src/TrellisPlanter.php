<?php
declare(strict_types=1);
namespace customiesdevs\multiversion;

use pocketmine\block\{BlockBreakInfo, BlockIdentifier, BlockTypeInfo};
use pocketmine\math\Vector3;

/**
 * Several collision boxes: a low front bed, a higher back bed and a trellis whose collision rises to 24 pixels like a
 * fence. Clients from 1.21.130 get the three boxes. Older clients read one origin/size box, so they get the box that
 * encloses all three, cut to the 16-pixel legacy height: a full cube.
 */
final class TrellisPlanter extends ExampleBlock {
	public function __construct(int $id){
		$this->addCommonComponents('Trellis Planter', 'geometry.mvshow.trellis_planter', 'mvshow_trellis_planter', new Vector3(16, 16, 16));
		$this->addComponent(Shapes::component(Shapes::TRELLIS_PLANTER));
		parent::__construct(new BlockIdentifier($id), 'Trellis Planter', new BlockTypeInfo(new BlockBreakInfo(0.8)));
	}

	public function getShape(): array {
		return Shapes::TRELLIS_PLANTER;
	}
}
