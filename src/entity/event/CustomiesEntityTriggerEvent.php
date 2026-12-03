<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\event;

use pocketmine\entity\Entity;
use pocketmine\event\Cancellable;
use pocketmine\event\CancellableTrait;
use pocketmine\event\entity\EntityEvent as PocketMineEntityEvent;

/**
 * Called before a definition event runs on a custom entity, including events fired by components and by other events.
 * Cancel it to skip the event.
 *
 * @phpstan-extends PocketMineEntityEvent<Entity>
 */
final class CustomiesEntityTriggerEvent extends PocketMineEntityEvent implements Cancellable {
	use CancellableTrait;

	public function __construct(Entity $entity, private readonly string $definitionEvent, private readonly ?Entity $other) {
		$this->entity = $entity;
	}

	/** The definition event name, such as "minecraft:entity_spawned". */
	public function getDefinitionEvent(): string { return $this->definitionEvent; }

	/** The entity involved in the interaction, if any. */
	public function getOther(): ?Entity { return $this->other; }
}
