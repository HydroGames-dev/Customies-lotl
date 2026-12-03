<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity;

use pocketmine\entity\Entity;

/**
 * Base class for a custom non-living entity (a display, a vehicle-like object, a projectile you move yourself) with
 * definition-driven properties, components and events. Living-only components (loot, movement, attack and so on) need
 * {@see CustomiesLiving}.
 *
 * Subclasses implement getNetworkTypeId(), getInitialSizeInfo(), getInitialDragMultiplier() and getInitialGravity().
 */
abstract class CustomiesEntity extends Entity implements CustomiesEntityInterface {
	use CustomiesEntityTrait;
}
