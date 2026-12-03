<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\component;

/** minecraft:nameable: whether name tags can rename the entity and whether its name is always shown. */
final class NameableComponent implements EntityComponent {

	public function __construct(private readonly bool $alwaysShow = false, private readonly bool $allowNameTagRenaming = true) {}

	public function getName(): string { return 'minecraft:nameable'; }
	public function isAlwaysShow(): bool { return $this->alwaysShow; }
	public function allowsNameTagRenaming(): bool { return $this->allowNameTagRenaming; }
}
