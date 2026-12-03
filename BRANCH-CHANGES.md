# Changes on `feat/recipes`: Recipe helpers

Every change on this branch compared with `master`, and the reason for it. The
branch-specific changes come first, then the history this branch shares with the
others.

## Branch map

Every branch below starts from commit `4f482db` (2026-10-24), the point where
`feat/block-traits-presets` left `master`.

| Branch | Built on | Purpose |
| --- | --- | --- |
| `master` | | Unchanged. Still at `730cc5c` |
| `claude/customies-bedrock-updates-38f3t5` | `feat/block-traits-presets` (1.10.0, `ace343d`) | The 1.11.0 update |
| `feat/ai-made` | the 1.11.0 branch | Main code. Replaces `feat/block-traits-presets` and publishes the website |
| `feat/multi-version` | 1.10.0, then 1.11.0 merged in | Hosts that accept many Bedrock versions (NetherGames PocketMine-MP) |
| `feat/waterdog-proxy` | the 1.11.0 branch | Running several servers behind WaterdogPE |
| `feat/entity-support` | `feat/ai-made` | Custom entities |
| `feat/recipes` | `feat/ai-made` | Recipe helpers |
| `feat/preview_updates` | `feat/ai-made` | Bedrock 1.26.70 and 1.27.0.20 preview data |
| `feat/block-traits-presets` | | Old name of `feat/ai-made`. Deleting it was refused (HTTP 403), so it still exists; delete it on GitHub |

`master` has four commits after the branch point that no other branch contains:
`8a6f76a` (test), `69c2e80` (an earlier copy of the trait code and the Showcase) and
`ed61f68`/`730cc5c` (README edits). Merging any branch into `master` therefore
conflicts in about 235 files, almost all because `master` holds an older copy of the
same files. The branch version is the newer one.

The feature branches each add their own `1.12.0 · Unreleased` changelog section and
their own website page, so combining two of them conflicts in `CHANGELOG.md`,
`README.md`, `website/build.py` and the CI workflow. Those conflicts are additive:
keep both sides.

Each branch has an example plugin under `examples/`: `CustomiesShowcase` (main code,
on every branch), `CustomiesMultiVersion`, `CustomiesNetwork`, `CustomiesEntities`,
`CustomiesRecipes` and `CustomiesPreview`. The website's Changelog wiki explains every
change on every branch.

## Changes only on this branch

### Recipe helpers (`cc268ec`)

Recipe helpers for custom items, kept on their own branch.

