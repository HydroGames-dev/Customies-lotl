# fetch-data: Bedrock Dedicated Server data in JSON, NBT and SNBT

`tools/fetch-data` downloads Mojang's Bedrock Dedicated Server (BDS), starts it, logs in with
[gophertunnel](https://github.com/sandertv/gophertunnel) and saves the definitions the server sends to
a client: every item's components, every data-driven block, the entity list and entity properties,
recipes, creative inventory, biomes, voxel shapes and more. It writes each NBT definition in three
forms and reads and converts between them:

| Form | Folder | What it is |
| --- | --- | --- |
| JSON | `json/` | The values as JSON, laid out like behavior-pack JSON. Molang stays readable (`query.max_durability * 0.25`, `context.other->query.remaining_durability`) |
| NBT | `nbt/` | Binary NBT exactly as the server sent it, little-endian (Bedrock's file format), so NBT editors open it |
| SNBT | `snbt/` | NBT as text with the type of every value: `nutrition: 4, // Int`. Reads back to the identical NBT |

Use it to see exactly what vanilla sends for a component before wrapping it in Customies, to compare
two Bedrock versions (`diff -r`), or to check what your own server (Axolotl with Customies) sends.

## Requirements

- [Go](https://go.dev/dl/) 1.25 or later. An older Go 1.21+ downloads 1.25 by itself (`GOTOOLCHAIN=auto`).
- PHP 8.1+ and Composer, for the Composer scripts. Without them, run `go run .` in this folder.
- Windows or Linux to run BDS (Mojang publishes no macOS build). On macOS, use `--address` with a
  server on another machine.

## Quick start

From the repository root:

```bash
composer bds:setup -- --accept-eula
```

```bash
composer bds:fetch
```

```bash
composer nbt:read -- tools/fetch-data/data/bds-1.26.70.3/nbt/items/minecraft/apple.nbt
```

`bds:setup` downloads BDS 1.26.70.3 (Bedrock 26.70, protocol 2259) for your system into
`tools/fetch-data/bds/` and configures it. `bds:fetch` starts that server, logs in with gophertunnel
v1.64.0, saves the data to `tools/fetch-data/data/bds-1.26.70.3/` and
stops the server. It takes about ten seconds once the server is installed. Without `--accept-eula`,
setup shows the [Minecraft EULA](https://www.minecraft.net/eula) and
[Privacy Policy](https://go.microsoft.com/fwlink/?LinkId=521839) links and asks you to agree.

Without Composer:

```bash
cd tools/fetch-data
go run . setup --accept-eula
go run . fetch
```

## Composer scripts

The scripts call `fetch-data.php`, which builds the Go tool into `bin/` the first time and whenever the
sources change, then runs it. Put the tool's arguments after `--`. File paths are relative to the
folder you run Composer in; `bds/`, `data/` and `token.tok` always live in `tools/fetch-data/`.

| Script | Runs |
| --- | --- |
| `composer bds:setup` | `setup`: download and configure BDS |
| `composer bds:run` | `run`: start the installed BDS in your console; type `stop` to end it |
| `composer bds:fetch` | `fetch`: start BDS (or connect to `--address`), log in, save the data |
| `composer nbt:read -- FILE` | `read`: print a file as annotated SNBT, or `--to json` |
| `composer nbt:convert -- IN [OUT]` | `convert`: convert files or whole folders |
| `composer fetch-data -- COMMAND ...` | any command, e.g. `composer fetch-data -- version` |
| `composer fetch-data:test` | the Go tests |

Composer's script timeout is turned off in `composer.json`, so a slow download is not cut short.

## Commands

### setup

```bash
composer bds:setup -- [--version 1.26.70.3|latest|preview] [--accept-eula] [--transport raknet|nethernet] [--port 19132]
```

| Flag | Default | Effect |
| --- | --- | --- |
| `--version` | `1.26.70.3` | Version to install. `latest` and `preview` ask minecraft.net's download list |
| `--accept-eula` | off | Agree to the EULA without the question; needed when no one can answer it |
| `--transport` | `raknet` | `raknet` works without an account. `nethernet` needs `fetch --auth` |
| `--port` | `19132` | Server port; IPv6 uses the next port |
| `--zip FILE` | | Install a `bedrock-server-*.zip` you downloaded yourself. The version comes from the file name unless `--version` is given |
| `--url URL` | | Download from another URL; the version comes from its file name unless `--version` is given |
| `--platform` | this computer | `win` or `linux` |
| `--dir` | `bds` | Folder for servers and downloads |
| `--force` | off | Download again even if the zip is already in `bds/downloads/` |

Each version goes into `bds/<version>/`; `bds/installed.json` records the last one set up. Running setup
again over an existing install keeps your `server.properties`, `allowlist.json` and `permissions.json`
and sets only these keys:

| Key | Value | Why |
| --- | --- | --- |
| `transport` | `raknet` | BDS 1.26.66 defaults to NetherNet, which only accepts clients signed in to Minecraft |
| `online-mode` | `false` | The tool logs in without an Xbox account |
| `allow-list` | `false` | BDS 1.26.66 turns the allow list on by default, which would refuse the tool |
| `enable-lan-visibility` | `false` | The server is for the tool, not for players on your network |
| `server-port`, `server-portv6`, `server-udp-ports` | `--port`, `--port`+1, `--port` | Run it beside another server |

On RakNet, BDS 1.26.66 logs a `TRANSPORT TYPE ERROR`: Minecraft clients of this release join only over
NetherNet. The tool still connects. To join the server from the game as well, set it up with
`--transport nethernet` and fetch with `--auth`.

### fetch

```bash
composer bds:fetch -- [--address HOST:PORT] [--namespace minecraft] [--auth] [flags]
```

Without `--address`, fetch starts the installed BDS, waits for `Server started.`, logs in, reads for
`--wait` (3 seconds), then sends `stop` to the server. With `--address`, it connects to a server that is
already running: a BDS started with `bds:run`, or your Axolotl/PocketMine server.

| Flag | Default | Effect |
| --- | --- | --- |
| `--address` | | Fetch from a running server instead of starting BDS |
| `--transport` | the server's setting; `raknet` with `--address` | `raknet` or `nethernet` |
| `--auth` | off | Sign in with a Microsoft account (device code). Needed for NetherNet and `online-mode=true` servers |
| `--token` | `token.tok` | Where the sign-in is kept between runs. It signs in as you: never share or commit it (it is git-ignored) |
| `--namespace` | all | Write per-file data only for these namespaces, e.g. `minecraft` or `nk,customies`. The index files still list everything |
| `--formats` | `json,nbt,snbt` | Which forms to write |
| `--encoding` | `little` | `.nbt` encoding: `little`, `network` (Bedrock's varint network form) or `big` (Java) |
| `--out`, `--label` | `data`, `bds-<version>` or the address | Snapshot folder: `<out>/<label>/` |
| `--version`, `--dir` | last setup, `bds` | Which installed BDS to start |
| `--wait` | `3s` | How long to read packets after spawning |
| `--timeout`, `--start-timeout` | `1m`, `3m` | Connect/spawn and server start limits |
| `--verbose` | off | Print the BDS console |

A new fetch with the same label replaces the previous snapshot. A non-empty folder that this tool did
not write is never replaced: fetch stops before starting the server and asks for another `--out` or
`--label`.

Examples:

```bash
# Your own server, only its custom content
composer bds:fetch -- --address 127.0.0.1:19132 --label my-server --namespace customies

# BDS on NetherNet with your Microsoft account
composer bds:setup -- --accept-eula --transport nethernet
composer bds:fetch -- --auth
```

### read

```bash
composer nbt:read -- FILE [--to snbt|json] [--plain] [--encoding auto|little|network|big]
```

Prints a `.nbt`, `.dat`, `.mcstructure`, `.snbt` or `.json` file. The encoding of binary NBT is detected:
little-endian, network (varint) or big-endian, gzip-compressed or not, with or without the 8-byte
header of Bedrock's `level.dat`. The first line says how it was read. `--plain` leaves out the type
comments, which gives standard SNBT.

### convert

```bash
composer nbt:convert -- INPUT [OUTPUT] [--to json|nbt|snbt] [--encoding little|network|big]
```

The output form comes from OUTPUT's extension or `--to`. Without OUTPUT the file is written beside the
input with the new extension. A folder is converted file by file into OUTPUT (default
`INPUT-<format>`), keeping the folder structure; files that fail are listed and the rest are converted.

### version

Prints the protocol gophertunnel speaks, the default BDS version and the installed one.

## Snapshot layout

```text
data/bds-1.26.70.3/
  summary.json             source, transport, protocol, counts per namespace, experiments, file count
  items.json               every item: name, runtime_id, version, component_based, file
  blocks.json              every data-driven block and its file
  entity_properties.json   every entity type with properties and its file
  start_game.json          the StartGame data: game rules, dimensions, movement settings...
  json/ nbt/ snbt/
    items/minecraft/apple.*                    component data of items that have any
    blocks/minecraft/black_concrete_slab.*     block definitions
    entities/identifiers.*                     the entity list (idlist)
    entities/properties/minecraft/bee.*        entity properties
  json/packets/            JSON only: available_commands, biome_definition_list, camera_presets,
                           camera_aim_assist_presets, crafting_data, creative_content,
                           jigsaw_structure_data, trim_data, unlocked_recipes, voxel_shapes
```

`minecraft:apple` becomes `items/minecraft/apple`. Characters Windows does not allow in file names
become `_`, and names that differ only in case get a `~2` suffix so they do not overwrite each other on
Windows. Interface values in packet JSON (recipes, for example) carry their Go type in `"$type"`.

The committed BDS 1.26.66.1 snapshot (26.60, fetched with gophertunnel v1.63.0) has 2,080 items (78
with component data), 98 data-driven blocks, 138 entities and 13 entity property sets: 585 files,
11 MB. The tool now speaks protocol 2259 and cannot log in to BDS 1.26.66.1 (protocol 2225); check
out `9f02223` to fetch 26.60 again.

## Committed snapshots and the website

`data/` is git-ignored. Snapshots worth keeping go in `mc-versions/<BDS version>/`, which is committed;
`mc-versions/1.26.66.1/` holds the snapshot above. To add a version, from the repository root:

```bash
composer bds:setup -- --accept-eula --version latest
```

```bash
composer bds:fetch -- --out tools/fetch-data/mc-versions --label 1.26.70.3
```

Use the version BDS reports as the label, then commit the folder. The documentation site publishes
every folder in `mc-versions/` that this tool wrote, newest version first, with no other change:

- [Bedrock data](https://hydrogames-dev.github.io/Customies-lotl/bedrock-data.html) lists the
  snapshots and shows how to read the three forms.
- A page per snapshot lists every item and block component BDS sent, how many items or blocks use
  it and the Customies wrapper that writes it, plus entity properties, packets and StartGame fields.
- The [data explorer](https://hydrogames-dev.github.io/Customies-lotl/bedrock-data-explorer.html)
  opens any item, block, entity, packet or index file as a tree, the JSON file, typed SNBT or the
  NBT bytes, and downloads each form.

The files are copied unchanged, so a download from the site is identical to the committed file.
To preview snapshots you have not committed, such as a fetch from your own server, build the site
with `python website/build.py --bds-data tools/fetch-data/data`. A commit that changes only
`mc-versions/` rebuilds the site and skips the PHP compatibility tests.

## The three forms

The same part of `minecraft:apple`:

```text
// snbt/items/minecraft/apple.snbt
"minecraft:food": { // Compound
  can_always_eat: 0b, // Byte
  nutrition: 4, // Int
  saturation_modifier: 0.3f, // Float
  using_converts_to: {} // Compound
},
```

```json
"minecraft:food": {
  "can_always_eat": 0,
  "nutrition": 4,
  "saturation_modifier": 0.3,
  "using_converts_to": {}
}
```

| NBT tag | SNBT | JSON | Go value (gophertunnel) |
| --- | --- | --- | --- |
| Byte | `1b` | `1` | `uint8` |
| Short | `2s` | `2` | `int16` |
| Int | `3` | `3` | `int32` |
| Long | `4L` | `4` | `int64` |
| Float | `0.3f` | `0.3` | `float32` |
| Double | `0.1d` | `0.1` | `float64` |
| String | `"text"` | `"text"` | `string` |
| ByteArray / IntArray / LongArray | `[B; 1b]` / `[I; 1]` / `[L; 1L]` | `[1]` | `[N]uint8` / `[N]int32` / `[N]int64` |
| List | `[1, 2] // List<Int>` | `[1, 2]` | a slice |
| Compound | `{a: 1} // Compound` | `{"a": 1}` | `map[string]any` |

SNBT details:

- Without the `// Type` comments, the text is standard SNBT. Keys that contain characters other than
  `A-Z a-z 0-9 _ - . +` are quoted (`"minecraft:icon"`). Compound keys are sorted.
- Floats are written with the fewest digits that read back as the same value (`0.3f`, `1.0f`, `1e-07f`).
- The reader also takes `'single quotes'`, `true`/`false`, `/* */` comments, trailing commas, any case of
  suffix, and the `[S;]`, `[F;]`, `[D;]` lists the earlier version of this tool wrote.

JSON details:

- `<`, `>` and `&` are not escaped, so Molang reads as written.
- Floats always have a decimal point (`1.0`), so converting back tells Float from Int.
- NaN and infinities are written as the strings `"NaN"`, `"Infinity"`, `"-Infinity"`.
- JSON cannot say Byte or Short. Converting JSON to NBT reads `true`/`false` as Byte, whole numbers as
  Int (Long if too big), decimals as Float (Double if a Float would lose digits). To edit data and
  write it back exactly, edit the `.snbt` and convert that. On the BDS 1.26.66.1 snapshot, all 190
  `.snbt` files convert back to NBT identical to the `.nbt` files; the `.json` files differ only in
  Byte and Short values that come back as Int.

## Updating to a new Bedrock version

BDS only accepts the protocol it was built for, and gophertunnel speaks one protocol
(`composer fetch-data -- version` shows it). When Mojang releases a version with a new protocol:

1. Update gophertunnel once it supports the release: in `tools/fetch-data`, run
   `go get github.com/sandertv/gophertunnel@latest` and `go mod tidy`. For 26.70 that was v1.64.0
   ("Support for 1.26.70", protocol 2259).
2. Set `defaultBDSVersion` in `bds.go` to the new BDS version.
3. Run `composer bds:setup -- --accept-eula --version latest` and `composer bds:fetch`.

A protocol mismatch fails at login with a message that names the protocol this tool speaks.

## Troubleshooting

| Problem | Cause and fix |
| --- | --- |
| `negotiation failed with error code: 37` | NetherNet's `IdentityNotAllowed`: BDS wants a client signed in to Minecraft. Use `--auth`, or set up with `--transport raknet` |
| `Port [19132] may be in use` | Another server uses the port. Stop it, fetch from it with `--address`, or set up with another `--port` |
| BDS stops at start, reporting both ports in use, on a Linux machine or container without IPv6 | On RakNet, BDS exits when it cannot open its IPv6 port (`server-portv6`). Enable IPv6 |
| Download refused or not a zip | minecraft.net turns away clients that do not look like a browser; the tool sends a browser user agent. Otherwise download the zip in a browser from [minecraft.net](https://www.minecraft.net/en-us/download/server/bedrock) and use `--zip` |
| `Go was not found` | Install Go 1.25+, or set `GO` to the go binary |
| Windows Firewall asks about `bedrock_server.exe` | The tool connects over `127.0.0.1`, so you can decline |

## Files

| File | Purpose |
| --- | --- |
| `main.go` | Commands and usage |
| `bds.go` | setup, run, and starting and stopping BDS for fetch |
| `fetch.go` | Login, packet capture and the snapshot |
| `auth.go` | Microsoft sign-in for `--auth` |
| `snbt_write.go`, `snbt_parse.go` | Annotated SNBT writer and reader |
| `json_value.go` | JSON writer and JSON-to-NBT reader |
| `nbt_file.go` | Binary NBT, encoding detection, file forms |
| `convert.go` | read and convert |
| `codec_test.go`, `fetch_test.go` | Round trips of every tag type through every form; snapshot folder safety and file names |
| `fetch-data.php` | Builds and runs the tool for the Composer scripts |

`bin/`, `bds/`, `data/` and `token.tok` are git-ignored: the server is Mojang's software and the sign-in
is personal. `mc-versions/` holds the committed snapshots that the website publishes.
