<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity;

use customiesdevs\customies\entity\component\EntityComponent;
use pocketmine\entity\Entity;

/**
 * Implemented by entity classes that use {@see CustomiesEntityTrait}: entities with properties, components, component
 * groups and events from an {@see EntityDefinition}.
 */
interface CustomiesEntityInterface {

	public function getDefinition(): EntityDefinition;

	/** @throws \InvalidArgumentException if the definition has no such property */
	public function getProperty(string $name): int|float|bool|string;

	/** @return array<string, int|float|bool|string> */
	public function getProperties(): array;

	/**
	 * Sets a property and sends it to viewers on the next tick when it is client-synced.
	 * @throws \InvalidArgumentException for an unknown property, the wrong type or a value out of range
	 */
	public function setProperty(string $name, int|float|bool|string $value): void;

	/** Restores the default value (running the default function again if there is one) and returns it. */
	public function resetProperty(string $name): int|float|bool|string;

	public function hasComponent(string $name): bool;

	public function getComponent(string $name): ?EntityComponent;

	/** @return array<string, EntityComponent> */
	public function getComponents(): array;

	public function hasComponentGroup(string $name): bool;

	/** @return list<string> */
	public function getComponentGroups(): array;

	public function addComponentGroup(string $name): void;

	public function removeComponentGroup(string $name): void;

	/**
	 * Runs a definition event, as /event entity would. Returns false if there is no such event or a
	 * CustomiesEntityTriggerEvent listener cancelled it.
	 */
	public function triggerEvent(string $event, ?Entity $other = null): bool;

	/** True when minecraft:type_family lists $family. */
	public function hasFamily(string $family): bool;

	/** Deals melee damage from minecraft:attack (or the attack damage attribute). Returns false if cancelled. */
	public function meleeAttack(Entity $target): bool;
}
