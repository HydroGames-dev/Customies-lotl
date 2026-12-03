<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

/**
 * minecraft:physics: whether the entity falls and whether it collides with blocks. Without collision the server moves
 * the entity through blocks and the client is told it has no collision.
 */
final class PhysicsComponent implements EntityComponent {

	public function __construct(private readonly bool $hasGravity = true, private readonly bool $hasCollision = true) {}

	public function getName(): string { return 'minecraft:physics'; }
	public function hasGravity(): bool { return $this->hasGravity; }
	public function hasCollision(): bool { return $this->hasCollision; }
}
