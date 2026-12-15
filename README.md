# Customies for Axolotl-PM

Register custom blocks and items with Bedrock client definitions, states, traits
and resource-pack assets. Your PHP content plugin owns the gameplay. Customies
is a library dependency; CustomiesShowcase is an optional example project.

## Start here

- [Guide and API reference](https://hydrogames-dev.github.io/Customies-lotl/): installation, concepts, 75 component references and tested examples.
- [Build tools](https://hydrogames-dev.github.io/Customies-lotl/tools.html): configurable item/block generation, collision/selection previews, native JSON conversion and a model texture checker that repairs stretched or flickering faces.
- [Migration Lab](https://hydrogames-dev.github.io/Customies-lotl/migration.html): bring scripts, JSON and pack archives into a PHP migration project.
- [Bedrock data](https://hydrogames-dev.github.io/Customies-lotl/bedrock-data.html): what vanilla Bedrock Dedicated Server sends for every item, block, entity and packet, with the Customies wrapper for each component, an explorer for every file and what changed between Bedrock versions.
- [Changelog](CHANGELOG.md): concrete changes, migration requirements and verification.
- [Downloads](https://hydrogames-dev.github.io/Customies-lotl/downloads.html): library and optional example bundles.

## Current target

Customies 1.12.1 (15 December 2026, on `feat/ai-made`, no GitHub release: get the phar from the [downloads page](https://hydrogames-dev.github.io/Customies-lotl/downloads.html)) targets Axolotl 5.53.0 and Minecraft Bedrock 26.70 / protocol 2259, like 1.12.0.
Its plugin API stays 5.51.0, so Axolotl 5.51 and 5.52 servers on Minecraft 26.60
(protocol 2225) still load it, including 5.52.0's hashed block network IDs.
Version-dependent fields and limits follow the host's Minecraft version: 32 collision
boxes and `showUiOnInteraction` on 26.70, 16 boxes on 26.60. See the
[Bedrock version support record](docs/bedrock-version-support.md). The host handles protocol negotiation. This library does not translate
arbitrary protocols or run behavior-pack JavaScript, and registers no in-game commands.

Register content in `onLoad()` before inventories or worlds using it are read. Keep event listeners and world-dependent work in `onEnable()`.
Install the matching resource pack, restart and reconnect after definitions change.
See the [compatibility matrix](https://hydrogames-dev.github.io/Customies-lotl/protocol-updates.html)
and the verification records for [26.70](docs/bedrock-26.70-verification.md) and
[26.60](docs/bedrock-26.60-verification.md). Automated PHP/packet/asset tests do not
replace a real Bedrock client playtest.

## Development

Use a compatible Axolotl checkout with its locked Composer dependencies. Run the
[verification workflow](docs/bedrock-26.70-verification.md), then build the
[documentation](website/README.md). Browser tools use pinned npm dependencies;
inputs stay local and uploaded scripts are parsed rather than executed.

CI also runs PHPStan at level 8 (`phpstan.neon.dist`) against Axolotl 5.53.0; run it locally with
`AXOLOTL_ROOT=/path/to/axolotl /path/to/axolotl/vendor/bin/phpstan analyse -c phpstan.neon.dist`.
The [tools reference](https://hydrogames-dev.github.io/Customies-lotl/wiki-tools.html) lists every
test and its expected output. Releases are built by CI: push a tag such as `v1.12.1` that matches
`plugin.yml` and a dated changelog section (`python tools/release.py v1.12.1` checks both), and the
release workflow publishes the phars and the resource pack.

To see exactly what vanilla Bedrock sends for an item, block or entity, run
`composer bds:setup -- --accept-eula` and `composer bds:fetch`.
[tools/fetch-data](tools/fetch-data/README.md) downloads Bedrock Dedicated Server, logs in
and saves the definitions as JSON, binary NBT and SNBT annotated with every value's type.
It needs Go 1.25 or later, installs BDS 1.26.70.3 by default and connects over NetherNet
without a Microsoft account. Snapshots committed to `tools/fetch-data/mc-versions` (BDS 1.26.70.3
and 1.26.66.1) are published on the website's Bedrock data pages.

Historical upstream documentation remains at the [Customies Wiki](https://github.com/CustomiesDevs/Customies/wiki).
Native concepts are documented in the [Microsoft item](https://learn.microsoft.com/en-us/minecraft/creator/reference/content/itemreference/examples/itemcomponentlist?view=minecraft-bedrock-stable)
and [block](https://learn.microsoft.com/en-us/minecraft/creator/reference/content/blockreference/examples/blockcomponents/blockcomponentslist?view=minecraft-bedrock-stable) references.

## Community

[Customies Discord](https://discord.gg/Tm6wGxWqgh) is available for community discussion and historical upstream support.

## Important Contributors

| Name                                                  | Contribution                                                                                 |
|-------------------------------------------------------|----------------------------------------------------------------------------------------------|
| [TwistedAsylumMC](https://github.com/TwistedAsylumMC) | Helped research and develop the first versions of Customies as well as maintain the code     |
| [DenielW](https://github.com/DenielWorld)             | Helped research and develop the first versions of Customies                                  |
| [Abimek](https://github.com/abimek)                   | Helped develop the item components implementation and block-related bug fixes                |
| [Unickorn](https://github.com/Unickorn)               | Maintained the code during the PM4 betas and kept it up to date                              |
| [JackNoordhuis](https://github.com/JackNoordhuis)     | Suggested the idea of using async workers and helped write the code which made them function |
> Future contributors will not be added to this list. This is a list of the contributors who helped develop the plugin before the public release.
## Traits and presets

See [traits, presets, compatibility, and regression checks](docs/traits-and-presets.md).

## Showcase plugin and assets

[Customies Showcase](examples/CustomiesShowcase/README.md) includes 73 blocks, 66 items, a resource pack, complete component specimens, and reproducible build tools.

[CustomiesPreview](examples/CustomiesPreview/README.md) shows the Bedrock 26.70 features behind version gates (32 collision boxes, `showUiOnInteraction: false`, the new sounds, format 1.26.70 conversions) and what 26.60 hosts do instead.
