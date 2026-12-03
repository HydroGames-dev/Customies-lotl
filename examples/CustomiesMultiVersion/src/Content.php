<?php
declare(strict_types=1);
namespace customiesdevs\multiversion;

use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\item\CreativeInventoryInfo;
use customiesdevs\customies\item\CustomiesItemFactory;
use pocketmine\block\BlockTypeIds;
use pocketmine\item\ItemTypeIds;

/** Every example definition. The plugin registers them in onLoad(); the tools and tests call the same method. */
final class Content {
	/** @var array<string, class-string<ExampleBlock>> */
	public const BLOCKS = [
		'mvshow:survey_marker' => SurveyMarker::class,
		'mvshow:trellis_planter' => TrellisPlanter::class,
		'mvshow:sluice_gate' => SluiceGate::class,
		'mvshow:terrace_ramp' => TerraceRamp::class
	];
	/** @var array<string, class-string> */
	public const ITEMS = [
		'mvshow:survey_staff' => SurveyStaff::class,
		'mvshow:trail_ration' => TrailRation::class
	];

	/**
	 * The resource pack's declared minimum Bedrock version (manifest.json min_engine_version). tools/generate_assets.py
	 * writes the manifest from this value; MultiVersionPlugin warns when it is newer than the oldest accepted client.
	 */
	public const PACK_MIN_ENGINE_VERSION = '1.20.0';

	private function __construct() {}

	public static function register(): void {
		foreach(self::BLOCKS as $identifier => $class){
			// One ID per block, allocated outside the closure: async workers rebuild the block with the same ID.
			$id = BlockTypeIds::newId();
			CustomiesBlockFactory::getInstance()->registerBlock(static fn() => new $class($id), $identifier);
		}
		foreach(self::ITEMS as $identifier => $class){
			$id = ItemTypeIds::newId();
			CustomiesItemFactory::getInstance()->registerItem(static fn() => new $class($id), $identifier, new CreativeInventoryInfo(CreativeInventoryInfo::CATEGORY_ITEMS));
		}
	}
}
