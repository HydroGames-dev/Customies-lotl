<?php
declare(strict_types=1);

namespace customiesdevs\entities;

use pocketmine\entity\Living;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use function cos;
use function deg2rad;
use function mt_rand;
use function sin;

/**
 * An ordinary PocketMine mob base class that knows nothing about Customies: it hops in random directions and saves
 * how many hops it made. Scuttler adds Customies definitions to it with CustomiesEntityTrait, the way you would add
 * them to a class hierarchy you already have.
 */
abstract class HoppingCreature extends Living {

	public const TAG_HOPS = 'MenagerieHops';

	private int $hopCooldown = 40;
	private int $hops = 0;

	protected function initEntity(CompoundTag $nbt): void {
		parent::initEntity($nbt);
		$this->hops = $nbt->getInt(self::TAG_HOPS, 0);
	}

	public function saveNBT(): CompoundTag {
		$nbt = parent::saveNBT();
		$nbt->setInt(self::TAG_HOPS, $this->hops);
		return $nbt;
	}

	public function getHops(): int { return $this->hops; }

	/** Subclasses can stop hopping, for example while stunned. */
	public function canHop(): bool { return true; }

	protected function entityBaseTick(int $tickDiff = 1): bool {
		$hasUpdate = parent::entityBaseTick($tickDiff);
		if(!$this->isAlive() || $this->isClosed()){
			return $hasUpdate;
		}
		$this->hopCooldown -= $tickDiff;
		if($this->hopCooldown <= 0 && $this->onGround && $this->canHop()){
			$this->hopCooldown = mt_rand(30, 80);
			$yaw = (float) mt_rand(0, 359);
			$this->setRotation($yaw, 0.0);
			$this->setMotion(new Vector3(-sin(deg2rad($yaw)) * 0.2, 0.32, cos(deg2rad($yaw)) * 0.2));
			++$this->hops;
		}
		return true;
	}
}
