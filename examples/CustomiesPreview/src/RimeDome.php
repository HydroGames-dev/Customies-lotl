<?php
declare(strict_types=1);
namespace customiesdevs\preview;

use customiesdevs\customies\block\TraitBlock;
use customiesdevs\customies\block\component as B;
use customiesdevs\customies\block\properties\{Box, Material};
use pocketmine\block\{BlockBreakInfo, BlockIdentifier, BlockTypeInfo};
use pocketmine\block\utils\SupportType;
use pocketmine\item\Item;
use pocketmine\math\Vector3;

/**
 * A stepped snow dome built from one collision box per tier. It uses as many boxes as the host's clients accept:
 * 32 tiers of half a pixel on Bedrock 1.26.70 hosts, 16 tiers of one pixel on 26.60 hosts. Both models ship in
 * the resource pack; the block picks the geometry that matches its boxes when it is constructed.
 */
final class RimeDome extends TraitBlock {
	/** Tier counts with a model in resource_pack/models/blocks. */
	public const MODELS = [16, 32];

	private int $tiers;

	public function __construct(int $id, ?int $tiers = null){
		$this->tiers = $tiers ?? self::tiersFor(B\CollisionBoxComponent::getMaxBoxes());
		$this->addComponent(new B\DisplayNameComponent('Rime Dome'));
		$this->addComponent(new B\GeometryComponent('geometry.preview.rime_dome_' . $this->tiers));
		$this->addComponent(new B\MaterialInstancesComponent([new Material('*', 'preview_rime_dome')]));
		$this->addComponent((new B\CollisionBoxComponent())->addBoxes(self::boxes($this->tiers)));
		$this->addComponent(new B\SelectionBoxComponent(true));
		$this->addComponent(new B\DestructibleByMiningComponent(1.0));
		$this->addComponent(new B\MapColorComponent('#f0f8fc'));
		parent::__construct(new BlockIdentifier($id), 'Rime Dome', new BlockTypeInfo(new BlockBreakInfo(1.0)));
	}

	/** The largest tier count that has a model and fits the box limit, e.g. 32 for a limit of 32, 16 for 16. */
	public static function tiersFor(int $maxBoxes): int {
		$fitting = array_filter(self::MODELS, static fn(int $tiers): bool => $tiers <= $maxBoxes);
		if($fitting === []){ throw new \InvalidArgumentException("No Rime Dome model fits $maxBoxes collision boxes"); }
		return max($fitting);
	}

	/**
	 * Half-width in pixels of each tier, bottom first: a quarter circle of radius 8, rounded to half pixels.
	 * tools/generate_assets.py uses the same formula for the models.
	 * @return list<float>
	 */
	public static function halfWidths(int $tiers): array {
		$widths = [];
		for($i = 0; $i < $tiers; ++$i){
			$widths[] = max(0.5, floor(8 * sqrt(1 - ($i / $tiers) ** 2) * 2 + 0.5) / 2);
		}
		return $widths;
	}

	/** @return list<Box> one box per tier, in 0-16 voxel coordinates. */
	public static function boxes(int $tiers): array {
		$height = 16 / $tiers;
		$boxes = [];
		foreach(self::halfWidths($tiers) as $i => $w){
			$boxes[] = Box::fromMinMax(new Vector3(8 - $w, $i * $height, 8 - $w), new Vector3(8 + $w, ($i + 1) * $height, 8 + $w));
		}
		return $boxes;
	}

	public function getTiers(): int { return $this->tiers; }

	// The server uses the same boxes as the client, so walking and item physics agree.
	protected function recalculateCollisionBoxes(): array {
		return array_map(static fn(Box $box) => $box->toBlockAABB(), self::boxes($this->tiers));
	}

	public function isSolid(): bool { return false; }
	public function isTransparent(): bool { return true; }
	public function getLightFilter(): int { return 1; }
	public function getSupportType(int $facing): SupportType {
		return $facing === \pocketmine\math\Facing::DOWN ? SupportType::FULL : SupportType::NONE;
	}

	public function asItem(): Item {
		return parent::asItem()->setLore(['Collision tiers: ' . $this->tiers . ' (the host allows ' . B\CollisionBoxComponent::getMaxBoxes() . ' boxes)']);
	}
}
