<!-- title: 1.9.0: Migration Lab and authoring refresh | description: Customies 1.9.0 (2026-10-28) adds a browser-local converter from Bedrock add-ons to PocketMine plugin source, more generator controls, collision normalization and rotation fixes, and a refreshed documentation site. -->
Customies 1.9.0 (commit `98857cd`, 28 October 2026) adds the Migration Lab. It reads a behavior pack, add-on archive or script and writes a PocketMine plugin project: Customies definition classes, PocketMine event listeners for a bounded set of Script API patterns, the resource files and a review report. The release also extends the generator, fixes two collision problems in converted blocks and rebuilds the documentation site. The PHP library in `src/` did not change. The previous release is [1.8.0](wiki-1-8.html) and the next is [1.9.1](wiki-1-9-1.html).

## Summary

From the CHANGELOG on `feat/ai-made` (areas: library, tools, website, compatibility):

- **Added.** A separate Migration Lab with a script/pack converter, a migration walkthrough and a supported-pattern matrix. Inputs are `.js`, JSON/JSONC, `.mcpack`, `.mcaddon` and ZIP, including nested behavior and resource packs.
- **Added.** Translation, by syntax tree, of supported Script API item-use and block-break subscriptions and of bound custom item/block callbacks into separate PocketMine listener methods.
- **Added.** Project ZIP exports with PHP source, resource files, the original files and a report with source locations. A callback that cannot be translated stays entirely manual. No script is executed.
- **Added.** Generator controls for lore, PNG textures, hardness, light, food, durability, armor, states and component overrides.
- **Added.** Forest, Ocean and Ember palettes, light and dark modes, bundled variable fonts, a filterable changelog page and a rewritten home page.
- **Fixed.** Legacy single `minecraft:collision_box` objects are normalized to arrays, which Mojang requires at format 1.26.60.
- **Fixed.** Converted collision and selection boxes follow Y quarter-turn permutations.
- **Fixed.** Binary assets survive the project ZIP, early returns stay inside their own callback, archive sizes are bounded, and identifiers are matched through cached Bedrock names.

