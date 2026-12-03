# Changes on `feat/waterdog-proxy`: WaterdogPE proxy support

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

### WaterdogPE support (`2463900`)

| Change | Why |
| --- | --- |
| Custom item network IDs come from the identifier: an FNV-1a slot between 8192 and 32767, assigned over the sorted identifier set | WaterdogPE gives the client the item registry and block definitions of the first server only. IDs depended on plugin load order, so after switching server, items showed as other items. Sorting first makes hash collisions resolve the same way on every server |
| `block_id` and the StartGame block definition order follow the client palette order | Same problem for blocks: numbering followed registration order |
| Async workers receive the main thread's final item IDs | Workers encode items, so they must use the same IDs |
| Optional `network-registry` folder in a new `config.yml`. Servers write their own definitions there and send the other servers' blocks and items as client-only content | Servers with different content can still send identical definitions, which the proxy requires |
| Network fingerprint in the startup log and `Diagnostics::report()` (with `network_only_blocks` and `network_only_items`) | Servers behind one proxy must report the same value, so mismatches are easy to spot |
| `ProxyDetector` logs once when players join through WaterdogPE, reading the raw login token | Axolotl drops the unknown login fields WaterdogPE adds |
| `proxy/waterdogpe`: a WaterdogPE plugin that adds the Customies experiments to the proxy's resource pack stack and logs block definition differences when a player switches server | With WaterdogPE's own pack handling, the client gets the proxy's pack stack, which lacks those experiments |
| `docs/proxy.md` and a website page | Setup steps |
| `tests/proxy.php` runs several servers as separate processes (offset and hashed); `restart-server.py --network-folder` checks workers with imported content; CI compiles the WaterdogPE plugin | They fail if IDs follow registration order or workers miss the imported content |

Migration: custom item network IDs change once (saved items use string identifiers
and are unaffected), and every server behind one proxy must run this version.

Tested on Axolotl 5.51.3 and `bedrock-1.26.70` (offsets) and 5.52.0 and stable
(offsets and hashed). WaterdogPE itself and a Bedrock client were not run; the proxy
plugin is compiled against the WaterdogPE 2.0.4 API only.

### Rename links (`f781881`)

| Change | Why |
| --- | --- |
| Same link and workflow changes as `cb324c6` on `feat/ai-made` | Keeps links pointing at the main branch after the rename |

### Example plugin: CustomiesNetwork (`ced4540`)

`examples/CustomiesNetwork` is one plugin for three servers behind WaterdogPE.

| Change | Why |
| --- | --- |
| `content-set` in `config.yml` picks lobby, survival or minigames. All three share `hub_stone`, `route_sign` (4 cardinal states), `travel_ticket` and `network_compass`; each adds its own (`welcome_lamp` with a bool state, `score_panel` with a 0-3 range) | Servers behind one proxy usually differ in content; this is the case the network registry folder solves |
| Writes `network-report.json` after startup; `/cnet info` and `/cnet kit` | Lets admins compare servers |
| `servers/`: per-server Customies and plugin config, `server.properties` lines, WaterdogPE settings (`servers`, `use_login_extras`, packs) and `resource_packs.yml` | Ready-to-copy setup |
| `tools/check_network.py` prints each server's fingerprint and IDs and lists every mismatch (exit 0 match, 1 mismatch, 2 missing report) | Finds the servers that need a restart |
| `tests/servers.py` starts three real servers on `--port`, `--port`+1 and `--port`+2 and restarts them until the fingerprints converge, then covers content added later, a retired server, running without the folder and the `plugin_data` layout; CI step | Proves the folder works with real processes |
| `tests/restart-server.py` gains `--port` | Lets the example and restart tests run side by side |

### `Diagnostics::inspect()` for client-only blocks (`119359d`)

| Change | Why |
| --- | --- |
| `inspect()` describes a block imported from another server: `network_only: true`, `class: null` and the states read from its definition. Items and local blocks gain `network_only` too | It threw `Custom block ... is not registered` for such blocks. Found while building the example; `tests/proxy.php` now checks it |

Tested on Axolotl 5.51.3, 5.52.0, stable and `bedrock-1.26.70` (offsets, and hashed
where supported). WaterdogPE and a Bedrock client were not run.

### 1.11.1 fixes from `feat/ai-made` (`a6ca96a`)

| Change | Why |
| --- | --- |
| The `e7e175b` fixes from `feat/ai-made`: `tools/doctor.php --server` reads `pocketmine.yml` and reports hashed IDs; hash collision messages name both states as `name[property=value,...]`; converter errors no longer repeat a component's path; `tests/restart-server.py --port` (this branch already had it). `tests/hashed-ids.php` checks the readable collision message | This branch is the main code plus one feature, so it takes the main code's fixes |

### Stray WaterdogPE jar removed

| Change | Why |
| --- | --- |
| Deleted `proxy/waterdogpe/build/CustomiesProxy.jar` | It is build output. It came onto this branch with the cherry-picked rename commit `f781881` although `.gitignore` excludes `proxy/waterdogpe/build/`. Users build it with `proxy/waterdogpe/build.sh`, and CI compiles it |

### This record

| Change | Why |
| --- | --- |
| Added `BRANCH-CHANGES.md` | One place per branch that lists every change on it and the reason for it |

## Not on this branch

Multi-version hosts, custom entities, recipe helpers and the preview data.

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
git log --oneline 4f482db..origin/feat/waterdog-proxy     # every commit on this branch
git diff --stat 4f482db origin/feat/waterdog-proxy         # every file it changes
```
