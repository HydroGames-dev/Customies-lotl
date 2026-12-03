<?php
declare(strict_types=1);
namespace customiesdevs\multiversion;

use customiesdevs\customies\network\BedrockVersion;
use pocketmine\block\{BlockBreakInfo, BlockIdentifier, BlockTypeInfo};
use pocketmine\math\Vector3;

/**
 * A feature gated to newer versions. Bedrock 1.26.70 raises the collision_box limit from 16 to 32 boxes
 * (`collision_box_32` gate), so on 1.26.70 hosts this ramp climbs in 32 half-pixel steps and on older hosts in 16
 * one-pixel steps. CollisionBoxComponent rejects more boxes than the host's clients accept, so the plugin decides
 * with the gate instead of catching that error. On a 1.26.70 host that also accepts older clients, Customies keeps 15
 * boxes for 1.21.130 to 1.26.60 clients and encloses the rest in a sixteenth; clients before 1.21.130 get one box.
 */
final class TerraceRamp extends ExampleBlock {
	public function __construct(int $id){
		$this->addCommonComponents('Terrace Ramp', 'geometry.mvshow.terrace_ramp', 'mvshow_terrace_ramp', new Vector3(16, 16, 16));
		$this->addComponent(Shapes::component($this->getShape()));
		parent::__construct(new BlockIdentifier($id), 'Terrace Ramp', new BlockTypeInfo(new BlockBreakInfo(0.8)));
	}

	/** 32 on hosts whose clients accept 32 collision boxes (1.26.70 and later), otherwise 16. */
	public static function steps(): int {
		return BedrockVersion::supports('collision_box_32') ? 32 : 16;
	}

	public function getShape(): array {
		return Shapes::terrace(self::steps());
	}
}
