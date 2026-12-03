<?php
declare(strict_types=1);

namespace customiesdevs\customies\block;

use Closure;
use customiesdevs\customies\block\component\BlockComponents;
use customiesdevs\customies\block\component\BlockTagsComponent;
use customiesdevs\customies\block\permutations\BlockPermutation;
use customiesdevs\customies\block\permutations\BlockPermutations;
use customiesdevs\customies\block\permutations\Permutations;
use customiesdevs\customies\block\traits\BlockTraits;
use customiesdevs\customies\item\CreativeInventoryInfo;
use customiesdevs\customies\item\CustomiesItemFactory;
use customiesdevs\customies\network\BlockPaletteBuilder;
use customiesdevs\customies\task\AsyncRegisterBlocksTask;
use customiesdevs\customies\util\NBT;
use customiesdevs\customies\util\RegistrationGuard;
use InvalidArgumentException;
use pocketmine\block\Block;
use pocketmine\block\RuntimeBlockStateRegistry;
use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\data\bedrock\block\convert\BlockStateReader;
use pocketmine\data\bedrock\block\convert\BlockStateWriter;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\network\mcpe\protocol\types\BlockPaletteEntry;
use pocketmine\network\mcpe\protocol\types\CacheableNbt;
use pocketmine\Server;
use pocketmine\utils\SingletonTrait;
use pocketmine\world\format\io\GlobalBlockStateHandlers;
use RuntimeException;
use function array_map;
use function array_reverse;

final class CustomiesBlockFactory {
	use SingletonTrait;

	/**
	 * @var Closure[]
	 * @phpstan-var array<string, array{(Closure(): Block), (Closure(BlockStateWriter): Block), (Closure(Block): BlockStateReader)}>
	 */
	private array $blockFuncs = [];
	/** @var array<string, BlockPaletteEntry> Definitions without vanilla_block_data, in registration order */
	private array $definitions = [];
	/** @var list<BlockPaletteEntry>|null Definitions as sent, rebuilt when a block registers */
	private ?array $blockPaletteEntries = null;
	/** @var array<string, list<CompoundTag>> Blocks other servers behind the proxy register: their palette states */
	private array $networkOnly = [];
	/** @var array<string, Block> Map of block identifiers to block instances */
	private array $customBlocks = [];
	private bool $workerHookAdded = false;

	/**
	 * Adds a worker initialize hook to the async pool to sync the BlockFactory for every thread worker that is created.
	 * It is especially important for the workers that deal with chunk encoding, as using the wrong runtime ID mappings
	 * can result in massive issues with almost every block showing as the wrong thing and causing lag to clients.
	 */
	public function addWorkerInitHook(): void {
		if($this->workerHookAdded){ return; }
		$server = Server::getInstance();
		$blocks = $this->blockFuncs;
		// Workers also need the states of blocks only other servers register (offset IDs depend on them) and the
		// final item network IDs.
		$networkStates = [];
		foreach($this->networkOnly as $states){
			foreach($states as $meta => $state){ $networkStates[] = [AsyncRegisterBlocksTask::encodeState($state), $meta]; }
		}
		$itemIds = [];
		foreach(CustomiesItemFactory::getInstance()->getItemTableEntries() as $entry){ $itemIds[$entry->getStringId()] = $entry->getNumericId(); }
		$server->getAsyncPool()->addWorkerStartHook(static function (int $worker) use ($server, $blocks, $networkStates, $itemIds): void {
			$server->getAsyncPool()->submitTaskToWorker(new AsyncRegisterBlocksTask($blocks, $networkStates, $itemIds), $worker);
		});
		$this->workerHookAdded = true;
	}

	/**
	 * Get a custom block from its identifier. An exception will be thrown if the block is not registered.
	 * @param string $identifier Unique block identifier (e.g. "namespace:block_name")
	 * @return Block A clone of the registered block.
	 * @throws InvalidArgumentException If the block is not registered
	 */
	public function get(string $identifier): Block {
		if(!isset($this->customBlocks[$identifier])){
			throw new InvalidArgumentException("Custom block $identifier is not registered");
		}
		return clone $this->customBlocks[$identifier];
	}

	/**
	 * Returns all the block palette entries that need to be sent to the client, in the client's palette order.
	 *
	 * Each carries vanilla_block_data.block_id 10000 + its position in that order, so servers with the same blocks
	 * send the same StartGame definitions whatever order they registered in; proxies such as WaterdogPE forward only
	 * the first server's.
	 * @return BlockPaletteEntry[]
	 */
	public function getBlockPaletteEntries(): array {
		if($this->blockPaletteEntries === null){
			$entries = [];
			foreach(BlockPaletteBuilder::sortNames(array_keys($this->definitions)) as $position => $name){
				$root = clone $this->definitions[$name]->getStates()->getRoot();
				$root->setTag("vanilla_block_data", CompoundTag::create()->setInt("block_id", 10000 + $position));
				$entries[] = new BlockPaletteEntry($name, new CacheableNbt($root));
			}
			$this->blockPaletteEntries = $entries;
		}
		return $this->blockPaletteEntries;
	}

