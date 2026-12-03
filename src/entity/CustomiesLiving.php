<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity;

use pocketmine\entity\Living;

/**
 * Base class for a custom mob with definition-driven properties, components and events.
 *
 * Subclasses implement getNetworkTypeId(), getInitialSizeInfo() and getName(). Customies does not add AI: move the
 * mob, pick targets and call meleeAttack() from your own code (for example in entityBaseTick()).
 */
abstract class CustomiesLiving extends Living implements CustomiesEntityInterface {
	use CustomiesEntityTrait;
}
