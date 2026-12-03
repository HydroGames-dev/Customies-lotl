<?php
declare(strict_types=1);

namespace customiesdevs\entities;

use pocketmine\math\Vector3;
use pocketmine\player\Player;
use function cos;
use function deg2rad;
use function max;
use function mt_rand;
use function sin;

/**
 * Minimal movement for the example mobs. Customies adds no AI, so each mob moves itself from entityBaseTick():
 * wander() walks in a random direction now and then, hunt() chases the nearest survival player and calls
 * meleeAttack(), which uses minecraft:attack. Speeds come from the movement attribute that minecraft:movement sets,
 * so a component group that changes minecraft:movement changes how fast the mob moves.
 *
 * @phpstan-require-extends \pocketmine\entity\Living
 * @phpstan-require-implements \customiesdevs\customies\entity\CustomiesEntityInterface
 */
trait MobBehaviour {

	private int $wanderCooldown = 40;
	private int $walkTicks = 0;
	private float $walkYaw = 0.0;
	private int $strikeCooldown = 0;

	/** Walks for one to two seconds in a random direction every few seconds. $restless shortens the pauses. */
	protected function wander(int $tickDiff, bool $restless = false): void {
		$speed = $this->getMovementSpeed() * 0.5;
		if($speed <= 0.0){
			$this->walkTicks = 0;
			return;
		}
		if($this->walkTicks > 0){
			$this->walkTicks -= $tickDiff;
			if($this->onGround){
				$yaw = deg2rad($this->walkYaw);
				$this->setMotion(new Vector3(-sin($yaw) * $speed, $this->motion->y, cos($yaw) * $speed));
			}
			return;
		}
		$this->wanderCooldown -= $tickDiff;
		if($this->wanderCooldown <= 0){
			$this->wanderCooldown = $restless ? mt_rand(5, 20) : mt_rand(60, 160);
			$this->walkTicks = mt_rand(20, 40);
			$this->walkYaw = (float) mt_rand(0, 359);
			$this->setRotation($this->walkYaw, 0.0);
		}
	}

	/**
	 * Moves toward the nearest survival player within $range and strikes once a second when close.
	 * Returns the player that was hit, or null.
	 */
	protected function hunt(int $tickDiff, float $range, bool $flying = false): ?Player {
		$this->strikeCooldown = max(0, $this->strikeCooldown - $tickDiff);
		$target = $this->nearestPrey($range);
		if($target === null){
			return null;
		}
		$this->lookAt($target->getEyePos());
		$delta = $target->getPosition()->subtractVector($this->location);
		if($delta->lengthSquared() > 1.6 ** 2){
			$speed = $this->getMovementSpeed() * 0.6;
			$direction = $delta->normalize();
			$this->setMotion(new Vector3($direction->x * $speed, $flying ? $direction->y * $speed : $this->motion->y, $direction->z * $speed));
			return null;
		}
		if($this->strikeCooldown > 0){
			return null;
		}
		$this->strikeCooldown = 20;
		return $this->meleeAttack($target) ? $target : null;
	}

	private function nearestPrey(float $range): ?Player {
		$nearest = null;
		$best = $range ** 2;
		foreach($this->getWorld()->getPlayers() as $player){
			if(!$player->isAlive() || !$player->hasFiniteResources()){
				continue;
			}
			$distance = $player->getPosition()->distanceSquared($this->location);
			if($distance <= $best){
				$best = $distance;
				$nearest = $player;
			}
		}
		return $nearest;
	}
}
