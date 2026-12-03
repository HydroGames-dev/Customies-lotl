<?php

namespace customiesdevs\customies\block\component;

use customiesdevs\customies\block\properties\Material;
use pocketmine\nbt\tag\ByteTag;

final class ItemVisualComponent implements BlockComponent {

	/**
	 * @param Material[] $materials
	 */
	public function __construct(
		private readonly GeometryComponent $geometry, 
		private readonly array $materials = []
	) {
		Material::validMaterials($materials);
	}

	public function getName(): string {
		return 'minecraft:item_visual';
	}

	public function getValue(): array {
		$materials = [];
		foreach($this->materials as $material){
			$materials[$material->getTarget()] = [
				...$material->toArray(),
				// Keep the material's face dimming and random UV rotation choices. The held-item render has no texture
				// variation, so that bit is left out as before (defaults still produce FACE_DIMMING only).
				"packed_bools" => new ByteTag($material->getBitSet() & (Material::FACE_DIMMING | Material::RANDOMIZE_UV_ROTATION))
			];
		}
		return [
			"geometryDescription" => $this->geometry->getValue(),
			"materialInstancesDescription" => [
				"mappings" => [],
				"materials" => $materials
			]
		];
	}
}