	/** Whether $identifier is only sent to clients for another server behind the proxy. */
	public function isNetworkOnly(string $identifier): bool {
		return isset($this->networkOnly[$identifier]);
	}

	/**
	 * The definition of a locally registered block as other servers need it: its palette entry without
	 * vanilla_block_data and its states in palette order. @internal
	 * @return array{CompoundTag, list<CompoundTag>}|null
	 */
	public function getNetworkDefinition(string $identifier): ?array {
		if(!isset($this->definitions[$identifier]) || isset($this->networkOnly[$identifier])){ return null; }
		$states = [];
		foreach(BlockPalette::getInstance()->getCustomStates() as $state){
			if($state->getStateName() !== $identifier){ continue; }
			$properties = CompoundTag::create();
			foreach($state->generateStateData()->getStates() as $name => $value){ $properties->setTag($name, $value); }
			$states[] = CompoundTag::create()->setString(BlockStateData::TAG_NAME, $identifier)->setTag(BlockStateData::TAG_STATES, $properties);
		}
		return [clone $this->definitions[$identifier]->getStates()->getRoot(), $states];
	}

	/**
	 * Adds the client definition of a block another server behind the proxy registers: its palette entry and its
	 * states, which also move vanilla blocks' offset network IDs. Worlds here never contain it. @internal
	 * @param list<CompoundTag> $states {name, states} compounds in that server's palette order
	 */
	public function registerNetworkBlock(string $identifier, CompoundTag $definition, array $states): void {
		RegistrationGuard::validateIdentifier($identifier);
		if(isset($this->definitions[$identifier])){ throw new InvalidArgumentException("Block already registered: " . $identifier); }
		if($states === []){ throw new InvalidArgumentException("Block $identifier needs at least one state"); }
		$paletteStates = [];
		foreach(array_values($states) as $meta => $state){
			if($state->getString(BlockStateData::TAG_NAME, '') !== $identifier || $state->getCompoundTag(BlockStateData::TAG_STATES) === null){
				throw new InvalidArgumentException("Block $identifier has a state for another block or without states");
			}
			$paletteStates[] = [$state, $meta];
		}
		BlockPalette::getInstance()->insertStates($paletteStates);
		$definition = clone $definition;
		$definition->removeTag("vanilla_block_data");
		$this->definitions[$identifier] = new BlockPaletteEntry($identifier, new CacheableNbt($definition));
		$this->blockPaletteEntries = null;
		$this->networkOnly[$identifier] = array_values($states);
	}