`plugin.yml` is `version: 1.9.0`, `api: 5.51.0`. The library source is byte-identical to 1.8.0, so every PHP API on [1.8.0](wiki-1-8.html) applies unchanged. The new code is in [`website/`](https://github.com/HydroGames-dev/Customies-lotl/tree/98857cd329787b2d6bc9bb26a624f14d7b9d376d/website):

- [`migration-lib.js`](https://github.com/HydroGames-dev/Customies-lotl/blob/98857cd329787b2d6bc9bb26a624f14d7b9d376d/website/migration-lib.js) (296 lines)
- [`migration-worker.js`](https://github.com/HydroGames-dev/Customies-lotl/blob/98857cd329787b2d6bc9bb26a624f14d7b9d376d/website/migration-worker.js) and [`migration.js`](https://github.com/HydroGames-dev/Customies-lotl/blob/98857cd329787b2d6bc9bb26a624f14d7b9d376d/website/migration.js)
- [`migration_pages.py`](https://github.com/HydroGames-dev/Customies-lotl/blob/98857cd329787b2d6bc9bb26a624f14d7b9d376d/website/migration_pages.py)
- [`migration.test.cjs`](https://github.com/HydroGames-dev/Customies-lotl/blob/98857cd329787b2d6bc9bb26a624f14d7b9d376d/website/migration.test.cjs) and [`check-migration.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/98857cd329787b2d6bc9bb26a624f14d7b9d376d/website/check-migration.php)

The changes to [`authoring-lib.js`](https://github.com/HydroGames-dev/Customies-lotl/blob/98857cd329787b2d6bc9bb26a624f14d7b9d376d/website/authoring-lib.js), [`build.py`](https://github.com/HydroGames-dev/Customies-lotl/blob/98857cd329787b2d6bc9bb26a624f14d7b9d376d/website/build.py) and the site files are described below. The repository also gained [`CHANGELOG.md`](https://github.com/HydroGames-dev/Customies-lotl/blob/98857cd329787b2d6bc9bb26a624f14d7b9d376d/CHANGELOG.md) and [`docs/bedrock-26.60-verification.md`](https://github.com/HydroGames-dev/Customies-lotl/blob/98857cd329787b2d6bc9bb26a624f14d7b9d376d/docs/bedrock-26.60-verification.md).

## What changed and why

### Migration Lab

**Problem.** Bedrock add-ons describe blocks and items in behavior-pack JSON and add behavior through the Script API. A server owner moving such content to PocketMine had to rewrite each definition as a Customies class and each script callback as an event listener by hand. The [1.8.0](wiki-1-8.html) converter handled one JSON definition at a time and did not read scripts or archives.

**Change.** Four new pages form a separate section of the site:

| Page | Title | Content |
| --- | --- | --- |
| `migration.html` | Migration Lab | Overview: "Move Bedrock content into a PHP plugin, one verified layer at a time." |
| `migration-tool.html` | Add-on → PHP converter | Upload field (`.mcaddon,.mcpack,.zip,.js,.json`), plugin name, report view, "Download project ZIP" and a sample `.mcaddon` |
| `migration-guide.html` | Migration walkthrough | How to build and install the exported project |
| `migration-support.html` | Migration support matrix | Which inputs, hooks and actions translate, and which stay manual |

The converter runs in a Web Worker in the browser. Nothing is uploaded to a server. The page sends the file bytes to `assets/migration-worker.js`, which loads the pinned parser and inflater and calls `collect()` and `migrate()` (see [How it works](#how-it-works)). The result is zipped with the existing `CustomiesAuthoring.zip()` and downloaded as `customies-migration.zip`.

### No execution and bounded archives

The converter parses JavaScript with [Acorn](https://github.com/acornjs/acorn) 8.19.0 and never evaluates it. The source comment in `migration-lib.js` states: "Registries are recognized by the original property/name; user code is never executed." Archives are read by a ZIP reader in `migration-lib.js`. That reader uses [fflate](https://github.com/101arrowz/fflate) 0.8.3 only to inflate deflate streams. Every limit is a constant in `LIMITS` or in `migrate()`, so a hostile archive fails with a message instead of exhausting the browser tab. The limits are listed in the [API reference](#limits).

### Script translation

Supported top-level subscriptions and custom-component callbacks become one PHP listener method each. Unsupported code is not partly translated. If any statement in a callback is outside the supported set, the whole callback is reported as manual with its file and line, and the generated listener contains nothing for it. The report message ends with "This callback is left entirely for manual work; no partial actions were emitted." A listener that ran only some of a callback's actions would behave differently from the add-on without any warning.

### Project export

`migrate()` returns a file map that becomes the downloaded ZIP:

```text
originals/<every input path>           unchanged input files
plugin/plugin.yml                      depend: [Customies-Axolotl], api 5.51.0
plugin/src/Main.php                    registration and listener setup
plugin/src/Definition1.php ...         one Customies class per block/item JSON
plugin/src/MigrationHooks.php          translated callbacks as listener methods
resource_packs/pack_1/...              files of each resources-module pack
migration-report.json                  definitions, scripts, assets, review notes
README.md                              build and test steps
```

The export is PHP source, not a compiled PHAR. The generated `README.md` tells the user to build `plugin/` with their normal pipeline, package each `resource_packs/pack_N` folder as a `.mcpack`, run host tests and then test with a Bedrock client.

### Generator controls

The [1.8.0](wiki-1-8.html) generator had a fixed set of presets. In 1.9.0 `CustomiesAuthoring.generate()` accepts more options, and the page exposes them as form fields:

- **Lore.** Up to 16 lines.
- **Hardness.** 0–100. It sets `BlockBreakInfo`, and `destructible_by_mining` becomes 1.5 × hardness seconds.
- **Light.** 0–15.
- **Food.** Nutrition 0–100 and saturation.
- **Durability.** 1–1,000,000, and durable damage 0–32767.
- **Armor.** Slot and protection.
- **States.** Extra block states for the cube and cardinal presets.
- **Components.** Component overrides as a JSON object.
- **Texture.** A PNG file. The browser page checks that it is a valid PNG, square, at most 1024 × 1024 pixels and at most 1 MiB. It is then placed at `resource_pack/textures/<items|blocks>/<key>.png`.

The full table is in the [API reference](#generator-options). Invalid values are rejected with a message instead of being written into PHP.

### Converter fixes

- **Legacy collision boxes.** At format 1.26.60 Mojang requires `minecraft:collision_box` to be an array of boxes. A source file with one box object was converted as a single box, and the JSON written into the export kept the legacy form. 1.9.0 normalizes a single object to a one-element array in components and in permutations, and records the review note "normalized legacy single box to an array for Minecraft 1.26.60."
- **Rotation.** A block with `minecraft:placement_direction` and permutations that rotate the geometry by 90° steps around Y kept unrotated server boxes in 1.8.0. 1.9.0 emits a `rotatePhysicalBoxes()` helper that turns each collision and selection box by the same quarter turns as the client model. A rotation around X or Z, scale, translation or pivot cannot be mapped this way. Those blocks get a review note for manual work.
- **Binary ZIP content.** `CustomiesAuthoring.zip()` now accepts `Uint8Array` values, so PNG textures and preserved archive files are stored byte for byte.
- **Early returns.** A `return` in one callback ends only that listener method.
- **Identifier matching.** `typeId === 'ns:name'` checks compare Bedrock names produced by the host serializers. PHP classes or PocketMine type IDs are not used. Colored wool stays distinct, while all potion variants share `minecraft:potion`. See [`MigrationHooks`](#migrationhooks).
- **Number parsing.** `parse()` rejects non-finite numbers and integers outside the safe range. State names and values have length limits.

### Documentation site

- **Theme and palette.** [`preferences.js`](https://github.com/HydroGames-dev/Customies-lotl/blob/98857cd329787b2d6bc9bb26a624f14d7b9d376d/website/preferences.js) runs before the page paints.
  - It reads `customies-theme` (`light` or `dark`, default from `prefers-color-scheme`) and `customies-palette` (`forest`, `ocean` or `ember`, default `forest`) from `localStorage`.
  - It sets `data-theme` and `data-palette` on `<html>`.
  - Failed storage access is ignored.
- **`studio.js` and `studio.css`.** These add:
  - the palette selector
  - section reveal with `IntersectionObserver`, which is skipped when reduced motion is requested
  - `aria-current` on the active table-of-contents link
  - the changelog filter (`data-release-filter` and `data-release-query`)
- **Changelog page.** `build.py` adds a `changelog` page built from `CHANGELOG.md` by `release_page()`. Each `## x.y.z` entry becomes a `<section class="release-entry">` whose `data-release-type` comes from its `**Areas:**` line. Heading ids are prefixed with `release-x-y-z-` so they do not collide.
- **Search scopes.** `scope_for(key)` puts Migration Lab pages in their own search scope (`search-migration.json`), next to the Customies and Showcase scopes.
- **Home page.** `site_content.py` holds the rewritten home page. Its "Choose your starting point" section has the entries "New to Customies?", "Build your content" and "Bring an existing add-on", followed by topic links.
- **Install guide.** `website/installation.md` is a copy of the "Install Customies" section of `core-guide.md`. The site renders that section from `core-guide.md` as `getting-started.html`, and the build does not read `installation.md`.
- **Bundled files.** `build.py` copies `vendor/acorn.js`, `vendor/fflate.js` and the Inter and Manrope variable fonts, with their licenses, from `website/node_modules`. Without them it stops with "Run npm ci --prefix website before building (...)". The sample `.compat/migration-test.mcaddon` is copied to `assets/examples/migration-demo.mcaddon`.

`website/package.json` (`customies-docs-tools` 1.9.0, Node ≥ 20) pins these packages:

- `acorn` 8.19.0
- `fflate` 0.8.3
- `@fontsource-variable/inter` 5.3.0
- `@fontsource-variable/manrope` 5.3.0

`.gitignore` gained `website/node_modules/`.

### Continuous integration

`compatibility.yml` installs the pinned packages and runs both generated-code checks against each host:

```yaml
- name: Install pinned migration parser and archive tools
  run: npm ci --prefix website --ignore-scripts
- name: Generated PHP classes against the host
  run: |
    node website/authoring.test.cjs --fixtures .compat/authoring.json
    php website/check-php.php .compat/host .compat/authoring.json
    node website/migration.test.cjs --fixtures .compat/migration.json
    php website/check-migration.php .compat/host .compat/migration.json
```

`pages.yml` gained the step "Install pinned browser tools and fonts" (`npm ci --prefix website --ignore-scripts`). After the build it runs `node website/migration.test.cjs`, plus `node --check` on `migration.js`, `migration-worker.js` and `studio.js`. The CHANGELOG records rechecks against Axolotl 5.51.0 (`f5e6a67`), stable `61eb9b4` and BedrockProtocol master `64eae48`. The target stays 26.60, protocol 2225.

## How it works

### Pipeline

```text
browser page (migration.js)
  └─ postMessage({name, bytes, pluginName}) ──► Web Worker (migration-worker.js)
        importScripts: vendor/acorn.js, vendor/fflate.js, authoring-lib.js, migration-lib.js
        1. collect(name, bytes)    → Map<path, Uint8Array>   (archives expanded, bounded)
        2. migrate(entries, {pluginName}) → {files, report}
  ◄─ postMessage({output}, transferable buffers)
page: report table, CustomiesAuthoring.zip(files) → customies-migration.zip
```

The worker posts two progress messages ("Reading pack files and checking archive bounds…", "Translating definitions and supported script callbacks…"). On an exception it posts `{error: message}`.

### Reading archives: `collect()` and `unzip()`

`collect(name, bytes)` checks `name` with `safePath()`, then visits it:

- A path ending in `.mcpack`, `.mcaddon` or `.zip` is unzipped. Each entry is visited under the archive name without its extension: `demo.mcaddon` containing `behavior.mcpack` gives `demo/behavior/...`.
- Archives may nest at most two levels (`LIMITS.depth`).
- Any other file is stored. A duplicate expanded path is an error.

`unzip(bytes, budget)` reads the end-of-central-directory record and validates every entry before using it. It rejects:

- archives over 32 MiB, split archives, ZIP64 and malformed directories
- encrypted entries (flag bit 0) and compression methods other than 0 (stored) and 8 (deflate)
- entries over 8 MiB, more than 1,500 entries in total, or more than 64 MiB expanded in total
- unsafe names (via `safePath()`), case-insensitive duplicates and symbolic links
- local headers that disagree with the central directory, and entries whose data ranges overlap
- inflated output larger than the declared size, truncated output and CRC-32 mismatches

Inflation is streamed in 4 KiB chunks, and the size check runs on every chunk, so a ZIP bomb stops at the limit.

### Converting: `migrate()`

1. Every input is copied to `originals/<path>`. Each `.json` file is parsed with `jsonc()`, which removes comments and trailing commas and then calls `CustomiesAuthoring.parse()`. A parse error becomes a review note.
2. Each document with `minecraft:block` or `minecraft:item` is converted by `CustomiesAuthoring.convert(data, {className: 'DefinitionN'})`. Its namespace is changed to `migrated<plugin name>`. Duplicate identifiers are skipped with a note, and there are at most 256 definitions. Custom component names are recorded as bindings to the definition's identifier. A name counts as a custom component if it is listed in `minecraft:custom_components` or is a non-`minecraft:` key in `components`.
3. Manifests are read. A `script` module's `entry` becomes a script root. Each `resources` module marks its folder as a resource pack. `dependencies` and `capabilities` produce a review note.
4. The script graph is followed from the roots through relative imports. If there is no manifest, every `.js` file is a root. An import that leaves the project is an error. Scripts that are not reachable are kept in `originals/` and get a note.
5. Each reachable script is translated by `script(source, path, bindings)`.
6. Files under each resource-pack folder are copied to `resource_packs/pack_N/`, except scripts and nested archives.
7. `plugin.yml`, `Main.php`, `MigrationHooks.php`, `migration-report.json` and `README.md` are written. The total output is limited to 128 MiB.

### Translating a script: `script()`

The source must be at most 128 KiB. Acorn parses it as an ES module (`ecmaVersion: 'latest'`). The translator then walks the top-level statements:

| Top-level statement | Handling |
| --- | --- |
| `import { world, system } from '@minecraft/server'` | Records local names (aliases are supported) |
| Other bare-module import | Note: "External module ... needs a PHP replacement." |
| `const NAME = <literal>` | Becomes a compile-time constant |
| `world.afterEvents.itemUse.subscribe(fn)` | Listener for `PlayerItemUseEvent` |
| `world.afterEvents.playerBreakBlock.subscribe(fn)` | Listener for `BlockBreakEvent` |
| `system.beforeEvents.startup.subscribe(({ itemComponentRegistry, blockComponentRegistry }) => { ... })` | Each `registerCustomComponent(id, {...})` inside is read as a binding (destructured aliases are recognized) |
| A bare `registerCustomComponent(...)` call | Same as above |
| Anything else | Note: "Top-level ... is preserved in originals and needs manual migration." |

Inside a callback the translator tracks a type for each value. The types are `event`, `player`, `item`, `block`, `position`, `string`, `number`, `boolean`, and the identifier types `itemId` and `blockId`. It emits PHP only for combinations it knows. The callback must be synchronous, not a generator, and take zero or one parameter.

### `MigrationHooks`

The generated listener class resolves every identifier that the scripts compare against, once, in its constructor:

- `StringToItemParser::getInstance()->parse($id)` finds the item. An unknown identifier logs "Migration identifier unresolved: ..." and the check never matches.
- `itemName()` stores the Bedrock name from `GlobalItemDataHandlers::getSerializer()->serializeType($item)->getName()`. `blockName()` uses `GlobalBlockStateHandlers::getSerializer()->serialize($stateId)->getName()`. Both cache the result per state ID.
- `matchesItem()` and `matchesBlock()` compare these names.

Comparing serialized names rather than `instanceof` or type IDs keeps different Bedrock identifiers apart when PocketMine shares one class for them: red and blue wool are separate identifiers. It also keeps one identifier together across data variants: every potion is `minecraft:potion`. `check-migration.php` tests both cases.

For a custom-component binding, the method starts with a filter on the bound identifiers. For `onPlayerInteract` it also starts with a `RIGHT_CLICK_BLOCK` check, so a left click does not run the callback.

## API reference

The libraries are plain browser scripts. They also work as CommonJS modules under Node, which is how the tests and the examples below use them. In the browser they are `globalThis.CustomiesMigration` and `globalThis.CustomiesAuthoring`. `migration-lib.js` needs `CustomiesAuthoring`, `acorn` and `fflate`, from globals or from `require()`.

### `CustomiesMigration` (migration-lib.js)

Exports: `{LIMITS, safePath, jsonc, crc32, unzip, collect, script, migrate}`.

| Function | Returns | Purpose |
| --- | --- | --- |
| `safePath(path)` | normalized path | Rejects paths over 240 characters, control characters, `:`, a leading `/`, `.` and `..` segments, empty segments, segments ending in a dot or space, and Windows device names (`con`, `prn`, `aux`, `nul`, `com1-9`, `lpt1-9`). Backslashes become `/`. |
| `jsonc(source)` | parsed value | JSON with `//` and `/* */` comments, trailing commas and a BOM. At most 128 KiB. |
| `crc32(bytes)` | unsigned 32-bit int | ZIP CRC-32 |
| `unzip(bytes, budget)` | `Map<string, Uint8Array>` | Bounded ZIP reader. `budget` is `{bytes, entries}` and is shared across nested archives. |
| `collect(name, bytes)` | `Map<string, Uint8Array>` | One upload, expanded |
| `script(source, path, bindings = {})` | `{handlers, report, references, imports}` | Translates one module. `bindings` maps component name → identifiers. |
| `migrate(entries, options = {})` | `{files, report}` | `entries`: `Map<path, Uint8Array>`. `options.pluginName` defaults to `ConvertedAddon`. |

`files` maps output paths to strings (generated text) or `Uint8Array` (copied input).

#### Limits

| Constant | Value | Applies to |
| --- | --- | --- |
| `LIMITS.archive` | 33,554,432 (32 MiB) | One archive |
| `LIMITS.total` | 67,108,864 (64 MiB) | All expanded data |
| `LIMITS.file` | 8,388,608 (8 MiB) | One file |
| `LIMITS.entries` | 1,500 | Archive entries in total |
| `LIMITS.depth` | 2 | Archive nesting |
| `LIMITS.script` | 131,072 (128 KiB) | One script or JSON document |
| in `migrate()` | 256 | Definitions per migration |
| in `migrate()` | 128 MiB | Generated project |

#### Report

`migration-report.json` has these keys:

- `target`: `Customies 1.9.0 / Axolotl 5.51.0 / Bedrock 26.60`
- `definitions[]`: `{file, identifier, kind, className, states, review}`
- `scripts[]`: `{file, line, status: 'translated'|'manual', message}`
- `assets[]`: `{source, target}`
- `review[]`: `{file, message}`
- `translated_callbacks` and `manual_callbacks`

#### Events

| Script API source | PocketMine event | Filter |
| --- | --- | --- |
| `world.afterEvents.itemUse` | `PlayerItemUseEvent` | none |
| `world.afterEvents.playerBreakBlock` | `BlockBreakEvent` | none |
| item component `onUse` | `PlayerItemUseEvent` | `matchesItem` on the bound items |
| item component `onConsume` | `PlayerItemConsumeEvent` | `matchesItem` on the bound items |
| block component `onPlayerInteract` | `PlayerInteractEvent` | `matchesBlock` on the bound blocks, right click only |

Any other component event (for example `onTick`) gets the note "Custom event ... needs a PHP hook/scheduler implementation." A component with no imported JSON binding gets "Custom component ... has no imported block/item binding."

#### Values and actions

| Script API | Generated PHP |
| --- | --- |
| `event.source`, `event.player` | `$event->getPlayer()` |
| `event.itemStack`, `event.itemStackBeforeBreak` | `$event->getItem()` |
| `event.block` (not in item events) | `$event->getBlock()` |
| `player.name` | `->getName()` |
| `player.location.x/y/z` | `->getPosition()->x/y/z` |
| `item.amount` | `->getCount()` |
| `item.typeId === 'ns:id'` / `block.typeId` | `$this->matchesItem(...)` / `matchesBlock(...)` |
| `player.sendMessage(text)` | `->sendMessage(text)` |
| `player.onScreenDisplay.setActionBar(text)` | `->sendActionBarMessage(text)` |
| `player.addEffect(name, duration, {amplifier, showParticles})` | `->getEffects()->add(new EffectInstance(VanillaEffects::NAME(), duration, amplifier, visible))` |
| `player.addLevels(n)` / `player.addExperience(n)` | `->getXpManager()->addXpLevels(n)` / `->addXp(n)` |
| `player.extinguishFire()` | `->extinguish()` |
| `player.setOnFire(seconds)` | `->setOnFire(seconds)` |
| `player.clearVelocity()` | `->setMotion(Vector3::zero())` |

Argument limits:

- Effect duration: 1–72000 ticks.
- Amplifier: 0–255. `showParticles` must be a Boolean literal.
- XP: 0–100000.
- Fire: 0–3600 seconds.
- Numeric literals must be finite and within ±1,000,000.
- Arguments must be literals or literal `const` values.

The 27 effect names with a mapping are:

```text
speed, slowness, haste, mining_fatigue, strength, instant_health, instant_damage,
jump_boost, nausea, regeneration, resistance, fire_resistance, water_breathing,
invisibility, blindness, night_vision, hunger, weakness, poison, wither,
health_boost, absorption, saturation, levitation, fatal_poison, conduit_power, darkness
```

The supported statements are `const` (including object destructuring), `if`/`else`, a `return;` with no value, an expression statement that is a supported call, and the empty statement. The supported expressions are `!` and unary `-` on scalars; `===`, `!==`, `<`, `>`, `<=`, `>=`; `+`, `-` and `*` on numbers; and `&&`/`||` on Booleans.

These make the whole callback manual:

- `let` and `var` ("Mutable variables need a manual rewrite.")
- loops
- helper calls and method calls on other objects
- `==` or `!=` between different types or between strings
- `+` with a string operand
- `&&` or `||` on values that are not Booleans
- async functions and generators

#### Generated `Main.php` and `plugin.yml`

At 1.9.0, `Main::onEnable()` performs both steps:

- It allocates each type ID with `BlockTypeIds::newId()` or `ItemTypeIds::newId()`, outside the factory closure, and registers it with `CustomiesBlockFactory::registerBlock()` or `CustomiesItemFactory::registerItem()`. Blocks are registered first.
- It registers `MigrationHooks`.

`plugin.yml` uses `load: POSTWORLD` and `depend: [Customies-Axolotl]`.

**Later change.** In 1.9.1 the registration moved to `public function onLoad(): void`, and only the listener registration stays in `onEnable()`. The reason is that worlds and inventories are read before `onEnable()`. On `feat/ai-made` the `target` string reads `Customies 1.11.0 / Axolotl 5.51.0 / Bedrock 26.60`. `LIMITS`, the export list and the generated `MigrationHooks` are unchanged: the examples below give identical output on both refs, apart from `Main.php`.

### `CustomiesAuthoring` changes (authoring-lib.js)

Exports are unchanged from 1.8.0: `{parse, visualize, bounds, rotate, condition, adapter, identifier, className, value, php, stateDefinitions, convert, generate, zip}`. Behavior changes:

- `parse()` rejects non-finite numbers and unsafe integers.
- `convert()` normalizes single collision boxes and emits `rotatePhysicalBoxes()` for Y quarter turns.
- `zip()` accepts `Uint8Array` file values.
- The generated `README.txt` says "Target: Customies 1.9.0, Axolotl API 5.51.0, Minecraft 26.60."

#### Generator options

`generate(options)` keys:

| Key | Default | Range / values | Effect |
| --- | --- | --- | --- |
| `kind` | `block` | `block`, `item` | |
| `preset` | `cube` / item: none | block: `cube`, `cardinal`, `slab`; item: `basic`, `food`, `durable`, `armor` | |
| `className` | `PrismContent` | PHP class name | Namespace `content<lowercase class>` |
| `identifier` | `mycontent:prism` | namespaced id | |
| `name` | `Prism` | text | Display name |
| `texture` | identifier with `:` and `/` → `_` | `[a-z0-9_]+` | Texture key |
| `stack` | 64 (1 for durable/armor) | 1–64 | `MaxStackSizeComponent` |
| `nutrition` | 6 | integer 0–100 | Food |
| `saturation` | 0.6 | 0–100 | Food `saturation_modifier` |
| `durability` | 256 | integer 1–1,000,000 | Durable and armor |
| `damage` | 5 | integer 0–32767 | Durable |
| `slot` | `slot.armor.head` | head, chest, legs, feet | Armor |
| `protection` | 2 | integer 0–100 | Armor |
| `hardness` | 1 | 0–100 | `BlockBreakInfo(hardness)`, mining time 1.5 × hardness |
| `light` | 0 | integer 0–15 | `LightEmissionComponent`; for slabs also `getLightLevel()` |
| `lore` | none | at most 16 lines | Items: `setLore()` in the constructor. Blocks: `asItem()` override. |
| `states` | none | JSON state definitions | Cube and cardinal only |
| `components` | none | JSON object | Merged into components; not for slabs |

## Tools and tests

Install the pinned packages first. `npm ci` uses `website/package-lock.json`.

```bash
npm ci --prefix website --ignore-scripts
npm test --prefix website        # node authoring.test.cjs && node migration.test.cjs
```

These commands were run from a checkout of `98857cd`. `OUT` is any scratch directory and `HOST` is an Axolotl source tree with its dependencies installed.

```bash
node website/authoring.test.cjs --fixtures OUT/authoring.json
node website/migration.test.cjs --fixtures OUT/migration.json
php website/check-php.php HOST OUT/authoring.json
php website/check-migration.php HOST OUT/migration.json
python website/build.py
python website/check.py
```

| Command | Result |
| --- | --- |
| `authoring.test.cjs` | `PASS: 7 generator patterns, native conversion, safe PHP strings, state/permutation handling, input limits, ZIP and 40 tested rotation fixtures.` |
| `migration.test.cjs` | `PASS: nested compressed packs, binary assets/ZIP, manifest imports, JSONC, three real hook translations, escaped PHP, no JS execution, unsupported whole callbacks, traversal, duplicates, checksum, expansion and nesting bounds.` |
| `check-php.php` on Axolotl 5.51.3 and 5.51.4 | `PASS: 15 generated content classes, registration, authoritative item/block behavior and merging slabs; charged-item tutorial and saved NBT.` |
| `check-migration.php` on Axolotl 5.51.3 and 5.51.4 | `PASS: generated migration classes, registration, live PocketMine events, custom binding filters, effects, messages and PHP escaping.` |
| `build.py` | Built 120 documentation pages |
| `check.py` | Five PASS lines, including `PASS: 121 pages, all internal links/anchors/resources, 139 specimens, ...` and `PASS: independent Migration Lab, archive tool, changelog, palette controls, bundled parser/ZIP tools, fonts and licenses.` |

What the migration tests cover:

- `migration.test.cjs` builds deflated nested `.mcaddon`/`.mcpack` archives in memory, migrates them and asserts on the output.
- It then writes four fixture projects for the PHP check: `MigrationTest`, `VariantMigration`, `BlockMigration` and `EscapedMigration`. With `--fixtures`, it also writes `migration-test.mcaddon` and `migration-resources.mcpack` next to the fixture file. In CI that directory is `.compat/`, which is where `build.py` takes the site's sample add-on from.
- It feeds hostile archives and checks that each one fails: traversal, duplicates, a bad checksum, an oversized expansion and nesting that is too deep.
- `check-migration.php` loads the Showcase test harness (`examples/CustomiesShowcase/tests/verify.php`) and `eval`s the generated classes. It registers them with the real factories and calls the listener methods with real PocketMine event objects.
- It checks:
  - effects and messages
  - that unrelated items do nothing
  - red wool against blue wool, and water against healing potion
  - left click against right click on a block binding
  - that `"'); phpinfo(); //"` stays a literal string

## Worked examples

The libraries were run with Node at `98857cd` and again on `feat/ai-made`. The generated PHP was loaded on Axolotl 5.51.3 and 5.51.4 with the Showcase test harness, which supplies a `ShowcasePlayer` test double that records effects.

### Example 1: an item-use script

This is the wand fixture from `migration.test.cjs`: one item definition and one script.

```json
{"format_version":"1.26.60","minecraft:item":{"description":{"identifier":"migration:wand"},"components":{"minecraft:icon":"migration_wand","minecraft:display_name":"Migration Wand","minecraft:max_stack_size":1}}}
```

```text
import { world } from '@minecraft/server';
const WAND='migration:wand';
const DURATION=200;
world.afterEvents.itemUse.subscribe((event)=>{
 if(event.itemStack.typeId !== WAND) return;
 const { source: player }=event;
 player.addEffect('speed',DURATION,{amplifier:1,showParticles:true});
 player.sendMessage('Wand activated');
});
```

Save the two files as `wand.json` and `main.js` in the checkout root, then migrate them in Node:

```bash
node -e "
const M=require('./website/migration-lib.js'),fs=require('fs');
const out=M.migrate(new Map([['items/wand.json',fs.readFileSync('wand.json')],['scripts/main.js',fs.readFileSync('main.js')]]),{pluginName:'WandPort'});
console.log(Object.keys(out.files).join('\n'));
console.log(out.files['plugin/src/MigrationHooks.php']);"
```

The files are:

```text
originals/items/wand.json
originals/scripts/main.js
plugin/src/Definition1.php
plugin/plugin.yml
plugin/src/Main.php
plugin/src/MigrationHooks.php
migration-report.json
README.md
```

The listener method (the constructor and the helper methods are shown in [`MigrationHooks`](#migrationhooks)):

```php
    // Source: scripts/main.js:4; verify event timing/cancellation.
    public function handle0(\pocketmine\event\player\PlayerItemUseEvent $event): void {
        if(!$this->matchesItem($event->getItem(), 'migration:wand')){
            return;
        }

        $event->getPlayer()->getEffects()->add(new \pocketmine\entity\effect\EffectInstance(\pocketmine\entity\effect\VanillaEffects::SPEED(), 200, 1, true));
        $event->getPlayer()->sendMessage('Wand activated');
    }
```

The constants `WAND` and `DURATION` were folded in. The destructured `player` became `$event->getPlayer()`, and the early return stays inside `handle0()`. The definition and registration:

```php
final class Definition1 extends \pocketmine\item\Item implements \customiesdevs\customies\item\ItemComponents {
    use \customiesdevs\customies\item\ItemComponentsTrait;
    public function __construct(int $id){

        parent::__construct(new ItemIdentifier($id), 'Migration Wand');
        $this->addComponent(new I\IconComponent('migration_wand'));
        $this->addComponent(new I\DisplayNameComponent('Migration Wand'));
        $this->addComponent(new I\MaxStackSizeComponent(1));
    }
    public function getMaxStackSize(): int { return 1; }
}
```

```php
final class Main extends \pocketmine\plugin\PluginBase {
    protected function onEnable(): void {
        $id0 = \pocketmine\item\ItemTypeIds::newId();
        \customiesdevs\customies\item\CustomiesItemFactory::getInstance()->registerItem(static fn() => new Definition1($id0), 'migration:wand');
        $this->getServer()->getPluginManager()->registerEvents(new MigrationHooks($this), $this);
    }
}
```

The report has one item definition (`states: 1`, no review notes), `translated_callbacks: 1` and `manual_callbacks: 0`. It has two project notes:

```text
Source migration, not a compiled PHAR. PocketMine events differ from Script API before/after events; test cancellation, timing, inventories, persistence and multiplayer on a test server.
No resource-pack manifest found. Supply referenced textures/geometries/attachables and a matching resource pack.
```

A test script loaded `Definition1` and `MigrationHooks` on the host, registered the item and called `handle0()` twice: once with a `PlayerItemUseEvent` for the wand and once for a vanilla stick. The output was identical on 5.51.3 and 5.51.4:

```text
wand use: effect potion.moveSpeed duration 200 amplifier 1 visible true; message "Wand activated"
stick use: effects 1, messages 1
```

The stick added no second effect or message.

### Example 2: a block custom component

The block JSON lists `documentation:altar_use` in `minecraft:custom_components`. The script registers the component at startup through a destructured registry:

```text
import { system } from '@minecraft/server';
system.beforeEvents.startup.subscribe(({ blockComponentRegistry })=>{
 blockComponentRegistry.registerCustomComponent('documentation:altar_use',{
  onPlayerInteract(event){ event.player.onScreenDisplay.setActionBar('The altar hums'); event.player.addLevels(1); }
 });
});
```

Generated listener:

```php
    // Source: scripts/altar.js:3; verify event timing/cancellation.
    public function handle0(\pocketmine\event\player\PlayerInteractEvent $event): void {
        if(!($this->matchesBlock($event->getBlock(), 'documentation:altar'))){ return; }
        if($event->getAction() !== \pocketmine\event\player\PlayerInteractEvent::RIGHT_CLICK_BLOCK){ return; }
        $event->getPlayer()->sendActionBarMessage('The altar hums');
        $event->getPlayer()->getXpManager()->addXpLevels(1);
    }
```

`Main.php` allocates `BlockTypeIds::newId()` and calls `CustomiesBlockFactory::getInstance()->registerBlock(static fn() => new Definition1($id0), 'documentation:altar')`. The script report entry reads `playerInteract → pocketmine\event\player\PlayerInteractEvent. Verify timing and cancellation in-game.`

On both hosts a test player recorded the action bar and XP calls. The test sent a right click on the altar, then a left click on the altar, then a right click on stone:

```text
right click altar: action bar "The altar hums", levels [1]
left click altar + right click stone: action bar messages 1, level grants 1
```

### Example 3: a callback that stays manual

```text
import { world } from '@minecraft/server';
world.afterEvents.itemUse.subscribe((event)=>{
 event.source.sendMessage('Hello ' + event.source.name);
});
```

`M.script(source, 'scripts/greet.js')` returns no handlers and one report entry:

```json
{"file":"scripts/greet.js","line":2,"status":"manual","message":"Non-numeric arithmetic/order comparisons need manual PHP typing. This callback is left entirely for manual work; no partial actions were emitted."}
```

The check on arithmetic operands runs before the more specific string-concatenation check, so a `+` with a string operand reports this message, not "JavaScript string concatenation needs manual PHP typing." In both cases the callback is not translated. The behavior is the same on `feat/ai-made`.

### Example 4: nested archives and path checks

An `.mcaddon` holding a behavior `.mcpack` and a text file was built with `CustomiesAuthoring.zip()`. It expands to:

```text
collect demo/behavior/manifest.json, demo/behavior/items/wand.json, demo/notes.txt
```

`safePath()` results:

```text
safePath items/../../evil.json -> Unsafe archive path: items/../../evil.json
safePath /abs.json -> Unsafe archive path: /abs.json
safePath CON.json -> Unsafe Windows archive path: CON.json
safePath a:b.json -> Invalid archive path.
safePath ok/items/wand.json -> ok/items/wand.json
```

### Example 5: new generator options

This fixture comes from `authoring.test.cjs`:

```bash
node -e "
const A=require('./website/authoring-lib.js');
const r=A.generate({kind:'block',preset:'slab',className:'ConfiguredSlab',identifier:'documentation:configured_slab',hardness:2,light:9,lore:'A luminous slab'});
console.log(r.files['src/ConfiguredSlab.php']);"
```

```php
final class ConfiguredSlab extends SlabBlock {
    public function __construct(int $id){
         $this->addComponent(new B\LightEmissionComponent(9));
        BlockPresets::slab($this, 'geometry.documentation_configured_slab.bottom', 'geometry.documentation_configured_slab.top');
        $this->addComponent(new B\MaterialInstancesComponent([new Material('*', 'documentation_configured_slab')]));
        $this->addComponent(new B\DestructibleByMiningComponent(3));
        parent::__construct(new BlockIdentifier($id), 'Prism', new BlockTypeInfo(new BlockBreakInfo(2)));
    }
    public function getLightLevel(): int { return 9; }
    public function asItem(): \pocketmine\item\Item { return parent::asItem()->setLore(['A luminous slab']); }
}
```

Hardness 2 gives `BlockBreakInfo(2)` and a client mining time of 3 seconds. The `LightEmissionComponent` line is indented by one extra space, which does not affect the code. `check-php.php` registers this class and checks `getLightLevel() === 9`, hardness `2.0` and lore `['A luminous slab']` on both hosts.

A food item with `stack: 16, nutrition: 10, saturation: .9, lore: 'A $& treat'`:

```php
final class ConfiguredFood extends \pocketmine\item\Food implements \customiesdevs\customies\item\ItemComponents {
    use \customiesdevs\customies\item\ItemComponentsTrait;
    public function __construct(int $id){

        parent::__construct(new ItemIdentifier($id), 'Prism');
        $this->setLore(['A $& treat']);
        $this->addComponent(new I\DisplayNameComponent('Prism'));
        $this->addComponent(new I\IconComponent('documentation_configured_food'));
        $this->addComponent(new I\MaxStackSizeComponent(16));
        $this->addComponent(new I\FoodComponent(false, 10, 0.9, ''));
        $this->addComponent(new I\UseAnimationComponent('eat'));
        $this->addComponent(new I\UseModifiersComponent(0.35, 1.6, false, null, 'always'));
    }
    public function getFoodRestore(): int { return 10; }
    public function getSaturationRestore(): float { return 18; }
    public function requiresHunger(): bool { return true; }
    public function getMaxStackSize(): int { return 16; }
}
```

`getSaturationRestore()` is nutrition × modifier × 2 = 18. The lore text `$&` is emitted literally; it is not a regular-expression replacement token. These inputs are rejected:

```text
{kind:'item',preset:'food',nutrition:101}     -> nutrition: expected an integer from 0 to 100.
{kind:'block',preset:'cube',hardness:-1}      -> hardness: expected a finite number from 0 to 100.
{kind:'block',preset:'slab',states:'{...}'}   -> Additional states are available for cube/cardinal blocks; use the converter for a custom slab subclass.
```

The output is identical on `feat/ai-made`.

### Example 6: a rotated asymmetric block

This is the rotation fixture from `authoring.test.cjs`. The block has a cardinal `placement_direction` trait, a legacy single box `{"min":[0,0,0],"max":[4,8,12]}` for collision and selection, and four permutations that rotate the model by `0, 90, 180, 270` degrees around Y for north, west, south and east. `A.convert(rotation, {className: 'RotatedShape'})` produces:

```php
    protected function recalculateCollisionBoxes(): array {
        $result = [new AxisAlignedBB(0, 0, 0, 0.25, 0.5, 0.75)];
        return $this->rotatePhysicalBoxes($result);
    }
    public function isSolid(): bool { return $this->isFullCube(); }
    private function selectionBoxes(): array {
        $result = [new AxisAlignedBB(0, 0, 0, 0.25, 0.5, 0.75)];
        return $this->rotatePhysicalBoxes($result);
    }
    private function rotatePhysicalBoxes(array $boxes): array {
        $turns = 0;
        if(($this->getState('minecraft:cardinal_direction')?->getCurrentValue() == 'north')){ $turns = 0; }
        if(($this->getState('minecraft:cardinal_direction')?->getCurrentValue() == 'west')){ $turns = 1; }
        if(($this->getState('minecraft:cardinal_direction')?->getCurrentValue() == 'south')){ $turns = 2; }
        if(($this->getState('minecraft:cardinal_direction')?->getCurrentValue() == 'east')){ $turns = 3; }
        $out = [];
        foreach($boxes as $b){
            [$x,$z,$X,$Z] = [$b->minX,$b->minZ,$b->maxX,$b->maxZ];
            for($i=0;$i<$turns;++$i){ [$x,$z,$X,$Z] = [$z,1-$X,$Z,1-$x]; }
            $out[] = new AxisAlignedBB($x,$b->minY,$z,$X,$b->maxY,$Z);
        }
        return $out;
    }
```

Review notes:

```text
components.minecraft:collision_box: normalized legacy single box to an array for Minecraft 1.26.60.
Server break hardness is initialized to 1.0; tune BlockBreakInfo, tool requirements, drops and explosion policy for your game.
```

The `source.json` in the export now holds `[{"min":[0,0,0],"max":[4,8,12]}]`. `check-php.php` places the block in each direction and compares the collision box (min x, y, z, max x, y, z), relative to the cell:

| Direction | Box |
| --- | --- |
| north | `0, 0, 0, 0.25, 0.5, 0.75` |
| west | `0, 0, 0.75, 0.75, 0.5, 1` |
| south | `0.75, 0, 0.25, 1, 0.5, 1` |
| east | `0.25, 0, 0, 1, 0.5, 0.25` |

It also checks two rays per direction. A vertical ray through the box center must hit, and the mirrored ray through `(1 - cx, 1 - cz)` must miss, so the rotated selection leaves no phantom target. This passed on both hosts.

## Upgrade notes

- **No PHP changes.** Plugins built against 1.8.0 work unchanged.
- **Building the site.** It now needs Node 20 or later and `npm ci --prefix website` before `python website/build.py`. Otherwise the build stops with the "Run npm ci" message.
- **Converted source.** Treat the generated plugin as source to review, not a finished plugin.
  - PocketMine events fire at different times from Script API after-events. `BlockBreakEvent` fires before the break completes, and it can be cancelled.
  - Read every `manual` entry and every review note in `migration-report.json`.
- **Registration hook.** If you exported a project with 1.9.0, move the registration lines from `onEnable()` to `onLoad()`, as 1.9.1 does. The definitions then exist before worlds and inventories are read. See [1.9.1](wiki-1-9-1.html).
- **Older converter output.** A block converted by the 1.8.0 converter with a legacy single collision box or a Y-rotated asymmetric shape should be converted again.

## Limits and what was not verified

- No Bedrock client was connected. Client rendering, model rotation, action-bar display and effect particles were not observed.
- The browser pages were not exercised: upload, Web Worker messaging, progress display, ZIP download, PNG validation, palettes, themes, reduced motion and the changelog filter. Only the libraries were run under Node. The verification record in the repository also says browser visual checks were blocked for this release.
- `migration.js`, `migration-worker.js` and `studio.js` were not run; `pages.yml` only syntax-checks them with `node --check`.
- `npm ci` was not run, because nothing may be downloaded. The tests used an existing `website/node_modules` with the pinned versions: acorn 8.19.0, fflate 0.8.3, and Inter and Manrope 5.3.0.
- The CHANGELOG records a packaged startup with four migrated plugins: 74 blocks, 3213 states and 141 item entries on Axolotl 5.51.0. That startup was not repeated. The PHP checks here ran on Axolotl 5.51.3 and 5.51.4 source hosts, not on the CI-pinned `f5e6a67` and `61eb9b4` builds.
- The GitHub Pages deployment and the published sample `.mcaddon` were not checked.
- The converter maps patterns, not semantics. A translated callback runs the same player actions, but cancellation, ordering, protection plugins and multiplayer behavior may differ. The test double used here does not model them.
