<?php
declare(strict_types=1);
namespace customiesdevs\multiversion;

use pocketmine\block\{BlockBreakInfo, BlockIdentifier, BlockTypeInfo};
use pocketmine\math\Vector3;

/**
 * Baseline: one collision box. Clients before 1.21.130 read it as one origin/size box with the same bounds, so every
 * client version collides with the same shape.
 */
final class SurveyMarker extends ExampleBlock {
	public function __construct(int $id){
		$this->addCommonComponents('Survey Marker', 'geometry.mvshow.survey_marker', 'mvshow_survey_marker', new Vector3(16, 12, 16));
		$this->addComponent(Shapes::component(Shapes::SURVEY_MARKER));
		parent::__construct(new BlockIdentifier($id), 'Survey Marker', new BlockTypeInfo(new BlockBreakInfo(0.8)));
	}

	public function getShape(): array {
		return Shapes::SURVEY_MARKER;
	}
}