| Change | Why |
| --- | --- |
| `CustomiesRecipes`: `shaped()`, `shapeless()`, `stonecutter()`, `furnace()` (several furnace types at once), `brewingMix()`, `brewingPotion()` (potion, splash and lingering) and `brewingContainer()` | Registering recipes for custom items through the host's crafting manager took a lot of code |
| `RecipeItem` and `Ingredient`: items by identifier (including Bedrock's `minecraft:wool:4` form), `Item` objects, item tags (`Ingredient::tag()`) or any damage value (`Ingredient::anyMeta()`); potion names with `long_`/`strong_` and common aliases | Matches how behavior pack recipes name items |
| `loadDirectory()`, `loadFile()` and `loadJson()` read shaped, shapeless, furnace, brewing mix and brewing container recipe files, with comments allowed | Reuse recipes from existing add-ons |
| Errors name the file and recipe. Recipes the server cannot run (smithing, material reduction, Molang data values, unknown items) are listed in a `RecipeLoadResult` with a reason instead of stopping the load | One unsupported recipe should not block the rest |
| Custom crafting tables: recipes registered with a table's tag are sent with that tag, so they appear only at tables whose `CraftingTableComponent` lists it, and `RecipeListener` cancels crafting elsewhere | The client only filters what it shows; the server must enforce it too |
| Tags from a custom item's `ItemTagsComponent` also apply on the server | They were only sent to clients, so vanilla recipes taking a tag such as `minecraft:planks` rejected tagged custom items |
| `docs/recipes.md`, a website page, README section | Guide |
| `tests/recipes.php` (every recipe type, matching, file rules, the encoded crafting packet with vanilla plus custom recipes); `tests/hashed-ids.php` builds recipes with custom block items in hashed mode; CI step | Proves recipe network IDs and packets stay valid |

Tested on Axolotl 5.51.3, 5.51.4, 5.52.0 and `bedrock-1.26.70`, including a server
restart with the recipe listener registered. No Bedrock client was connected; the
recipe book and crafting at custom tables need a real client.

### Example plugin: CustomiesRecipes (`63e4533`)

`examples/CustomiesRecipes` (Moonstone Workshop) shows every recipe helper on this
branch in one plugin, the way `CustomiesShowcase` shows the main library.

| Change | Why |
| --- | --- |
| 16 items and 4 blocks with original textures, lore on each saying what it demonstrates | A complete plugin to copy from |
| `RecipeBook.php`: 27 recipes in 19 calls. Shaped recipes with `Ingredient::tag()`, `anyMeta()` and a count-4 result; shapeless; stonecutter, cartography and smithing; all 5 furnace types; `brewingPotion()` for potion, splash and lingering, `brewingMix()` and `brewingContainer()` | Every recipe type the helpers support |
| Two custom crafting tables: the Alchemy Bench (`recipes:alchemy`) and the Jeweller's Table (`recipes:jewellery` plus `crafting_table`), with recipes that work only at one of them | Shows the table tags and that crafting is refused elsewhere |
| Driftwood Planks, tagged `minecraft:planks`, which vanilla planks recipes accept | Shows server-side item tags |
| 13 recipe files: 8 load (one with comments, `minecraft:wool:4`, data -1 and 32767, two table tags) and 5 are skipped on purpose (smithing transform and trim, material reduction, an unknown add-on item, Molang data); the counts and reasons are logged | Shows the file rules and the skip report |
| `tests/recipes.php` checks every example recipe with the host's crafting manager, the table rules and the crafting packet; `tests/server.py` starts a real server (offsets, and hashed IDs on 5.51.4 and 5.52.0); 3 CI steps | Proves the example works on each host |
| **Fixed:** `Ingredient::item()` ignores NBT | A custom item whose constructor sets lore made the server refuse renamed stacks and stacks with older lore. The client matches by ID and data only |
| **Fixed:** in recipe files `"id:32767"` and `"id:-1"` mean any data, like the `data` field | `:-1` skipped the recipe and `:32767` picked an arbitrary variant |
| **Fixed:** data written in an identifier is range-checked (`wool:40000` was accepted); an unterminated `/*` comment error names the file | Clearer errors |

Known limit, documented: any-data on items that the host splits by variant matches one
variant only (any-data wool is white wool); use a tag for every variant.

Tested on Axolotl 5.51.3, 5.51.4, 5.52.0 and `bedrock-1.26.70`. No Bedrock client was
connected.

### 1.11.1 fixes from `feat/ai-made` (`affe427`)

| Change | Why |
| --- | --- |
| The `e7e175b` fixes from `feat/ai-made`: `tools/doctor.php --server` reads `pocketmine.yml` and reports hashed IDs; hash collision messages name both states as `name[property=value,...]`; converter errors no longer repeat a component's path; `tests/restart-server.py --port`. `tests/hashed-ids.php` checks the readable collision message | This branch is the main code plus one feature, so it takes the main code's fixes |

### Stray WaterdogPE jar removed

| Change | Why |
| --- | --- |
| Deleted `proxy/waterdogpe/build/CustomiesProxy.jar` | It is the compiled WaterdogPE plugin from the proxy work. It was committed by accident with "Publish the documentation from feat/ai-made": the build folder is ignored only on `feat/waterdog-proxy`, so the local build was picked up here. This branch has no proxy source, so the jar did not belong. Build it on `feat/waterdog-proxy` with `proxy/waterdogpe/build.sh` |

### This record

| Change | Why |
| --- | --- |
| Added `BRANCH-CHANGES.md` | One place per branch that lists every change on it and the reason for it |

## Not on this branch

Multi-version hosts, WaterdogPE support, custom entities and the preview data.

## Shared: the 1.11.0 update

Commits `8fa5053` to `8540d64` on `claude/customies-bedrock-updates-38f3t5`. Every
branch except `master` and `feat/block-traits-presets` contains them.

| Change | Why |
| --- | --- |
| **Hashed block network IDs.** `BlockPalette` writes the FNV-1a hash of each block state when Axolotl 5.52.0 runs with `network.block-network-ids-are-hashes`, and palette offsets otherwise. IDs are worked out before anything is written; a hash collision stops registration with both state names and leaves the palette unchanged | In hashed mode Customies still wrote offsets, so custom blocks, and every vanilla block sorted after them, showed as the wrong block |
| `tools/doctor.php` reports `block_network_ids` (`hashed` or `offsets`) | So server owners can check the mode before turning hashed IDs on |
| `tests/hashed-ids.php` compares every custom and vanilla state with a hash computed independently, the way the client does | Proves the fix. It fails on the old `BlockPalette` and skips on hosts before 5.52.0 |
| **Showcase textures.** Block faces now take the part of the texture that matches their position (2,193 faces), overlapping same-facing faces were removed (36 models), the glow flower uses crossed planes, and held item and armor rigs map one texel per model pixel. Resource pack and Showcase 1.6.0 | Textures looked glitchy in game. The causes were faces stretching a whole 16×16 texture over part of a block, faces in the same plane flickering (z-fighting) and a smeared texel column. Textures are unchanged; only the models are |
| **Held items and armor.** Staff gear, frost blade guard, leggings, boots and chestplate shoulder pads no longer share face planes | Those faces flickered in hand and on the body |
| `examples/CustomiesShowcase/tests/verify_assets.py` fails on stretched UVs, UVs outside the texture, coplanar faces and size mismatches | So the same problems cannot come back unnoticed |
| `ItemVisualComponent` sends each material's `face_dimming` and `isotropic` flags | They were ignored; every material got face dimming only |
| **Bedrock 1.26.70 readiness.** On 1.26.70 hosts `collision_box` also sends `shape: ""` and `useVoxelShapes: false` (`collision_box_shape` gate, `CollisionBoxComponent::getValueFor()`). Protocol 2259 is recognized. `ProjectileComponent::NO_CRITICAL_HITS` names the new meaning of a negative critical power | Matches what Axolotl's unreleased 1.26.70 branch sends for vanilla blocks, so content keeps working when Axolotl updates. Nothing changes on 26.60 hosts |
| The restart test asks every async worker which network ID it uses for the custom block. `restart-server.py --hashed-ids` runs real 5.52.0 servers in hashed mode. The probe plugin has one class per file | Chunks are encoded in worker threads, so a wrong worker ID would break blocks in game. Workers could not autoload the old probe's block class, which the previous test missed because it never started a worker |
| **Model texture checker** on the website | Lets you find the same texture problems in your own `.geo.json` models and download a repaired copy. Its repairs of the old Showcase models match the hand fixes |
| CI runs Axolotl 5.51.0, 5.51.3, 5.52.0, stable, protocol master and the 1.26.70 branch (allowed to fail) | Covers the hosts people run now and the next one |
| Documentation: hashed IDs and 1.26.70 in the compatibility pages, texture rules, three new troubleshooting entries, homepage | Explains the above |

Tested on Axolotl 5.51.3 `155f720`, 5.52.0 `f104ac0` (offsets and hashed), stable
`938ab53` and `bedrock-1.26.70` `d520d54` (protocol 2259), including real server
restarts. No Bedrock client was connected.

## Shared: earlier work from `feat/block-traits-presets`

These commits predate the 1.11.0 update and are committed under the repository
owner's name. Every branch except `master` contains them. Reasons come from the
changelog where it gives one; the commits before 1.6.0 have titles only, so for those
the table gives their purpose.

### Before 1.6.0 (2026-10-24 to 10-25)

| Commit | Change | Purpose |
| --- | --- | --- |
| `a682a1d` | Block trait runtime, block and item presets, permutation fixes | Native-style traits (placement direction and position, connections, multi-block) and ready-made block and item types |
| `9915ddd` | Multi-block placement sets the part number on the placed block's own state, and refuses blocks without the part state | It changed the trait's shared state object instead of the block's |
| `8c576f9` | Corner placement reads neighbours through the `BlockStates` interface and ignores invalid directions | It relied on a `method_exists` check and accepted any value |
| `eb32588` | CustomiesShowcase plugin with its own original resource pack | A working example of every feature |
| `5c1a73f` | Selection box coordinates are sent as floats | Slabs and benches could not be targeted correctly |
| `73dd0be` | Lore on every Showcase item and block | Explains each specimen in game |
| `ca60de2` | Combined gameplay specimens; corner stair models and halves fixed | Corner stairs looked wrong |
| `6f5683e`, `b3ada1a`, `1143c52` | Multi-block structures, miniatures, animated gear, large structures, server abilities, animated materials, houses and prefabs, and a full guide | Larger examples |
| `ac0ad2f`, `3c74ba1`, `c163b77`, `d3ccf41`, `5486fa5`, `d608a29` | GitHub Pages documentation site and asset gallery, identical output on Windows and Linux, library docs separated from the Showcase, component API articles, tutorials, maintenance guides and local tools | Documentation |

### 1.6.0 to 1.10.0 (2026-10-27 to 11-11)

| Version | Change | Why (from the changelog and release notes) |
| --- | --- | --- |
| 1.6.0 (`5a1930c`) | Pinned Axolotl 26.50 and 26.60 targets (protocols 2193 and 2225). The block translation cache is cleared after custom states are inserted. Registration closes after startup and rejects invalid or duplicate identifiers before anything is published. Diagnostics and `tools/doctor.php` | Stale translations could show the wrong block, and late or invalid registrations could leave half-registered content |
| 1.7.0 (`ed56066`) | Targets released Minecraft 26.60 (Axolotl API 5.51.0, protocol 2225). Library commands removed; the PHP diagnostics API and `tools/doctor.php` remain. Canonical collision NBT, mirrored min/max coordinates, fractional boxes, block entity and item sound checks | Follow the 26.60 release |
| 1.8.0 (`10678fd`) | Item and block generators, JSON to PHP converter, collision and selection previews, a 40-variant stair workbench. `SlabBlock`, `SlabPlacement` and `BlockPresets::slab()` | Slabs did not merge into double slabs; Showcase stair X origins were off |
| 1.9.0 (`98857cd`) | Migration Lab: converts add-on scripts and packs (.js, JSON, .mcpack, .mcaddon, ZIP) to PHP projects. Generator options, themes, changelog page | Moving add-ons to PocketMine by hand is slow. Also fixed single collision boxes (Mojang requires arrays at format 1.26.60) and rotated boxes in generated PHP |
| 1.9.1 (`64bf335`, `ebdfb57`) | Custom items merged into early or cached login item registries, name-only block item loading, aliases checked before saving, Showcase registers in `onLoad()`. A login with conflicting registries is cancelled instead of crashing | Custom items were lost or replaced after restarts. 16-restart and real-server regression tests added |
| 1.10.0 (`6f78767`, `ace343d`) | `RedstoneConductivityComponent`, `BedrockVersion` gates (32 collision boxes on 1.26.70), `tools/component-coverage.php`, converter guidance for 26.60 server-only components, Bedrock version record | Redstone conductivity was the only networked 26.60 block component not wrapped; prepare for 1.26.70 without breaking 26.60 |

The full list is in `CHANGELOG.md`.

## Not verified

- No Bedrock client was connected for any branch. Rendering, the recipe book,
  crafting at custom tables, entity appearance, mining times and the 1.26.70 fields
  are checked against host data and server tests only.
- The 1.26.70 host is Axolotl's unreleased `bedrock-1.26.70` branch. Its data comes
  from the 1.26.70.26 preview and may change before release.

## Seeing the exact changes

```bash
git log --oneline 4f482db..origin/feat/recipes     # every commit on this branch
git diff --stat 4f482db origin/feat/recipes         # every file it changes
```
