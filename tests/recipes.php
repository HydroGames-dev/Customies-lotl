<?php
declare(strict_types=1);
require __DIR__ . '/run.php';

use customiesdevs\customies\block\component\BlockComponents;
use customiesdevs\customies\block\component\BlockComponentsTrait;
use customiesdevs\customies\block\component\CraftingTableComponent;
use customiesdevs\customies\item\component\ItemTagsComponent;
use customiesdevs\customies\item\CustomiesItemFactory;
use customiesdevs\customies\item\ItemComponents;
use customiesdevs\customies\item\ItemComponentsTrait;
use customiesdevs\customies\recipe\BedrockRecipeLoader;
use customiesdevs\customies\recipe\CustomiesRecipes;
use customiesdevs\customies\recipe\Ingredient;
use customiesdevs\customies\recipe\RecipeItem;
use customiesdevs\customies\recipe\RecipeListener;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\block\BlockBreakInfo;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeIds;
use pocketmine\block\BlockTypeInfo;
use pocketmine\block\inventory\CraftingTableInventory;
use pocketmine\block\Opaque;
use pocketmine\block\VanillaBlocks;
use pocketmine\crafting\CraftingManager;
use pocketmine\crafting\CraftingManagerFromDataHelper;
use pocketmine\crafting\FurnaceType;
use pocketmine\crafting\MetaWildcardRecipeIngredient;
use pocketmine\crafting\ShapelessRecipeType;
use pocketmine\data\bedrock\ItemTagToIdMap;
use pocketmine\event\server\DataPacketSendEvent;
use pocketmine\item\Item;
use pocketmine\item\ItemIdentifier;
use pocketmine\item\ItemTypeIds;
use pocketmine\item\PotionType;
use pocketmine\item\VanillaItems;
use pocketmine\network\mcpe\cache\CraftingDataCache;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\protocol\CraftingDataPacket;
use pocketmine\world\Position;

function expectFailure(callable $fn, string $needle, string $message): void {
	try{ $fn(); }catch(InvalidArgumentException $e){
		check(str_contains($e->getMessage(), $needle), "$message: got '" . $e->getMessage() . "'");
		return;
	}
	throw new RuntimeException("$message: no exception");
}

final class RecipeTestItem extends Item implements ItemComponents {
	use ItemComponentsTrait;
	/** @param list<string> $tags */
	public function __construct(string $name, array $tags = []){
		parent::__construct(new ItemIdentifier(ItemTypeIds::newId()), $name);
		if($tags !== []){ $this->addComponent(new ItemTagsComponent($tags)); }
	}
}
final class RecipeLoreItem extends Item {
	public function __construct(){
		parent::__construct(new ItemIdentifier(ItemTypeIds::newId()), 'Charm');
		$this->setLore(['Set by the constructor']);
	}
}
final class RecipeForge extends Opaque implements BlockComponents {
	use BlockComponentsTrait;
	/** @param list<string> $tags */
	public function __construct(array $tags){
		parent::__construct(new BlockIdentifier(BlockTypeIds::newId()), 'Forge', new BlockTypeInfo(BlockBreakInfo::instant()));
		$this->addComponent(new CraftingTableComponent($tags, 'Forge'));
	}
}

$items = CustomiesItemFactory::getInstance();
$items->registerItem(static fn() => new RecipeTestItem('Ruby', ['minecraft:planks', 'test:gems']), 'test:ruby');
$items->registerItem(static fn() => new RecipeTestItem('Ruby Ore'), 'test:ruby_ore');
$items->registerItem(static fn() => new RecipeTestItem('Ruby Block'), 'test:ruby_block');
$items->registerItem(static fn() => new RecipeTestItem('Tonic'), 'test:tonic');
$items->registerItem(static fn() => new RecipeTestItem('Strong Tonic'), 'test:strong_tonic');
$items->registerItem(static fn() => new RecipeLoreItem(), 'test:charm');
$ruby = RecipeItem::get('test:ruby');
$rubyBlock = RecipeItem::get('test:ruby_block');

