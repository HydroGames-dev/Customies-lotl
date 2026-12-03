# Customies Multi-Version Example

Four blocks and two items, each chosen to hit a difference between Bedrock client versions, and
`tools/inspect.php`, which lists every client protocol a host accepts and what Customies sends each
of them for these definitions. The example runs on single-version Axolotl hosts and on multi-version
hosts such as [NetherGames PocketMine-MP](https://github.com/NetherGamesMC/PocketMine-MP), which
accepts 32 client protocols (Bedrock 1.20.0 to 1.26.60).

It needs the multi-version support of the `feat/multi-version` branch (listed under Customies 1.12.0,
unreleased) and API 5.51.0. The library background is in
[docs/multi-version.md](../../docs/multi-version.md).

## Contents

| Identifier | Definition | Version difference it shows |
| --- | --- | --- |
| `mvshow:survey_marker` | One collision box, a 16 x 8 x 16 slab | Control: every client gets the same shape, as one `origin`/`size` box before 1.21.130 and a one-box list after |
| `mvshow:trellis_planter` | Three boxes; the back rail is 24 pixels tall | Before 1.21.130 the client gets one box that encloses all three, cut at 16 pixels |
| `mvshow:sluice_gate` | States `mvshow:open` (bool) and `mvshow:axis` (`x`, `z`); permutations change the transformation, geometry and collision | Permutation collision is converted per client like the base collision; the enclosing box covers the gap between the posts, so an open gate is solid for older clients |
| `mvshow:terrace_ramp` | A staircase ramp of `TerraceRamp::steps()` boxes | Gated feature: 32 boxes when the host supports `collision_box_32` (1.26.70), 16 otherwise |
| `mvshow:survey_staff` | Durable tool with 13 item components | Item definitions travel in the item registry packet from 1.21.60, and in the StartGame item table plus the legacy item component packet before |
| `mvshow:trail_ration` | Food with 8 item components | The same item paths for a second, different component set |

The blocks share `ExampleBlock`: collision comes from `src/Shapes.php`, and the server's collision
boxes (`recalculateCollisionBoxes()`) are built from the same arrays, so the server and the newest
clients agree in every state. The sluice gate uses plain block states, not traits, so its
permutations are written out in `src/SluiceGate.php`.

## What each client version receives

`ProtocolAdapter` converts the definitions per client from three `BedrockVersion` gates:

| Bedrock client | Custom item definitions | Custom block collision |
| --- | --- | --- |
| 1.20.0 to 1.21.50 | StartGame item table; components in the legacy item component packet after `BiomeDefinitionListPacket` | One `origin`/`size` box enclosing all boxes, cut at 16 pixels |
| 1.21.60 to 1.21.124 (`item_registry_packet`) | Item registry packet, components in the same entry | One `origin`/`size` box, as above |
| 1.21.130 to 1.26.60 (`collision_box_list`) | Item registry packet | Box lists of up to 16 boxes |
| 1.26.70 (`collision_box_32`, `collision_box_shape`) | Item registry packet | Box lists of up to 32 boxes, with the `shape` and `useVoxelShapes` fields |

Every protocol also has its own block palette, so palette positions and runtime IDs of the custom
states differ between versions. On the NetherGames host
[`eaa2e58`](https://github.com/NetherGamesMC/PocketMine-MP/tree/eaa2e58156e71e7a10093cffc98b02e1023f05ee)
`tools/inspect.php --markdown` prints this table, and `tests/protocols.php` fails if it no longer
matches:

| Protocol | Bedrock | Custom item definitions | Example block collision | Palette states |
| --- | --- | --- | --- | --- |
| 589 | 1.20.0 | StartGame item table + legacy component packet | one origin/size box | 13148 |
| 594 | 1.20.10 | StartGame item table + legacy component packet | one origin/size box | 13148 |
| 618 | 1.20.30 | StartGame item table + legacy component packet | one origin/size box | 13136 |
| 622 | 1.20.40 | StartGame item table + legacy component packet | one origin/size box | 13128 |
| 630 | 1.20.50 | StartGame item table + legacy component packet | one origin/size box | 14134 |
| 649 | 1.20.60 | StartGame item table + legacy component packet | one origin/size box | 14140 |
| 662 | 1.20.70 | StartGame item table + legacy component packet | one origin/size box | 14156 |
| 671 | 1.20.80 | StartGame item table + legacy component packet | one origin/size box | 14147 |
| 685 | 1.21.0 | StartGame item table + legacy component packet | one origin/size box | 14167 |
| 686 | 1.21.2 | StartGame item table + legacy component packet | one origin/size box | 14167 |
| 712 | 1.21.20 | StartGame item table + legacy component packet | one origin/size box | 14158 |
| 729 | 1.21.30 | StartGame item table + legacy component packet | one origin/size box | 14157 |
| 748 | 1.21.40 | StartGame item table + legacy component packet | one origin/size box | 14203 |
| 766 | 1.21.50 | StartGame item table + legacy component packet | one origin/size box | 15169 |
| 776 | 1.21.60 | item registry packet | one origin/size box | 15175 |
| 786 | 1.21.70 | item registry packet | one origin/size box | 15244 |
| 800 | 1.21.80 | item registry packet | one origin/size box | 15260 |
| 818 | 1.21.90 | item registry packet | one origin/size box | 15260 |
| 819 | 1.21.93 | item registry packet | one origin/size box | 15260 |
| 827 | 1.21.100 | item registry packet | one origin/size box | 15292 |
| 844 | 1.21.111 | item registry packet | one origin/size box | 15852 |
| 859 | 1.21.120 | item registry packet | one origin/size box | 15852 |
| 860 | 1.21.124 | item registry packet | one origin/size box | 15852 |
| 898 | 1.21.130 | item registry packet | box lists, up to 16 boxes | 15852 |
| 924 | 1.26.0 | item registry packet | box lists, up to 16 boxes | 15852 |
| 944 | 1.26.10 | item registry packet | box lists, up to 16 boxes | 15853 |
| 975 | 1.26.20 | item registry packet | box lists, up to 16 boxes | 16906 |
| 1001 | 1.26.30 | item registry packet | box lists, up to 16 boxes | 16920 |
| 2168 | 1.26.44 | item registry packet | box lists, up to 16 boxes | 17506 |
| 2169 | 1.26.45 | item registry packet | box lists, up to 16 boxes | 17506 |
| 2193 | 1.26.50 | item registry packet | box lists, up to 16 boxes | 22098 |
| 2225 | 1.26.60 | item registry packet | box lists, up to 16 boxes | 23967 |

"Palette states" includes the 7 custom states (one each for three blocks, four for the gate).

## Install

```bash
python3 tools/build.py --php /path/to/php --output dist
```

This writes `dist/CustomiesMultiVersion.phar`, `dist/Customies-Axolotl.phar` (the library from this
repository) and `dist/CustomiesMultiVersion.mcpack`. Copy both PHARs into the server's `plugins/`
folder, keeping one Customies installation, copy the `.mcpack` into `resource_packs/`, add it to
`resource_stack` in `resource_packs/resource_packs.yml`, and start the server. On a NetherGames host
the plugin logs:

```text
Registered 4 blocks and 2 items for 32 client protocols (Bedrock 1.20.0 to 1.26.60).
```

Textures, models, `blocks.json`, the atlases and the manifest are generated by
`tools/generate_assets.py` (Pillow, deterministic: a second run writes identical files).

## Commands

Both need `customiesmultiversion.command` (operators by default).

- `/mvshow kit` gives 16 of each block, the survey staff and a trail ration.
- `/mvshow client` prints what your client version receives. Using the survey staff in the air does
  the same and costs one durability point.

The lines come from `ClientForms::lines()`, which reads the same `BedrockVersion` gates as the
Customies listener. For protocols 589 and 2225 on the NetherGames host:

```text
Protocol 589 is Bedrock 1.20.0. This server accepts 32 protocols (1.20.0 to 1.26.60).
Items: custom items are listed in the StartGame item table; their components follow in the legacy item component packet.
Collision: one origin/size box per block. Several boxes become the box that encloses them, cut at 16 pixels.

Protocol 2225 is Bedrock 1.26.60. This server accepts 32 protocols (1.20.0 to 1.26.60).
Items: custom item definitions arrive in the item registry packet.
Collision: box lists of up to 16 boxes.
```

## Inspecting a host

```bash
php -d memory_limit=2G tools/inspect.php /path/to/host [--protocol=589,2225] [--as=1.21.120,1.26.0] [--hashed] [--summary|--markdown|--json]
```

The host is a PocketMine-MP checkout with `vendor/` installed; no server is started. The tool
registers the example content, then for every accepted protocol builds the join packets with that
protocol's converter, runs them through the real `CustomiesListener`, encodes and decodes them with
that protocol's codec, and reports what the decoded packets contain.

- `--protocol` keeps only the listed protocols in the detail section.
- `--as` adds what `ProtocolAdapter` makes of the collision for client versions the host does not
  accept. No packets are built for those.
- `--hashed` turns on `network.block-network-ids-are-hashes` first (Axolotl 5.52.0 and later; other
  hosts print `SKIP`).
- `--summary` prints only the table, `--markdown` the table above, `--json` everything.

`php -d memory_limit=2G tools/inspect.php /path/to/h-ng --protocol=589,2225` prints (detail lines for
the trellis and the ramp shortened):

```text
Host NG-PocketMine-MP 5.51.2, network version 1.26.60, collision box limit 16
Accepts 32 client protocols (1.20.0 to 1.26.60): multi-version host; 24 block and 28 item dictionaries; block network IDs: offsets
Definitions as built for this host:
  mvshow:survey_marker     base 1 box: 0,0,0 to 16,8,16
  mvshow:trellis_planter   base 3 boxes: 0,0,0 to 16,6,8 | 0,0,8 to 16,10,16 | 0,10,14 to 16,24,16
  mvshow:sluice_gate       base 3 boxes: 0,0,5 to 3,16,11 | 13,0,5 to 16,16,11 | 3,0,7 to 13,16,9; when q.block_state('mvshow:open') 3 boxes: 0,0,5 to 3,16,11 | 13,0,5 to 16,16,11 | 3,0,7 to 13,1,9
  mvshow:terrace_ramp      base 16 boxes within 0,0,0 to 16,16,16

Protocol  Bedrock   Custom item definitions                         Example block collision                    Palette
589       1.20.0    StartGame item table + legacy component packet  one origin/size box                          13148
2225      1.26.60   item registry packet                            box lists, up to 16 boxes                    23967

Protocol 589 = Bedrock 1.20.0
  Join packets: StartGamePacket, BiomeDefinitionListPacket, ItemRegistryPacket (legacy item components)
  Block palette: 13148 states, 7 custom
  mvshow:trellis_planter   base   one origin/size box: origin -8,0,-8 size 16,16,16 (encloses the 3 boxes, cut at 16 px)
                           ids    palette position 10456 = runtime ID
  mvshow:sluice_gate       base   one origin/size box: origin -8,0,-3 size 16,16,6 (encloses the 3 boxes)
                           perm   q.block_state('mvshow:open'): one origin/size box: origin -8,0,-3 size 16,16,6 (encloses the 3 boxes)
                           ids    position = runtime ID: open=false,axis=x 7517 | open=false,axis=z 7518 | open=true,axis=x 7519 | open=true,axis=z 7520
  mvshow:survey_staff      item   ID 20329 via StartGame item table; 13 components in the legacy component packet
  mvshow:trail_ration      item   ID 20330 via StartGame item table; 8 components in the legacy component packet

Protocol 2225 = Bedrock 1.26.60
  Join packets: StartGamePacket, ItemRegistryPacket, BiomeDefinitionListPacket
  Block palette: 23967 states, 7 custom
  mvshow:trellis_planter   base   3 boxes: 0,0,0 to 16,6,8 | 0,0,8 to 16,10,16 | 0,10,14 to 16,24,16
                           ids    palette position 17675 = runtime ID
  mvshow:sluice_gate       base   3 boxes: 0,0,5 to 3,16,11 | 13,0,5 to 16,16,11 | 3,0,7 to 13,16,9
                           perm   q.block_state('mvshow:open'): 3 boxes: 0,0,5 to 3,16,11 | 13,0,5 to 16,16,11 | 3,0,7 to 13,1,9
                           ids    position = runtime ID: open=false,axis=x 12015 | open=false,axis=z 12016 | open=true,axis=x 12017 | open=true,axis=z 12018
  mvshow:survey_staff      item   ID 20329 via item registry packet; 13 components in the same entry
  mvshow:trail_ration      item   ID 20330 via item registry packet; 8 components in the same entry
```

How to read it:

- **Definitions as built for this host** are the collision boxes Customies registered, in voxel
  min/max coordinates (X and Z 0 to 16, Y 0 to 24). `base` is the block's own component, `when ...`
  a permutation that sets collision.
- **Join packets** is the order the client receives them in. Before 1.21.60 the item components
  come last, in an `ItemRegistryPacket` that holds only the component-based items.
- **base** and **perm** lines are the collision in the decoded StartGame palette. An `origin`/`size`
  box is in geometry coordinates: the X origin is mirrored (`8 - maxX`) and Z is `minZ - 8`, so the
  gate's posts (Z 5 to 11) give `origin -8,0,-3 size 16,16,6`. "encloses the N boxes" and "cut at
  16 px" say what was lost; on a 1.21.130 to 1.26.60 client of a 32-box host the line reads
  "first 15 kept, last encloses 17".
- **ids** gives each custom state's position in that protocol's palette and the runtime ID sent in
  chunks. With offsets they are equal; with hashed IDs the runtime ID is the client's FNV-1a hash,
  for example on Axolotl 5.52.0 with `--hashed`:
  `palette position 16318, runtime ID -1716584263`.
- **item** lines give the network ID (the same in every dictionary on this host) and where the
  definition and components travel. Block items carry no components.

`--as` on the 1.26.70 development host, which builds the ramp from 32 boxes:

```text
Hypothetical Bedrock 1.21.120 client (ProtocolAdapter only; this host does not accept it, so no packets):
  mvshow:terrace_ramp      base   one origin/size box: origin -8,0,-8 size 16,16,16 (encloses the 32 boxes)

Hypothetical Bedrock 1.26.0 client (ProtocolAdapter only; this host does not accept it, so no packets):
  mvshow:terrace_ramp      base   16 boxes within 0,0,0 to 16,16,16 (first 15 kept, last encloses 17)
```

On that host every box list line ends with `+ shape/useVoxelShapes`; the hypothetical 1.26.0 lines
do not, because `ProtocolAdapter` removes the 1.26.70 fields for older clients.

## Resource pack min_engine_version

`Content::PACK_MIN_ENGINE_VERSION` (`1.20.0`) is the single source:

1. `tools/generate_assets.py` reads it from `src/Content.php` and writes it into
   `resource_pack/manifest.json` as `min_engine_version`.
2. `tests/content.php` and `tests/verify_assets.py` fail if the manifest and the constant differ.
3. On enable, `MultiVersionPlugin::packWarnings()` compares it with the oldest accepted client and
   logs a warning if the pack declares a newer version:

```text
The resource pack declares min_engine_version 1.20.0, newer than the oldest client this server accepts (1.19.80). Lower Content::PACK_MIN_ENGINE_VERSION and run tools/generate_assets.py to cover those clients.
```

(Output of `packWarnings('1.19.80')`; no tested host accepts a client that old.) To change it, edit
the constant, run `python3 tools/generate_assets.py`, and rebuild. Keep it at or below the oldest
protocol your host accepts. The pack uses `format_version` 1.12.0 geometry and the
`terrain_texture`/`item_texture` atlases; how each client version renders it was not checked.

## Tests

Run from this folder. `HOST` is a host checkout with `vendor/` installed; PHP needs Phar for the
server test.

| Command | Checks |
| --- | --- |
| `php tests/content.php HOST` | Registration counts; client collision boxes equal `Shapes` and equal the server's collision in all 7 states (including the turned gate); ramp steps follow the `collision_box_32` gate and 32 boxes are rejected before 1.26.70; models match the collision; the 11 asset references exist; item component counts; manifest `min_engine_version` |
| `php -d memory_limit=2G tests/protocols.php HOST [--hashed]` | For every accepted protocol: version and gates, join packet order, each block's collision form worked out independently of `ProtocolAdapter`, palette order against that version's own palette file, runtime IDs (offsets or client hashes), item paths, component counts and item stack round trips; on multi-version hosts the README table above |
| `python3 tests/verify_assets.py` | Manifest, atlases and PNG sizes; every model face samples one texel per pixel inside the texture, and no coplanar faces overlap |
| `python3 tests/server.py HOST --php PHP --port 19450 [--hashed-ids]` | Starts a real server with the library, the example and a probe plugin; checks the registered content, the join packets the server's own listener builds for the oldest and newest protocol, and that every async worker translates the open, turned gate with those protocols' palettes exactly as the main thread does |

Results on the tested hosts:

| Host | Protocols | content | protocols | server |
| --- | --- | --- | --- | --- |
| NetherGames `eaa2e58` | 32 (1.20.0 to 1.26.60) | PASS | PASS | PASS (589 and 2225 on 2 workers) |
| Axolotl 5.51.3 | 1 (1.26.60) | PASS | PASS | PASS |
| Axolotl stable | 1 (1.26.60) | PASS | PASS, also `--hashed` | PASS, also `--hashed-ids` |
| Axolotl 5.52.0 | 1 (1.26.60) | PASS | PASS, also `--hashed` | PASS, also `--hashed-ids` |
| Axolotl 1.26.70 branch | 1 (1.26.70, protocol 2259) | PASS (32-step ramp) | PASS | PASS |

The CI workflow `.github/workflows/compatibility.yml` runs these on every host in its matrix.

## Limits

- No Bedrock client of any version was connected. Everything above is the server's side: decoded
  packets, palettes and IDs checked against each version's data files. Whether a given client
  accepts a definition, renders the models or collides as described was not observed.
- Before 1.21.130 a block has one collision box. The trellis rail above 16 pixels is lost, and the
  gate's enclosing box fills the opening between the posts: the server lets entities through an
  open gate, older clients do not. Where every client must agree, give the block one box.
- `ProtocolAdapter` only rewrites collision and moves item components to the legacy packet. Every
  other component, including ones an older client may not know, is sent unchanged; how those clients
  treat them was not tested.
- On a 1.26.70 host the ramp has 32 collision boxes but the model has 16 steps; each collision step
  lies inside a visual step. Clients from 1.21.130 to 1.26.60 would get 15 boxes and one enclosing
  box (shown with `--as`, since no tested host accepts both).
- The table and palette sizes are for NetherGames `eaa2e58`. Another build may accept other
  protocols; regenerate with `tools/inspect.php HOST --markdown`.
- The resource pack is one pack for all versions. Per-version packs are not covered.
