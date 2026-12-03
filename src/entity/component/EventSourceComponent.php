<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

/** A component that fires events by name. Registration checks that every named event exists in the definition. */
interface EventSourceComponent extends EntityComponent {

	/** @return list<string> */
	public function getEventNames(): array;
}