// Item lookup and potion names.
check(RecipeItem::get('minecraft:stick')->equals(VanillaItems::STICK()), 'vanilla identifiers resolve');
check(RecipeItem::get('test:ruby', 3)->getCount() === 3, 'counts apply');
check(RecipeItem::get('minecraft:wool:4')->equals(VanillaBlocks::WOOL()->setColor(pocketmine\block\utils\DyeColor::YELLOW)->asItem()), 'legacy data values upgrade like Bedrock recipe strings');
check(RecipeItem::tryGet('minecraft:planks', 1, 1)?->equals(VanillaBlocks::SPRUCE_PLANKS()->asItem()) === true, 'legacy block item data upgrades');
check(RecipeItem::tryGet('test:missing') === null && RecipeItem::tryGet('') === null, 'unknown items return null');
expectFailure(static fn() => RecipeItem::get('test:missing'), "Unknown item 'test:missing'", 'unknown items throw');
expectFailure(static fn() => RecipeItem::get('test:ruby', 0), 'count', 'counts are validated');
expectFailure(static fn() => RecipeItem::get('minecraft:wool:40000'), 'must be 0-32767', 'data values in identifiers are validated');
foreach(['awkward' => PotionType::AWKWARD, 'minecraft:potion_type:long_nightvision' => PotionType::LONG_NIGHT_VISION, 'strong_healing' => PotionType::STRONG_HEALING, 'speed' => PotionType::SWIFTNESS, 'long_speed' => PotionType::LONG_SWIFTNESS, 'decay' => PotionType::WITHER, 'slow_falling' => PotionType::SLOW_FALLING, 'fire_resistance' => PotionType::FIRE_RESISTANCE] as $name => $type){
	check(RecipeItem::potionType($name) === $type, "potion type $name");
}
check(RecipeItem::potionType('minecraft:potion_type:flight') === null, 'unknown potion types return null');

// Item tags reach the server tag map, so vanilla tag recipes accept custom items.
check(ItemTagToIdMap::getInstance()->tagContainsId('minecraft:planks', 'test:ruby') && ItemTagToIdMap::getInstance()->tagContainsId('test:gems', 'test:ruby'), 'item tags are registered server-side');
check(Ingredient::tag('minecraft:planks')->accepts($ruby) && Ingredient::tag('minecraft:planks')->accepts(VanillaBlocks::OAK_PLANKS()->asItem()), 'tag ingredients accept tagged custom items');
check(!Ingredient::tag('test:gems')->accepts($rubyBlock), 'untagged items are rejected');
check(Ingredient::item(RecipeItem::get('test:ruby', 5))->accepts($ruby), 'ingredient counts are ignored');
// The client matches ingredients by ID and data only; lore from a constructor must not make the server stricter.
$charm = Ingredient::item('test:charm');
check($charm->accepts(RecipeItem::get('test:charm')->setCustomName('Renamed')) && $charm->accepts(RecipeItem::get('test:charm')->setLore(['Older lore'])) && !$charm->accepts($ruby), 'ingredients ignore NBT such as lore and names');
check(RecipeItem::get('test:charm')->getLore() === ['Set by the constructor'], 'results keep their lore');
check(Ingredient::anyMeta('minecraft:iron_pickaxe')->accepts(VanillaItems::IRON_PICKAXE()->setDamage(20)), 'meta wildcards accept worn tools');
expectFailure(static fn() => Ingredient::tag('bad tag'), 'Invalid item tag', 'tags are validated');

