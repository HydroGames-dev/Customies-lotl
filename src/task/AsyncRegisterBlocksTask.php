<?php
declare(strict_types=1);

namespace customiesdevs\customies\task;

use customiesdevs\customies\block\BlockPalette;
use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\item\CustomiesItemFactory;
use pmmp\thread\ThreadSafeArray;
use pocketmine\block\Block;
use pocketmine\data\bedrock\block\convert\BlockStateReader;
use pocketmine\data\bedrock\block\convert\BlockStateWriter;
use pocketmine\nbt\LittleEndianNbtSerializer;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\TreeRoot;
use pocketmine\scheduler\AsyncTask;
use Closure;

final class AsyncRegisterBlocksTask extends AsyncTask {

	private ThreadSafeArray $blockFuncs;
	private ThreadSafeArray $serializer;
	private ThreadSafeArray $deserializer;
	private ThreadSafeArray $networkStates;
	private ThreadSafeArray $networkMetas;
	private ThreadSafeArray $itemIds;

	/**
	 * @param Closure[] $blockFuncs Array of callbacks used for block registration
	 * @phpstan-param array<string, array{
	 *     (Closure(int): Block),
	 *     (Closure(BlockStateWriter): Block),
	 *     (Closure(Block): BlockStateReader)
	 * }> $blockFuncs Associative array where the key is the block identifier and the value is a triple of:
	 * - block creation function
	 * - serializer function
	 * - deserializer function
	 * @param list<array{string, int}> $networkStates encoded state and meta of blocks only other servers behind the
	 * proxy register
	 * @param array<string, int> $itemIds the main thread's final custom item network IDs
	 */
	public function __construct(array $blockFuncs, array $networkStates = [], array $itemIds = []) {
		$this->blockFuncs = new ThreadSafeArray();
		$this->serializer = new ThreadSafeArray();
		$this->deserializer = new ThreadSafeArray();
		foreach($blockFuncs as $identifier => [$blockFunc, $serializer, $deserializer]){
			$this->blockFuncs[$identifier] = $blockFunc;
			$this->serializer[$identifier] = $serializer;
			$this->deserializer[$identifier] = $deserializer;
		}
		$this->networkStates = new ThreadSafeArray();
		$this->networkMetas = new ThreadSafeArray();
		foreach($networkStates as [$encoded, $meta]){
			$this->networkStates[] = $encoded;
			$this->networkMetas[] = $meta;
		}
		$this->itemIds = ThreadSafeArray::fromArray($itemIds);
	}

	public static function encodeState(CompoundTag $state): string {
		return (new LittleEndianNbtSerializer())->write(new TreeRoot($state));
	}

	public static function decodeState(string $encoded): CompoundTag {
		return (new LittleEndianNbtSerializer())->read($encoded)->mustGetCompoundTag();
	}

	public function onRun(): void {
		foreach($this->blockFuncs as $identifier => $blockFunc){
			CustomiesBlockFactory::getInstance()->registerBlock(
				$blockFunc,
				(string) $identifier,
				serializer: $this->serializer[$identifier],
				deserializer: $this->deserializer[$identifier]
			);
		}
		// Same insertion order as the main thread: local blocks first, then those of other servers.
		$states = [];
		foreach($this->networkStates as $i => $encoded){ $states[] = [self::decodeState((string) $encoded), (int) $this->networkMetas[$i]]; }
		if($states !== []){ BlockPalette::getInstance()->insertStates($states); }
		$itemIds = [];
		foreach($this->itemIds as $identifier => $id){ $itemIds[(string) $identifier] = (int) $id; }
		if($itemIds !== []){ CustomiesItemFactory::getInstance()->planNetworkIds($itemIds); }
	}
}
