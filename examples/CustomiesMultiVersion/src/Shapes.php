<?php
declare(strict_types=1);
namespace customiesdevs\multiversion;

use customiesdevs\customies\block\component\CollisionBoxComponent;
use customiesdevs\customies\block\properties\Box;
use pocketmine\math\AxisAlignedBB;
use pocketmine\math\Vector3;

/**
 * Collision shapes in voxel pixels: [minX, minY, minZ, maxX, maxY, maxZ], X/Z 0-16 and Y 0-24 (the wire format).
 * The same boxes feed the client collision_box component and the server's PHP collision, so both agree.
 * tools/generate_assets.py builds the models from the same numbers; tests/content.php compares them.
 */
final class Shapes {
	/** One box. Older clients get the same shape as one origin/size box. */
	public const SURVEY_MARKER = [[0, 0, 0, 16, 8, 16]];
	/** Three boxes; the trellis rises to 24 pixels like a fence. Older clients get one box enclosing all three, cut at 16. */
	public const TRELLIS_PLANTER = [[0, 0, 0, 16, 6, 8], [0, 0, 8, 16, 10, 16], [0, 10, 14, 16, 24, 16]];
	/** Two posts and a raised panel. */
	public const SLUICE_GATE_CLOSED = [[0, 0, 5, 3, 16, 11], [13, 0, 5, 16, 16, 11], [3, 0, 7, 13, 16, 9]];
	/** Two posts and a one-pixel sill: the gap between the posts is open. Older clients get one box over the gap. */
	public const SLUICE_GATE_OPEN = [[0, 0, 5, 3, 16, 11], [13, 0, 5, 16, 16, 11], [3, 0, 7, 13, 1, 9]];

	private function __construct() {}

	/**
	 * A ramp rising to the south in $steps equal steps.
	 * @return list<array{float, float, float, float, float, float}>
	 */
	public static function terrace(int $steps): array {
		$depth = 16 / $steps;
		$boxes = [];
		for($i = 0; $i < $steps; ++$i){
			$boxes[] = [0.0, 0.0, $i * $depth, 16.0, ($i + 1) * $depth, ($i + 1) * $depth];
		}
		return $boxes;
	}

	/**
	 * Quarter turn about the block centre. The sluice gate is symmetric under both quarter turns, so the direction in
	 * which the client's transformation turns it does not change the result.
	 * @param list<array{float|int, float|int, float|int, float|int, float|int, float|int}> $shape
	 * @return list<array{float|int, float|int, float|int, float|int, float|int, float|int}>
	 */
	public static function quarterTurn(array $shape): array {
		return array_map(static fn(array $b): array => [16 - $b[5], $b[1], $b[0], 16 - $b[2], $b[4], $b[3]], $shape);
	}

	/** @param list<array{float|int, float|int, float|int, float|int, float|int, float|int}> $shape */
	public static function component(array $shape): CollisionBoxComponent {
		return (new CollisionBoxComponent())->addBoxes(array_map(
			static fn(array $b): Box => Box::fromMinMax(new Vector3($b[0], $b[1], $b[2]), new Vector3($b[3], $b[4], $b[5])),
			$shape
		));
	}

	/**
	 * Server collision in block units.
	 * @param list<array{float|int, float|int, float|int, float|int, float|int, float|int}> $shape
	 * @return list<AxisAlignedBB>
	 */
	public static function server(array $shape): array {
		return array_map(static fn(array $b): AxisAlignedBB => new AxisAlignedBB($b[0] / 16, $b[1] / 16, $b[2] / 16, $b[3] / 16, $b[4] / 16, $b[5] / 16), $shape);
	}
}