// PHP registration against a fresh manager.
$manager = new CraftingManager();
$recipes = new CustomiesRecipes($manager);
CustomiesRecipes::setInstance($recipes);
$forged = $recipes->shaped(['RR', 'RR'], ['R' => 'test:ruby'], 'test:ruby_block', 'test:forge');
$tableBlock = $recipes->shaped(['RRR', 'RRR', 'RRR'], ['R' => 'test:ruby'], RecipeItem::get('test:ruby_block', 2));
$unpacked = $recipes->shapeless([RecipeItem::get('test:ruby_block', 2), Ingredient::tag('minecraft:logs')], RecipeItem::get('test:ruby', 9));
$cut = $recipes->stonecutter('test:ruby_block', RecipeItem::get('test:ruby', 4));
$smelted = $recipes->furnace('test:ruby_ore', 'test:ruby', ['furnace', 'blast_furnace']);
$potions = $recipes->brewingPotion(PotionType::AWKWARD, 'test:ruby', PotionType::STRENGTH);
$tonic = $recipes->brewingMix('test:tonic', 'minecraft:glowstone_dust', 'test:strong_tonic');
$container = $recipes->brewingContainer('minecraft:potion', 'test:ruby', 'minecraft:splash_potion');
check($recipes->getTableTag($forged) === 'test:forge' && $recipes->getTableTag($tableBlock) === 'crafting_table' && $recipes->hasCustomTables(), 'table tags are remembered');
check(count($unpacked->getIngredientList()) === 3, 'an item count adds that many ingredients');
check($cut->getType() === ShapelessRecipeType::STONECUTTER && $recipes->getTableTag($cut) === 'crafting_table', 'stonecutter recipes use the stonecutter type');
check(count($smelted) === 2 && $manager->getFurnaceRecipeManager(FurnaceType::BLAST_FURNACE)->match(RecipeItem::get('test:ruby_ore')) !== null && $manager->getFurnaceRecipeManager(FurnaceType::SMOKER)->match(RecipeItem::get('test:ruby_ore')) === null, 'furnace recipes go to the named furnaces only');
check(count($potions) === 3 && count($manager->getPotionTypeRecipes()) === 4, 'potion type recipes cover normal, splash and lingering potions');
$awkwardSplash = RecipeItem::potion('minecraft:splash_potion', PotionType::AWKWARD);
check($manager->matchBrewingRecipe($awkwardSplash, $ruby)?->getResultFor($awkwardSplash)?->equals(RecipeItem::potion('minecraft:splash_potion', PotionType::STRENGTH)) === true, 'brewing matches by potion type');
check($manager->matchBrewingRecipe(RecipeItem::get('test:tonic'), VanillaItems::GLOWSTONE_DUST()) === $tonic, 'item brewing mixes match');
check($container->getInputItemId() === 'minecraft:potion' && $container->getOutputItemId() === 'minecraft:splash_potion', 'container recipes use saved IDs');

$grid = new CraftingTableInventory(new Position(0, 0, 0, null));
foreach([0, 1, 3, 4] as $slot){ $grid->setItem($slot, clone $ruby); }
check($manager->matchRecipe($grid, [$rubyBlock]) === $forged, 'shaped recipes match on the server');
$grid->clearAll();
$grid->setItem(0, RecipeItem::get('test:ruby_block'));
$grid->setItem(4, RecipeItem::get('test:ruby_block'));
$grid->setItem(8, VanillaBlocks::OAK_LOG()->asItem());
check($manager->matchRecipe($grid, [RecipeItem::get('test:ruby', 9)]) === $unpacked, 'shapeless recipes with tags match on the server');

expectFailure(static fn() => $recipes->shaped(['R'], ['R' => 'test:ruby'], 'test:ruby_block', 'stonecutter'), "cannot use the 'stonecutter' tag", 'shaped recipes reject station tags');
expectFailure(static fn() => $recipes->shaped(['R'], ['R' => 'test:ruby'], 'test:ruby_block', 'bad tag'), 'Invalid crafting table tag', 'table tags are validated');
expectFailure(static fn() => $recipes->shaped(['RRRR'], ['R' => 'test:ruby'], 'test:ruby_block'), 'columns', 'pattern size is validated');
expectFailure(static fn() => $recipes->shapeless([], 'test:ruby'), 'at least one ingredient', 'empty shapeless recipes are rejected');
expectFailure(static fn() => $recipes->shapeless(['test:missing'], 'test:ruby'), 'Unknown item', 'unknown ingredients are rejected');
expectFailure(static fn() => $recipes->shapeless(['test:ruby'], []), 'at least one result', 'results are required');
expectFailure(static fn() => $recipes->furnace('test:ruby', 'test:ruby_block', 'kiln'), "Unknown furnace tag 'kiln'", 'furnace tags are validated');
expectFailure(static fn() => $recipes->brewingMix('test:tonic', Ingredient::tag('test:gems'), 'test:strong_tonic'), 'not an item tag', 'brewing rejects tags the client cannot receive');

