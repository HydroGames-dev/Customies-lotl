<?php
declare(strict_types=1);
namespace customiesdevs\entitytest;

use customiesdevs\customies\entity\CustomiesLiving;
use pocketmine\entity\EntitySizeInfo;

final class ProbeMob extends CustomiesLiving {
	public static function getNetworkTypeId(): string { return 'probe:mob'; }
	protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(1.0, 1.0); }
	public function getName(): string { return 'Probe mob'; }
}
