<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

/** minecraft:transient: the entity is never saved and disappears when its chunk unloads. */
final class TransientComponent implements EntityComponent {

	public function getName(): string { return 'minecraft:transient'; }
}
