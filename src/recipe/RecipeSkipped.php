<?php
declare(strict_types=1);

namespace customiesdevs\customies\recipe;

/**
 * @internal A recipe that is valid Bedrock data but cannot be registered on this server.
 */
final class RecipeSkipped extends \RuntimeException {}
