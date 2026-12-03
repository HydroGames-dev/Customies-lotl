<?php
declare(strict_types=1);

namespace customiesdevs\customies\network;

use Closure;
use OverflowException;
use function array_unique;
use function array_values;
use function hash;
use function hexdec;
use function sort;

/**
 * Chooses the network IDs clients use for custom items and block items.
 *
 * An ID depends only on the identifier: its FNV-1a hash picks a slot between MIN and MAX, above every vanilla item ID,
 * and a taken slot moves to the next free one. PocketMine's internal type IDs, which Customies used before, depend on
 * plugin load order and on every other plugin that adds items or blocks.
 *
 * Proxies such as WaterdogPE give the client only the first server's item registry, so every server behind one proxy
 * must use the same IDs. plan() assigns IDs to a whole set of identifiers in sorted order: two servers with the same
 * custom content get the same IDs, even where two identifiers hash to the same slot.
 */
final class ItemNetworkIds {

	/** Vanilla item IDs on 26.60 lie between -1251 and 887; this range leaves room for decades of new items. */
	public const MIN = 8192;
	/** Item registry IDs are signed 16-bit on the wire. */
	public const MAX = 32767;

	private function __construct() {}

	/** The slot $identifier takes when it is free. */
	public static function preferred(string $identifier): int {
		return self::MIN + (int) (hexdec(hash('fnv1a32', $identifier)) % (self::MAX - self::MIN + 1));
	}

	/**
	 * The first free ID from $start, wrapping inside the custom range.
	 * @param Closure(int): bool $taken
	 */
	public static function next(int $start, Closure $taken): int {
		$span = self::MAX - self::MIN + 1;
		for($i = 0; $i < $span; ++$i){
			$id = self::MIN + (($start - self::MIN + $i) % $span);
			if(!$taken($id)){ return $id; }
		}
		throw new OverflowException('No free custom item network ID is left between ' . self::MIN . ' and ' . self::MAX);
	}

	/**
	 * Assigns IDs to $identifiers in sorted order, never using an ID for which $reserved returns true. The same
	 * identifiers and reservations give the same plan on every server.
	 * @param list<string> $identifiers
	 * @param Closure(int): bool $reserved
	 * @return array<string, int>
	 */
	public static function plan(array $identifiers, Closure $reserved): array {
		$identifiers = array_values(array_unique($identifiers));
		sort($identifiers, SORT_STRING);
		$plan = [];
		$used = [];
		foreach($identifiers as $identifier){
			$id = self::next(self::preferred($identifier), static fn(int $id): bool => isset($used[$id]) || $reserved($id));
			$used[$id] = true;
			$plan[$identifier] = $id;
		}
		return $plan;
	}
}
