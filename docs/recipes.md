# Recipes

`CustomiesRecipes` registers crafting, stonecutter, furnace and brewing recipes that
use custom items. It also loads recipe files from a Bedrock behavior pack and gives
custom crafting tables their own recipes.

Register recipes in your plugin's `onEnable()`, after your items and blocks. Players
receive the recipe list when they join, so players already online see new recipes
after they rejoin.

The [CustomiesRecipes example plugin](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/recipes/examples/CustomiesRecipes)
uses everything on this page: every recipe kind, a folder of recipe files with
skipped recipes, and two custom crafting tables.

## Items and ingredients

Wherever a recipe takes an item, you can pass an `Item` or an identifier string:

| Value | Meaning |
| --- | --- |
| `'mycontent:ruby'` | A Customies item, custom block or vanilla item. |
| `'minecraft:wool:4'` | A legacy data value, as Bedrock recipe files allow. |
| `RecipeItem::get('mycontent:ruby', 4)` | An item with a count, for results. |
| `Ingredient::tag('minecraft:planks')` | Any item with this item tag (ingredients only). |
| `Ingredient::anyMeta('minecraft:iron_pickaxe')` | The item with any damage or data value (ingredients only). For every wool color or wood type, use a tag. |

An unknown identifier throws an `InvalidArgumentException` that names it.

Ingredients match by item and data value only, as on the client. A custom item that
sets lore or a name in its constructor is still accepted when a player renames it or
when its saved lore is older. Results keep their lore and name.

Customies items join the tags in their `ItemTagsComponent` on the server too. A ruby
with `new ItemTagsComponent(['minecraft:planks'])` is accepted by vanilla recipes that
take `minecraft:planks`, as it is on a Bedrock server.

## Crafting

```php
use customiesdevs\customies\recipe\CustomiesRecipes;
use customiesdevs\customies\recipe\Ingredient;
use customiesdevs\customies\recipe\RecipeItem;

$recipes = CustomiesRecipes::getInstance();

// Shaped: up to 3×3. A space is an empty slot.
$recipes->shaped(
    ['RRR', 'RRR', 'RRR'],
    ['R' => 'mycontent:ruby'],
    'mycontent:ruby_block'
);

// Shapeless: up to nine ingredients. An item with a count of 2 counts as two ingredients.
$recipes->shapeless(
    ['mycontent:ruby_block'],
    RecipeItem::get('mycontent:ruby', 9)
);

// Several results, and a tag ingredient.
$recipes->shaped(
    ['P P', ' R '],
    ['P' => Ingredient::tag('minecraft:planks'), 'R' => 'mycontent:ruby'],
    [RecipeItem::get('mycontent:ruby_lamp', 2), 'minecraft:stick']
);
```

Mirrored patterns are always accepted, and every recipe is unlocked from the start.
These are the host server's rules for all recipes.

## Stonecutter, furnaces and brewing

```php
$recipes->stonecutter('mycontent:ruby_block', RecipeItem::get('mycontent:ruby_tiles', 4));

// One recipe per furnace: furnace, blast_furnace, smoker, campfire, soul_campfire.
$recipes->furnace('mycontent:ruby_ore', 'mycontent:ruby', ['furnace', 'blast_furnace']);

// Awkward potion + ruby = strength, for normal, splash and lingering potions.
$recipes->brewingPotion(PotionType::AWKWARD, 'mycontent:ruby', PotionType::STRENGTH);

// One item to another.
$recipes->brewingMix('mycontent:tonic', 'minecraft:glowstone_dust', 'mycontent:strong_tonic');

// Change the container and keep the potion type.
$recipes->brewingContainer('minecraft:potion', 'mycontent:ruby_dust', 'minecraft:splash_potion');
```

`shapeless()` also takes the `stonecutter`, `cartography_table` and `smithing_table`
tags. Brewing ingredients must be items: the client cannot receive an item tag in a
brewing recipe.

## Custom crafting tables

A custom crafting table shows the recipes whose tag is in its `crafting_tags`. Give
the block a `CraftingTableComponent` and open a crafting window when a player uses
it:

