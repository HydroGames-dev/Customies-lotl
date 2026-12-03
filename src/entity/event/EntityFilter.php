<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity\event;

use Closure;
use customiesdevs\customies\entity\CustomiesEntityInterface;
use InvalidArgumentException;
use pocketmine\block\Water;
use pocketmine\entity\Entity;
use pocketmine\item\StringToItemParser;
use pocketmine\player\Player;
use pocketmine\world\World;
use function in_array;
use function is_float;
use function implode;
use function is_int;
use function mt_getrandmax;
use function min;
use function mt_rand;

/**
 * Ready-made filter closures, named after the behavior pack filter tests. Each returns a
 * Closure(Entity $entity, ?Entity $other): bool for EntityEvent::filter(), sensors and triggers.
 * The $subject argument picks the entity tested: "self" (default) or "other".
 */
final class EntityFilter {

	public const SUBJECT_SELF = 'self';
	public const SUBJECT_OTHER = 'other';

	private const OPERATORS = ['==', '!=', '<', '<=', '>', '>='];

	public static function allOf(Closure ...$filters): Closure {
		return static function(Entity $entity, ?Entity $other = null) use ($filters): bool {
			foreach($filters as $filter){
				if(!$filter($entity, $other)){ return false; }
			}
			return true;
		};
	}

	public static function anyOf(Closure ...$filters): Closure {
		return static function(Entity $entity, ?Entity $other = null) use ($filters): bool {
			foreach($filters as $filter){
				if($filter($entity, $other)){ return true; }
			}
			return false;
		};
	}

	public static function noneOf(Closure ...$filters): Closure {
		$any = self::anyOf(...$filters);
		return static fn(Entity $entity, ?Entity $other = null): bool => !$any($entity, $other);
	}

	/** has_component */
	public static function hasComponent(string $component, string $subject = self::SUBJECT_SELF): Closure {
		return self::subject($subject, static fn(Entity $e): bool => $e instanceof CustomiesEntityInterface && $e->hasComponent($component));
	}

	/** has_component_group (Customies addition; the game reads groups only through components) */
	public static function hasComponentGroup(string $group, string $subject = self::SUBJECT_SELF): Closure {
		return self::subject($subject, static fn(Entity $e): bool => $e instanceof CustomiesEntityInterface && $e->hasComponentGroup($group));
	}

	/** is_family */
	public static function isFamily(string $family, string $subject = self::SUBJECT_SELF): Closure {
		return self::subject($subject, static fn(Entity $e): bool => ($e instanceof CustomiesEntityInterface && $e->hasFamily($family))
			|| ($family === 'player' && $e instanceof Player));
	}

	/** int_property, float_property, bool_property and enum_property, with the filter operators. */
	public static function property(string $name, string $operator, int|float|bool|string $value, string $subject = self::SUBJECT_SELF): Closure {
		self::checkOperator($operator);
		return self::subject($subject, static function(Entity $e) use ($name, $operator, $value): bool {
			if(!$e instanceof CustomiesEntityInterface || !$e->getDefinition()->hasProperty($name)){
				return false;
			}
			return self::compare($e->getProperty($name), $operator, $value);
		});
	}

	/** is_daytime */
	public static function isDaytime(bool $value = true): Closure {
		return static function(Entity $e) use ($value): bool {
			$time = $e->getWorld()->getTimeOfDay();
			return !($time >= World::TIME_NIGHT && $time < World::TIME_SUNRISE) === $value;
		};
	}

	/** in_water */
	public static function inWater(bool $value = true, string $subject = self::SUBJECT_SELF): Closure {
		return self::subject($subject, static function(Entity $e) use ($value): bool {
			$pos = $e->getPosition();
			return ($e->getWorld()->getBlockAt($pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ()) instanceof Water) === $value;
		});
	}