	/**
	 * Register a block to the BlockFactory and all the required mappings. A custom stateReader and stateWriter can be
	 * provided to allow for custom block state serialization.
	 * @param Closure $blockFunc A closure that returns a new instance of the block to register.
	 * @param string $identifier The unique identifier for the block (e.g. "namespace:block_name").
	 * @param CreativeInventoryInfo $creativeInfo Creative inventory information for the block. Default set to `Construction` Category.
	 * @param (Closure(Block): BlockStateWriter)|null $serializer Optional closure that takes a BlockStateWriter and returns it after writing the block state.
	 * @param (Closure(BlockStateReader): Block)|null $deserializer Optional closure that takes a BlockStateReader and returns a new instance of the block after reading the state.
	 */
	public function registerBlock(
		Closure $blockFunc,
		string $identifier,
		CreativeInventoryInfo $creativeInfo = new CreativeInventoryInfo(CreativeInventoryInfo::CATEGORY_CONSTRUCTION),
		?Closure $serializer = null,
		?Closure $deserializer = null
	): void {
		RegistrationGuard::assertOpen($identifier);
		RegistrationGuard::validateIdentifier($identifier);
		if(isset($this->customBlocks[$identifier])){
			throw new InvalidArgumentException("Block already registered: " . $identifier);
		}
		$block = $blockFunc();
		if(!$block instanceof Block){
			throw new InvalidArgumentException("Class returned from closure is not a Block");
		}

		if($block instanceof BlockTraits){ $block->initializeTraits(); }
		if(isset($this->definitions[$identifier])){ throw new InvalidArgumentException("Block already registered: " . $identifier); }
		CustomiesItemFactory::getInstance()->assertCanRegister($identifier);

		$nbtTag = CompoundTag::create();
		$componentsTag = CompoundTag::create();
		$blockTags = [];

		// Adds Components to Block
		if($block instanceof BlockComponents){
			foreach($block->getComponents() as $component){
				// Add BlockTags to array
				if($component instanceof BlockTagsComponent){
					$blockTags = $component->getValue();
					continue;
				}
				$tag = NBT::getTagType($component->getValue()) ?? throw new RuntimeException("Failed to get tag type for component: " . $component->getName());
				$componentsTag->setTag($component->getName(), $tag);
			}
		}
		if($block instanceof BlockTraits){
			$block->initializeTraits();
			$traits = [];
			foreach($block->getTraits() as $trait){
				$traits[] = $trait->toNBT();
			}
			if($traits !== []){
				$nbtTag->setTag("traits", new ListTag($traits));
			}
		}
		// Creative NBT
		// Configures the block behavior in inventory and menu category
		// category - The creative inventory or recipe book tab that the block is placed into. Default to none
		// group - the expandable group that the block is a part of. Must be a namespace and can use vanilla ones
		// is_hidden_in_commands - Is the block hidden from use in commands
		$nbtTag->setTag("menu_category", 
			CompoundTag::create()
				->setString("category", $creativeInfo->getCategory())
				->setString("group", $creativeInfo->getGroup())
				->setByte("is_hidden_in_commands", 0)
		);
		// Adds States/Permutation to Block
		if($block instanceof BlockPermutations){
			$blockNames = $blockValues = $blockProperties = [];
			if($block instanceof BlockTraits){
				$block->initializeTraits();
			}
			foreach($block->getStates() as $state){
				$blockNames[] = $state->getName();
				$blockValues[] = $state->getValues();
				$blockProperties[] = NBT::getTagType($state->getValue());
			}
			$nbtTag->setTag("permutations", new ListTag(array_map(
				static fn(BlockPermutation $p) => NBT::getTagType($p->toArray()),
				$block->getPermutations()
			)));
			$nbtTag->setTag("properties", new ListTag(array_reverse($blockProperties)));
			$paletteStates = [];
			foreach(Permutations::getCartesianProduct($blockValues) as $meta => $stateValues){
				$stateTag = CompoundTag::create();
				// We need to insert states for every possible permutation to allow for all blocks to be used and to
				// keep in sync with the client's block palette.
				foreach($stateValues as $i => $value){
					$stateTag->setTag($blockNames[$i], NBT::getTagType($value));
				}
				$paletteStates[] = [
					CompoundTag::create()
						->setString(BlockStateData::TAG_NAME, $identifier)
						->setTag(BlockStateData::TAG_STATES, $stateTag),
					$meta
				];
			}
			$serializer ??= static function (BlockPermutations $b) use ($identifier): BlockStateWriter {
				assert($b instanceof BlockPermutations);
				$writer = BlockStateWriter::create($identifier);
				$b->serializeState($writer);
				return $writer;
			};
			$deserializer ??= static function (BlockStateReader $in) use ($identifier): BlockPermutations {
				$b = CustomiesBlockFactory::getInstance()->get($identifier);
				assert($b instanceof BlockPermutations);
				$b->deserializeState($in);
				return $b;
			};
		}else{
			// If a block does not contain any permutations we can just insert the one state.
			$paletteStates = [[
				CompoundTag::create()
					->setString(BlockStateData::TAG_NAME, $identifier)
					->setTag(BlockStateData::TAG_STATES, CompoundTag::create()),
				0
			]];
			$serializer ??= static fn(Block $b) => new BlockStateWriter($identifier);
			$deserializer ??= static fn(BlockStateReader $in) => clone $block;
		}
		// The 'minecraft:on_player_placing' component is required for the client to predict block placement, making
		// it a smoother experience for the end-user.
		$componentsTag->setTag("minecraft:on_player_placing", CompoundTag::create());
		$nbtTag->setTag("blockTags", new ListTag(array_map(static fn(string $tag) => new StringTag($tag), array_values($blockTags))));
		$nbtTag->setTag("components", $componentsTag);
		$nbtTag->setInt("molangVersion", 13);
		// Build and validate the full definition before publishing it to global registries.
		RuntimeBlockStateRegistry::getInstance()->register($block);
		CustomiesItemFactory::getInstance()->registerBlockItem($identifier, $block);
		$this->customBlocks[$identifier] = $block;
		BlockPalette::getInstance()->insertStates($paletteStates);
		GlobalBlockStateHandlers::getSerializer()->map($block, $serializer);
		GlobalBlockStateHandlers::getDeserializer()->map($identifier, $deserializer);
		// Registers the block to creative inventory
		CreativeInventoryInfo::registerCreativeInfo($block, $creativeInfo);
		$this->definitions[$identifier] = new BlockPaletteEntry($identifier, new CacheableNbt($nbtTag));
		$this->blockPaletteEntries = null;
		$this->blockFuncs[$identifier] = [$blockFunc, $serializer, $deserializer];
	}
}
