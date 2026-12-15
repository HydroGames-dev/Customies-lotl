<?php
declare(strict_types=1);

/*
 * Plugins use the rotation helper traits; Customies itself does not. These classes use each trait so that
 * PHPStan analyses them (phpstan.neon.dist). Nothing loads this file at runtime.
 */

namespace customiesdevs\customies\phpstan;

use customiesdevs\customies\block\permutations\BlockPermutations;
use customiesdevs\customies\block\permutations\states\BlockFaceRotationTrait;
use customiesdevs\customies\block\permutations\states\CardinalDirectionRotationTrait;
use customiesdevs\customies\block\permutations\states\FacingDirectionRotationTrait;
use customiesdevs\customies\block\permutations\states\LogRotationTrait;
use pocketmine\block\Block;

final class BlockFaceRotationBlock extends Block implements BlockPermutations {
	use BlockFaceRotationTrait;
}

final class CardinalDirectionRotationBlock extends Block implements BlockPermutations {
	use CardinalDirectionRotationTrait;
}

final class FacingDirectionRotationBlock extends Block implements BlockPermutations {
	use FacingDirectionRotationTrait;
}

final class LogRotationBlock extends Block implements BlockPermutations {
	use LogRotationTrait;
}
