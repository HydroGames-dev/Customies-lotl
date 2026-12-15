<!-- title: 1.12.0: Minecraft 26.70 | description: Customies 1.12.0 targets Minecraft Bedrock 26.70 on Axolotl 5.53.0, keeps Axolotl 5.51 and 5.52 on 26.60 working, and brings in the 1.26.70 preview work. -->
Customies 1.12.0, released on 10 December 2026 as [`v1.12.0`](https://github.com/HydroGames-dev/Customies-lotl/releases/tag/v1.12.0), moves the target from
Minecraft 26.60 to Minecraft 26.70, which Mojang released on 8 December 2026. Axolotl 5.53.0, released the next day, is the 26.70 host (protocol 2259). The plugin
API stays 5.51.0, so the same phar still loads on Axolotl 5.51 and 5.52 servers, which run Minecraft
26.60 (protocol 2225). The work was done on `claude/fervent-einstein-8jdsuh` on top of `feat/ai-made`
and merges the [Bedrock previews](wiki-preview.html) branch, whose version gates, sounds, converter
changes and CustomiesPreview example become part of the main code. It also ships the 1.11.1 fixes
described on the [1.11.0 page](wiki-1-11.html#after-1110-on-featai-made), which were not released on their own.

## Summary

| Commit | Change |
| --- | --- |
| `23731e2` | Merges `feat/preview_updates`: `showUiOnInteraction` and the `container_show_ui` gate, the new `SoundEvent` cases, the converter's format 1.26.70 support, the `base_time_to_destroy` fix and `examples/CustomiesPreview` |
| `6f82139` | Protocol 2259 becomes the release target in `RuntimeCompatibility`; `plugin.yml` 1.12.0; release wording in docblocks, `tools/component-coverage.php` and converter notes; the projectile default for item format 1.26.70; the generator writes format 1.26.70 files |
| `5ef9845` | CI on Axolotl 5.51.0, 5.51.3, 5.52.0, 5.53.0 and stable; `tools/fetch-data` on gophertunnel v1.64.0 and BDS 1.26.70.3; website npm and Python packages; API reference exported from 5.53.0 |
| `0c2f36c` | Showcase and CustomiesPreview READMEs; CustomiesPreview 1.1.0 |
| Docs commit | README, changelog, version record, [26.70 verification record](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/docs/bedrock-26.70-verification.md), website pages and this page |
| Data commit | `tools/fetch-data` for BDS 1.26.70 (NetherNet, port waits, VoxelShapes, sorted NBT) and the [BDS 1.26.70.3 snapshot](#the-bds-126703-snapshot) |

Content plugins need no code change.

## Which host runs which Minecraft version

Axolotl does not negotiate protocols: each release accepts exactly one Minecraft version. Customies uses
the host's codec, so the host decides what clients can join, and Customies adapts what it sends.

| Host | Minecraft | Protocol | Customies behavior |
| --- | --- | --- | --- |
| Axolotl 5.51.0 to 5.51.x | 26.60 | 2225 | 16 collision boxes; no `shape`, `useVoxelShapes` or `show_ui_on_interaction`; 26.60 sounds |
| Axolotl 5.52.0 to 5.52.x | 26.60 | 2225 | As above, plus hashed block network IDs when enabled |
| Axolotl 5.53.0 and later | 26.70 | 2259 | 32 collision boxes, `shape` and `useVoxelShapes`, `show_ui_on_interaction`, the six 1.26.70 sounds; hashed IDs when enabled |

`RuntimeCompatibility::getProfile()` names the two protocols:

```php
public static function getProfile(int $protocol): string {
	return match($protocol){
		2259 => '26.70 (Axolotl 5.53.0 and later, release target)',
		2225 => '26.60 (Axolotl 5.51.0 to 5.52.x, still supported)',
		default => 'unverified host protocol'
	};
}
```

In 1.11.x, 2259 was "26.70 (Axolotl bedrock-1.26.70 development branch; codec and fixtures checked, not
a release target)". The new text matters for anyone reading `tools/doctor.php` output or a bug report:
2259 is now a released host.

## What 26.70 changed for custom blocks and items

The [26.70 release notes](https://minecraft.wiki/w/Bedrock_Edition_26.70) and Mojang's
[bedrock-samples v1.26.70.3](https://github.com/Mojang/bedrock-samples/tree/v1.26.70.3) schemas list
these changes for block and item JSON. The preview branch had already handled most of them from the
1.26.70.26 preview.

| Change in 26.70 | Customies 1.12.0 |
| --- | --- |
| `collision_box` `min`/`max` boxes (format 1.26.70) leave Upcoming Creator Features; up to 32 boxes; `origin`/`size` deprecated | `collision_box_32` gate: `getMaxBoxes()` is 32 on 2259 hosts. The converter accepts 32 boxes in format 1.26.70 files and still reads `origin`/`size` |
| `collision_box` may be a string: `minecraft:unit_cube`, `minecraft:empty`, or a custom shape (VoxelShape experiment) | The converter turns the two named shapes into a full box and disabled collision; custom shapes are rejected. Hosts send `shape: ""` and `useVoxelShapes: false` (`collision_box_shape` gate), as vanilla does |
| Block entity containers leave Upcoming Creator Features and gain `show_ui_on_interaction` | `BlockEntityComponent(..., showUiOnInteraction: false)`, sent to 26.70 clients only (`container_show_ui` gate) |
| `destructible_by_mining.seconds_to_destroy` becomes `base_time_to_destroy` | Passed through unchanged, as Mojang's own packs and the host do. 1.10.0 and 1.11.x divided it by 20 |
| `neighbor_change`, `enchantment_power_transmitter`, `vibration_properties` leave Upcoming Creator Features | Still not sent: they describe server behavior. `tools/component-coverage.php` and the converter now say they are released |
| `jukebox_playlist_source` is new (format 1.26.70, Upcoming Creator Features) | Not sent; jukebox playlists run on the server, and Axolotl 5.53.0 has none |
| Item `projectile.minimum_critical_power` defaults to -1 from item format 1.26.70 | The converter writes -1 (`ProjectileComponent::NO_CRITICAL_HITS`) when a format 1.26.70 file leaves it out |
| Six new sounds (`convert_to_frostbite`, `convert_to_zombie`, `crack`, `ice_ball.throw`, `record.flurry`, `imitate.frostbite`) | `SoundEvent` cases, marked as unknown to 26.60 clients |
| Off-hand Parity experiment: 34 vanilla items allow the off hand | No change: custom items already choose with `AllowOffHandComponent` |

Customies still enables Upcoming Creator Features (and Data-Driven Items) for every client. Containers no
longer need it on 26.70, but `entityStorage` and `jukebox_playlist_source` do, and 26.60 clients need it
for containers.

## Release data compared with the preview branch

The 1.26.70 gates were built on Axolotl's `bedrock-1.26.70` branch `d520d54`, whose data came from the
1.26.70.26 preview. Before moving the target, the released data was compared with it:

| Data | Preview branch | Axolotl 5.53.0 | Difference |
| --- | --- | --- | --- |
| BedrockData | dev `3f2f566` | 6.11.0 `f02aa5b` | `protocol_info.json` revision 3 instead of 26; `allow_off_hand: true` on 34 vanilla items in `required_item_list.json`. Canonical block states, data-driven blocks, sound IDs and voxel shapes are byte-identical |
| BedrockProtocol | dev `90b40fb` | 65.0.0 `b524414` | The classes Customies reads or changes (`StartGamePacket`, `ItemRegistryPacket`, `ItemTypeEntry`, `BlockPaletteEntry`, `Experiments`, `InventoryContentPacket`, `LevelSoundEvent`) are unchanged. `ResourcePackStackPacket` replaces `$useVanillaEditorPacks` with an `EditorPackType` int, which Customies does not touch |
| Mojang schemas | 1.26.70.26 preview | v1.26.70.3 `8f675ac` | Block and item component schemas identical |

So none of the gates, the sound list or the converter rules changed. Only the wording did: what the
preview branch called "1.26.70 preview" is now "26.70".

## The projectile default

Mojang changed the default of `minimum_critical_power` from 0 to -1 for item format 1.26.70: a projectile
that does not set it can no longer land critical hits. A converter that kept writing 0 would make those
projectiles crit, unlike in Bedrock. The adapter in `website/authoring-lib.js` now reads the file's
`format_version`:

```json
{
  "format_version": "1.26.70",
  "minecraft:item": {
    "description": {"identifier": "frost:dart"},
    "components": {"minecraft:projectile": {"projectile_entity": "minecraft:arrow"}}
  }
}
```

becomes

```php
$this->addComponent(new I\ProjectileComponent(I\ProjectileComponent::NO_CRITICAL_HITS, 'minecraft:arrow'));
```

with the review note `components.minecraft:projectile.minimum_critical_power: format 1.26.70 default -1
(no critical hits) written out; earlier formats default to 0.` A file with format 1.26.60 or earlier
still gets `0.0`, and a value set in the file is always kept. `website/authoring.test.cjs` covers all
three cases and a missing `projectile_entity`; `website/check-php.php` loads the generated class on each
CI host and checks that the item publishes `-1.0`.

## The generator writes format 1.26.70

The [item and block generator](tool-generator.html) now writes `source.json` with `format_version`
`1.26.70` and `destructible_by_mining.base_time_to_destroy` (1.5 × hardness). Earlier versions wrote
format 1.26.60 with `seconds_to_destroy`. The value is the same, and the PHP is identical. The generated
pack manifest still has `min_engine_version` 1.26.60, so the pack also loads on 26.60 servers.

## CI host matrix

`.github/workflows/compatibility.yml` runs PHP 8.4 against five hosts:

| Matrix entry | Host commit | Minecraft | Notes |
| --- | --- | --- | --- |
| `release-5.51.0` | `f5e6a67` | 26.60 | |
| `release-5.51.3` | `155f720` | 26.60 | |
| `release-5.52.0` | `c74f799` (tag) | 26.60 | `hashed: true` |
| `release-5.53.0` | `6f76778` (tag) | 26.70 | `hashed: true` |
| `stable-26.70` | `dab825d` | 26.70 | `hashed: true`; 5.53.1 development, an early warning for the next patch |

Removed: `stable-26.60` (stable moved to 26.70), `protocol-master-26.60` (the protocol library's master
is on 26.70 and now ships with 5.53.0) and the allowed-to-fail `bedrock-1.26.70-preview` (replaced by
the release). `release-5.52.0` now uses the 5.52.0 tag instead of the release branch. Every entry passed
on `5ef9845` ([run 48507054559](https://github.com/HydroGames-dev/Customies-lotl/actions/runs/48507054559)).

## Tools and dependencies

| Tool | Change | Why |
| --- | --- | --- |
| `tools/fetch-data` | gophertunnel v1.64.0; `bds:setup` installs BDS 1.26.70.3 by default and chooses NetherNet for it; fetch connects without a Microsoft account, waits for the server's port, and writes `.nbt` files with sorted keys | v1.64.0 is the gophertunnel release for protocol 2259. It cannot log in to a 26.60 server; check out `9f02223` to fetch 26.60 data again. The other changes are below |
| `tools/component-coverage.php` | Release wording for the server-side components; `jukebox_playlist_source` classified | `php tools/component-coverage.php /path/to/bedrock-samples v1.26.70.3 --strict` passes: 53 block components, 44 item components, none unclassified |
| Website | `@fontsource-variable/inter` 5.3.1, `@fontsource-variable/manrope` 5.3.2, Markdown 3.11.4, Pygments 2.21.0 | Current releases. The only output change is that quotes inside code blocks are no longer escaped |
| `website/api-reference.json` | Exported from Axolotl 5.53.0 | The serialized `collision_box` example now shows `shape` and `useVoxelShapes` |

## The BDS 1.26.70.3 snapshot

`tools/fetch-data/mc-versions/1.26.70.3` holds what Bedrock Dedicated Server 1.26.70.3 sent the tool on
2026-12-10, and the [Bedrock data](bedrock-data.html) section publishes it beside 1.26.66.1:

```text
composer bds:setup -- --version 1.26.70.3 --accept-eula
composer bds:fetch -- --out tools/fetch-data/mc-versions --label 1.26.70.3
```

| | BDS 1.26.66.1 (26.60) | BDS 1.26.70.3 (26.70) |
| --- | --- | --- |
| Items (with component data) | 2,080 (78) | 2,109 (81) |
| Data-driven blocks | 98 | 125 |
| Entities, property sets | 138, 13 | 139, 14 |
| Transport | RakNet | NetherNet, no sign-in |
| Files | 585, 11 MB | 678, 12 MB |

26.70 adds the calcite, packed ice brick and snow brick block families and `chiseled_soulshale` (27 data-driven
blocks), `brittle_ice`, `ice_ball` and `music_disc_flurry`, component data for `ice_ball`, `ice_crystal` and
`icicle`, and properties for `minecraft:frostbite`. `disc_press` is gone.

The snapshot checks two of this release's rules against Mojang's own server rather than Axolotl's data:

```text
// 1.26.70.3/snbt/blocks/minecraft/red_shrub.snbt
"minecraft:collision_box": { // Compound
  boxes: [], // List
  enabled: 0b, // Byte
  shape: "", // String
  useVoxelShapes: 0b // Byte
},
```

The 1.26.66.1 snapshot has only `boxes` and `enabled`, exactly what the `collision_box_shape` gate switches.
And `calcite_stairs`, whose format 1.26.70 definition has `base_time_to_destroy: 0.75`, arrives as
`destructible_by_mining.value` 0.75: the number is passed through, as the converter now does.

### What the tool needed for 26.70

| Problem | Fix |
| --- | --- |
| BDS 1.26.70 has no RakNet: its `server.properties` has no `transport` key, and with `transport=raknet` it still listens only on TCP 19132, for NetherNet signaling. Fetch got "connection refused" | Setup chooses NetherNet for 1.26.70 and later and refuses `--transport raknet` for them. An older install with `transport=raknet` is fetched over NetherNet |
| In offline mode BDS answers a NetherNet offer without an identity, which go-nethernet refuses ("identityless answer SDP not allowed") | The dialer sets `AllowIdentitylessServer`. `--auth` is only needed for online-mode servers |
| BDS logs `Server started.` before its signaling port accepts connections | Fetch waits until the port accepts a TCP connection |
| After a run, the port stays in TIME_WAIT for up to a minute or two. BDS 1.26.70 binds it without `SO_REUSEADDR`, so it started without a signaling port and never answered | Before starting BDS, fetch binds the port the same way (`port_unix.go`) and waits until that works, saying "Waiting for port 19132" |
| gophertunnel v1.64.0 reads the VoxelShapes packet itself during login, so `json/packets/voxel_shapes.json` was missing and `start_game.json` grew from 5 KB to 108 KB | The tool saves it as a packet again and leaves it out of `start_game.json` |
| gophertunnel writes Go maps in random order, so every `.nbt` file had its compound keys in a different order on each run (177 of 1.26.66.1's 190 files differed from their converted `.snbt`) | `.nbt` files are written with sorted keys. Every `.snbt` in both snapshots converts back to an identical `.nbt`, and two fetches give identical files apart from per-session values (`fetched_at`, world time, entity ID, recipe UUIDs). 1.26.66.1's `.nbt` files were rewritten from its `.snbt` files (same values) |

`go test` in `tools/fetch-data` covers the transport choice per version, the sorted and reproducible NBT,
and VoxelShapes saved as a packet.

## Worked examples

### Checking which profile a server runs

```text
php tools/doctor.php /path/to/axolotl-5.53.0 --server=/path/to/server
```

prints, among the other fields:

```json
{
    "protocol": 2259,
    "minecraft": "1.26.70",
    "profile": "26.70 (Axolotl 5.53.0 and later, release target)",
    "bedrock_features": {
        "collision_box_32": {"minimum": "1.26.70", "enabled": true},
        "collision_box_shape": {"minimum": "1.26.70", "enabled": true},
        "container_show_ui": {"minimum": "1.26.70", "enabled": true}
    },
    "block_network_ids": "hashed"
}
```

On Axolotl 5.52.0 the same command reports protocol 2225, the 26.60 profile and every gate disabled.

### One block for both hosts

A block with more than 16 collision boxes needs a 26.70 host. Ask the component for the limit rather
than assuming one, as CustomiesPreview's Rime Dome does:

```php
$max = CollisionBoxComponent::getMaxBoxes(); // 32 on Axolotl 5.53.0, 16 on 5.51 and 5.52
$this->addComponent((new CollisionBoxComponent())->addBoxes(array_slice($domeBoxes, 0, $max)));
```

Ship a resource-pack model for each case, or a model that still looks right when the last 16 boxes are
missing. The [Bedrock previews](wiki-preview.html#a-block-that-uses-the-hosts-collision-box-limit) page
walks through the whole block.

### A container that opens a form

```php
new BlockEntityComponent(slotCount: 9, containerTitle: 'Frost Locker', showUiOnInteraction: false);
// Per client: true on 26.70 clients, which do not open the container screen.
$menu = BedrockVersion::supports('container_show_ui', $clientVersion);
```

On 26.70 the client does not open the container screen, so the plugin handles the interaction (Frost
Locker opens a form menu). On 26.60 the field is not sent and the screen opens as before (Frost Locker
then opens its inventory as a server window), so handle both.

## Upgrading from 1.11.x

- Replace the Customies PHAR and restart. Content plugins need no code change; `api: 5.51.0` works on
  every supported host.
- To serve 26.70 clients, update Axolotl to 5.53.0 or later. It accepts only 26.70 clients, so update
  your players' expectations at the same time.
- Re-convert packs converted with Customies 1.10.0 or 1.11.x that use `base_time_to_destroy`, and
  format 1.26.70 projectiles that rely on the default critical power.
- Showcase users: Showcase 1.6.0 and its resource pack are unchanged and work on both hosts.

## Limits and what was not verified

- No Bedrock 26.70 client was connected. Rendering of 32 boxes, collision prediction, the new sounds and
  whether clients read `container.show_ui_on_interaction` under that name (no vanilla block sends it) are
  checked against the host's data and server tests only.
- Mojang's changelog page refused automated requests; the release notes were read from the
  [Minecraft Wiki copy](https://minecraft.wiki/w/Bedrock_Edition_26.70) and checked against Mojang's
  schemas.

## After 1.12.0 on feat/ai-made

These commits are 1.12.1 (15 December 2026). It is published on `feat/ai-made` and the
[downloads page](downloads.html), not as a GitHub release: the maintainer chose not to tag it. The targets are
unchanged: no new Axolotl, BedrockProtocol or BedrockData release came out after 1.12.0.

| Commit | Change |
| --- | --- |
| `efa4ed0` | PHPStan 2 at level 8 over the library, both example plugins and `tests/phpstan` (`phpstan.neon.dist`), as a CI job against Axolotl 5.53.0. It found the bugs below; `tests/fixes.php` checks each fix and runs on every CI host. GitHub Actions moved to `checkout` v7, `setup-python` v7, `upload-artifact` v7, `configure-pages` v6, `deploy-pages` v5 and `upload-pages-artifact` v5 |
| `8f6bb70` | `tools/fetch-data` on gophertunnel v1.64.1 (NetherNet on Pion WebRTC v5). Fetches are reproducible: per-session values are written as 0 and recipe UUIDs as the nil UUID. The 1.26.70.3 snapshot fetched again; Inter 5.3.2 and acorn 8.19.2 on the website |
| `ad64ab2` | `.github/workflows/release.yml` and `tools/release.py`: a pushed `v*` tag becomes a GitHub release with the phars, the resource pack, the install zip and `SHA256SUMS.txt`. The Showcase build gives zip entries a fixed date; later commits also sort the files in the phars and give them one mode, so the same sources give the same phars on any machine |
| `5137cfd` | Each [BDS version page](bedrock-data-1-26-70-3.html#changes-since-the-previous-snapshot) compares the snapshot with the one before it. Preview references move to 1.27.0.22 |

### Bugs static analysis found

| Bug | Symptom before the fix |
| --- | --- |
| `EffectType::INVISIBILITY` had no description ID | `FoodComponent::addEffect(EffectType::INVISIBILITY)` threw `UnhandledMatchError` |
| A new creative group object for every item | Items in the same custom group showed up as several groups with the same name; the client groups by object |
| `CreativeInventoryInfo` called `getText()` on every group name | A group with a plain string name crashed the lookup |
| `UseAnimationComponent` accepted any name | An unknown animation failed later, at registration, with "Undefined array key" |
| `SelectionBoxComponent` stored an explicit `null` origin or size | Writing the component failed on null |
| `MultiBlockTrait::getOffsetForPart()` had no default arm | An unknown direction threw `UnhandledMatchError` |
| Values with no NBT form reached the NBT writer | A `TypeError` with no hint of which component or state held the value |
| `CreativeInventoryInfo` read the creative inventory once (found in the review before the release) | A group another plugin added later was not found, so `registerCreativeInfo()` made a second group with the same name |

Code that called `getState('…')->` on a block without that state failed with "Call to a member
function on null". The new `requireState()` names the class and the state instead:

```php
$half = $block->requireState(PlacementPositionTrait::VERTICAL_HALF)->getCurrentValue();
// LogicException: my\plugin\MyBlock has no block state 'minecraft:vertical_half'
```

Both example plugins use it, so CustomiesShowcase 1.6.1 and CustomiesPreview 1.1.1 need Customies
1.12.1.

Run the analysis locally from the repository root, with an Axolotl checkout that has its
Composer dev dependencies:

```bash
AXOLOTL_ROOT=/path/to/axolotl /path/to/axolotl/vendor/bin/phpstan analyse -c phpstan.neon.dist --memory-limit=2G
php tests/fixes.php /path/to/axolotl
```

### Releasing with the workflow

1. Set `version` in `plugin.yml` and replace "Unreleased" in the changelog heading with the
   date, such as `## 1.12.1 · 2026-12-20`. Optionally write `docs/releases/1.12.1.md`; without
   it the release notes are the changelog section.
2. Check locally: `python tools/release.py v1.12.1` names any mismatch.
3. Push the commit, then the tag: `git tag v1.12.1 && git push origin v1.12.1`.

The workflow builds from the tag and publishes the release. `v1.12.0` was tagged before the
workflow existed, so on 15 December 2026 the maintainer pushed the tag, created the release and ran
Actions > Release > Run workflow with `v1.12.0`, which attached the five files and the notes from
`docs/releases/1.12.0.md`. Its phars hold the same files as a local build of `1d63db4`, but in
another order: `build.php` added files in the filesystem's listing order until 1.12.1 sorted them.
From 1.12.1, a local build gives the release files byte for byte.

### What the snapshot comparison found for 26.70

Things the 1.12.0 notes did not cover, read from the comparison of BDS 1.26.66.1 and 1.26.70.3:

- Six new blocks (`packed_ice_bricks`, `snow_bricks`, `polished_calcite`,
  `polished_calcite_bricks`, `chiseled_packed_ice`, `chiseled_soulshale`) are the first vanilla
  blocks BDS sends with `minecraft:light_dampening`, which Customies wraps as
  `LightDampeningComponent`.
- 48 wool slabs, stairs and double slabs no longer send `can_dampen_vibrations` and
  `can_occlude_vibrations`.
- `red_shrub` and `shelf_mushroom` send the 26.70 `collision_box` fields `shape` and
  `useVoxelShapes`, like Customies blocks on 5.53.0.
- A new `invisibleArmor` game rule (default `false`), a `cold` value for the sulfur cube's
  first property, 52 more crafting recipes and 6 more potion recipes.