```php
use customiesdevs\customies\block\component\CraftingTableComponent;
use pocketmine\block\inventory\CraftingTableInventory;

final class RubyForge extends Opaque implements BlockComponents {
    use BlockComponentsTrait;

    public function __construct(BlockIdentifier $id, string $name, BlockTypeInfo $info) {
        parent::__construct($id, $name, $info);
        $this->addComponent(new CraftingTableComponent(['mycontent:forge'], 'Ruby Forge'));
    }

    public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []): bool {
        $player?->setCurrentWindow(new CraftingTableInventory($this->position));
        return true;
    }
}
```

Then pass the tag to `shaped()` or `shapeless()`:

```php
$recipes->shaped(['RR', 'RR'], ['R' => 'mycontent:ruby'], 'mycontent:ruby_crown', 'mycontent:forge');
```

Customies sends these recipes with the table's tag, so they appear only in that
table. The server checks it too:

- A recipe with a custom tag can only be crafted at a table with that tag.
- A custom table only crafts recipes with one of its tags. Add `crafting_table` to
  its tags to allow the vanilla recipes as well.
- The inventory grid and vanilla crafting tables craft `crafting_table` recipes.

To put one recipe in several tables, register it once per tag. Recipe files do this
for you.

## Behavior pack recipe files

Load recipe files written for a Bedrock behavior pack:

```php
// Every .json file in the folder and its subfolders, in name order.
$result = CustomiesRecipes::getInstance()->loadDirectory($this->getResourcePath('recipes'));
foreach($result->getSkipped() as $identifier => $reason){
    $this->getLogger()->warning("Recipe $identifier was not loaded: $reason");
}
$this->getLogger()->info($result->count() . ' recipes loaded');
```

`loadFile($path)` loads one file and `loadJson($json)` loads a string.

| File type | Support |
| --- | --- |
| `minecraft:recipe_shaped` | Pattern, key (`item`, `tag`, `data`), result object or list, counts, all tags. |
| `minecraft:recipe_shapeless` | Ingredients with `count`, `item`, `tag` or `data`; results; all tags. |
| `minecraft:recipe_furnace` | Input and output as strings (`minecraft:wood:4`) or objects. |
| `minecraft:recipe_brewing_mix` | `minecraft:potion_type:<name>` for all three potion containers, or items. |
| `minecraft:recipe_brewing_container` | Input, reagent and output items. |
| Smithing transform, smithing trim, material reduction | Skipped: the server crafting system does not run them. |

Rules:

- Comments (`//` and `/* */`) and a UTF-8 byte order mark are allowed, as in packs.
- A file that is not valid recipe JSON throws an `InvalidArgumentException` naming
  the file and the recipe. Nothing from that file is registered.
- A recipe that names an item the server does not have, or a Molang `data` value, is
  skipped and listed in `getSkipped()`.
- `"minecraft:wool:4"` is the same as `{"item": "minecraft:wool", "data": 4}`. A
  `data` of `-1` or `32767`, in either form, accepts any data value in ingredients;
  results need an exact value.
- Items that are now one ID per variant match only the variant their old ID maps
  to: any-data `minecraft:wool` is white wool and any-data `minecraft:log` is oak.
  Use a tag such as `minecraft:wool` or `minecraft:logs` for every variant.
- Recipe identifiers must be unique across everything you load.
- Key characters that the pattern does not use are ignored.
- `priority`, `group`, `unlock` and `assume_symmetry` are read but have no effect.

## Not included

- Smithing table transform and trim recipes, and special recipes such as banner,
  firework or map crafting.
- Custom furnaces or brewing stands: furnace recipes use the five vanilla furnace
  tags and brewing recipes use `brewing_stand`.
- Recipe unlocking: every recipe is unlocked.

`tests/recipes.php` checks item lookup, tags, every recipe type, server-side matching,
the recipe file rules and the crafting packet the host builds from the vanilla
recipes plus custom ones. The custom table check on crafting and the recipe book were
not tested with a Bedrock client.
