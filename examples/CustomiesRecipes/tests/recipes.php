<?php
declare(strict_types=1);
// Registers the whole Moonstone Workshop against the host's vanilla recipes and checks every recipe the way the
// server uses it. Usage: php tests/recipes.php /path/to/axolotl-checkout-with-vendor
$axolotl = $argv[1] ?? getenv('AXOLOTL_ROOT');
if(!$axolotl || !is_file($axolotl . '/vendor/autoload.php')){ fwrite(STDERR, "Usage: php tests/recipes.php /path/to/axolotl-checkout\n"); exit(1); }
require $axolotl . '/vendor/autoload.php';
$example = dirname(__DIR__);
$repository = dirname($example, 2);
spl_autoload_register(static function(string $class) use ($repository, $example): void {
	foreach(['customiesdevs\\customies\\' => $repository . '/src/', 'customiesdevs\\recipes\\' => $example . '/src/'] as $prefix => $base){
		if(str_starts_with($class, $prefix)){ require $base . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php'; return; }
	}
});
function check(bool $condition, string $message): void { if(!$condition){ throw new RuntimeException($message); } }

use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\item\CustomiesItemFactory;
use customiesdevs\customies\item\ItemComponents;
use customiesdevs\customies\recipe\CustomiesRecipes;
use customiesdevs\customies\recipe\RecipeItem;
use customiesdevs\customies\recipe\RecipeListener;
use customiesdevs\recipes\RecipeBook;
use customiesdevs\recipes\RecipesPlugin;
use customiesdevs\recipes\Workshop;
use customiesdevs\recipes\WorkshopBlock;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\block\Block;
use pocketmine\block\inventory\CraftingTableInventory;
use pocketmine\block\utils\DyeColor;
use pocketmine\block\VanillaBlocks;
use pocketmine\crafting\CraftingManager;
use pocketmine\crafting\CraftingManagerFromDataHelper;
use pocketmine\crafting\CraftingRecipe;
use pocketmine\crafting\FurnaceType;
use pocketmine\crafting\ShapelessRecipe;
use pocketmine\crafting\ShapelessRecipeType;
use pocketmine\data\bedrock\BedrockDataFiles;
use pocketmine\data\bedrock\ItemTagToIdMap;
use pocketmine\event\inventory\CraftItemEvent;
use pocketmine\event\server\DataPacketSendEvent;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\inventory\Inventory;
use pocketmine\inventory\PlayerInventory;
use pocketmine\lang\Translatable;
use pocketmine\inventory\transaction\CraftingTransaction;
use pocketmine\item\Item;
use pocketmine\item\PotionType;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\cache\CraftingDataCache;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\protocol\CraftingDataPacket;
use pocketmine\network\mcpe\protocol\types\recipe\ShapedRecipe as NetShapedRecipe;
use pocketmine\network\mcpe\protocol\types\recipe\ShapelessRecipe as NetShapelessRecipe;
use pocketmine\player\Player;
use pocketmine\world\Position;
use pocketmine\world\World;

/** A world with only the blocks the test places; enough for RecipeListener to read the table at a window. */
final class WorkshopTestWorld extends World {
	/** @var array<string, Block> */
	private array $blocks = [];
	public function __construct() {}
	public function isLoaded(): bool { return true; }
	public function getBlock(Vector3 $pos, bool $cached = true, bool $addToCache = true): Block {
		$block = clone ($this->blocks[$pos->getFloorX() . ':' . $pos->getFloorY() . ':' . $pos->getFloorZ()] ?? VanillaBlocks::AIR());
		$block->position($this, $pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ());
		return $block;
	}
	public function place(Vector3 $pos, Block $block): Position {
		$this->blocks[$pos->getFloorX() . ':' . $pos->getFloorY() . ':' . $pos->getFloorZ()] = clone $block;
		return Position::fromObject($pos, $this);
	}
}
/** A player whose open window the test sets, with an inventory and a message log. */
final class WorkshopTestPlayer extends Player {
	public ?Inventory $window = null;
	/** @var list<string> */
	public array $messages = [];
	private ?PlayerInventory $testInventory = null;
	public function __construct() {}
	public function __destruct() {}
	public function getCurrentWindow(): ?Inventory { return $this->window; }
	public function getInventory(): PlayerInventory { return $this->testInventory ??= new PlayerInventory($this); }
	public function sendMessage(Translatable|string $message): void { $this->messages[] = (string) $message; }
}

pocketmine\timings\Timings::init(); // The host cache records a timing; servers initialize timings at startup.

// ---- Content: every item and block registers, has lore, and has textures in the resource pack.
Workshop::registerContent();
$pack = $example . '/resource_pack';
$itemAtlas = json_decode((string) file_get_contents($pack . '/textures/item_texture.json'), true, 512, JSON_THROW_ON_ERROR)['texture_data'];
$terrainAtlas = json_decode((string) file_get_contents($pack . '/textures/terrain_texture.json'), true, 512, JSON_THROW_ON_ERROR)['texture_data'];
foreach(Workshop::identifiers() as $identifier){
	$item = RecipeItem::get($identifier);
	check(count($item->getLore()) >= 2, "$identifier needs lore explaining what it demonstrates");
	check(Item::nbtDeserialize($item->nbtSerialize())->getLore() === $item->getLore(), "$identifier lore must survive saving");
	if($item instanceof ItemComponents){
		$icon = $item->getComponent('minecraft:icon')?->getValue()['textures']['default'] ?? null;
		check(is_string($icon) && isset($itemAtlas[$icon]) && is_file($pack . '/' . $itemAtlas[$icon]['textures'] . '.png'), "$identifier icon texture must be in the pack");
	}else{
		$block = CustomiesBlockFactory::getInstance()->get($identifier);
		check($block instanceof WorkshopBlock, "$identifier must be a workshop block");
		foreach($block->getComponent('minecraft:material_instances')->getValue()['materials'] as $face => $material){
			check(isset($terrainAtlas[$material['texture']]) && is_file($pack . '/' . $terrainAtlas[$material['texture']]['textures'] . '.png'), "$identifier $face texture must be in the pack");
		}
	}
}
check(count(Workshop::identifiers()) === 20, 'the workshop has 16 items and 4 blocks');
check(ItemTagToIdMap::getInstance()->tagContainsId('minecraft:planks', 'recipes:driftwood_plank'), 'the driftwood tag reaches the server tag map');
$manifest = json_decode((string) file_get_contents($pack . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
check($manifest['header']['uuid'] !== $manifest['modules'][0]['uuid'], 'the pack header and module need different UUIDs');

// ---- Registration against the host's real vanilla recipes.
$manager = CraftingManagerFromDataHelper::make(BedrockDataFiles::RECIPES);
$before = [
	'crafting' => count($manager->getCraftingRecipeIndex()),
	'potion' => count($manager->getPotionTypeRecipes()),
	'container' => count($manager->getPotionContainerChangeRecipes()),
];
foreach(FurnaceType::cases() as $type){ $before[$type->name] = count($manager->getFurnaceRecipeManager($type)->getAll()); }
$recipes = new CustomiesRecipes($manager);
CustomiesRecipes::setInstance($recipes); // RecipeListener reads the singleton, as on a server.
$r = RecipeBook::register($recipes);
check(RecipeBook::countRecipes($r) === 27, 'the PHP recipe book registers 27 recipes, got ' . RecipeBook::countRecipes($r));
$files = RecipeBook::loadFiles($recipes, $example . '/resources/recipes');
check($files->getLoaded() === ['recipes:murky_tonic', 'recipes:long_night_vision', 'recipes:splash_from_pollen', 'recipes:prospector_charm', 'recipes:jewel_case', 'recipes:moonstone_amulet', 'recipes:moonstone_lens', 'recipes:moon_glass'], 'recipe files load in name order: ' . implode(', ', $files->getLoaded()));
$skipped = $files->getSkipped();
ksort($skipped);
check(array_keys($skipped) === ['recipes:fox_charm', 'recipes:gilded_ring_upgrade', 'recipes:moonstone_reduction', 'recipes:moonstone_trim', 'recipes:silver_inlay'], 'five recipe files are skipped: ' . implode(', ', array_keys($skipped)));
check(str_contains($skipped['recipes:gilded_ring_upgrade'], 'smithing transform') && str_contains($skipped['recipes:moonstone_trim'], 'smithing trim') && str_contains($skipped['recipes:moonstone_reduction'], 'material reduction'), 'unsupported recipe types are named');
check($skipped['recipes:silver_inlay'] === "unknown item 'silverworks:silver_ingot'" && str_contains($skipped['recipes:fox_charm'], 'Molang'), 'unknown items and Molang data are named');
check(count($manager->getCraftingRecipeIndex()) - $before['crafting'] === 19, '13 PHP and 6 file crafting recipes');
$furnaceAdded = [];
foreach(FurnaceType::cases() as $type){ $furnaceAdded[$type->name] = count($manager->getFurnaceRecipeManager($type)->getAll()) - $before[$type->name]; }
check($furnaceAdded === ['FURNACE' => 3, 'BLAST_FURNACE' => 1, 'SMOKER' => 1, 'CAMPFIRE' => 1, 'SOUL_CAMPFIRE' => 1], 'furnace recipes per furnace: ' . json_encode($furnaceAdded));
check(count($manager->getPotionTypeRecipes()) - $before['potion'] === 10 && count($manager->getPotionContainerChangeRecipes()) - $before['container'] === 2, 'brewing recipes');

// ---- Matching, as the server does when a player crafts.
/** @param list<string> $rows @param array<string, Item> $key */
function grid(array $rows, array $key): CraftingTableInventory {
	$grid = new CraftingTableInventory(new Position(0, 0, 0, null));
	foreach($rows as $y => $row){
		foreach(str_split($row) as $x => $symbol){
			if($symbol !== ' '){ $grid->setItem($y * 3 + $x, clone $key[$symbol]); }
		}
	}
	return $grid;
}
function item(string $identifier, int $count = 1): Item { return RecipeItem::get($identifier, $count); }
/** @param list<Item> $outputs */
function crafts(CraftingManager $manager, CraftingTableInventory $grid, array $outputs): ?CraftingRecipe { return $manager->matchRecipe($grid, $outputs); }
$moon = item('recipes:moonstone');
$oak = VanillaBlocks::OAK_PLANKS()->asItem();
$drift = item('recipes:driftwood_plank');
$yellowWool = VanillaBlocks::WOOL()->setColor(DyeColor::YELLOW)->asItem();

// Shaped, including a result count, an item tag and an any-damage tool.
check(crafts($manager, grid(['MMM', 'MMM', 'MMM'], ['M' => $moon]), [item('recipes:moonstone_block')]) === $r['moonstone_block'], 'shaped: nine moonstone make a block');
check(crafts($manager, grid(['BB', 'BB'], ['B' => item('recipes:moonstone_block')]), [item('recipes:moonstone_bricks', 4)]) === $r['moonstone_bricks'], 'shaped: a result count of 4');
$benchKey = ['G' => VanillaItems::GLASS_BOTTLE(), 'M' => $moon, 'F' => VanillaItems::FLINT_AND_STEEL()->setDamage(40), 'P' => $oak];
check(crafts($manager, grid(['GMG', 'PFP', 'PPP'], $benchKey), [item('recipes:alchemy_bench')]) === $r['alchemy_bench'], 'shaped: planks tag and a worn flint and steel (anyMeta)');
check(crafts($manager, grid(['GMG', 'PFP', 'PPP'], ['P' => $drift] + $benchKey), [item('recipes:alchemy_bench')]) === $r['alchemy_bench'], 'shaped: driftwood counts as planks in a custom recipe');
check(crafts($manager, grid(['IMI', 'PPP', 'P P'], ['I' => VanillaItems::GOLD_INGOT(), 'M' => $moon, 'P' => VanillaBlocks::SPRUCE_PLANKS()->asItem()]), [item('recipes:jewellers_table')]) === $r['jewellers_table'], 'shaped: any planks');
check(crafts($manager, grid(['GMG', 'PFP', 'PPP'], ['P' => VanillaBlocks::STONE()->asItem()] + $benchKey), [item('recipes:alchemy_bench')]) === null, 'shaped: stone is not planks');
// Ingredients ignore NBT, as on the client: a renamed moonstone still counts.
check(crafts($manager, grid(['MMM', 'MMM', 'MMM'], ['M' => (clone $moon)->setCustomName('Polished')]), [item('recipes:moonstone_block')]) === $r['moonstone_block'], 'renamed ingredients are accepted');

// Shapeless, including an Item with a count of 4 and a tag.
check(crafts($manager, grid(['D D', '   ', 'D D'], ['D' => item('recipes:moonstone_dust')]), [$moon]) === $r['moonstone_from_dust'], 'shapeless: four dust in any slots');
check(crafts($manager, grid(['D D', '   ', 'D  '], ['D' => item('recipes:moonstone_dust')]), [$moon]) === null, 'shapeless: three dust are not enough');
check(crafts($manager, grid(['B'], ['B' => item('recipes:moonstone_block')]), [item('recipes:moonstone', 9)]) === $r['moonstone_from_block'], 'shapeless: a block back into nine');
check(crafts($manager, grid(['L S'], ['L' => VanillaBlocks::BIRCH_LOG()->asItem(), 'S' => VanillaBlocks::SAND()->asItem()]), [item('recipes:driftwood_plank', 4)]) === $r['driftwood_plank'], 'shapeless: any log (tag) and sand');

// Vanilla tag recipes accept the custom item that carries minecraft:planks.
foreach([[['P', 'P'], VanillaItems::STICK()->setCount(4)], [['PP', 'PP'], VanillaBlocks::CRAFTING_TABLE()->asItem()], [['PPP', 'P P', 'PPP'], VanillaBlocks::CHEST()->asItem()]] as [$rows, $output]){
	$vanilla = crafts($manager, grid($rows, ['P' => $drift]), [$output]);
	check($vanilla !== null && !in_array($vanilla, $r, true) && $recipes->getTableTag($vanilla) === 'crafting_table', 'vanilla ' . $output->getName() . ' recipe accepts driftwood planks');
}

// Stonecutter, cartography and smithing recipes are shapeless recipes of another type.
foreach(['cut_bricks' => [ShapelessRecipeType::STONECUTTER, 'recipes:moonstone_block'], 'cut_dust' => [ShapelessRecipeType::STONECUTTER, 'recipes:moonstone'], 'star_chart' => [ShapelessRecipeType::CARTOGRAPHY, 'recipes:moonstone_dust'], 'gilded_ring' => [ShapelessRecipeType::SMITHING, 'recipes:moonstone_ring']] as $name => [$type, $input]){
	$recipe = $r[$name];
	check($recipe instanceof ShapelessRecipe && $recipe->getType() === $type, "$name has type " . $type->name);
	$accepted = array_filter($recipe->getIngredientList(), static fn($ingredient) => $ingredient->accepts(item($input)));
	check(count($accepted) === 1, "$name takes $input");
	check(in_array($recipe, iterator_to_array($manager->matchRecipeByOutputs($recipe->getResults()), false), true), "$name is found by its result");
}
check($r['cut_dust']->getResults()[0]->getCount() === 4, 'stonecutter result count');

// Furnaces: each recipe is only in the furnaces it names.
$cooked = ['recipes:raw_moonstone' => ['recipes:moonstone', ['FURNACE', 'BLAST_FURNACE']], 'recipes:glowcap' => ['recipes:roasted_glowcap', ['FURNACE', 'SMOKER', 'CAMPFIRE', 'SOUL_CAMPFIRE']], 'recipes:moonstone_dust' => ['minecraft:stained_glass:3', ['FURNACE']]];
foreach($cooked as $input => [$output, $types]){
	foreach(FurnaceType::cases() as $type){
		$match = $manager->getFurnaceRecipeManager($type)->match(item($input));
		if(in_array($type->name, $types, true)){
			check($match !== null && $match->getResult()->equals(item($output)), "$input cooks into $output in " . $type->name);
		}else{
			check($match === null, "$input has no " . $type->name . ' recipe');
		}
	}
}
check(item('minecraft:stained_glass:3')->equals(VanillaBlocks::STAINED_GLASS()->setColor(DyeColor::LIGHT_BLUE)->asItem()), 'minecraft:stained_glass:3 is light blue stained glass');

// Brewing: potion types for all three containers, item mixes and container changes.
$brews = [[PotionType::AWKWARD, 'recipes:roasted_glowcap', PotionType::NIGHT_VISION], [PotionType::AWKWARD, 'recipes:moonstone_dust', PotionType::SLOW_FALLING], [PotionType::NIGHT_VISION, 'recipes:glowcap', PotionType::LONG_NIGHT_VISION]];
foreach($brews as [$from, $reagent, $to]){
	foreach(CustomiesRecipes::POTION_CONTAINERS as $container){
		$input = RecipeItem::potion($container, $from);
		$result = $manager->matchBrewingRecipe($input, item($reagent))?->getResultFor($input);
		check($result !== null && $result->equals(RecipeItem::potion($container, $to)), "$container: {$from->name} + $reagent = {$to->name}");
	}
}
check($manager->matchBrewingRecipe(item('recipes:murky_tonic'), item('recipes:moonstone_dust'))?->getResultFor(item('recipes:murky_tonic'))?->equals(item('recipes:moonlight_tonic')) === true, 'brewingMix: murky tonic to moonlight tonic');
foreach([['minecraft:splash_potion', 'minecraft:lingering_potion', PotionType::SLOW_FALLING], ['minecraft:potion', 'minecraft:splash_potion', PotionType::NIGHT_VISION]] as [$from, $to, $type]){
	$input = RecipeItem::potion($from, $type);
	$result = $manager->matchBrewingRecipe($input, item('recipes:cloud_pollen'))?->getResultFor($input);
	check($result !== null && $result->equals(RecipeItem::potion($to, $type)), "brewingContainer: $from to $to keeps {$type->name}");
}

// Recipe files.
$murky = crafts($manager, grid(['BBB', 'GW '], ['B' => VanillaItems::GLASS_BOTTLE(), 'G' => item('recipes:glowcap'), 'W' => VanillaItems::WATER_BUCKET()]), [item('recipes:murky_tonic', 3), VanillaItems::BUCKET()]);
check($murky instanceof ShapelessRecipe && $recipes->getTableTag($murky) === Workshop::ALCHEMY && count($murky->getResults()) === 2, 'JSONC shapeless: counts, two results, alchemy tag');
$caseKey = ['P' => $oak, 'W' => $yellowWool, 'S' => VanillaItems::SHEARS()->setDamage(100)];
$case = crafts($manager, grid(['PWP', 'PSP'], $caseKey), [item('recipes:jewel_case')]);
check($case !== null && $recipes->getTableTag($case) === Workshop::JEWELLERY, 'minecraft:wool:4 and data -1 shears');
check(crafts($manager, grid(['PWP', 'PSP'], ['W' => VanillaBlocks::WOOL()->asItem()] + $caseKey), [item('recipes:jewel_case')]) === null, 'white wool is not wool:4');
$charm = crafts($manager, grid(['PMW'], ['P' => VanillaItems::IRON_PICKAXE()->setDamage(200), 'M' => $moon, 'W' => $yellowWool]), [item('recipes:prospector_charm')]);
check($charm !== null && $recipes->getTableTag($charm) === 'crafting_table', 'data 32767 accepts a worn pickaxe');
$amulet = crafts($manager, grid([' N ', 'N N', ' M '], ['N' => VanillaItems::GOLD_NUGGET(), 'M' => $moon]), [item('recipes:moonstone_amulet')]);
check($amulet !== null && $recipes->getTableTag($amulet) === Workshop::JEWELLERY, 'shaped file with extra keys');
$lenses = array_values(array_filter($manager->getCraftingRecipeIndex(), static fn($recipe) => $recipe->getResults()[0]->equals(item('recipes:moonstone_lens'))));
check(count($lenses) === 2 && $recipes->getTableTag($lenses[0]) === Workshop::ALCHEMY && $recipes->getTableTag($lenses[1]) === Workshop::JEWELLERY, 'two table tags register two recipes');

// ---- Custom tables: the tags each window crafts, and RecipeListener's cancel path.
$world = new WorkshopTestWorld();
$windows = [
	'inventory' => null,
	'vanilla table' => new CraftingTableInventory($world->place(new Vector3(0, 64, 0), VanillaBlocks::CRAFTING_TABLE())),
	'alchemy bench' => new CraftingTableInventory($world->place(new Vector3(2, 64, 0), CustomiesBlockFactory::getInstance()->get('recipes:alchemy_bench'))),
	"jeweller's table" => new CraftingTableInventory($world->place(new Vector3(4, 64, 0), CustomiesBlockFactory::getInstance()->get('recipes:jewellers_table'))),
];
check(RecipeListener::stationTags($windows['inventory']) === ['crafting_table'] && RecipeListener::stationTags($windows['vanilla table']) === ['crafting_table'], 'inventory and vanilla tables craft crafting_table recipes');
check(RecipeListener::stationTags($windows['alchemy bench']) === [Workshop::ALCHEMY], 'the alchemy bench crafts its tag only');
check(RecipeListener::stationTags($windows["jeweller's table"]) === [Workshop::JEWELLERY, 'crafting_table'], "the jeweller's table crafts its tag and vanilla recipes");
$stick = crafts($manager, grid(['P', 'P'], ['P' => $oak]), [VanillaItems::STICK()->setCount(4)]);
$player = new WorkshopTestPlayer();
$listener = new RecipeListener();
$allowed = [
	// recipe name => windows where it may be crafted
	'cloud_pollen' => ['alchemy bench'],
	'murky_tonic' => ['alchemy bench'],
	'lens (alchemy)' => ['alchemy bench'],
	'moonstone_ring' => ["jeweller's table"],
	'jewel_case' => ["jeweller's table"],
	'lens (jewellery)' => ["jeweller's table"],
	'moonstone_block' => ['inventory', 'vanilla table', "jeweller's table"],
	'vanilla stick' => ['inventory', 'vanilla table', "jeweller's table"],
	'cut_bricks' => ['inventory', 'vanilla table', 'alchemy bench', "jeweller's table"], // not a crafting table recipe: not checked
];
$named = ['murky_tonic' => $murky, 'lens (alchemy)' => $lenses[0], 'jewel_case' => $case, 'lens (jewellery)' => $lenses[1], 'vanilla stick' => $stick] + $r;
$checked = 0;
foreach($allowed as $name => $where){
	foreach($windows as $windowName => $window){
		$player->window = $window;
		$event = new CraftItemEvent(new CraftingTransaction($player, $manager, [], $named[$name], 1), $named[$name], 1, [], []);
		$listener->onCraft($event);
		check($event->isCancelled() !== in_array($windowName, $where, true), "$name at the $windowName must be " . (in_array($windowName, $where, true) ? 'allowed' : 'cancelled'));
		++$checked;
	}
}

// ---- /crecipes kit gives one of every item and block.
$kitPlayer = new WorkshopTestPlayer();
$plugin = (new ReflectionClass(RecipesPlugin::class))->newInstanceWithoutConstructor();
$command = new class('crecipes') extends Command {
	public function execute(CommandSender $sender, string $commandLabel, array $args): mixed { return true; }
};
check($plugin->onCommand($kitPlayer, $command, 'crecipes', ['kit']), '/crecipes kit is handled');
$given = array_map(static fn(Item $item) => RecipeItem::savedId($item), array_values($kitPlayer->getInventory()->getContents()));
check($given === Workshop::identifiers(), '/crecipes kit gives every workshop item and block: ' . implode(', ', $given));
check(str_contains(end($kitPlayer->messages), 'Gave 20 workshop items'), '/crecipes kit reports what it gave');

// ---- Network: the host's CraftingDataPacket, retagged by RecipeListener, encodes and decodes.
$packet = CraftingDataCache::getInstance()->getCache($manager);
$event = new DataPacketSendEvent([], [$packet]);
$listener->onDataPacketSend($event);
$sent = $event->getPackets()[0];
check($sent instanceof CraftingDataPacket && $sent !== $packet, 'the listener sends a retagged copy');
$copy = new CraftingDataPacket();
$buffer = new ByteBufferWriter();
$sent->encode($buffer);
$copy->decode(new ByteBufferReader($buffer->getData()));
foreach(['shapedRecipes', 'shapelessRecipes', 'potionTypeRecipes', 'potionContainerRecipes'] as $list){
	check(count($copy->$list) === count($sent->$list), "$list survive encoding");
}
$byBlock = [];
foreach([...$copy->shapedRecipes, ...$copy->shapelessRecipes] as $entry){
	/** @var NetShapedRecipe|NetShapelessRecipe $entry */
	$byBlock[$entry->getBlockName()][] = $entry;
}
check(count($byBlock[Workshop::ALCHEMY] ?? []) === 3 && count($byBlock[Workshop::JEWELLERY] ?? []) === 4, 'three alchemy and four jewellery recipes carry their table tag');
foreach([Workshop::ALCHEMY, Workshop::JEWELLERY] as $tag){
	foreach($byBlock[$tag] as $entry){
		$recipe = $manager->getCraftingRecipeFromIndex($entry->getRecipeNetId() - CraftingDataCache::RECIPE_ID_OFFSET);
		check($recipe !== null && $recipes->getTableTag($recipe) === $tag, "network ID {$entry->getRecipeNetId()} points at a $tag recipe");
	}
}
$dictionary = TypeConverter::getInstance()->getItemTypeDictionary();
$outputsOf = static function(string $block) use ($byBlock): array {
	$ids = [];
	foreach($byBlock[$block] ?? [] as $entry){ foreach($entry->getOutputs() as $output){ $ids[] = $output->getId(); } }
	return $ids;
};
foreach(['stonecutter' => 'recipes:moonstone_bricks', 'cartography_table' => 'recipes:star_chart', 'smithing_table' => 'recipes:gilded_ring', 'furnace' => 'recipes:roasted_glowcap', 'blast_furnace' => 'recipes:moonstone', 'smoker' => 'recipes:roasted_glowcap', 'campfire' => 'recipes:roasted_glowcap', 'soul_campfire' => 'recipes:roasted_glowcap'] as $block => $output){
	check(in_array($dictionary->fromStringId($output), $outputsOf($block), true), "$output is sent for the $block");
}
$reagents = array_map(static fn($entry) => $entry->getIngredientItemId(), $copy->potionTypeRecipes);
check(count(array_keys($reagents, $dictionary->fromStringId('recipes:roasted_glowcap'), true)) === 3 && count(array_keys($reagents, $dictionary->fromStringId('recipes:moonstone_dust'), true)) === 4, 'potion recipes are sent with custom reagents');
check(count(array_filter($copy->potionContainerRecipes, static fn($entry) => $entry->getIngredientItemId() === $dictionary->fromStringId('recipes:cloud_pollen'))) === 2, 'container recipes are sent');

echo "PASS CustomiesRecipes example: 20 items and blocks, 27 PHP recipes, 8 recipe files loaded and 5 skipped; shaped, shapeless, stonecutter, cartography, smithing, 5 furnace types and brewing match on the host; $checked table checks; /crecipes kit; the retagged crafting packet encodes and decodes\n";
