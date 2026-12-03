<!-- title: Recipes and custom crafting tables | description: The feat/recipes branch adds CustomiesRecipes for crafting, stonecutter, furnace and brewing recipes, a Bedrock recipe file loader and recipes that only custom crafting tables show and craft. -->
The `feat/recipes` branch adds a recipe API to Customies. It covers crafting, stonecutter, cartography, smithing, furnace and brewing recipes for custom items. It also adds a loader for Bedrock behavior pack recipe files, and recipes that only a custom crafting table shows and crafts. It builds on `feat/ai-made` and [1.11.0](wiki-1-11.html), and is listed under 1.12.0 (unreleased) in the changelog.

## Summary

| Commit | Change |
| --- | --- |
| `cc268ec` | `src/recipe/`: `CustomiesRecipes`, `Ingredient`, `RecipeItem`, `BedrockRecipeLoader`, `RecipeLoadResult`, `RecipeSkipped`, `RecipeListener`. `ItemTagsComponent` tags are added to the server's tag map. `Customies::onEnable()` registers `RecipeListener`. Adds `docs/recipes.md` and its website page, `tests/recipes.php`, a recipe check in `tests/hashed-ids.php`, and a CI step. |
| `da2d643`, `24e4e6c` | Adds `BRANCH-CHANGES.md`, the branch change record. Removes `proxy/waterdogpe/build/CustomiesProxy.jar`, a build output that was committed by accident. |
| `63e4533` | Adds the [CustomiesRecipes example plugin](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/recipes/examples/CustomiesRecipes). Ingredients ignore NBT. `item:data` strings accept any-data values. Data values in identifiers are range-checked. Comment errors name the file. CI steps for the example. |
| `b243615` | `BRANCH-CHANGES.md` records the example plugin |
| `affe427` | The 1.11.1 fixes from `feat/ai-made` (doctor `--server`, readable hash collisions, converter error paths, `restart-server.py --port`); see [1.11.0](wiki-1-11.html#after-1110-on-featai-made) |

The target stays Axolotl API 5.51.0 (Minecraft 26.60). No existing public signature changes. The changes in behavior are listed under [Upgrading](#upgrading).

## What changed and why

### Custom crafting tables had no recipes of their own

`CraftingTableComponent` already existed. It tells the client that a custom block is a crafting table and which `crafting_tags` its recipe book shows. The server had no way to give those tags recipes:

- The host sends every shaped and shapeless crafting recipe with the block name `crafting_table`.
- Its `CraftingManager` has no concept of a table tag.

So a recipe could not be limited to one custom table, and a custom table could not refuse vanilla recipes.

This branch records a tag for each crafting recipe. It rewrites the crafting packet so those recipes carry their tag, and cancels crafts made at the wrong table.

### Recipes needed host objects built by hand

Plugins had to build PocketMine `ShapedRecipe`, `FurnaceRecipe` and `PotionTypeRecipe` objects themselves, from `Item` instances. `CustomiesRecipes` takes item identifiers (`'mycontent:ruby'`, `'minecraft:wool:4'`), item tags and counts, and registers one recipe per call.

`brewingPotion()` registers the potion, splash and lingering forms in one call, as a Bedrock `minecraft:recipe_brewing_mix` file does.

### Recipe files from behavior packs could not be reused

Content often already has Bedrock `recipes/*.json` files. `loadDirectory()`, `loadFile()` and `loadJson()` read them. Recipes that cannot run on the server are listed in the result instead of stopping the load. Examples are smithing templates, items the server does not have and Molang data values.

### Item tags were client-only

`ItemTagsComponent` sends tags to the client. The server's tag ingredients (`TagWildcardRecipeIngredient`) read `ItemTagToIdMap`, which did not list Customies items. So the server did not accept a custom item where a recipe takes a tag, even when the item declared that tag.

`CustomiesItemFactory::registerItem()` now adds each tag to that map.

### Ingredients compared NBT that the client ignores

The host compares NBT when an `ExactRecipeIngredient` has any. The client matches by item ID and data value only. So a custom item whose constructor sets lore made every recipe using it refuse renamed stacks and stacks saved with older lore.

`Ingredient::item()` now clears the ingredient's NBT. This bug was found and fixed while building the example.

## How it works

### Registration

`CustomiesRecipes` is a thin layer over the host `CraftingManager`. Each method does three things:

1. Resolves identifiers with `RecipeItem` and ingredients with `Ingredient`.
2. Builds the host recipe object.
3. Registers it immediately.

`CustomiesRecipes::getInstance()` uses `Server::getInstance()->getCraftingManager()`. `new CustomiesRecipes($manager)` targets another manager; the tests use this.

| Call | Host recipe | Crafted at |
| --- | --- | --- |
| `shaped()` with `crafting_table` | `ShapedRecipe` | inventory grid, vanilla crafting table, custom tables that list `crafting_table` |
| `shaped()` with a custom tag | `ShapedRecipe`, tag kept by Customies | custom tables that list the tag |
| `shapeless()` with `crafting_table` or a custom tag | `ShapelessRecipe`, `ShapelessRecipeType::CRAFTING` | as for `shaped()` |
| `shapeless()` with `stonecutter`, or `stonecutter()` | `ShapelessRecipeType::STONECUTTER` | stonecutter |
| `shapeless()` with `cartography_table` | `ShapelessRecipeType::CARTOGRAPHY` | cartography table |
| `shapeless()` with `smithing_table` | `ShapelessRecipeType::SMITHING` | smithing table (see [limits](#limits-and-what-was-not-verified)) |
| `furnace()` | one `FurnaceRecipe` per `FurnaceType` | furnace, blast furnace, smoker, campfire, soul campfire |
| `brewingMix()`, `brewingPotion()` | `PotionTypeRecipe` | brewing stand |
| `brewingContainer()` | `PotionContainerChangeRecipe` | brewing stand |

The host recipe object has no tag field. `CustomiesRecipes` keeps custom tags in a `WeakMap<CraftingRecipe, string>`. `getTableTag()` reads it, and `crafting_table` is the default.

The map belongs to the instance. `RecipeListener` reads `CustomiesRecipes::getInstance()`, so plugins must register table recipes through `getInstance()`.

### Item tags on the server

`CustomiesItemFactory::registerItem()` reads the item's `minecraft:tags` component and adds the item to each tag:

```php
// Server-side recipe tag ingredients (such as minecraft:planks) read this map, not the client item_tags list.
$tagsComponent = $item instanceof ItemComponents ? $item->getComponent('minecraft:tags') : null;
foreach($tagsComponent?->getValue()['tags'] ?? [] as $tag){
    ItemTagToIdMap::getInstance()->addIdToTag($tag, $identifier);
}
```

In the example, Driftwood Planks have `new ItemTagsComponent(['minecraft:planks', 'recipes:driftwood'])`. The host's own vanilla recipes for sticks, the crafting table and the chest accept them (checked with `CraftingManager::matchRecipe()`).

### Recipe network IDs and the crafting packet

The host builds one `CraftingDataPacket` per `CraftingManager` in `CraftingDataCache::getCache()`. It caches the packet until a recipe is registered (`getRecipeRegisteredCallbacks()`). The packet is built like this:

- **Crafting recipes.** Each recipe gets the network ID `index in getCraftingRecipeIndex() + CraftingDataCache::RECIPE_ID_OFFSET`, where the offset is 1.
  - Shaped entries always have the block name `crafting_table`.
  - Shapeless entries have `crafting_table`, `stonecutter`, `cartography_table` or `smithing_table`, by type.
- **Furnace recipes.** These follow as shapeless entries with furnace block names. Their network IDs continue after the last crafting recipe and are not used by the client.
- **Brewing recipes.** These go into separate lists as numeric item IDs and meta. The host's converter requires a plain item descriptor for them and throws `AssumptionFailedError` for anything else. This is why brewing ingredients cannot be item tags.

The host sends the packet to each player once, during spawn (`PreSpawnPacketHandler`). The send fires `DataPacketSendEvent`.

`RecipeListener::onDataPacketSend()` (priority `HIGHEST`) does nothing unless `hasCustomTables()` is true. Otherwise it:

1. Maps the network ID of every recipe with a custom tag to that tag.
2. Clones the packet.
3. Replaces each shaped or shapeless entry whose ID has a custom tag and whose block name is `crafting_table` with an entry that has the tag as block name. Every other field is kept: recipe ID, inputs, outputs, UUID, priority, symmetry, unlocking requirement and network ID.

The rewrite is cached per packet object in a `WeakMap`. All players share one rewrite until a recipe is registered and the host builds a new packet. Furnace and brewing entries are never touched.

Because network IDs do not change, the host still resolves a craft request to the same `CraftingRecipe`. Only the block name the client sees changes.

With the example plugin loaded, the rewritten packet has 3 entries tagged `recipes:alchemy` and 4 tagged `recipes:jewellery`. The real server test measured:

| Hosts | Crafting recipes | Encoded packet |
| --- | --- | --- |
| 5.51.3 and the 1.26.70 branch | 2199 | 484738 bytes |
| 5.51.4 and 5.52.0 | 2215 | 488463 bytes |

### Checking the table when a player crafts

The client asks to craft by recipe network ID. The host looks up the recipe, builds a `CraftingTransaction` and fires `CraftItemEvent`.

`RecipeListener::onCraft()` (priority `LOWEST`) handles shaped recipes and `CRAFTING`-type shapeless recipes:

1. It reads the recipe's tag with `getTableTag()`.
2. It gets the tags of the player's open window with `stationTags()`:
   - `CraftingTableInventory`: the tags of the block at the window's position (`blockTags()`). That is the `crafting_tags` of its `CraftingTableComponent`, or `crafting_table` for any other block, including the vanilla crafting table.
   - Any other window, or none: `crafting_table`, which is the inventory grid.
3. It cancels the event when the recipe's tag is not in that list.

Stonecutter, cartography and smithing recipes are sent with their own block names and are not checked.

The result in the example plugin, checked for 9 recipes in 4 windows (36 cases):

| Recipe tag | Inventory grid | Vanilla crafting table | Alchemy Bench (`recipes:alchemy`) | Jeweller's Table (`recipes:jewellery`, `crafting_table`) |
| --- | --- | --- | --- | --- |
| `recipes:alchemy` | cancelled | cancelled | allowed | cancelled |
| `recipes:jewellery` | cancelled | cancelled | cancelled | allowed |
| `crafting_table` | allowed | allowed | cancelled | allowed |

### Loading recipe files

`BedrockRecipeLoader` handles one file in these steps:

1. Strips a UTF-8 byte order mark and `//` and `/* */` comments outside strings.
2. Decodes the JSON and finds the single `minecraft:recipe_*` object.
3. Validates the body and resolves every item into a registration closure. Nothing is registered yet.
4. Claims the identifier.
5. Runs the closure.

Problems fall into two kinds:

| Kind | What happens |
| --- | --- |
| Invalid data | The loader throws `InvalidArgumentException` naming the file and recipe. Nothing from that file is registered. |
| Valid Bedrock data the server cannot run | The recipe is skipped. The loader records the reason in `RecipeLoadResult::getSkipped()` and does not claim the identifier. |

If registration fails, the identifier is released again.

`loadDirectory()` loads every `.json` file in the folder and its subfolders, in sorted path order. The match on `.json` ignores case.

## API reference

All classes are in `customiesdevs\customies\recipe`. Methods throw `InvalidArgumentException` for invalid input unless noted.

### CustomiesRecipes

```php
final class CustomiesRecipes {
    use SingletonTrait;

    public const CRAFTING_TABLE = 'crafting_table';
    public const STONECUTTER = 'stonecutter';
    public const CARTOGRAPHY_TABLE = 'cartography_table';
    public const SMITHING_TABLE = 'smithing_table';
    public const BREWING_STAND = 'brewing_stand';
    /** Tag => FurnaceType: furnace, blast_furnace, smoker, campfire, soul_campfire. */
    public const FURNACE_TAGS = [/* ... */];
    public const POTION_CONTAINERS = ['minecraft:potion', 'minecraft:splash_potion', 'minecraft:lingering_potion'];

    public function __construct(private ?CraftingManager $manager = null);
    public function getCraftingManager(): CraftingManager;

    public function shaped(array $pattern, array $key, Item|string|array $result, string $tag = self::CRAFTING_TABLE): ShapedRecipe;
    public function shapeless(array $ingredients, Item|string|array $result, string $tag = self::CRAFTING_TABLE): ShapelessRecipe;
    public function stonecutter(Item|string|RecipeIngredient $input, Item|string $result): ShapelessRecipe;
    public function furnace(Item|string|RecipeIngredient $input, Item|string $result, string|array $tags = 'furnace'): array;
    public function brewingMix(Item|string|RecipeIngredient $input, Item|string|RecipeIngredient $reagent, Item|string $output): PotionTypeRecipe;
    public function brewingPotion(PotionType $input, Item|string|RecipeIngredient $reagent, PotionType $output): array;
    public function brewingContainer(string $input, Item|string|RecipeIngredient $reagent, string $output): PotionContainerChangeRecipe;

    public function getTableTag(CraftingRecipe $recipe): string;
    public function hasCustomTables(): bool;

    public function loadJson(string $json, string $source = 'recipe'): RecipeLoadResult;
    public function loadFile(string $path): RecipeLoadResult;
    public function loadDirectory(string $path): RecipeLoadResult;

    public static function isValidTableTag(string $tag): bool;
}
```

**Shaped and shapeless recipes**

| Method | Notes |
| --- | --- |
| `shaped()` | `$pattern` is up to three rows of up to three characters; a space is an empty slot. `$key` maps each character to an `Item`, an identifier or a `RecipeIngredient`. `$result` is one item or a list. `$tag` is `crafting_table` or a custom table tag. Station tags fail with `Shaped recipes cannot use the 'stonecutter' tag` (likewise for the other stations). Pattern errors come from the host, e.g. `Shaped recipe rows must all have the same length (expected 2, got 1)`. A host `TypeError` is rethrown as `Invalid shaped recipe: ...`. |
| `shapeless()` | An `Item` with count N counts as N ingredients. `$tag` may also be `stonecutter`, `cartography_table` or `smithing_table`. With no ingredients it fails with `Shapeless recipes need at least one ingredient`. With more than nine the host fails with `Shapeless recipes cannot have more than 9 ingredients`. |
| `stonecutter()` | `shapeless([$input], $result, 'stonecutter')`. An `Item` input's count is set to 1. |

**Furnace and brewing recipes**

| Method | Notes |
| --- | --- |
| `furnace()` | Registers one `FurnaceRecipe` per tag and returns `list<FurnaceRecipe>`. An unknown tag fails with `Unknown furnace tag 'kiln'; use one of furnace, blast_furnace, smoker, campfire, soul_campfire`. `$result` is one item; the signature does not accept a list. |
| `brewingMix()` | Brews item to item. The input and reagent must be items or `Ingredient::anyMeta()`. A tag fails with `The brewing reagent must be an item, not an item tag` (or `input`). |
| `brewingPotion()` | Registers three `PotionTypeRecipe`s, one per entry in `POTION_CONTAINERS`, and returns them. |
| `brewingContainer()` | `$input` and `$output` are container identifiers such as `minecraft:splash_potion`. The potion type is kept. |

**Tables and recipe files**

| Method | Notes |
| --- | --- |
| `getTableTag()` | The custom tag the recipe was registered with, or `crafting_table`. |
| `hasCustomTables()` | True once any recipe has a custom tag. |
| `loadJson()`, `loadFile()`, `loadDirectory()` | See [Recipe file rules](#recipe-file-rules). `$source` names the string in error messages. |
| `isValidTableTag()` | 1-64 characters from `A-Z a-z 0-9 _ . : -`. |

An unknown identifier anywhere fails with `Unknown item 'nope:thing'`.

`claimIdentifier()`, `releaseIdentifier()`, `furnaceTagNames()`, `isShapelessStation()` and `isKnownStation()` are public but marked `@internal`; they serve the loader.

### Ingredient

```php
final class Ingredient {
    public static function of(Item|string|RecipeIngredient $value): RecipeIngredient;
    public static function item(Item|string $item): ExactRecipeIngredient;
    public static function tag(string $tag): TagWildcardRecipeIngredient;
    public static function anyMeta(string $identifier): MetaWildcardRecipeIngredient;
}
```

| Method | Behavior |
| --- | --- |
| `of()` | A `RecipeIngredient` is returned unchanged. Anything else goes through `item()`. |
| `item()` | Matches exactly this item by ID and data value. The count is set to 1 and NBT is cleared. Air fails with `Recipe ingredients cannot be air`. |
| `tag()` | Matches any item with the tag, including Customies items whose `ItemTagsComponent` lists it. The tag is 1-256 characters with no whitespace; otherwise it fails with `Invalid item tag '...'`. |
| `anyMeta()` | Matches the item with any damage or data value, keyed by the identifier the server saves it with. |

To require NBT on purpose, pass `new ExactRecipeIngredient($item)` yourself. `of()` keeps it, and the host then compares NBT: a paper renamed "Map of the Moon" passed this way refused plain paper. The client does not check NBT, so it shows the recipe for any stack of that item.

### RecipeItem

```php
final class RecipeItem {
    public const POTION_TYPE_PREFIX = 'minecraft:potion_type:';

    public static function get(string $identifier, int $count = 1): Item;
    public static function tryGet(string $identifier, int $count = 1, int $data = 0): ?Item;
    public static function potionType(string $name): ?PotionType;
    public static function potion(string $container, PotionType $type): Item;
    public static function savedId(Item $item): string;
}
```

| Method | Behavior |
| --- | --- |
| `get()` | Same as `tryGet()`, but an unknown item fails with `Unknown item '...'`. |
| `tryGet()` | Returns null for an unknown item. Throws for a count outside 1-255, a data value outside 0-32767, or a data value given both in the identifier and as `$data`. |
| `potionType()` | Accepts `awkward`, `long_nightvision` or `minecraft:potion_type:strong_healing`. Underscores are ignored, and `speed` and `decay` mean swiftness and wither. |
| `potion()` | A container holding the potion type. |
| `savedId()` | The identifier the server saves the item with. For example, `minecraft:wool:4` gives `minecraft:yellow_wool`. |

How `tryGet()` resolves an identifier:

1. A trailing `:<digits>` is the data value (`minecraft:wool:4`).
2. With data 0, `StringToItemParser` is tried first.
3. Otherwise, or when that fails, the legacy upgrader and the item deserializer are used, so old IDs with data values resolve.

### RecipeLoadResult

```php
final class RecipeLoadResult {
    public function __construct(private array $loaded = [], private array $skipped = []);
    /** @return list<string> Identifiers registered, in load order. */
    public function getLoaded(): array;
    /** @return array<string, string> Reason by identifier, for recipes that were not registered. */
    public function getSkipped(): array;
    public function count(): int; // count(getLoaded())
    public function merge(RecipeLoadResult $other): self;
}
```

### RecipeListener and the internal classes

`RecipeListener` is `@internal`. `Customies::onEnable()` registers it, so plugins do not register it themselves. Its static helpers are public and are what the tests call.

```php
final class RecipeListener implements Listener {
    /** @priority HIGHEST */
    public function onDataPacketSend(DataPacketSendEvent $event): void;
    /** @priority LOWEST */
    public function onCraft(CraftItemEvent $event): void;

    public static function withTableTags(CraftingDataPacket $packet, CustomiesRecipes $recipes): CraftingDataPacket;
    /** @return list<string> */
    public static function stationTags(?Inventory $window): array;
    /** @return list<string> */
    public static function blockTags(Block $block): array;
    public static function isTableRecipe(CraftingRecipe $recipe): bool;
}
```

The other internal classes:

- **`BedrockRecipeLoader`** is `@internal`. Use the `load*()` methods of `CustomiesRecipes`.
- **`RecipeSkipped`** is an `@internal` `RuntimeException`. The loader throws it and catches it, turning it into a `getSkipped()` entry. It never reaches plugin code.

## Recipe file rules

### The file

- **Size.** At most 1 MiB.
- **Comments.** A UTF-8 byte order mark is allowed, and so are `//` and `/* */` comments outside strings. An unterminated `/*` fails with `<file>: Unterminated /* comment`.
- **Root.** The root is one JSON object with exactly one `minecraft:recipe_*` key, whose value is an object. Other keys such as `format_version` are ignored.
- **Identifier.** `description.identifier` is required. Identifiers are unique across everything loaded through the instance: a second use fails with `Recipe '<id>' is already registered`.
- **Ignored keys.** `priority`, `group`, `unlock` and `assume_symmetry` are read but have no effect: the host gives every recipe priority 50 and unlocks every recipe.

### Recipe types

| Type | Keys | Tags |
| --- | --- | --- |
| `minecraft:recipe_shaped` | `pattern` (list of strings), `key` (one-character symbols, not a space), `result` | `crafting_table` or custom tags |
| `minecraft:recipe_shapeless` | `ingredients` (1-9 after counts; each `count` 1-9), `result` | `crafting_table`, `stonecutter`, `cartography_table`, `smithing_table` or custom tags |
| `minecraft:recipe_furnace` | `input`, `output` (one item) | `furnace`, `blast_furnace`, `smoker`, `campfire`, `soul_campfire` |
| `minecraft:recipe_brewing_mix` | `input`, `reagent`, `output`: both potion types (`minecraft:potion_type:<name>`, registered for all three containers) or both items | exactly `["brewing_stand"]` |
| `minecraft:recipe_brewing_container` | `input`, `reagent`, `output` (container items) | exactly `["brewing_stand"]` |

`tags` must be a non-empty list of valid tags. Duplicates are removed, and a recipe with several tags is registered once per tag.

Key symbols that the pattern does not use are ignored without being resolved, even when they name an unknown item.

### Ingredients and results

| Form | Meaning |
| --- | --- |
| `"minecraft:stick"` | The item. |
| `"minecraft:wool:4"` | The item with data value 4. |
| `{"item": "minecraft:wool", "data": 4}` | The same. |
| `"minecraft:shears:-1"`, `{"item": "minecraft:shears", "data": 32767}` | Any data value. The data may be `-1` or `32767`, in either form; ingredients only. |
| `{"tag": "minecraft:planks"}` | Any item with the tag; ingredients only. `tag` cannot be combined with `item`. |
| `{"item": "...", "count": 3}` | In `ingredients`, three ingredients. In a result, a stack of three (1-255). |

Rules for results:

- A result is an object, a string or a list of them.
- It needs an exact data value: any-data fails with `result: a result needs an exact data value`.
- It cannot be a tag.

Giving the data value both in the identifier and in `data` fails with `... gives a data value twice`.

### Skipped recipes

Skipped recipes are listed in `getSkipped()` and do not stop the load:

| Cause | Reason in `getSkipped()` |
| --- | --- |
| `minecraft:recipe_smithing_transform` | `smithing transform recipes are not supported by the server crafting system` |
| `minecraft:recipe_smithing_trim` | `smithing trim recipes are not supported by the server crafting system` |
| `minecraft:recipe_material_reduction` | `material reduction recipes are not supported by the server crafting system` |
| Any other `minecraft:recipe_*` type | `minecraft:recipe_furnace_special is not a recipe type this server supports` |
| An item the server does not have | `unknown item 'silverworks:silver_ingot'` (with ` with data N` when a data value was given) |
| A non-numeric `data` value, such as Molang | `ingredients[0]: data values other than numbers (such as Molang) are not supported` |
| An unknown potion type | `unknown potion type 'minecraft:potion_type:flight'` |

### Errors

Any other problem throws `InvalidArgumentException` with the message `<source> (<identifier>): <problem>`, or `<source>: <problem>` before the identifier is known.

With `loadDirectory()`, files loaded before the failing file stay registered. The failing file and the files after it are not loaded.

## The example plugin

[examples/CustomiesRecipes](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/recipes/examples/CustomiesRecipes) is the Moonstone Workshop: 16 items, 4 blocks, 27 recipes registered in PHP, and 13 recipe files (8 loaded, 5 skipped on purpose). Every item and block has lore saying what it demonstrates.

| Piece | Demonstrates |
| --- | --- |
| [src/RecipeBook.php](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/recipes/examples/CustomiesRecipes/src/RecipeBook.php) | 19 calls that register 27 recipes, covering every method of `CustomiesRecipes`. |
| [src/WorkshopBlock.php](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/recipes/examples/CustomiesRecipes/src/WorkshopBlock.php) | Two custom crafting tables. The Alchemy Bench lists `recipes:alchemy`. The Jeweller's Table lists `recipes:jewellery` and `crafting_table`. |
| [src/Workshop.php](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/recipes/examples/CustomiesRecipes/src/Workshop.php) | Content list. Driftwood Planks have the `minecraft:planks` tag. |
| [src/RecipesPlugin.php](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/recipes/examples/CustomiesRecipes/src/RecipesPlugin.php) | Items and blocks registered in `onLoad()`, recipes in `onEnable()`. `getSkipped()` is logged. `/crecipes list` and `/crecipes kit`. |
| [resources/recipes/](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/recipes/examples/CustomiesRecipes/resources/recipes) | JSONC; `minecraft:wool:4`; data `-1` and `32767`; a tag key; two table tags; ignored `group`/`priority`/`unlock`; an unused key; a furnace output with data; potion type and container brewing; five skipped recipes. |
| [tools/generate_assets.py](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/recipes/examples/CustomiesRecipes/tools/generate_assets.py) | Original 16×16 textures drawn with Pillow, the atlas files, the manifest and the pack icon. The output is deterministic. |
| [tools/build.py](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/recipes/examples/CustomiesRecipes/tools/build.py) | Both PHARs, `CustomiesRecipes.mcpack`, an install zip and `SHA256SUMS.txt`. |

## Tools and tests

```bash
# Library: item lookup, tags, every recipe type, server matching, file rules, the packet.
php tests/recipes.php /path/to/axolotl
# Example: every recipe through the host CraftingManager, 36 table cases, the packet.
php examples/CustomiesRecipes/tests/recipes.php /path/to/axolotl
# Example on a real server (pick a free UDP port); --hashed-ids needs Axolotl 5.52.0 or later.
python3 examples/CustomiesRecipes/tests/server.py /path/to/axolotl --php /path/to/php --port 19355 [--hashed-ids]
# Assets and packages.
python3 examples/CustomiesRecipes/tools/generate_assets.py
python3 examples/CustomiesRecipes/tools/build.py --php /path/to/php
```

**`examples/CustomiesRecipes/tests/recipes.php`** loads the host's vanilla recipes with `CraftingManagerFromDataHelper` and adds the example. It then checks:

- the expected counts: +19 crafting recipes; furnace +3, blast furnace, smoker, campfire and soul campfire +1 each; +10 potion type recipes; +2 container recipes
- that each recipe matches through the host matching methods
- the 8 loaded and 5 skipped files, with their reasons
- `RecipeListener::onCraft()` with stand-in player and world objects
- `/crecipes kit`
- that the retagged packet encodes and decodes

**`tests/server.py`** starts PocketMine with the example and a probe plugin. It checks:

- the startup log and the live recipe counts
- that `RecipeListener` is registered once for `CraftItemEvent` at `LOWEST`
- a `DataPacketSendEvent` sent through the event system
- `/crecipes list` run from the console
- `stationTags()` for both tables placed in the world

It fails on any `ERROR`, `CRITICAL` or exception in the log.

CI runs both, plus the hashed-ID server run on matrix hosts with `hashed: true`.

Results with the final code (commit `63e4533`), on local checkouts:

| Host | Existing suite | `tests/recipes.php` (library) | Example host test | Example server test |
| --- | --- | --- | --- | --- |
| Axolotl 5.51.3 | pass | pass | pass | pass |
| Axolotl 5.51.4 | pass | pass | pass | pass, also with `--hashed-ids` |
| Axolotl 5.52.0 | pass | pass | pass | pass, also with `--hashed-ids` |
| `bedrock-1.26.70` branch | pass | pass | pass | pass |

The existing suite here means:

- `tools/doctor.php`
- `tests/protocol.php`, `restarts.php`, `mc2660.php`, `versions.php`, `hashed-ids.php` and `run.php`
- the two Showcase tests

`tests/hashed-ids.php` reports a skip on hosts without hashed block network IDs (5.51.3 and the 1.26.70 branch). The Axolotl 5.51.0 and protocol-master hosts were not available locally; the CI run of the example commit passed on all six matrix hosts (5.51.0, 5.51.3, 5.52.0, stable, protocol-master and `bedrock-1.26.70`), with the hashed server step on 5.52.0 and stable.

## Worked examples

All of these ran: the plugin code on a real server, the edge cases in a script against Axolotl 5.51.3.

### PHP recipes

From `RecipeBook::register()`:

```php
use customiesdevs\customies\recipe\CustomiesRecipes;
use customiesdevs\customies\recipe\Ingredient;
use customiesdevs\customies\recipe\RecipeItem;
use pocketmine\item\PotionType;

$recipes = CustomiesRecipes::getInstance();

// An item tag ingredient (any planks, including Driftwood Planks) and an any-damage ingredient.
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
// A result count, and an Item of count 4 that stands for four ingredients.
$recipes->shaped(['BB', 'BB'], ['B' => 'recipes:moonstone_block'], RecipeItem::get('recipes:moonstone_bricks', 4));
$recipes->shapeless([RecipeItem::get('recipes:moonstone_dust', 4)], 'recipes:moonstone');
// Other stations.
$recipes->stonecutter('recipes:moonstone', RecipeItem::get('recipes:moonstone_dust', 4));
$recipes->shapeless(['minecraft:paper', 'recipes:moonstone_dust'], 'recipes:star_chart', CustomiesRecipes::CARTOGRAPHY_TABLE);
$recipes->furnace('recipes:glowcap', 'recipes:roasted_glowcap', ['furnace', 'smoker', 'campfire', 'soul_campfire']);
// Brewing: three containers, item to item, and a container change.
$recipes->brewingPotion(PotionType::AWKWARD, 'recipes:roasted_glowcap', PotionType::NIGHT_VISION);
$recipes->brewingMix('recipes:murky_tonic', 'recipes:moonstone_dust', 'recipes:moonlight_tonic');
$recipes->brewingContainer('minecraft:splash_potion', 'recipes:cloud_pollen', 'minecraft:lingering_potion');
// Only at a table whose CraftingTableComponent lists recipes:jewellery.
$recipes->shaped(
    [' N ', 'NMN', ' N '],
    ['N' => 'minecraft:gold_nugget', 'M' => 'recipes:moonstone'],
    'recipes:moonstone_ring',
    'recipes:jewellery'
);
```

### A custom crafting table

The block sends a `CraftingTableComponent` and opens a crafting window. Customies does the rest:

```php
use customiesdevs\customies\block\component\CraftingTableComponent;
use pocketmine\block\inventory\CraftingTableInventory;

// In the block constructor. The Jeweller's Table also lists crafting_table, so vanilla recipes work there too.
$this->addComponent(new CraftingTableComponent(['recipes:jewellery', 'crafting_table'], "Jeweller's Table"));

public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []): bool {
    $player?->setCurrentWindow(new CraftingTableInventory($this->position));
    return true;
}
```

The server test placed both tables in a real world at (1, 70, 1) and (3, 70, 1). For windows opened at those positions, `stationTags()` returned `['recipes:alchemy']` and `['recipes:jewellery', 'crafting_table']`.

### A recipe file with comments

`resources/recipes/alchemy/murky_tonic.json`, loaded as is:

```json
// Bedrock packs may contain comments, so the loader accepts JSON with comments (JSONC).
{
  "format_version": "1.20.10",
  "minecraft:recipe_shapeless": {
    "description": {
      "identifier": "recipes:murky_tonic"
    },
    /* Only the Alchemy Bench, whose CraftingTableComponent lists this tag, shows and crafts this recipe. */
    "tags": ["recipes:alchemy"],
    "ingredients": [
      { "item": "minecraft:glass_bottle", "count": 3 }, // "count" repeats an ingredient: three bottles
      "recipes:glowcap",
      { "item": "minecraft:water_bucket" }
    ],
    // A list of results: the tonics, and the bucket back, like the vanilla cake recipe.
    "result": [
      { "item": "recipes:murky_tonic", "count": 3 },
      { "item": "minecraft:bucket" }
    ]
  }
}
```

### Loading a folder and logging what was skipped

```php
protected function onEnable(): void {
    $recipes = CustomiesRecipes::getInstance();
    $this->phpRecipes = RecipeBook::countRecipes(RecipeBook::register($recipes));
    $this->files = $recipes->loadDirectory($this->getResourcePath('recipes'));
    foreach($this->files->getSkipped() as $identifier => $reason){
        $this->getLogger()->warning("Recipe $identifier was not loaded: $reason");
    }
    $this->getLogger()->info($this->phpRecipes . ' recipes registered in PHP; recipe files: ' . $this->files->count() . ' loaded, ' . count($this->files->getSkipped()) . ' skipped');
}
```

Startup log on a real server (all four hosts):

```text
[CustomiesRecipes] Recipe recipes:fox_charm was not loaded: ingredients[0]: data values other than numbers (such as Molang) are not supported
[CustomiesRecipes] Recipe recipes:gilded_ring_upgrade was not loaded: smithing transform recipes are not supported by the server crafting system
[CustomiesRecipes] Recipe recipes:moonstone_reduction was not loaded: material reduction recipes are not supported by the server crafting system
[CustomiesRecipes] Recipe recipes:moonstone_trim was not loaded: smithing trim recipes are not supported by the server crafting system
[CustomiesRecipes] Recipe recipes:silver_inlay was not loaded: unknown item 'silverworks:silver_ingot'
[CustomiesRecipes] 27 recipes registered in PHP; recipe files: 8 loaded, 5 skipped
```

`/crecipes list` from the console then prints `[Recipes] 27 PHP recipes, 8 recipe files loaded, 5 skipped`, followed by the same five reasons.

### Loader edge cases

Each line was loaded with `loadJson()` or `loadDirectory()` against an empty `CraftingManager`:

| Input | Result |
| --- | --- |
| A folder with `a.json` (valid), `b.json` (no `tags`), `c.json` (valid) | `<dir>/b.json (t:b): tags must be a non-empty list`; 1 recipe registered (`a.json`) |
| Shaped key `"Q": "nope:missing"` not used by the pattern | loaded |
| `minecraft:recipe_furnace_special` | skipped: `... is not a recipe type this server supports` |
| Shaped key `{"item": "minecraft:stick", "count": 3}` | loaded; the count is ignored |
| Shaped recipe with `"tags": ["stonecutter"]` | `sc.json (t:sc): shaped recipes cannot use the 'stonecutter' tag` |
| A skipped `smithing_trim` with identifier `t:dup`, then a shapeless `t:dup` | the second loads: skipped recipes do not claim identifiers |
| Brewing with `["brewing_stand", "crafting_table"]` | `bm.json (t:bm): brewing recipes use the tag 'brewing_stand' only` |
| Result `{"item": "minecraft:wool", "data": 32767}` | `rd.json (t:rd): result: a result needs an exact data value` |
| `{"item": "minecraft:stick", "count": 9}` plus one more ingredient | `ten.json (t:ten): shapeless recipes take at most 9 ingredients` |
| `{/* x "minecraft:recipe_shaped":1}` | `cm.json: Unterminated /* comment` |

### Any data on items that were split

Old IDs whose variants are now separate items keep only the variant the old ID maps to. Output of a check script:

```text
"minecraft:wool:32767" => MetaWildcardRecipeIngredient(minecraft:white_wool)
"minecraft:log:-1" => MetaWildcardRecipeIngredient(minecraft:oak_log)
"minecraft:planks:32767" => MetaWildcardRecipeIngredient(minecraft:oak_planks)
"minecraft:iron_pickaxe:32767" => MetaWildcardRecipeIngredient(minecraft:iron_pickaxe)
anyMeta wool accepts red wool: false
tag minecraft:wool accepts: red wool=true
tag minecraft:logs accepts: spruce log=true
tag minecraft:planks accepts: spruce planks=true
```

For every color or wood type, use `{"tag": "minecraft:wool"}`, `minecraft:logs` or `minecraft:planks`. Keep any-data for damage values such as tools.

## Upgrading

No code changes are needed. Points to know:

- **Registration order.** Register recipes in `onEnable()`, after the items and blocks they use; `RecipeItem::get()` throws for unknown identifiers. Players receive the recipe list when they join, so players already online see new recipes after rejoining.
- **Tags now reach the server.** Customies items with an `ItemTagsComponent` now join those tags on the server. An item tagged `minecraft:planks` is accepted by every vanilla recipe that takes planks; remove the tag if that is not wanted.
- **NBT in ingredients.** Ingredients built from items no longer compare NBT, so names, lore and enchantments on ingredient stacks are ignored. Results keep their NBT. To require NBT on purpose, pass an `ExactRecipeIngredient` directly.
- **Crafting packet.** With any custom-table recipe registered, players receive a rewritten `CraftingDataPacket`. A plugin that reads the packet in `DataPacketSendEvent` at a lower priority than `HIGHEST` sees the host's original.
- **Crafting events.** `CraftItemEvent` for a crafting recipe made at the wrong table is cancelled by a handler at priority `LOWEST`.
- **Recipes built by hand.** Plugins that build host recipe objects directly keep working; those recipes count as `crafting_table` recipes.
- **`item:data` strings in recipe files.** `"minecraft:x:-1"` used to skip the recipe and `"minecraft:x:32767"` used to pick an arbitrary variant; both now mean any data. A data value above 32767 written in an identifier now throws.

## Limits and what was not verified

No Bedrock client was connected at any point. Everything above was checked on the server side: the host's matching functions, the event handlers, and the encoded and decoded packet.

Not verified in game:

- the spawn-time send of the crafting packet. That it goes through `DataPacketSendEvent` was read from the host code; the server test fires the event itself.
- the example textures
- the recipe book at custom tables
- crafting through the client's crafting screen, including how the client reacts to a cancelled craft
- whether the client lets custom items into the brewing stand's slots (the server brews them)
- whether the smithing table screen shows a shapeless `smithing_table` recipe; current clients use template recipes there

Not supported:

- smithing transform and trim recipes, material reduction, and special recipes such as banners, fireworks and maps
- custom furnaces and brewing stands: furnace recipes use the five vanilla furnace tags and brewing uses `brewing_stand`
- recipe unlocking: every recipe is unlocked, as the host does for all recipes
- brewing ingredients that are item tags

The Axolotl 5.51.0 and protocol-master hosts were covered by CI only.