	/** is_underwater */
	public static function isUnderwater(bool $value = true, string $subject = self::SUBJECT_SELF): Closure {
		return self::subject($subject, static fn(Entity $e): bool => $e->isUnderwater() === $value);
	}

	/** on_ground */
	public static function onGround(bool $value = true, string $subject = self::SUBJECT_SELF): Closure {
		return self::subject($subject, static fn(Entity $e): bool => $e->isOnGround() === $value);
	}

	/** on_fire */
	public static function onFire(bool $value = true, string $subject = self::SUBJECT_SELF): Closure {
		return self::subject($subject, static fn(Entity $e): bool => $e->isOnFire() === $value);
	}

	/** actor_health */
	public static function health(string $operator, float $value, string $subject = self::SUBJECT_SELF): Closure {
		self::checkOperator($operator);
		return self::subject($subject, static fn(Entity $e): bool => self::compare($e->getHealth(), $operator, $value));
	}

	/** distance_to_nearest_player */
	public static function distanceToNearestPlayer(string $operator, float $value): Closure {
		self::checkOperator($operator);
		return static function(Entity $e) use ($operator, $value): bool {
			$nearest = null;
			foreach($e->getWorld()->getPlayers() as $player){
				$distance = $player->getPosition()->distance($e->getPosition());
				$nearest = $nearest === null ? $distance : min($nearest, $distance);
			}
			return $nearest !== null && self::compare($nearest, $operator, $value);
		};
	}

	/** is_sneaking, for a player subject. */
	public static function isSneaking(bool $value = true, string $subject = self::SUBJECT_OTHER): Closure {
		return self::subject($subject, static fn(Entity $e): bool => $e instanceof Player && $e->isSneaking() === $value);
	}

	/** has_equipment in the main hand, for a player subject, by item identifier such as "minecraft:wheat". */
	public static function holdsItem(string $identifier, string $subject = self::SUBJECT_OTHER): Closure {
		return self::subject($subject, static function(Entity $e) use ($identifier): bool {
			if(!$e instanceof Player){ return false; }
			$parsed = StringToItemParser::getInstance()->parse($identifier);
			return $parsed !== null && $e->getInventory()->getItemInHand()->equals($parsed, false, false);
		});
	}

	/** random_chance: true with a 1 in $chance probability. */
	public static function randomChance(int $chance): Closure {
		if($chance < 1){ throw new InvalidArgumentException('random_chance needs 1 or more.'); }
		return static fn(): bool => mt_rand(1, $chance) === 1;
	}

	/** A probability from 0 to 1. */
	public static function probability(float $probability): Closure {
		return static fn(): bool => mt_rand() / mt_getrandmax() < $probability;
	}

	private static function subject(string $subject, Closure $test): Closure {
		if($subject !== self::SUBJECT_SELF && $subject !== self::SUBJECT_OTHER){
			throw new InvalidArgumentException("Filter subject must be 'self' or 'other', got '$subject'.");
		}
		return static function(Entity $entity, ?Entity $other = null) use ($subject, $test): bool {
			$target = $subject === self::SUBJECT_SELF ? $entity : $other;
			return $target !== null && $test($target);
		};
	}

	private static function checkOperator(string $operator): void {
		if(!in_array($operator, self::OPERATORS, true)){
			throw new InvalidArgumentException("Filter operator must be one of " . implode(' ', self::OPERATORS) . ", got '$operator'.");
		}
	}

	private static function compare(int|float|bool|string $actual, string $operator, int|float|bool|string $expected): bool {
		$numeric = (is_int($actual) || is_float($actual)) && (is_int($expected) || is_float($expected));
		return match($operator){
			'==' => $numeric ? $actual == $expected : $actual === $expected,
			'!=' => $numeric ? $actual != $expected : $actual !== $expected,
			'<' => $numeric && $actual < $expected,
			'<=' => $numeric && $actual <= $expected,
			'>' => $numeric && $actual > $expected,
			'>=' => $numeric && $actual >= $expected,
		};
	}
}
