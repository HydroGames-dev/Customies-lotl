<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

/** minecraft:instant_despawn: removes the entity, without drops, as soon as the component is added. */
final class InstantDespawnComponent implements EntityComponent {

	public function getName(): string { return 'minecraft:instant_despawn'; }
}
