<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

/**
 * minecraft:burns_in_daylight: the entity catches fire while it is day, it can see the sky, and it is not in water or
 * rain. Checked once per second.
 */
final class BurnsInDaylightComponent implements EntityComponent {

	public function getName(): string { return 'minecraft:burns_in_daylight'; }
}
