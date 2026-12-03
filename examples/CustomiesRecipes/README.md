# Customies Recipes: Moonstone Workshop

An example plugin for the Customies recipe helpers (`CustomiesRecipes`, see the
[recipe guide](../../docs/recipes.md)). It adds 16 items and 4 blocks, registers 27
recipes in PHP and loads 13 behavior pack recipe files, of which 5 are skipped on
purpose to show how unsupported recipes are reported. It covers every recipe kind
Customies supports and two custom crafting tables. Each item's lore says which
feature it demonstrates. The textures are original and drawn by
`tools/generate_assets.py`.

## Install

1. Use an Axolotl server with API 5.51.0 or later.
2. Build the files (see [Build](#build)) or use an install ZIP. Copy
   `Customies-Axolotl.phar` and `CustomiesRecipes.phar` into `plugins/`. Keep only one
   Customies installation.
3. Copy `CustomiesRecipes.mcpack` into `resource_packs/` and add it to
   `resource_stack` in `resource_packs/resource_packs.yml` (an example file is in the
   ZIP).
4. Start the server. The plugin logs the recipe files it skipped and a summary:

```text
[CustomiesRecipes] Recipe recipes:fox_charm was not loaded: ingredients[0]: data values other than numbers (such as Molang) are not supported
[CustomiesRecipes] Recipe recipes:gilded_ring_upgrade was not loaded: smithing transform recipes are not supported by the server crafting system
[CustomiesRecipes] Recipe recipes:moonstone_reduction was not loaded: material reduction recipes are not supported by the server crafting system
[CustomiesRecipes] Recipe recipes:moonstone_trim was not loaded: smithing trim recipes are not supported by the server crafting system
[CustomiesRecipes] Recipe recipes:silver_inlay was not loaded: unknown item 'silverworks:silver_ingot'
[CustomiesRecipes] 27 recipes registered in PHP; recipe files: 8 loaded, 5 skipped
```

5. Join with the pack accepted. All items are in the creative inventory. Operators can
   run `/crecipes kit` for one of each item and block, and `/crecipes list` for the
   counts and the skipped recipes.

## Files

| Path | Contents |
| --- | --- |
| `src/Workshop.php` | Item and block definitions: names, lore, item tags and crafting table tags. Registered in `onLoad()`. |
| `src/WorkshopItem.php` | The custom item class. Driftwood Planks get an `ItemTagsComponent`. |
| `src/WorkshopBlock.php` | The block class. Blocks with crafting tags send a `CraftingTableComponent` and open a crafting window when used. |
| `src/RecipeBook.php` | Every PHP recipe, registered in `onEnable()`. |
| `src/RecipesPlugin.php` | Plugin entry point: registration, `loadDirectory()`, the startup log and `/crecipes`. |
| `resources/recipes/` | Behavior pack recipe files. |
| `resource_pack/` | Generated textures, `item_texture.json`, `terrain_texture.json`, manifest. |
| `tools/` | `generate_assets.py` (textures), `build.py` and `build.php` (PHARs, `.mcpack`, install ZIP). |
| `tests/` | `recipes.php` (host test), `server.py` and `server-probe/` (real server test). |

## Items and blocks

| Identifier | Demonstrates |
| --- | --- |
| `recipes:raw_moonstone` | `furnace()` with two furnace tags (furnace, blast furnace). |
| `recipes:moonstone` | Ingredient of most recipes; stonecutter input (4 dust). |
| `recipes:moonstone_dust` | Shapeless with an `Item` of count 4; brewing reagent; furnace input in a recipe file. |
| `recipes:glowcap` | `furnace()` with four tags (furnace, smoker, campfire, soul campfire); brewing reagent in a recipe file. |
| `recipes:roasted_glowcap` | `brewingPotion()` reagent (Awkward to Night Vision, three containers). |
| `recipes:cloud_pollen` | Alchemy Bench recipe; `brewingContainer()` reagent and a brewing container recipe file. |
| `recipes:driftwood_plank` | `ItemTagsComponent(['minecraft:planks', 'recipes:driftwood'])`: vanilla recipes that take planks accept it. |
| `recipes:murky_tonic` | Recipe file with comments, ingredient count and two results; `brewingMix()` input. |
| `recipes:moonlight_tonic` | `brewingMix()` output. |
| `recipes:moonstone_ring` | Jeweller's Table only (PHP shaped with the `recipes:jewellery` tag). |
| `recipes:gilded_ring` | Shapeless recipe with the `smithing_table` tag. |
| `recipes:moonstone_amulet` | Jeweller's Table only, shaped recipe file with `group`, `priority`, `unlock` and an unused key. |
| `recipes:moonstone_lens` | One recipe file with two table tags: registered once per tag. |
| `recipes:jewel_case` | `minecraft:wool:4` and shears with `"data": -1` in a recipe file. |
| `recipes:prospector_charm` | An iron pickaxe with `"data": 32767` and `{"item": "minecraft:wool", "data": 4}` in a recipe file. |
| `recipes:star_chart` | Shapeless recipe with the `cartography_table` tag. |
| `recipes:moonstone_block` | Shaped 3×3; shapeless back to 9 Moonstone; stonecutter input. |
| `recipes:moonstone_bricks` | Stonecutter output; shaped 2×2 with a result count of 4. |
| `recipes:alchemy_bench` | Custom crafting table, tag `recipes:alchemy`. Its recipe uses `Ingredient::tag()` and `Ingredient::anyMeta()`. |
| `recipes:jewellers_table` | Custom crafting table, tags `recipes:jewellery` and `crafting_table`. |

## Recipes in PHP

`RecipeBook::register()` is called from `onEnable()`, after the items and blocks
registered in `onLoad()`:

```php
$recipes = CustomiesRecipes::getInstance();

// Shaped: an item tag, any damage value, and a result count.
$recipes->shaped(
    ['GMG', 'PFP', 'PPP'],
    [
        'G' => 'minecraft:glass_bottle',
        'M' => 'recipes:moonstone',
        'F' => Ingredient::anyMeta('minecraft:flint_and_steel'),
        'P' => Ingredient::tag('minecraft:planks'),
    ],
    'recipes:alchemy_bench'
);
$recipes->shaped(['BB', 'BB'], ['B' => 'recipes:moonstone_block'], RecipeItem::get('recipes:moonstone_bricks', 4));

// Shapeless: an Item with a count of 4 is four ingredients.
$recipes->shapeless([RecipeItem::get('recipes:moonstone_dust', 4)], 'recipes:moonstone');
$recipes->shapeless([Ingredient::tag('minecraft:logs'), 'minecraft:sand'], RecipeItem::get('recipes:driftwood_plank', 4));

// Stonecutter, cartography table, smithing table.
$recipes->stonecutter('recipes:moonstone_block', 'recipes:moonstone_bricks');
$recipes->stonecutter('recipes:moonstone', RecipeItem::get('recipes:moonstone_dust', 4));
$recipes->shapeless(['minecraft:paper', 'recipes:moonstone_dust'], 'recipes:star_chart', CustomiesRecipes::CARTOGRAPHY_TABLE);
$recipes->shapeless(['recipes:moonstone_ring', 'minecraft:gold_ingot'], 'recipes:gilded_ring', CustomiesRecipes::SMITHING_TABLE);

// Furnaces: one call, several furnaces.
$recipes->furnace('recipes:raw_moonstone', 'recipes:moonstone', ['furnace', 'blast_furnace']);
$recipes->furnace('recipes:glowcap', 'recipes:roasted_glowcap', ['furnace', 'smoker', 'campfire', 'soul_campfire']);

// Brewing.
$recipes->brewingPotion(PotionType::AWKWARD, 'recipes:roasted_glowcap', PotionType::NIGHT_VISION);
$recipes->brewingPotion(PotionType::AWKWARD, 'recipes:moonstone_dust', PotionType::SLOW_FALLING);
$recipes->brewingMix('recipes:murky_tonic', 'recipes:moonstone_dust', 'recipes:moonlight_tonic');
$recipes->brewingContainer('minecraft:splash_potion', 'recipes:cloud_pollen', 'minecraft:lingering_potion');

// Custom tables: the last argument is the table's tag.
$recipes->shapeless(['recipes:glowcap', 'minecraft:sugar'], RecipeItem::get('recipes:cloud_pollen', 2), 'recipes:alchemy');
$recipes->shaped([' N ', 'NMN', ' N '], ['N' => 'minecraft:gold_nugget', 'M' => 'recipes:moonstone'], 'recipes:moonstone_ring', 'recipes:jewellery');
```

The full list, with the other shaped and shapeless recipes, is in
`src/RecipeBook.php`. A furnace call registers one recipe per furnace and a
`brewingPotion()` call registers three (potion, splash, lingering), so the 19 calls
register 27 recipes.

## Custom crafting tables

`WorkshopBlock` gives the two tables a `CraftingTableComponent` and opens a
`CraftingTableInventory` when a player uses them:

```php
$this->addComponent(new CraftingTableComponent($craftingTags, $name));

public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []): bool {
    // ...
    $player?->setCurrentWindow(new CraftingTableInventory($this->position));
    return true;
}
```

Customies sends each table recipe with its tag, so the client shows it only at a
table that lists the tag, and its `RecipeListener` cancels crafting anywhere else.
Where each recipe can be crafted (checked by `tests/recipes.php`):

| Recipe | Inventory grid | Vanilla crafting table | Alchemy Bench | Jeweller's Table |
| --- | --- | --- | --- | --- |
| Cloud Pollen, Murky Tonic, Moonstone Lens (`recipes:alchemy`) | no | no | yes | no |
| Moonstone Ring, Jewel Case, Amulet, Moonstone Lens (`recipes:jewellery`) | no | no | no | yes |
| `crafting_table` recipes (Block of Moonstone, vanilla sticks) | yes | yes | no | yes |

Stonecutter, cartography and smithing recipes are not crafting table recipes, so the
listener does not check them.

The Alchemy Bench lists only `recipes:alchemy`, so vanilla recipes are refused there.
The Jeweller's Table also lists `crafting_table`, so it works as a normal crafting
table as well.

## Recipe files

`RecipesPlugin::onEnable()` loads `resources/recipes` with `loadDirectory()` and logs
`getSkipped()`:

```php
$result = $recipes->loadDirectory($this->getResourcePath('recipes'));
foreach($result->getSkipped() as $identifier => $reason){
    $this->getLogger()->warning("Recipe $identifier was not loaded: $reason");
}
```

| File | Type | Shows | Result |
| --- | --- | --- | --- |
| `alchemy/murky_tonic.json` | shapeless | `//` and `/* */` comments, `"count": 3`, two results, custom tag | loaded |
| `brewing/long_night_vision.json` | brewing mix | `minecraft:potion_type:nightvision` to `long_nightvision`, all three containers | loaded |
| `brewing/splash_from_pollen.json` | brewing container | potion to splash potion | loaded |
| `crafting/prospector_charm.json` | shapeless | `"data": 32767` (any damage), `{"item": "minecraft:wool", "data": 4}` | loaded |
| `jewellery/jewel_case.json` | shaped | `"minecraft:wool:4"`, `"data": -1`, `{"tag": "minecraft:planks"}` | loaded |
| `jewellery/moonstone_amulet.json` | shaped | `group`, `priority`, `unlock` (read, no effect), unused key `X` (ignored) | loaded |
| `shared/moonstone_lens.json` | shaped | two table tags: one recipe per tag | loaded |
| `smelting/moon_glass.json` | furnace | output `minecraft:stained_glass:3` (light blue stained glass) | loaded |
| `unsupported/gilded_ring_upgrade.json` | smithing transform | | skipped |
| `unsupported/moonstone_trim.json` | smithing trim | | skipped |
| `unsupported/moonstone_reduction.json` | material reduction | | skipped |
| `unsupported/silver_inlay.json` | shapeless | an item from an add-on that is not installed | skipped |
| `unsupported/fox_charm.json` | shapeless | a Molang `data` value | skipped |

A file that is not valid recipe JSON stops the load with an exception that names the
file and the recipe; skipped recipes do not.

## Build

```bash
python3 tools/generate_assets.py           # textures, atlas JSON, manifest, pack icon (needs Pillow)
python3 tools/build.py --php /path/to/php  # dist/: both PHARs, CustomiesRecipes.mcpack, install ZIP, SHA256SUMS.txt
```

The generator is deterministic and checks that every item and block in
`src/Workshop.php` has a drawing.

## Tests

```bash
php tests/recipes.php /path/to/axolotl-checkout
python3 tests/server.py /path/to/axolotl-checkout --php /path/to/php --port 19355 [--hashed-ids]
```

`tests/recipes.php` registers everything against the host's vanilla recipes and
checks each recipe with the host's `CraftingManager`: shaped and shapeless matching
(including a renamed ingredient and vanilla planks recipes with Driftwood Planks),
stonecutter, cartography and smithing types, each furnace type, potion, splash and
lingering brewing, item brewing and container changes, the 8 loaded and 5 skipped
files, `RecipeListener` allowing or cancelling 9 recipes in 4 windows (36 cases), and the
crafting packet: 3 recipes tagged `recipes:alchemy` and 4 tagged `recipes:jewellery`,
encoded and decoded. It also checks that every item has lore, that every texture
exists in the pack, and that `/crecipes kit` gives all 20 items and blocks.

`tests/server.py` builds the PHARs, starts a real server on the given port with a
probe plugin, and checks the startup log, the live recipe counts, `/crecipes list`
run from the console, that `RecipeListener` is registered, the crafting packet sent through the event system,
and the crafting tags of both tables placed in the world. `--hashed-ids` runs it
with hashed block network IDs (Axolotl 5.52.0 and later).

Both pass on Axolotl 5.51.3, 5.51.4, 5.52.0 (also with hashed IDs) and the
`bedrock-1.26.70` branch.

## Not verified

No Bedrock client was connected. Not checked in game: the textures, the recipe book
at the custom tables, crafting through the client's crafting screen, whether the
client lets custom items into brewing stand bottle slots (the server brews them),
and whether the smithing table screen shows a shapeless `smithing_table` recipe
(current clients use template recipes there).
