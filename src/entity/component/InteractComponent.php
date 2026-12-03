<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use InvalidArgumentException;
use function array_filter;
use function array_map;
use function array_values;

/** minecraft:interact: what happens when a player taps or right-clicks the entity. */
final class InteractComponent implements EventSourceComponent {

	/** @var list<Interaction> */
	private readonly array $interactions;

	/** @param list<Interaction> $interactions */
	public function __construct(array $interactions) {
		foreach($interactions as $interaction){
			if(!$interaction instanceof Interaction){
				throw new InvalidArgumentException('minecraft:interact entries must be Interaction objects.');
			}
		}
		$this->interactions = array_values($interactions);
	}

	public function getName(): string { return 'minecraft:interact'; }

	/** @return list<Interaction> */
	public function getInteractions(): array { return $this->interactions; }

	public function getEventNames(): array {
		return array_values(array_filter(array_map(static fn(Interaction $i) => $i->getOnInteract(), $this->interactions), static fn(?string $e) => $e !== null));
	}
}
