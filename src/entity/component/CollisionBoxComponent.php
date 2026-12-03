<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use InvalidArgumentException;
use function is_finite;

/** minecraft:collision_box: the width and height of the entity's hitbox in blocks, before scale. */
final class CollisionBoxComponent implements EntityComponent {

	public function __construct(private readonly float $width, private readonly float $height, private readonly ?float $eyeHeight = null) {
		if(!is_finite($width) || !is_finite($height) || $width < 0 || $height < 0 || $width > 64 || $height > 64){
			throw new InvalidArgumentException("minecraft:collision_box needs a width and height from 0 to 64 blocks.");
		}
		if($eyeHeight !== null && (!is_finite($eyeHeight) || $eyeHeight < 0 || $eyeHeight > $height)){
			throw new InvalidArgumentException("minecraft:collision_box eye height must be between 0 and the height.");
		}
	}

	public function getName(): string { return 'minecraft:collision_box'; }
	public function getWidth(): float { return $this->width; }
	public function getHeight(): float { return $this->height; }
	public function getEyeHeight(): ?float { return $this->eyeHeight; }
}
