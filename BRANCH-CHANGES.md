# Changes on `feat/ai-made`: Main code (renamed from feat/block-traits-presets)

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
| `claude/fervent-einstein-8jdsuh` | `feat/ai-made` (`9f02223`) | The 1.12.0 update (Bedrock 26.70 on Axolotl 5.53.0) and the 1.12.1 changes after it |
| `feat/ai-made` | the 1.11.0 branch | Main code. Replaces `feat/block-traits-presets` and publishes the website |
| `feat/multi-version` | 1.10.0, then 1.11.0 merged in | Hosts that accept many Bedrock versions (NetherGames PocketMine-MP) |
| `feat/waterdog-proxy` | the 1.11.0 branch | Running several servers behind WaterdogPE |
| `feat/entity-support` | `feat/ai-made` | Custom entities |
| `feat/recipes` | `feat/ai-made` | Recipe helpers |
| `feat/preview_updates` | `feat/ai-made` | Bedrock 1.26.70 and 1.27.0.20 preview data. Merged into the 1.12.0 update (`23731e2`) |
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

### BDS data tool (`tools/fetch-data`)

`eb1c2bf` ("gopher data") added a first version: one `main.go` that signed in with a
Microsoft account, connected over NetherNet to a server at `127.0.0.1:19132`, and wrote
`nk:` items and `minecraft:`/`nk:` blocks as JSON, NBT and annotated SNBT. The tool now
sets up and runs Bedrock Dedicated Server itself and is driven by Composer scripts. It was
tested against BDS 1.26.66.1 for Linux on 2026-12-05 (2,080 items, 98 blocks, 138
entities, 13 entity property sets). The Windows paths (`bedrock_server.exe`, the Windows
download) were not run.

