# Changes on `feat/multi-version`: Multi-version hosts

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

### Multi-version support (`cd0ca2b`, 2026-11-11)

Committed under the repository owner's name, before the 1.11.0 update.

| Change | Why |
| --- | --- |
| `ProtocolRegistry` finds hosts that accept several protocols (`ProtocolInfo::ACCEPTED_PROTOCOL`), maps each protocol to its Bedrock version and applies Customies to every per-protocol `TypeConverter`, including ones the host creates later and in async workers | NetherGames PocketMine-MP accepts 32 client protocols (Bedrock 1.20.0 to 1.26.60) and keeps a block and item dictionary per version. Customies only patched one, so clients on the other versions did not get the custom content |
| `BlockPalette` inserts custom states into every block dictionary and sorts older palettes by the block names their clients use | NetherGames stores older palettes under current names. Sorting by those would shift every vanilla block for older clients |
| Palette rebuilds reuse the host's own lookup construction | Keeps host aliases such as NetherGames' skull fallbacks |
| `CustomiesItemFactory` registers custom items in every item dictionary and checks conflicts across all of them | An ID free in one version could be taken in another |
| `ProtocolAdapter` and `CustomiesListener` build join packets per client version: before 1.21.60 custom items go in the StartGame item table with the legacy component packet; before 1.21.130 blocks get one `origin`/`size` collision box. New gates `item_registry_packet` and `collision_box_list` | Older clients read older packet formats and would reject or misread the current ones |
| `tools/doctor.php` reports `multi_protocol` and `accepted_protocols` | Shows which versions a server serves |
| `tests/multiversion.php` checks all 32 protocols (palette order against each version's palette file, runtime IDs, item round trips, encoded join packets); `tests/packets.php` works with either host's protocol API; the restart test translates the custom block with the oldest client's palette inside a worker | Proves each version gets correct IDs |
| CI entry for NetherGames `eaa2e58`; `docs/multi-version.md` published as a site page | Keeps it tested and documented |

### 1.11.0 merged in (`9874ce1`)

| Change | Why |
| --- | --- |
| Merged the 1.11.0 update | Multi-version hosts get the same fixes as the main branch |
| `BlockPalette` decides hashed or offset IDs per dictionary and assigns IDs in every dictionary before writing any | So a hash collision in one client palette leaves all palettes unchanged |
| `ProtocolAdapter` removes the 1.26.70 `shape` and `useVoxelShapes` collision fields for clients older than 1.26.70 | 1.11.0 adds them on 1.26.70 hosts; older clients on the same host do not know them |
| The restart probe checks every async worker, then the oldest client's palette in a worker | Combines the 1.11.0 worker check with the multi-version one |
| CI runs the Axolotl hosts from 1.11.0 and the NetherGames host. The multi-version changelog section became `1.12.0 · Unreleased` | 1.11.0 is now the hashed-ID and texture release |

Tested on NetherGames `eaa2e58` and Axolotl 5.51.3, 5.52.0 (offsets and hashed),
stable and `bedrock-1.26.70`, including real server restarts. No host is
multi-version and hashed at once, so the per-dictionary hashed path is tested on
single-dictionary hosts only. No client of any version was connected; see
`docs/multi-version.md` for limits such as resource pack `min_engine_version`.

### Rename links (`d3345cd`)

| Change | Why |
| --- | --- |
| Same link and workflow changes as `cb324c6` on `feat/ai-made` | Keeps links pointing at the main branch after the rename |

### Example plugin: CustomiesMultiVersion (`4ffeb44`)

`examples/CustomiesMultiVersion` shows what each client version receives on a host
that accepts many versions.

| Change | Why |
| --- | --- |
| `survey_marker`: one collision box, the same for every client | The simple case |
| `trellis_planter`: three boxes, one 24 px tall. Before 1.21.130 the client gets one enclosing box cut at 16 px | Shows the legacy collision form |
| `sluice_gate`: states and permutations with their own collision; on older clients the enclosing box fills the gap between the posts | Shows the legacy form per state |
| `terrace_ramp`: 32 boxes on 1.26.70 hosts, 16 elsewhere | Shows a version-gated feature |
| `survey_staff` (13 components) and `trail_ration` (8) | Item registry packet from 1.21.60; before that, the StartGame item table and the legacy component packet |
| `tools/inspect.php`: for each protocol the host accepts, the join packet order, each block's collision form, palette positions, runtime IDs and how items are sent (`--as` for other versions, `--hashed`, `--markdown`, `--summary`) | Lets server owners see what an old client gets |
| `tests/content.php`, `tests/protocols.php` (every accepted protocol), `tests/server.py` (real server and its async workers) and `tests/verify_assets.py`; 6 CI steps | `protocols.php` was shown to fail when the 16 px legacy clip or the old palette order is broken |
| `tests/restart-server.py` gains `--port` | Lets server tests run side by side |

Known edge case, documented: if one BiomeDefinitionList event goes to several sessions
and some already got the legacy component packet, they get it again. NetherGames sends
it to one session at a time.

Tested on NetherGames PocketMine-MP (32 protocols, 1.20.0 to 1.26.60), Axolotl 5.51.3,
5.51.4, 5.52.0 and `bedrock-1.26.70`. No Bedrock client was connected.

### 1.11.1 fixes from `feat/ai-made` (`513e636`)

| Change | Why |
| --- | --- |
| The `e7e175b` fixes from `feat/ai-made`: `tools/doctor.php --server` reads `pocketmine.yml` and reports hashed IDs; hash collision messages name both states as `name[property=value,...]`; converter errors no longer repeat a component's path; `tests/restart-server.py --port` (this branch already had it). `tests/hashed-ids.php` checks the readable collision message | This branch is the main code plus one feature, so it takes the main code's fixes |

### Stray WaterdogPE jar removed

| Change | Why |
| --- | --- |
| Deleted `proxy/waterdogpe/build/CustomiesProxy.jar` | It is the compiled WaterdogPE plugin from the proxy work. It was committed by accident with "Publish the documentation from feat/ai-made": the build folder is ignored only on `feat/waterdog-proxy`, so the local build was picked up here. This branch has no proxy source, so the jar did not belong. Build it on `feat/waterdog-proxy` with `proxy/waterdogpe/build.sh` |

### This record

| Change | Why |
| --- | --- |
| Added `BRANCH-CHANGES.md` | One place per branch that lists every change on it and the reason for it |

## Not on this branch

WaterdogPE support, custom entities, recipe helpers and the preview data.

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
git log --oneline 4f482db..origin/feat/multi-version     # every commit on this branch
git diff --stat 4f482db origin/feat/multi-version         # every file it changes
```