// Station rules: the inventory grid and vanilla tables craft crafting_table recipes; custom tables craft their tags.
check(RecipeListener::stationTags(null) === ['crafting_table'], 'inventory crafting uses crafting_table');
check(RecipeListener::blockTags(VanillaBlocks::CRAFTING_TABLE()) === ['crafting_table'], 'vanilla tables use crafting_table');
check(RecipeListener::blockTags(new RecipeForge(['test:forge'])) === ['test:forge'], 'custom tables use their tags');
check(RecipeListener::blockTags(new RecipeForge([])) === [], 'a table without tags crafts nothing');
check(RecipeListener::isTableRecipe($forged) && RecipeListener::isTableRecipe($unpacked) && !RecipeListener::isTableRecipe($cut), 'only crafting table recipes are checked');

// Bedrock recipe files.
$loader = new BedrockRecipeLoader($recipes);
check(BedrockRecipeLoader::stripComments("{\"a\": \"// kept\", /* gone */ \"b\": 1 // gone\n}") === "{\"a\": \"// kept\",   \"b\": 1 \n}", 'comments are removed outside strings');
$shapedJson = <<<'JSON'
{
  // Bedrock packs may contain comments.
  "format_version": "1.20.10",
  "minecraft:recipe_shaped": {
    "description": { "identifier": "test:ruby_lantern" },
    "tags": ["crafting_table", "test:forge"],
    "pattern": ["#R#", " T "],
    "key": {
      "#": { "tag": "minecraft:planks" },
      "R": "test:ruby",
      "T": { "item": "minecraft:torch" },
      "X": { "item": "minecraft:diamond" }
    },
    "unlock": { "context": "AlwaysUnlocked" },
    "result": [{ "item": "test:ruby_block", "count": 2 }, "minecraft:stick"]
  }
}
JSON;
$result = $loader->load($shapedJson, 'lantern.json');
check($result->getLoaded() === ['test:ruby_lantern'] && $result->getSkipped() === [], 'shaped JSON loads');
check(count($manager->getCraftingRecipeIndex()) === 6, 'one recipe per tag');
$lanterns = array_slice($manager->getCraftingRecipeIndex(), -2);
check($recipes->getTableTag($lanterns[0]) === 'crafting_table' && $recipes->getTableTag($lanterns[1]) === 'test:forge', 'each tag gets its own recipe');
check(count($lanterns[0]->getResults()) === 2 && $lanterns[0]->getResults()[0]->getCount() === 2, 'result arrays and counts');
$shapeless = $recipes->loadJson('{"format_version":"1.12","minecraft:recipe_shapeless":{"description":{"identifier":"test:ruby_dust"},"tags":["crafting_table"],"ingredients":[{"item":"test:ruby","count":2},{"item":"minecraft:wool","data":4}],"result":{"item":"minecraft:redstone","count":3}}}', 'dust.json');
$dust = $manager->getCraftingRecipeIndex()[6];
check($shapeless->count() === 1 && count($dust->getIngredientList()) === 3 && $dust->getIngredientList()[2]->accepts(VanillaBlocks::WOOL()->setColor(pocketmine\block\utils\DyeColor::YELLOW)->asItem()), 'shapeless JSON expands counts and data values');
check($recipes->loadJson('{"minecraft:recipe_furnace":{"description":{"identifier":"test:smelt_ore"},"tags":["smoker","campfire"],"input":"test:ruby_ore","output":"test:ruby"}}')->count() === 1, 'furnace JSON loads');
check($manager->getFurnaceRecipeManager(FurnaceType::SMOKER)->match(RecipeItem::get('test:ruby_ore')) !== null, 'furnace JSON uses its tags');
check($recipes->loadJson('{"minecraft:recipe_brewing_mix":{"description":{"identifier":"test:brew"},"tags":["brewing_stand"],"input":"minecraft:potion_type:awkward","reagent":"test:ruby_ore","output":"minecraft:potion_type:long_slow_falling"}}')->count() === 1, 'potion type brewing JSON loads');
$lingering = RecipeItem::potion('minecraft:lingering_potion', PotionType::AWKWARD);
check($manager->matchBrewingRecipe($lingering, RecipeItem::get('test:ruby_ore'))?->getResultFor($lingering)?->equals(RecipeItem::potion('minecraft:lingering_potion', PotionType::LONG_SLOW_FALLING)) === true, 'brewing JSON covers lingering potions');
check($recipes->loadJson('{"minecraft:recipe_brewing_container":{"description":{"identifier":"test:container"},"tags":["brewing_stand"],"input":"minecraft:splash_potion","reagent":"test:ruby_block","output":"minecraft:lingering_potion"}}')->count() === 1, 'container JSON loads');
$smithing = $recipes->loadJson('{"minecraft:recipe_smithing_transform":{"description":{"identifier":"test:upgrade"},"tags":["smithing_table"],"template":"minecraft:netherite_upgrade_smithing_template","base":"minecraft:diamond_sword","addition":"minecraft:netherite_ingot","result":"minecraft:netherite_sword"}}');
check($smithing->count() === 0 && str_contains($smithing->getSkipped()['test:upgrade'] ?? '', 'smithing transform'), 'smithing recipes are skipped with a reason');
$unknown = $recipes->loadJson('{"minecraft:recipe_shapeless":{"description":{"identifier":"test:unknown"},"tags":["crafting_table"],"ingredients":["test:nothing"],"result":"test:ruby"}}');
check(($unknown->getSkipped()['test:unknown'] ?? '') === "unknown item 'test:nothing'", 'unknown items skip the recipe');
$molang = $recipes->loadJson('{"minecraft:recipe_shapeless":{"description":{"identifier":"test:molang"},"tags":["crafting_table"],"ingredients":[{"item":"minecraft:spawn_egg","data":"query.get_actor_info_id(\'minecraft:pig\')"}],"result":"test:ruby"}}');
check(isset($molang->getSkipped()['test:molang']), 'Molang data values skip the recipe');
$anyData = $recipes->loadJson('{"minecraft:recipe_shapeless":{"description":{"identifier":"test:any_data"},"tags":["crafting_table"],"ingredients":["minecraft:iron_pickaxe:32767","minecraft:shears:-1"],"result":"test:ruby"}}');
$anyDataRecipe = $manager->getCraftingRecipeIndex()[count($manager->getCraftingRecipeIndex()) - 1];
check($anyData->count() === 1 && $anyDataRecipe->getIngredientList()[0] instanceof MetaWildcardRecipeIngredient && $anyDataRecipe->getIngredientList()[1] instanceof MetaWildcardRecipeIngredient && $anyDataRecipe->getIngredientList()[0]->accepts(VanillaItems::IRON_PICKAXE()->setDamage(20)), 'identifier strings ending in :32767 or :-1 accept any data');
expectFailure(static fn() => $recipes->loadJson('{"minecraft:recipe_shapeless":{"description":{"identifier":"test:any_result"},"tags":["crafting_table"],"ingredients":["test:ruby"],"result":"minecraft:wool:32767"}}'), 'a result needs an exact data value', 'result strings need an exact data value');
expectFailure(static fn() => $recipes->loadJson('{"minecraft:recipe_shapeless":{"description":{"identifier":"test:twice"},"tags":["crafting_table"],"ingredients":[{"item":"minecraft:wool:4","data":4}],"result":"test:ruby"}}'), 'gives a data value twice', 'a data value cannot be given twice');
expectFailure(static fn() => $recipes->loadJson('{"minecraft:recipe_shaped":{"description":{"identifier":"test:ruby_lantern"},"tags":["crafting_table"],"pattern":["R"],"key":{"R":"test:ruby"},"result":"test:ruby"}}', 'again.json'), "Recipe 'test:ruby_lantern' is already registered", 'identifiers are unique');
expectFailure(static fn() => $recipes->loadJson('{"minecraft:recipe_shaped":{"description":{"identifier":"test:no_tags"},"pattern":["R"],"key":{"R":"test:ruby"},"result":"test:ruby"}}', 'broken.json'), 'broken.json (test:no_tags): tags must be a non-empty list', 'errors name the file and recipe');
expectFailure(static fn() => $recipes->loadJson('{"minecraft:recipe_furnace":{"description":{"identifier":"test:kiln"},"tags":["kiln"],"input":"test:ruby_ore","output":"test:ruby"}}'), "unknown furnace tag 'kiln'", 'furnace JSON tags are validated');
expectFailure(static fn() => $recipes->loadJson('{"minecraft:recipe_brewing_mix":{"description":{"identifier":"test:mixed"},"tags":["brewing_stand"],"input":"minecraft:potion_type:awkward","reagent":"test:ruby","output":"test:tonic"}}'), 'both be potion types', 'brewing JSON kinds must match');
expectFailure(static fn() => $recipes->loadJson('{"minecraft:recipe_shaped":{"description":{"identifier":"test:tagged_result"},"tags":["crafting_table"],"pattern":["R"],"key":{"R":"test:ruby"},"result":{"tag":"minecraft:planks"}}}'), 'cannot be item tags', 'results cannot be tags');
expectFailure(static fn() => $recipes->loadJson('{"minecraft:recipe_shaped":{"description":{"identifier":"test:uneven"},"tags":["crafting_table"],"pattern":["RR","R"],"key":{"R":"test:ruby"},"result":"test:ruby_block"}}'), 'same length', 'host pattern errors are reported');
check($recipes->loadJson('{"minecraft:recipe_shaped":{"description":{"identifier":"test:uneven"},"tags":["crafting_table"],"pattern":["RR","R "],"key":{"R":"test:ruby"},"result":"test:ruby_block"}}')->count() === 1, 'a failed recipe does not keep its identifier');
expectFailure(static fn() => $recipes->loadJson('[1]'), 'one JSON object', 'the root must be an object');
expectFailure(static fn() => $recipes->loadJson('{"format_version":"1.12"}'), 'exactly one minecraft:recipe_', 'a recipe object is required');
expectFailure(static fn() => $recipes->loadJson('{"minecraft:recipe_shaped": {'), 'invalid JSON', 'malformed JSON is reported');
expectFailure(static fn() => $recipes->loadJson('{/* open "minecraft:recipe_shaped": {}}', 'open.json'), 'open.json: Unterminated /* comment', 'comment errors name the file');