| Change | Why |
| --- | --- |
| Root `composer.json` with `bds:setup`, `bds:run`, `bds:fetch`, `nbt:read`, `nbt:convert`, `fetch-data` and `fetch-data:test`; `tools/fetch-data/fetch-data.php` builds the Go tool when its sources change and runs it. Composer's script timeout is off | One command per step from the repository root on Windows and Linux. A BDS download can outlast Composer's default 300-second limit |
| `setup` downloads BDS from minecraft.net (an exact version, `latest` or `preview` from the site's download list) with a browser user agent, or installs a local `--zip`. It asks to accept the EULA unless given `--accept-eula`, and keeps `server.properties`, `allowlist.json` and `permissions.json` on reinstall | minecraft.net closes connections from clients that do not look like a browser. Mojang's terms apply to the download |
| `setup` sets `transport=raknet`, `online-mode=false`, `allow-list=false`, `enable-lan-visibility=false` and the ports | BDS 1.26.66.1 defaults to NetherNet with the allow list on. Over NetherNet it refuses a client without a Minecraft identity token (error 37, `IdentityNotAllowed`) even with `online-mode=false`, so the first version could only connect with a Microsoft account. Over RakNet the tool logs in without one |
| `fetch` starts BDS, waits for `Server started.`, logs in, reads for 3 seconds and sends `stop`. `--address` connects to a running server instead; `--auth` signs in for NetherNet | No second console is needed, and the same command works for Axolotl servers |
| Every namespace is written; `--namespace` limits the per-file output. `items.json`, `blocks.json`, `entity_properties.json`, `start_game.json` and `summary.json` index the snapshot | The first version kept only `nk:` items, so vanilla item data was lost |
| Entity identifiers, entity properties and the content packets (recipes, creative content, biomes, voxel shapes, commands, cameras, trims, jigsaw structures) are saved | They are part of what BDS sends while a client joins |
| SNBT labels lists by element type (`List<Byte>`, `List<Int>`) and writes NBT arrays as `[B;]`, `[I;]`, `[L;]` | gophertunnel decodes a TAG_List of Byte or Int to `[]byte`/`[]int32` and the array tags to Go arrays. The first version printed those lists as arrays and had no case for real arrays |
| SNBT writes the shortest digits that read back as the same float, the `d` suffix for Doubles, quoted keys such as `"minecraft:icon"`, and the comma before the type comment | `%f` kept six decimals (`1e-7` became `0.000000f`), Doubles had the Float suffix, and plain SNBT readers reject unquoted `minecraft:icon` keys and trailing commas |
| New SNBT reader; `read` and `convert` between `.json`, `.nbt` and `.snbt` | The first version could write SNBT but not read it back. All 190 SNBT files of the BDS snapshot convert back to identical NBT |
| JSON is written without HTML escaping, with a decimal point on every float | `encoding/json` wrote Molang `->` as `-\u003e`, and a Float `1.0` as `1`, which reads back as an Int |
| `.nbt` files are little-endian by default (`--encoding network` or `big` for the others) | The first version wrote Bedrock's network varint form, which NBT editors do not open |
| The sign-in token is saved right after signing in, as private `token.tok` (git-ignored); the signal handler no longer calls `os.Exit` | The token was saved only on Ctrl+C, so every normal run asked to sign in again, and `os.Exit` would leave a started BDS running |
| `tools/fetch-data/.gitignore` ignores `bin/`, `bds/`, `data/` and `token.tok` | BDS is Mojang's software, snapshots are generated, and the token signs in as you |
| `codec_test.go` round-trips every tag type through SNBT (with and without comments), JSON and the three NBT encodings | Keeps the three forms in step |
| `e6c4747` ("1.26.66.1 Data") commits the BDS 1.26.66.1 snapshot to `tools/fetch-data/mc-versions/1.26.66.1`: 585 files, 11 MB | A fixed record of what vanilla sends for this version, readable on GitHub and on the website without running BDS |

### Website: Bedrock data section (`5c08ae6`)

| Change | Why |
| --- | --- |
| `website/bds_data.py` finds every snapshot in `tools/fetch-data/mc-versions` (a folder whose `summary.json` the tool wrote), copies it unchanged to `data/bds/<label>/` on the site and writes `explorer.json`, a compact index of its items, blocks, entities, packets, index files and file sizes | The data was only readable as raw files on GitHub. Copying the files unchanged keeps the site's downloads identical to the committed data |
| `bedrock-data.html`: what a snapshot is, the snapshots table, one component of a sample item in SNBT and JSON taken from the data, and how to add a version | Explains the data and the way to extend it in one place |
| `bedrock-data-<version>.html` per snapshot: contents, every item and block component BDS sent with how many items or blocks use it and the Customies wrapper that writes it, entity properties with their types and values, packets with their record counts, StartGame fields, default game rules and the index files | Shows at a glance which vanilla components Customies wraps and which it does not (`minecraft:use_duration` and `minecraft:seed`, for example) |
| `bedrock-data-explorer.html` with `website/bds-data.js` and `bds-data.css`: choose a snapshot, browse items, blocks, entities, packets or index files, filter by name or component, and read an entry as a lazily expanded tree, the JSON file, SNBT with highlighted type comments, or a hex dump of the NBT file. Each form downloads; committed files link to GitHub; the URL keeps the selection | `crafting_data.json` is 5.6 MB, so the tree expands on demand, arrays show 200 entries at a time and text views show the first 400 KB until asked. Values are written with `textContent`, so nothing in a data file is read as HTML |
| A "Bedrock data" workspace tab and section with its own navigation and search index; the index adds 214 records for vanilla items with data, blocks, entity properties and packets. The homepage links the section | Searching "food" or an identifier finds the vanilla definition |
| `website/build.py --bds-data DIR` publishes extra snapshot folders, such as `tools/fetch-data/data` | Preview a fetch from your own server locally without committing it |
| `check.py` checks that every committed snapshot file is published byte for byte, that `explorer.json` matches `summary.json`, and that each snapshot has a page and an explorer entry. `website/bds-data.test.cjs` checks the explorer's rows, component filter, file sizes, NBT hex dumps and SNBT type comments against the published data | A new snapshot is checked on every build without new code |
| The Pages workflow runs on changes to `tools/fetch-data/mc-versions/**` and runs the Node test; `compatibility.yml` excludes that folder from its `tools/**` trigger | A data commit rebuilds the site. `e6c4747` ran the six-host PHP matrix for data that no PHP test reads, and did not rebuild the site |
| Links from `CHANGELOG.md` and `BRANCH-CHANGES.md` to repository files are rewritten to GitHub URLs when the site is built | `9366687` added a relative link to `tools/fetch-data/README.md`; `check.py` rejected it as a broken link, so the Pages build failed and the site stayed at `6d5d19a` |

The explorer was checked in Chromium at 1440 and 390 pixels wide, light and dark: the tree,
JSON, SNBT and NBT views, the 5.6 MB recipe packet, filters, an item without component data
and an entity with properties, with no console errors.

### Rename from `feat/block-traits-presets` (`cb324c6`)

| Change | Why |
| --- | --- |
| The Pages workflow deploys the website from `feat/ai-made` instead of `feat/block-traits-presets` | `feat/block-traits-presets` was renamed to `feat/ai-made`, which is now the main branch |
| Links in `CHANGELOG.md`, the Showcase build script, `website/README.md`, four website articles, `website/build.py` and `website/reference.py` point at `feat/ai-made` | The old links would break once `feat/block-traits-presets` is deleted |

Contents are otherwise identical to the 1.11.0 branch: the rename changed links only.
Check that the `github-pages` environment (Settings → Environments) allows
deployments from `feat/ai-made`, or the site will not publish.

### Website: development branches page

| Change | Why |
| --- | --- |
| New `branches.html` page (Library section, linked from the homepage). It publishes this file, with the branch map turned into a table that links every branch, its guide and its change record | The site is built from `feat/ai-made` only, so readers could not see the features on the other branches |
| The Pages workflow also runs when `BRANCH-CHANGES.md` changes | Keeps that page current |

### Fixes after 1.11.0 (`e7e175b`, `a29d305`)

| Change | Why |
| --- | --- |
| `tools/doctor.php` takes `--server=SERVER_DATA` and reads that folder's `pocketmine.yml`; with hashed IDs on it reports `hashed` and adds `server_config`. On a host older than 5.52.0 with the setting on it exits 1 | It never read the file, so it always reported `offsets` and the 1.11.0 upgrade check could not pass |
| A hash collision message names both states as `name[property=value,...]` | It printed binary NBT |
| The converters no longer repeat a component's path in an error | Messages read `components.x: components.x[0]: ...` |
| `tests/restart-server.py --port` | Several server tests can run at once |
| `tests/hashed-ids.php` checks that the collision message names both states readably | Keeps the message from regressing to binary NBT |

These are listed under 1.11.1 in `CHANGELOG.md` and were released in 1.12.0.

### Website: Changelog wiki (`fda52ff` and later)

| Change | Why |
| --- | --- |
| A Changelog wiki section (`wiki.html` and 14 pages from `website/wiki/*.md`): every release from the first trait work to 1.11.0 and every feature branch, with the reason for each change, exact signatures, tools, tests and worked examples | The changelog says what changed; the wiki explains it |
| `website/build.py` and `website/check.py` build and check the section; the homepage links it | Keeps it in the same build and link checks as the rest of the site |

### Merged from `feat/preview_updates`: preview data (`0c17c03`)

`feat/preview_updates` tracked the newest preview data: Axolotl's
`bedrock-1.26.70` branch (protocol 2259) and Mojang's 1.26.70 and 1.27.0.20 preview
schemas.

| Change | Why |
| --- | --- |
| **Fixed:** `destructible_by_mining.base_time_to_destroy` is passed through unchanged. 1.10.0 and 1.11.0 divided it by 20 | Mojang's schema calls the value server ticks, but Mojang's own 1.26.70 packs keep the old numbers (`calcite_stairs` 0.75, `packed_ice_brick_slab` 0.5) and the 2259 host sends them unchanged. Dividing made converted blocks break 20 times too fast. Convert affected packs again |
| `BlockEntityComponent` takes `showUiOnInteraction`. False sends `container.show_ui_on_interaction: false` to 1.26.70 and later clients only (new `container_show_ui` gate); `getValueFor($version)` gives the form for one client version | New in Mojang's 1.26.70 container schema: using the block runs normal interaction instead of opening the container screen. Older clients do not know the field |
| `SoundEvent` gains `CONVERT_TO_FROSTBITE`, `CONVERT_TO_ZOMBIE`, `CRACK`, `ICE_BALL_THROW`, `RECORD_FLURRY`, `IMITATE_FROSTBITE` (marked 1.26.70 and later) plus `RECORD_NULL` and 20 missing `IMITATE_*` sounds | The enum now matches every sound in the 2259 host's map and Mojang's 1.27.0.20 list. `ice_ball.break`, which exists only on 26.60, was left out |
| The converter reads `format_version`. Format 1.26.70 files may have 32 collision boxes (with a note that the PHP needs a 1.26.70 host); `minecraft:unit_cube` becomes a full box and `minecraft:empty` disabled collision; custom voxel shapes are rejected; box field names that do not match the file's format are noted | These are the 1.26.70 `collision_box` changes. The named shapes need the VoxelShape experiment in a pack, but their box equivalents need none |
| The converter converts `block_entity.container.show_ui_on_interaction` | Same new field |
| `tools/component-coverage.php --beta` finds the beta item schema, and lists `minecraft:climbable` and `flammable.infinite_burning` as beta, not wrapped | The file is named `Item Components (Beta).json`, which the pattern missed. The two beta additions are sent by no vanilla block, so their network names cannot be confirmed |
| Bedrock version record, protocol article, Migration Lab matrix, API reference and changelog updated | Documents the above, the 2259 branch's lack of hashed IDs and the `PassengerOfBlockData` codec change |
| `tests/versions.php` checks the new gate and tag type; converter tests cover 32 boxes, both shapes, the pass-through and the container field; `website/check-php.php` loads a generated 1.26.70 block | Proves each change |

No 1.27 profile was added: no Axolotl branch targets 1.27 yet.

Tested on Axolotl 5.51.3, 5.51.4, 5.52.0 and `bedrock-1.26.70`. Whether 1.26.70
clients read `show_ui_on_interaction` under this name is unverified, because no
vanilla block sends it.

### Merged from `feat/preview_updates`: CustomiesPreview example (`8c600a4`)

`examples/CustomiesPreview` uses each 1.26.70 feature on this branch and falls back on
26.60 hosts.

| Change | Why |
| --- | --- |
| Rime Dome registers as many collision boxes as the host allows (`getMaxBoxes()`: 32 on 1.26.70, 16 on 26.60), with a matching generated model | Shows the 32-box limit and its fallback |
| Frost Locker: `BlockEntityComponent(..., showUiOnInteraction: false)`. On 1.26.70 hosts using it opens a form menu; on 26.60 it opens the `LockerTile` inventory as a server window. Items are saved in the tile either way | Shows the new container field |
| Rime Chime, Ice Ball, Icebreaker and Frostbite Whistle play the six new 1.26.70 sounds, with older sounds on 26.60 (`PreviewSounds::pick`); Echo Chime plays the older `IMITATE_*` sounds | Shows the version-gated sounds |
| Four blocks converted from format 1.26.70 and 1.26.60 JSON in `definitions/` by `website/authoring-lib.js` into `converted/`: 32 boxes, the 16-box fallback, `minecraft:unit_cube`, `minecraft:empty` and `base_time_to_destroy`; `tools/convert.cjs --check` reports stale output | Shows the converter changes on real files |
| Startup log of the active version gates (`VersionReport`), README, deterministic Pillow art, build tools | A complete plugin |
| `tests/verify.php` and `tests/preview-server.py` (two server processes); 3 CI steps | Proves both host versions |
| **Fixed (docs):** the version record said the 2259 host renumbers the sounds after `convert_to_stray`. Only ID 614 changes (`ice_ball.break` becomes `convert_to_frostbite`); 615-619 are new | Found while checking the sound IDs |

Tested on `bedrock-1.26.70` (2259) and 26.60 hosts. No Bedrock client was connected,
so the networked name `show_ui_on_interaction` is still unverified.

### Merged from `feat/preview_updates`: 1.11.1 fixes (`1e6c119`)

| Change | Why |
| --- | --- |
| The `e7e175b` fixes from `feat/ai-made`: `tools/doctor.php --server` reads `pocketmine.yml` and reports hashed IDs; hash collision messages name both states as `name[property=value,...]`; converter errors no longer repeat a component's path; `tests/restart-server.py --port`. `tests/hashed-ids.php` checks the readable collision message | `feat/preview_updates` took the main code's fixes; the merge keeps the main code's copy |

### Bedrock 26.70 release (1.12.0)

Minecraft 26.70 was released on 8 December 2026 and Axolotl 5.53.0 (protocol 2259)
followed a day later. The preview work above was built on Axolotl's unreleased
`bedrock-1.26.70` branch; these commits move the release target to 26.70 and keep
26.60 hosts working. Details and test results are in
[the 26.70 verification record](docs/bedrock-26.70-verification.md).

| Change | Why |
| --- | --- |
| Merged `feat/preview_updates` (`23731e2`). Conflicts in the CI workflow, `website/authoring-lib.js`, `CHANGELOG.md` and this record kept both sides | The 1.26.70 version gates, sounds, converter changes and CustomiesPreview are needed for the release |
| `RuntimeCompatibility` reports protocol 2259 as "26.70 (Axolotl 5.53.0 and later, release target)" and 2225 as "26.60 (Axolotl 5.51.0 to 5.52.x, still supported)"; `plugin.yml` version 1.12.0, plugin API still 5.51.0 (`6f82139`) | 5.53.0 is the released 26.70 host. It changed no plugin API, so keeping 5.51.0 lets 26.60 servers load the same phar |
| The version gates and their docblocks were checked against Mojang's 1.26.70.3 schemas and Axolotl 5.53.0's BedrockData 6.11.0, and left unchanged (`6f82139`) | The released data matches the preview data wherever Customies reads it. Only `protocol_info.json` and 34 vanilla `allow_off_hand` flags differ |
| `tools/component-coverage.php` and the converter say which server-side components left Upcoming Creator Features in 26.70, and that `jukebox_playlist_source` is new and not sent (`6f82139`) | Release wording; `--strict` passes against bedrock-samples v1.26.70.3 |
| **Converter:** item `projectile` in format 1.26.70 files without `minimum_critical_power` becomes `ProjectileComponent::NO_CRITICAL_HITS`, with a note; earlier formats keep 0. The generator writes format 1.26.70 files with `base_time_to_destroy`. Tests in `website/authoring.test.cjs` and `website/check-php.php` (`6f82139`) | Mojang changed the default to -1 at item format 1.26.70. Without this, converted 1.26.70 projectiles would crit, unlike in Bedrock |
| CI tests Axolotl 5.51.0, 5.51.3, 5.52.0 (`c74f799`, hashed IDs), 5.53.0 (`6f76778`, hashed IDs) and stable (`dab825d`); the 26.60 stable, protocol-master and allowed-to-fail `bedrock-1.26.70` targets were removed (`5ef9845`) | Released hosts for both Minecraft versions. The branch target is replaced by the release |
| `tools/fetch-data`: gophertunnel v1.64.0 and BDS 1.26.70.3 by default (`5ef9845`) | v1.64.0 is the gophertunnel release for protocol 2259; it cannot log in to 26.60 servers, so check out `9f02223` to fetch 26.60 data again |
| `tools/fetch-data` for BDS 1.26.70: NetherNet by default (RakNet refused for 1.26.70 and later), identityless answers accepted, waits for the signaling port and for a port left in TIME_WAIT, VoxelShapes saved as a packet again, `.nbt` written with sorted keys; Go tests for each | BDS 1.26.70 has no RakNet and answers offline clients without an identity; it starts without its port while the last run's connections are closing; gophertunnel v1.64.0 keeps VoxelShapes to itself; gophertunnel's random map order made every run's `.nbt` bytes differ |
| BDS 1.26.70.3 snapshot in `tools/fetch-data/mc-versions/1.26.70.3` (678 files); 1.26.66.1's `.nbt` files rewritten with sorted keys from its `.snbt` files | Asked for by the maintainer. It confirms the `collision_box_shape` fields and the `base_time_to_destroy` pass-through against Mojang's own server |
| Website npm packages (Inter 5.3.1, Manrope 5.3.2) and Python packages (Markdown 3.11.4, Pygments 2.21.0) updated; `website/api-reference.json` exported from 5.53.0 (`5ef9845`) | Current versions. The exported collision example now shows the 26.70 `shape` and `useVoxelShapes` fields |
| Showcase and CustomiesPreview READMEs, CustomiesPreview 1.1.0 (`0c2f36c`) | Describe 26.70 as the release and 26.60 as the fallback |
| README, changelog, version support record, new `docs/bedrock-26.70-verification.md`, website pages and Changelog wiki page for 1.12.0 | Documents the above |
| Release: the changelog dates 1.12.0 2026-12-10 and marks 1.11.1 as released in it; tag `v1.12.0` on `1d63db4`. The session could not push the tag (HTTP 403), so the maintainer pushed it on 2026-12-15 and ran the release workflow (below), which attached the files and notes | Asked for by the maintainer. 1.11.1 was never released on its own |

Not tested with a Bedrock client.

### After 1.12.0 (1.12.1)

The maintainer asked to update dependencies, examples, the website and data again and to improve
everything. No new Axolotl, BedrockProtocol or BedrockData release had come out, so the targets stay;
the work went into finding bugs, releases and the Bedrock data.

| Change | Why |
| --- | --- |
| PHPStan 2 at level 8 (`phpstan.neon.dist`, `tests/phpstan/RotationTraitUsers.php`) and a CI job that runs it against Axolotl 5.53.0 (`efa4ed0`) | Nothing checked types across the library before. It found the bugs in the next row |
| Fixed: `EffectType::INVISIBILITY` without a description ID; a new creative group object per item, so one custom group showed as several; plain-string group names crashing `CreativeInventoryInfo`; unknown `UseAnimationComponent` names failing only at registration; an explicit `null` selection box origin or size; unknown multi-block directions; values with no NBT form reaching the writer. New `BlockStatesTrait::requireState()`, used by the library and both example plugins instead of `getState()->`. `tests/fixes.php` checks each fix on every CI host (`efa4ed0`) | Each one crashed or misbehaved with valid-looking input; the details are in the changelog |
| GitHub Actions: `checkout` v7, `setup-python` v7, `upload-artifact` v7, `configure-pages` v6, `deploy-pages` v5, `upload-pages-artifact` v5 (`efa4ed0`) | Current major versions |
| `tools/fetch-data` on gophertunnel v1.64.1 with Pion WebRTC v5; per-session StartGame values and recipe UUIDs written as 0 and the nil UUID; the 1.26.70.3 snapshot fetched again; Inter 5.3.2 and acorn 8.19.2 on the website (`8f6bb70`) | Current versions. Two fetches of the same server now give the same files, so a diff between snapshots shows only real changes |
| `.github/workflows/release.yml` and `tools/release.py`: a pushed `v*` tag becomes a GitHub release with the phars, the resource pack, the install zip and `SHA256SUMS.txt`; `docs/releases/1.12.0.md` holds the 1.12.0 notes. The Showcase build writes zip entries with a fixed date. The compatibility workflow lost a `continue-on-error` on a matrix key no entry sets (`ad64ab2`) | The 1.12.0 release could not be published from the session. With the workflow, pushing the tag is enough, and the build can be checked against a local one |
| The website compares each Bedrock data snapshot with the one before it; preview references move to bedrock-samples 1.27.0.22 (`5137cfd`) | Shows what changed between Bedrock versions without reading a diff of 678 files. 1.27.0.22 changed only entity documentation |
| `build.php` adds files to the phars sorted by path; the release workflow also sets the title when it updates an existing release | The 1.12.0 release phars, built on GitHub's runner, held the same files as a local build in another order, because the order followed the filesystem. A release should be checkable against a local build. The 1.12.0 release was created by hand and titled `v1.12.0` |
| Review before 1.12.1: `build.php` gives every phar entry mode 0644, and `tests/reproducible.py` builds a shuffled copy of the sources with other modes and times (CI runs it, and the compatibility workflow now also runs on `examples/CustomiesShowcase/tools/` changes); `CreativeInventoryInfo::get()` reads the creative inventory again for a missing name; the snapshot comparison compares lists of plain values as multisets of type and value, skips definitions without a JSON file and says "Was in" for removed components, with `website/bds_data_test.py` in the Pages workflow; the release workflow keeps the prerelease flag and deletes stale files when it updates a release; one docblock on `SpecimenDescriptions::describe()` | A phar stores file modes, so a build under umask 002 differed from one under 022. A group another plugin added after Customies first read the inventory got a duplicate. `[1]` and `[true]` compared equal in Python, a reordered list was reported as a removal, a `--formats nbt` snapshot crashed the site build, and removed components read "Now in". Without the path filter no CI ran for the `build.php` change |
| CustomiesShowcase 1.6.1 and CustomiesPreview 1.1.1 | They call `requireState()`, which is new in Customies 1.12.1; the version tells their phars apart from the 1.12.0 ones |
| Changelog section 1.12.1 (unreleased), Changelog wiki section "After 1.12.0", tools reference, this record | Documents the above |
| `build.php` writes 0 as every phar entry's time and signs the phar again; `tests/reproducible.py` waits a second between its builds and lists the phar entries that differ | The test's first CI run failed: PocketMine's PHP 8.4 gives entries the time they were added, so two builds a second apart differed. PHP 8.3, used here and by the release workflow, writes 0 |
| Release: `plugin.yml` and the website package 1.12.1, the changelog section dated 2026-12-15, `docs/releases/1.12.1.md` with the release notes, version mentions on the website and in the README | Asked for by the maintainer, who then chose not to publish a GitHub release: 1.12.1 is the code on `feat/ai-made`, and the website's downloads page serves its phar (byte-identical to a local build). Pushing a `v1.12.1` tag later would still run the release workflow |

Not tested with a Bedrock client.

### Stray WaterdogPE jar removed

| Change | Why |
| --- | --- |
| Deleted `proxy/waterdogpe/build/CustomiesProxy.jar` | It is the compiled WaterdogPE plugin from the proxy work. It was committed by accident with "Publish the documentation from feat/ai-made": the build folder is ignored only on `feat/waterdog-proxy`, so the local build was picked up here. This branch has no proxy source, so the jar did not belong. Build it on `feat/waterdog-proxy` with `proxy/waterdogpe/build.sh` |

### This record

| Change | Why |
| --- | --- |
| Added `BRANCH-CHANGES.md` | One place per branch that lists every change on it and the reason for it |

## Not on this branch

Multi-version hosts (`feat/multi-version`), WaterdogPE support (`feat/waterdog-proxy`),
custom entities (`feat/entity-support`) and recipe helpers (`feat/recipes`).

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
- On the feature branches, the 1.26.70 host is Axolotl's unreleased `bedrock-1.26.70`
  branch, whose data comes from the 1.26.70.26 preview. This branch tests the released
  Axolotl 5.53.0 instead.

## Seeing the exact changes

```bash
git log --oneline 4f482db..origin/feat/ai-made     # every commit on this branch
git diff --stat 4f482db origin/feat/ai-made         # every file it changes
```
