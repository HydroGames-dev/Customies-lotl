<!-- title: Changelog wiki | description: Every change on every Customies branch, explained with its classes, methods, tools, tests and examples. -->
The changelog lists what changed in each release. This wiki explains each change: why it was
made, how it works, the classes and methods involved with their exact signatures, the tools
and tests that check it, and worked examples. It covers the main code line from the first
block trait work to 1.12.0, and every feature branch that is still in development.

## How the wiki is organised

| Page | Covers |
| --- | --- |
| [Before 1.6.0](wiki-before-1-6.html) | Block traits, states, permutations, presets, the CustomiesShowcase plugin and the documentation site |
| [1.6.0](wiki-1-6.html) | Host contract checks, diagnostics, the registration lifecycle and `tools/doctor.php` |
| [1.7.0](wiki-1-7.html) | Released Minecraft 26.60 targets, collision box serialization, removed commands |
| [1.8.0](wiki-1-8.html) | Merging slabs and the browser authoring tools |
| [1.9.0](wiki-1-9.html) | The Migration Lab and converter fixes |
| [1.9.1](wiki-1-9-1.html) | Login item registries, restart persistence and the identifier fingerprint |
| [1.10.0](wiki-1-10.html) | Redstone conductivity, Bedrock version gates and component coverage |
| [1.11.0](wiki-1-11.html) | Hashed block network IDs, 1.26.70 readiness, texture fixes, the model texture checker and the 1.11.1 fixes, released in 1.12.0 |
| [1.12.0](wiki-1-12.html) | Minecraft 26.70 on Axolotl 5.53.0, 26.60 hosts still supported, the merged preview work and the projectile default; after it, the unreleased 1.12.1: static analysis fixes, the release workflow and snapshot comparisons |
| [Custom entities](wiki-entities.html) | `feat/entity-support`: entity definitions, properties, components, groups, events and spawn eggs |
| [Recipes](wiki-recipes.html) | `feat/recipes`: recipe helpers, recipe files and custom crafting tables |
| [WaterdogPE proxy](wiki-proxy.html) | `feat/waterdog-proxy`: identical IDs on every server behind a proxy |
| [Multi-version hosts](wiki-multi-version.html) | `feat/multi-version`: one server for Bedrock 1.20.0 to 1.26.60 clients |
| [Bedrock previews](wiki-preview.html) | `feat/preview_updates`: Bedrock 1.26.70 and 1.27.0.20 preview data, merged into 1.12.0 |
| [Tools and tests](wiki-tools.html) | Every tool, test script and workflow on every branch, with its command line, including `tools/fetch-data` and the Bedrock data build |

## Branches

The released library and this website come from `feat/ai-made`. Each feature branch is the
main code plus one feature, so a feature branch has everything on the main pages as well.

| Branch | Library | Adds | Example plugin | Wiki |
| --- | --- | --- | --- | --- |
| [`feat/ai-made`](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/ai-made) | 1.12.0, released 2026-12-10 | Main code, Minecraft 26.70 | [CustomiesShowcase](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/ai-made/examples/CustomiesShowcase), [CustomiesPreview](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/ai-made/examples/CustomiesPreview) | Main release pages |
| [`feat/entity-support`](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/entity-support) | Unreleased, not in 1.12.0 | Custom entities | [CustomiesEntities](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/entity-support/examples/CustomiesEntities) | [Custom entities](wiki-entities.html) |
| [`feat/recipes`](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/recipes) | Unreleased, not in 1.12.0 | Recipe helpers | [CustomiesRecipes](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/recipes/examples/CustomiesRecipes) | [Recipes](wiki-recipes.html) |
| [`feat/waterdog-proxy`](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/waterdog-proxy) | Unreleased, not in 1.12.0 | WaterdogPE support | [CustomiesNetwork](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/waterdog-proxy/examples/CustomiesNetwork) | [WaterdogPE proxy](wiki-proxy.html) |
| [`feat/multi-version`](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/multi-version) | Unreleased, not in 1.12.0 | Multi-version hosts | [CustomiesMultiVersion](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/multi-version/examples/CustomiesMultiVersion) | [Multi-version hosts](wiki-multi-version.html) |
| [`feat/preview_updates`](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/preview_updates) | Released in 1.12.0 | Bedrock preview data, merged into the main code | [CustomiesPreview](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/preview_updates/examples/CustomiesPreview) | [Bedrock previews](wiki-preview.html) |

Every branch also keeps a `BRANCH-CHANGES.md` that lists each of its commits with the
reason for it; the [development branches](branches.html) page links them all. The feature
branches each add a `1.12.0 · Unreleased` changelog section, so they conflict in
`CHANGELOG.md` when combined. Keep both sides. 1.12.0 was released from `feat/ai-made` with only
`feat/preview_updates` merged, so the other branches' sections need a later version number when they
are merged.

## Timeline

| Date | Release or branch | Headline |
| --- | --- | --- |
| 2026-10-24 to 25 | Before 1.6.0 | Block traits, presets, the Showcase plugin and the documentation site |
| 2026-10-27 | 1.6.0 | Host contract checks and diagnostics |
| 2026-10-28 | 1.7.0 | Released Minecraft 26.60 (protocol 2225) |
| 2026-10-28 | 1.8.0 | Merging slabs and authoring tools |
| 2026-10-28 | 1.9.0 | Migration Lab |
| 2026-11-05 | 1.9.1 | Custom items survive restarts |
| 2026-11-11 | 1.10.0 | Redstone conductivity and version gates |
| 2026-11-11 | `feat/multi-version` | NetherGames multi-version hosts |
| 2026-12-03 | 1.11.0 | Hashed block network IDs and texture fixes |
| 2026-12-03 | `feat/waterdog-proxy`, `feat/entity-support`, `feat/recipes`, `feat/preview_updates` | Proxy support, custom entities, recipes, preview data |
| 2026-12-03 | All feature branches | Example plugins; 1.11.1 fixes (doctor `--server`, readable hash collisions) |
| 2026-12-05 | `feat/ai-made` | `tools/fetch-data` for Bedrock Dedicated Server data, the BDS 1.26.66.1 snapshot and the [Bedrock data](bedrock-data.html) section |
| 2026-12-10 | 1.12.0 | Minecraft 26.70 on Axolotl 5.53.0; `feat/preview_updates` merged; the BDS 1.26.70.3 snapshot |

## Reading the API references

- Class names are given with their namespace below `customiesdevs\customies`, for example
  `block\component\CollisionBoxComponent`.
- Code examples use the aliases `B` for `customiesdevs\customies\block\component` and `I` for
  `customiesdevs\customies\item\component`, as the rest of this site does.
- Signatures are copied from the source of the branch or release the page describes. When a
  later release changed a method, the page says so.
- Register content in your plugin's `onLoad()`. Customies closes registration once the server
  has started.

## What was tested

Each page lists the hosts it was tested on. Up to 1.11.0 and on the feature branches the
usual set is Axolotl 5.51.3, 5.51.4, 5.52.0 (with and without hashed block network IDs)
and Axolotl's unreleased `bedrock-1.26.70` branch (protocol 2259). From 1.12.0 it is the
released Axolotl 5.51.0, 5.51.3, 5.52.0 and 5.53.0 (protocol 2259) and stable; multi-version
work also runs on NetherGames PocketMine-MP. The tests include real server starts and restarts. No Bedrock client was
connected for any of it, so how content looks and feels in game is not verified.
