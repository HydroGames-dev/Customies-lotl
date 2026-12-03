<?php
declare(strict_types=1);
namespace customiesdevs\multiversion;

use customiesdevs\customies\block\TraitBlock;
use customiesdevs\customies\block\component as B;
use customiesdevs\customies\block\properties\Material;
use pocketmine\math\Vector3;

/**
 * Shared parts of the example blocks. They use plain custom states and long-standing components only (no block traits),
 * so the definitions themselves do not depend on newer client features.
 *
 * Async workers rebuild every block from its class when they encode chunks, so each block lives in its own file.
 */
abstract class ExampleBlock extends TraitBlock {

	/**
	 * Collision of the current state in voxel pixels; see Shapes.
	 * @return list<array{float|int, float|int, float|int, float|int, float|int, float|int}>
	 */
	abstract public function getShape(): array;

	protected function addCommonComponents(string $name, string $geometry, string $texture, Vector3 $selectionSize): void {
		$this->addComponent(new B\DisplayNameComponent($name));
		$this->addComponent(new B\GeometryComponent($geometry));
		$this->addComponent(new B\MaterialInstancesComponent([new Material(Material::TARGET_ALL, $texture)]));
		$this->addComponent(new B\SelectionBoxComponent(true, new Vector3(-8, 0, -8), $selectionSize));
		$this->addComponent(new B\DestructibleByMiningComponent(0.8));
		$this->addComponent(new B\LightDampeningComponent(0));
		$this->addComponent(new B\MapColorComponent('#7a9a54'));
	}

	protected function recalculateCollisionBoxes(): array {
		return Shapes::server($this->getShape());
	}

	/** Not a full cube: light passes, as the client's light_dampening 0 says. */
	public function getLightFilter(): int {
		return 0;
	}

	public function isTransparent(): bool {
		return true;
	}
}