$directory = sys_get_temp_dir() . '/customies-recipes-' . bin2hex(random_bytes(4));
mkdir($directory . '/nested', 0777, true);
file_put_contents($directory . '/b.json', '{"minecraft:recipe_shapeless":{"description":{"identifier":"test:dir_b"},"tags":["test:forge"],"ingredients":["test:ruby_ore"],"result":"test:ruby_block"}}');
file_put_contents($directory . '/nested/a.json', "\xEF\xBB\xBF" . '{"minecraft:recipe_shapeless":{"description":{"identifier":"test:dir_a"},"tags":["stonecutter"],"ingredients":["test:ruby"],"result":"test:ruby_ore"}}');
file_put_contents($directory . '/notes.txt', 'ignored');
$fromDirectory = $recipes->loadDirectory($directory);
check($fromDirectory->getLoaded() === ['test:dir_b', 'test:dir_a'], 'directories load .json files recursively in name order');
array_map('unlink', [$directory . '/b.json', $directory . '/nested/a.json', $directory . '/notes.txt']);
rmdir($directory . '/nested'); rmdir($directory);

// Network: the host cache builds with these recipes, and custom table recipes carry their tag.
$vanilla = CraftingManagerFromDataHelper::make(pocketmine\data\bedrock\BedrockDataFiles::RECIPES);
$vanillaCount = count($vanilla->getCraftingRecipeIndex());
$network = new CustomiesRecipes($vanilla);
CustomiesRecipes::setInstance($network);
$network->loadJson($shapedJson, 'lantern.json');
$network->shapeless(['test:ruby_ore'], 'test:ruby', 'test:forge');
$network->furnace('test:ruby_ore', 'test:ruby', 'blast_furnace');
$network->shaped(['C'], ['C' => 'test:connections'], 'test:tall', 'test:forge'); // custom block items as ingredient and result
$network->brewingPotion(PotionType::AWKWARD, 'test:ruby', PotionType::STRENGTH);
$network->brewingContainer('minecraft:potion', 'test:ruby', 'minecraft:splash_potion');
pocketmine\timings\Timings::init(); // The host cache records a timing; servers initialize timings at startup.
$packet = CraftingDataCache::getInstance()->getCache($vanilla);
$tagged = RecipeListener::withTableTags($packet, $network);
$rubyNetId = TypeConverter::getInstance()->getItemTypeDictionary()->fromStringId('test:ruby_block');
$custom = [];
foreach([...$tagged->shapedRecipes, ...$tagged->shapelessRecipes] as $entry){
	if($entry->getBlockName() === 'test:forge'){ $custom[] = $entry; }
}
check(count($custom) === 3, 'exactly the custom table recipes are retagged');
check($custom[0]->getOutput()[0]->getId() === $rubyNetId && $custom[0]->getRecipeNetId() === $vanillaCount + 2, 'the retagged entry is the matching recipe');
check(count(array_filter($packet->shapedRecipes, static fn($entry) => $entry->getBlockName() !== 'crafting_table')) === 0, 'the cached packet is not modified');
$copy = new CraftingDataPacket(); $out = new ByteBufferWriter(); $tagged->encode($out); $copy->decode(new ByteBufferReader($out->getData()));
check(count($copy->shapedRecipes) === count($tagged->shapedRecipes) && count($copy->potionTypeRecipes) === count($packet->potionTypeRecipes), 'the tagged packet encodes and decodes');
$listener = new RecipeListener();
$event = new DataPacketSendEvent([], [$packet]);
$listener->onDataPacketSend($event);
$sent = $event->getPackets()[0];
$again = new DataPacketSendEvent([], [$packet]);
$listener->onDataPacketSend($again);
check($sent instanceof CraftingDataPacket && $sent !== $packet && $again->getPackets()[0] === $sent, 'the listener replaces the packet and reuses the copy');
$network->shaped(['R'], ['R' => 'test:ruby_ore'], 'test:ruby', 'test:forge');
$rebuilt = CraftingDataCache::getInstance()->getCache($vanilla);
check($rebuilt !== $packet, 'new recipes rebuild the host cache');
$third = new DataPacketSendEvent([], [$rebuilt]);
$listener->onDataPacketSend($third);
$count = 0;
foreach([...$third->getPackets()[0]->shapedRecipes, ...$third->getPackets()[0]->shapelessRecipes] as $entry){ if($entry->getBlockName() === 'test:forge'){ ++$count; } }
check($count === 4, 'recipes added later are sent with their tag');

echo "PASS recipes: item lookup, tags, crafting, stonecutter, furnace, brewing, Bedrock JSON files, custom crafting tables and the crafting packet\n";
