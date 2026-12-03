<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use pocketmine\entity\Entity;

/**
 * A component with its own server-side logic. Customies calls these hooks on the main thread for every entity that has
 * the component. Keep per-entity state on the entity (for example in a WeakMap), not on the component: one component
 * object is shared by every entity of the type.
 */
interface ActiveEntityComponent extends EntityComponent {

	/** Called when the component is added, including when a group re-adds it and when the entity loads. */
	public function onAdd(Entity $entity): void;

	/** Called when the component is removed or replaced by another component with the same name. */
	public function onRemove(Entity $entity): void;

	/** Called every entity tick while the component is active and the entity is alive. */
	public function onTick(Entity $entity, int $tickDiff): void;
}
