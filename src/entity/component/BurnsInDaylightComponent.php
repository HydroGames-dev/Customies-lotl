<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

/**
 * minecraft:burns_in_daylight: the entity catches fire while it is day, it can see the sky, and it is not in water.
 * Checked once per second against the sky light the server has calculated, which it does only for chunks it ticks
 * (normally those near a player). PocketMine-MP has no weather, so rain does not protect it.
 */
final class BurnsInDaylightComponent implements EntityComponent {

	public function getName(): string { return 'minecraft:burns_in_daylight'; }
}
