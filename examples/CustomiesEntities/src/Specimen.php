<?php
declare(strict_types=1);

namespace customiesdevs\entities;

use customiesdevs\customies\entity\EntityDefinition;

/**
 * One example entity type: its Customies definition and the text that explains what it demonstrates.
 * Every class listed in Menagerie::ENTITIES implements this.
 */
interface Specimen {

	/** The definition registered with CustomiesEntityFactory::registerEntity(). Built once, at registration. */
	public static function definition(): EntityDefinition;

	/** Name shown in game and on the spawn egg ("Spawn <name>"). */
	public static function displayName(): string;

	/**
	 * What the entity demonstrates. Shown as spawn egg lore and by /menagerie info.
	 * @return list<string>
	 */
	public static function lore(): array;
}
