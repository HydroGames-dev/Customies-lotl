<?php
declare(strict_types=1);
// Hashed block network IDs (Axolotl 5.52.0 `network.block-network-ids-are-hashes`).
// The client computes FNV-1a 32-bit hashes for every state, custom blocks included, so the server must use the same IDs.
$root = $argv[1] ?? getenv('AXOLOTL_ROOT');
if(!$root || !is_file($root . '/vendor/autoload.php')){ fwrite(STDERR, "Usage: php tests/hashed-ids.php /path/to/axolotl-checkout-with-vendor\n"); exit(1); }
require $root . '/vendor/autoload.php';
spl_autoload_register(static function(string $class): void {
	$prefix = 'customiesdevs\\customies\\';
	if(str_starts_with($class, $prefix)){ require __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php'; }
});
function check(bool $ok, string $message): void { if(!$ok){ throw new RuntimeException($message); } }

use customiesdevs\customies\block\BlockPalette;
use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\block\TraitBlock;
use customiesdevs\customies\block\traits\ConnectionTrait;
use customiesdevs\customies\network\RuntimeCompatibility;
use pocketmine\block\{BlockBreakInfo, BlockIdentifier, BlockTypeIds, BlockTypeInfo, VanillaBlocks};
use pocketmine\data\bedrock\block\BlockStateData;
use pocketmine\nbt\LittleEndianNbtSerializer;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\TreeRoot;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\utils\Binary;

if(!method_exists(pocketmine\network\mcpe\convert\BlockStateDictionary::class, 'useBlockNetworkIdsHashes')){
	echo "SKIP: host has no hashed block network ID support (added in Axolotl 5.52.0)\n";
	exit(0);
}

/** Independent of the host: what the client computes for a state. */
function clientHash(string $name, CompoundTag $states): int {
	if($name === 'minecraft:unknown'){ return -2; }
	$sorted = $states->getValue();
	ksort($sorted, SORT_STRING);
	$statesTag = CompoundTag::create();
	foreach($sorted as $key => $value){ $statesTag->setTag((string) $key, $value); }
	$nbt = CompoundTag::create()->setString(BlockStateData::TAG_NAME, $name)->setTag(BlockStateData::TAG_STATES, $statesTag);
	return Binary::readInt(hash('fnv1a32', (new LittleEndianNbtSerializer())->write(new TreeRoot($nbt)), true));
}

// Equivalent of the server's startup: Server::__construct() installs a hashed TypeConverter before plugins load.
TypeConverter::setInstance(new TypeConverter(true));
$translator = TypeConverter::getInstance()->getBlockTranslator();
check(BlockPalette::usesHashedNetworkIds(), 'fixture must run in hashed mode');

$vanilla = VanillaBlocks::getAll();
$before = [];
foreach($vanilla as $block){ $before[$block->getStateId()] = $translator->internalIdToNetworkId($block->getStateId()); }

final class HashedConnectionBlock extends TraitBlock {
	public function __construct(){
		static $id = null;
		$this->addTrait(ConnectionTrait::cardinal());
		parent::__construct(new BlockIdentifier($id ??= BlockTypeIds::newId()), 'Hashed connection', new BlockTypeInfo(BlockBreakInfo::instant()));
	}
}
final class HashedPlainBlock extends pocketmine\block\Opaque {
	public function __construct(){
		static $id = null;
		parent::__construct(new BlockIdentifier($id ??= BlockTypeIds::newId()), 'Hashed plain', new BlockTypeInfo(BlockBreakInfo::instant()));
	}
}
$factory = CustomiesBlockFactory::getInstance();
$factory->registerBlock(static fn() => new HashedConnectionBlock(), 'hashtest:connections');
$factory->registerBlock(static fn() => new HashedPlainBlock(), 'hashtest:plain');

// Vanilla IDs never shift in hashed mode, and caches stay valid.
$dictionary = $translator->getBlockStateDictionary();
foreach($vanilla as $block){
	$id = $translator->internalIdToNetworkId($block->getStateId());
	check($id === $before[$block->getStateId()], 'hashed vanilla IDs must not change when custom blocks are added: ' . $block->getName());
	$data = $translator->internalIdToNetworkStateData($block->getStateId());
	$statesTag = CompoundTag::create();
	foreach($data->getStates() as $name => $tag){ $statesTag->setTag($name, $tag); }
	check($id === clientHash($data->getName(), $statesTag), 'vanilla IDs must be client hashes: ' . $block->getName());
}
$infoUpdate = BlockStateData::current(pocketmine\data\bedrock\block\BlockTypeNames::INFO_UPDATE, []);
check((new ReflectionProperty($translator, 'fallbackStateId'))->getValue($translator) === clientHash($infoUpdate->getName(), CompoundTag::create()), 'fallback state must be the info_update hash');

// Every custom state uses the client's hash, is the dictionary key, and round-trips.
$custom = BlockPalette::getInstance()->getCustomStates();
check(count($custom) === 17, 'connection block registers 16 states and the plain block one');
$states = BlockPalette::getInstance()->getStates();
check($states === $dictionary->getStates(), 'palette and dictionary must hold the same keyed states');
foreach($custom as $entry){
	$data = $entry->generateStateData();
	$statesTag = CompoundTag::create();
	foreach($data->getStates() as $name => $tag){ $statesTag->setTag($name, $tag); }
	$expected = clientHash($data->getName(), $statesTag);
	check(isset($states[$expected]) && $states[$expected] === $entry, "custom state {$data->getName()} must be keyed by its client hash");
	check($dictionary->lookupStateIdFromData($data) === $expected, 'custom state lookup must return the hash');
	check($dictionary->generateDataFromStateId($expected)?->equals($data) === true, 'custom state data must round-trip from the hash');
}
$block = $factory->get('hashtest:connections');
$block->getState(ConnectionTrait::NORTH)->setCurrentValue(true);
$block->getState(ConnectionTrait::EAST)->setCurrentValue(true);
$networkId = $translator->internalIdToNetworkId($block->getStateId());
$data = $translator->internalIdToNetworkStateData($block->getStateId());
$statesTag = CompoundTag::create();
foreach($data->getStates() as $name => $tag){ $statesTag->setTag($name, $tag); }
check($networkId === clientHash('hashtest:connections', $statesTag), 'world blocks must translate to the client hash');
check($data->getStates()[ConnectionTrait::NORTH]->getValue() === 1 && $data->getStates()[ConnectionTrait::WEST]->getValue() === 0, 'translated state keeps its values');
check($translator->internalIdToNetworkId($factory->get('hashtest:plain')->getStateId()) === clientHash('hashtest:plain', CompoundTag::create()), 'stateless custom block uses the hash of empty states');

// A duplicate state is a collision: reported, and the palette is left unchanged.
$count = count($dictionary->getStates());
try {
	BlockPalette::getInstance()->insertState(CompoundTag::create()->setString(BlockStateData::TAG_NAME, 'hashtest:plain')->setTag(BlockStateData::TAG_STATES, CompoundTag::create()));
	throw new LogicException('accepted a colliding state');
} catch(RuntimeException $e){
	check(str_contains($e->getMessage(), 'network ID hash') && substr_count($e->getMessage(), 'hashtest:plain[]') === 2, 'collision message must name the hash and both states readably: ' . $e->getMessage());
}
check(count($dictionary->getStates()) === $count && count(BlockPalette::getInstance()->getCustomStates()) === 17, 'a collision must not modify the palette');
check(RuntimeCompatibility::describe()['block_network_ids'] === 'hashed', 'diagnostics must report hashed network IDs');

// Recipes that use custom block items convert to network IDs in hashed mode.
pocketmine\timings\Timings::init();
$recipes = new customiesdevs\customies\recipe\CustomiesRecipes(new pocketmine\crafting\CraftingManager());
$recipes->shaped(['C'], ['C' => 'hashtest:connections'], 'hashtest:plain');
$recipes->shapeless(['hashtest:plain'], 'hashtest:connections', 'hashtest:table');
$packet = pocketmine\network\mcpe\cache\CraftingDataCache::getInstance()->getCache($recipes->getCraftingManager());
$descriptor = $packet->shapedRecipes[0]->getInput()[0][0]->getDescriptor();
check($descriptor instanceof pocketmine\network\mcpe\protocol\types\recipe\StringIdMetaItemDescriptor && $descriptor->getId() === 'hashtest:connections', 'custom block ingredients must convert in hashed mode');
check(customiesdevs\customies\recipe\RecipeListener::withTableTags($packet, $recipes)->shapelessRecipes[0]->getBlockName() === 'hashtest:table', 'custom table tags in hashed mode');
echo "PASS: hashed block network IDs: 17 custom states use client FNV-1a hashes, vanilla IDs unchanged, collisions rejected atomically, recipes convert.\n";
