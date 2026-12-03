<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

/**
 * A component of a custom entity definition, like the entries under "components" or "component_groups" in a behavior
 * pack. An entity has at most one component of each name; adding a component group replaces components that have the
 * same name, and removing a group removes its components completely (they do not fall back to a base value).
 *
 * Components are immutable data. Customies applies the built-in ones to the entity; implement
 * {@see ActiveEntityComponent} for your own components with server-side logic.
 */
interface EntityComponent {

	/** The component identifier, for example "minecraft:variant". */
	public function getName(): string;
}
