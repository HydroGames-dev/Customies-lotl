<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

use InvalidArgumentException;
use function array_values;
use function array_unique;
use function in_array;
use function preg_match;

/** minecraft:type_family: family names (for example "monster") checked by filters and damage sensors. */
final class TypeFamilyComponent implements EntityComponent {

	/** @var list<string> */
	private readonly array $families;

	/** @param list<string> $families */
	public function __construct(array $families) {
		foreach($families as $family){
			if(preg_match('/^[a-z0-9_.:-]{1,64}$/D', $family) !== 1){
				throw new InvalidArgumentException("minecraft:type_family name '$family' must be 1-64 lowercase letters, digits, '_', '.', ':' or '-'.");
			}
		}
		$this->families = array_values(array_unique($families));
	}

	public function getName(): string { return 'minecraft:type_family'; }

	/** @return list<string> */
	public function getFamilies(): array { return $this->families; }

	public function has(string $family): bool { return in_array($family, $this->families, true); }
}
