<?php
declare(strict_types=1);
namespace customiesdevs\entitytest;

use customiesdevs\customies\entity\CustomiesEntity;
use pocketmine\entity\EntitySizeInfo;

final class ProbeDisplay extends CustomiesEntity {
	public static function getNetworkTypeId(): string { return 'probe:display'; }
	protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(0.5, 0.5); }
	protected function getInitialDragMultiplier(): float { return 0.0; }
	protected function getInitialGravity(): float { return 0.08; }
}
