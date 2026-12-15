<?php
declare(strict_types=1);
namespace customiesdevs\preview;

use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\block\component\CollisionBoxComponent;
use customiesdevs\customies\item\CustomiesItemFactory;
use pocketmine\block\BlockTypeIds;
use pocketmine\item\ItemTypeIds;

/** Registers every specimen. Shared by the plugin and tests/verify.php so both register exactly the same content. */
final class PreviewContent {
	public const BLOCKS = ['preview:rime_dome', 'preview:frost_locker', 'preview:rime_chime', 'preview:echo_chime', 'preview:hoarfrost_spikes', 'preview:rime_bricks', 'preview:powder_drift'];
	public const ITEMS = ['preview:ice_ball', 'preview:icebreaker', 'preview:frostbite_whistle'];

	/**
	 * Classes written by the website converter (tools/convert.cjs) into converted/<Class>/<Class>.php. The converter
	 * puts each one in namespace "content" + lowercase class name; PreviewPlugin adds those namespaces to the
	 * server's class loader, which async workers share.
	 */
	public const CONVERTED = ['HoarfrostSpikes', 'HoarfrostSpikesLegacy', 'RimeBricks', 'PowderDrift'];

	private function __construct() {}

	/** @return array<string, string> namespace => directory of each converted class */
	public static function convertedNamespaces(string $convertedDirectory): array {
		$paths = [];
		foreach(self::CONVERTED as $class){ $paths['content' . strtolower($class)] = $convertedDirectory . '/' . $class; }
		return $paths;
	}

	/** @return string the fully qualified name of a converted class, loaded from the converted directory */
	public static function convertedClass(string $class): string {
		return 'content' . strtolower($class) . '\\' . $class;
	}

	/** The converted spikes class for a host with this box limit: 32 boxes from format 1.26.70, else 16 from 1.26.60. */
	public static function spikesClass(int $maxBoxes): string {
		return $maxBoxes >= 32 ? 'HoarfrostSpikes' : 'HoarfrostSpikesLegacy';
	}

	public static function register(): void {
		$blocks = CustomiesBlockFactory::getInstance();
		// Closures capture only scalars: async workers run them again to build their own block registry.
		$id = BlockTypeIds::newId();
		$blocks->registerBlock(static fn() => new RimeDome($id), 'preview:rime_dome');
		$id = BlockTypeIds::newId();
		$blocks->registerBlock(static fn() => new FrostLocker($id), 'preview:frost_locker');
		foreach(['rime', 'echo'] as $kind){
			$id = BlockTypeIds::newId();
			$blocks->registerBlock(static fn() => new ChimeBlock($id, $kind), 'preview:' . $kind . '_chime');
		}
		$converted = [
			'preview:hoarfrost_spikes' => self::convertedClass(self::spikesClass(CollisionBoxComponent::getMaxBoxes())),
			'preview:rime_bricks' => self::convertedClass('RimeBricks'),
			'preview:powder_drift' => self::convertedClass('PowderDrift')
		];
		foreach($converted as $identifier => $class){
			$id = BlockTypeIds::newId();
			$blocks->registerBlock(static fn() => new $class($id), $identifier);
		}

		$items = CustomiesItemFactory::getInstance();
		$id = ItemTypeIds::newId();
		$items->registerItem(static fn() => new IceBall($id), 'preview:ice_ball');
		$id = ItemTypeIds::newId();
		$items->registerItem(static fn() => new Icebreaker($id), 'preview:icebreaker');
		$id = ItemTypeIds::newId();
		$items->registerItem(static fn() => new FrostbiteWhistle($id), 'preview:frostbite_whistle');
	}
}
