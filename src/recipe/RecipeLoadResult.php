<?php
declare(strict_types=1);

namespace customiesdevs\customies\recipe;

use function count;

/**
 * What a Bedrock recipe file load registered and what it left out.
 */
final class RecipeLoadResult {

	/**
	 * @param list<string> $loaded Recipe identifiers that were registered.
	 * @param array<string, string> $skipped Reason for each recipe that was not registered, by identifier.
	 */
	public function __construct(private array $loaded = [], private array $skipped = []) {}

	/** @return list<string> */
	public function getLoaded(): array { return $this->loaded; }

	/**
	 * Recipes that are valid Bedrock data but cannot run on this server, for example smithing recipes or recipes
	 * naming items the server does not have.
	 *
	 * @return array<string, string>
	 */
	public function getSkipped(): array { return $this->skipped; }

	public function count(): int { return count($this->loaded); }

	public function merge(RecipeLoadResult $other): self {
		return new self([...$this->loaded, ...$other->loaded], $this->skipped + $other->skipped);
	}
}
