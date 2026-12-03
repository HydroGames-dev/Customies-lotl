# CustomiesNetwork: three Customies servers behind WaterdogPE

A lobby, a survival and a minigames server, each running Customies and this example
plugin with different content, behind one [WaterdogPE](https://github.com/WaterdogMC/WaterdogPE)
proxy. WaterdogPE gives the client the custom block definitions and item registry of
the first server only, so every server must send the same definitions and network
IDs. The servers share a Customies `network-registry` folder to make that true.
Read [Running behind WaterdogPE](../../docs/proxy.md) for the background.

This example needs the Customies build with WaterdogPE support (unreleased 1.12.0,
built from this branch). Its `plugin.yml` still reads 1.11.0; such a build logs a
`Network fingerprint` line at startup, older builds do not.

## Contents

| Path | What it is |
| --- | --- |
| `src/`, `plugin.yml`, `resources/config.yml` | The CustomiesNetwork plugin. `content-set` in its `config.yml` chooses `lobby`, `survival` or `minigames` |
| `resource_pack/` | One resource pack for all three sets, drawn by `tools/generate_assets.py` (Pillow) |
| `servers/lobby`, `servers/survival`, `servers/minigames` | Ready-to-copy files for each server: `server.properties` lines, Customies' `config.yml` and the plugin's `config.yml` |
| `servers/waterdogpe/config.yml` | The keys to merge into WaterdogPE's `config.yml`: server list, `use_login_extras` and pack settings |
| `servers/resource_packs.yml` | Each server's pack list, only for WaterdogPE's `enable_packs: false` |
| `tools/build.py` | Builds `dist/CustomiesNetwork.phar`, `dist/Customies-Axolotl.phar` and `dist/CustomiesNetwork.mcpack` |
| `tools/check_network.py` | Prints each server's network fingerprint and custom item and block IDs and reports every difference |
| `tests/servers.py` | Starts the three servers as real Axolotl processes and checks that they converge |

## Content sets

Every set registers the shared content; `confetti` is shared by lobby and minigames.
With the registry folder each server also sends the other sets' blocks and items to
clients as client-only content.

| Identifier | Kind | lobby | survival | minigames | Notes |
| --- | --- | --- | --- | --- | --- |
| `cnet:hub_stone` | block | yes | yes | yes | |
| `cnet:route_sign` | block | yes | yes | yes | Turns to the placer (4 states) |
| `cnet:travel_ticket` | item | yes | yes | yes | Stacks to 16 |
| `cnet:network_compass` | item | yes | yes | yes | |
| `cnet:confetti` | item | yes | | yes | |
| `cnet:welcome_lamp` | block | yes | | | Switches on and off when used (`cnet:lit`, 2 states) |
| `cnet:lobby_badge` | item | yes | | | |
| `cnet:amber_ore` | block | | yes | | |
| `cnet:moss_brick` | block | | yes | | |
| `cnet:amber_shard` | item | | yes | | |
| `cnet:camp_ration` | item | | yes | | Stacks to 16 |
| `cnet:score_panel` | block | | | yes | Counts 0 to 3 when used (`cnet:score`, 4 states) |
| `cnet:arena_barrier` | block | | | yes | |
| `cnet:team_flag` | item | | | yes | |

Every block also has a block item, so the network carries 7 blocks and 14 item
entries. `/cnet info` (console or operators) prints the content set, block network ID
mode, protocol and fingerprint; `/cnet kit` gives an operator this server's own
blocks and items.

![Textures](asset-preview.png)

## Setup

1. **Build.** From this folder, with PHP and Python 3:

   ```bash
   python3 tools/build.py --php /path/to/php
   ```

   `dist/` then holds `CustomiesNetwork.phar`, `Customies-Axolotl.phar` and
   `CustomiesNetwork.mcpack`. Run `python3 tools/generate_assets.py` first only if you
   change textures or content.

2. **Install the plugins** on all three servers: copy both `.phar` files into each
   server's `plugins/` folder. Every server must run the same Customies build.

3. **Create the shared registry folder**, an absolute path that all three servers can
   read and write, for example a shared volume. The example uses
   `/srv/customies-network`; if you use another path, change it in all three
   Customies configs.

4. **Copy the per-server configuration.** For each of `lobby`, `survival` and
   `minigames`, copy `servers/<name>/plugins/` into that server's data folder and merge
   `servers/<name>/server.properties` into its `server.properties`. The servers listen
   on 127.0.0.1 ports 19133, 19134 and 19135 with `xbox-auth=off`: WaterdogPE signs the
   logins it forwards with its own key, so only the proxy may reach these ports.
   When `plugins.legacy-data-dir` is `false` in `pocketmine.yml`, plugin configuration
   lives in `plugin_data/` instead of `plugins/`.

   Customies' `config.yml` on the survival server:

   ```yaml
   network-registry:
     folder: "/srv/customies-network"
     server-name: "survival"
   ```

   and the example plugin's `config.yml`:

   ```yaml
   content-set: survival
   ```

5. **Start the three servers, then restart each of them once.** At the first start
   each server writes `<server-name>.json` into the folder, but the first servers to
   start cannot see the content of those that start later. After every server has
   started once, a restart of each makes all three send the union of all sets. Check:

   ```bash
   python3 tools/check_network.py /path/to/lobby /path/to/survival /path/to/minigames
   ```

   It must end with `OK: 3 servers send identical custom definitions`.

6. **Set up WaterdogPE.** Merge `servers/waterdogpe/config.yml` into WaterdogPE's
   `config.yml`. With `enable_packs: true` (WaterdogPE's default) the proxy sends the
   packs in its own `packs/` folder and never forwards the servers' packs, so:

   - copy `dist/CustomiesNetwork.mcpack` into WaterdogPE's `packs/` folder;
   - build and install the CustomiesProxy plugin, which adds the experiments Customies
     needs to the proxy's pack stack, from the repository root:

     ```bash
     proxy/waterdogpe/build.sh /path/to/waterdog.jar
     cp proxy/waterdogpe/build/CustomiesProxy.jar /path/to/waterdogpe/plugins/
     ```

   With `enable_packs: false` the client gets the first server's packs instead: copy
   `servers/resource_packs.yml` and `CustomiesNetwork.mcpack` into the
   `resource_packs/` folder of every server.

7. **Play-test.** Start WaterdogPE and join; you land on the lobby. Move between servers
   with WaterdogPE's `/server survival` and `/server minigames` (permission
   `waterdog.command.server.permission`), run `/cnet kit` on each and check that its
   blocks and items show their names and textures and that placed blocks look right.
   Join through each server first at least once.

## What the startup log shows

These lines are from `tests/servers.py` on Axolotl 26.60 (protocol 2225, offset block
network IDs), with the servers started one after the other.

First start of the lobby, which finds no other files yet:

```text
[Customies-Axolotl] Registry ready: 3 blocks, 7 item entries; identifiers 095c27bf...
[Customies-Axolotl] Network registry: this server is "lobby"; added 0 blocks and 0 items from 0 other server(s).
[Customies-Axolotl] Network fingerprint 008467b37ba1082717e9e36760ee33616074379e5d360465c38255b336266015. Servers behind one proxy must all show the same value.
[CustomiesNetwork] Content set lobby: 3 blocks and 7 items of its own, 0 blocks and 0 items of other servers sent as client-only content. Compare network-report.json across servers with tools/check_network.py.
```

First start of minigames, after lobby and survival:

```text
[Customies-Axolotl] Registry ready: 7 blocks, 14 item entries; identifiers 1744ddf3...
[Customies-Axolotl] Network registry: this server is "minigames"; added 3 blocks and 6 items from 2 other server(s).
[Customies-Axolotl] These servers last started without this server's current content or with different definitions: lobby, survival. Restart them, and fix any "Cannot add" warning, until every server logs the same network fingerprint.
[Customies-Axolotl] Network fingerprint 1d9f0c9d523f301963e8e55da99562fc88ae278b40ce4d3cc7c201a2c29a11a2. Servers behind one proxy must all show the same value.
```

After the restart, every server shows the same values:

```text
[Customies-Axolotl] Registry ready: 7 blocks, 14 item entries; identifiers 1744ddf3...
[Customies-Axolotl] Network registry: this server is "lobby"; added 4 blocks and 7 items from 2 other server(s).
[Customies-Axolotl] Network fingerprint 1d9f0c9d523f301963e8e55da99562fc88ae278b40ce4d3cc7c201a2c29a11a2. Servers behind one proxy must all show the same value.
[CustomiesNetwork] Content set lobby: 3 blocks and 7 items of its own, 4 blocks and 7 items of other servers sent as client-only content. Compare network-report.json across servers with tools/check_network.py.
```

What to compare:

- `Registry ready: 7 blocks, 14 item entries` and the `identifiers` hash: the same on
  every server once each sends the union.
- `Network registry: ... added N blocks and M items from 2 other server(s)`: N and M
  are the other sets' content; `2 other server(s)` means both other files were read.
- `These servers last started without ...`: a server named there wrote its file before
  it knew this server's content. Restart it. The warning stays in this server's log
  until this server restarts again.
- `Network fingerprint`: must be identical on all three. It depends on the protocol
  and block network ID mode too: with `network.block-network-ids-are-hashes: true` on
  all three servers the same content gives
  `910fabfb9dcd43ba59c81a9de4462768c96e5131568145b70033c0a3d49693c8` on protocol 2225.
- With `use_login_extras: true`, the first player who joins through WaterdogPE makes
  Customies log `Players join through WaterdogPE. ...` with the fingerprint again.

## tools/check_network.py

The plugin writes `network-report.json` into its data folder after every startup:
the fingerprint, the block network ID mode, each custom item's network ID, each
block's `block_id`, definition hash and state network IDs, and which entries are
client-only. The tool reads the reports of the server folders you name (and the last
fingerprint line of each `server.log`) and compares them. Output for the converged
example (offset IDs, protocol 2225; `*` marks client-only content):

```text
Servers
server     set        protocol  block IDs  network fingerprint                                               blocks  items
lobby      lobby      2225      offsets    1d9f0c9d523f301963e8e55da99562fc88ae278b40ce4d3cc7c201a2c29a11a2  3+4     7+7
survival   survival   2225      offsets    1d9f0c9d523f301963e8e55da99562fc88ae278b40ce4d3cc7c201a2c29a11a2  4+3     8+6
minigames  minigames  2225      offsets    1d9f0c9d523f301963e8e55da99562fc88ae278b40ce4d3cc7c201a2c29a11a2  4+3     8+6
  (blocks and items: own + client-only content of other servers)

Items: network ID per server (* = client-only, - = not sent)
identifier            lobby   survival  minigames
cnet:amber_ore        21651*  21651     21651*
cnet:amber_shard      23339*  23339     23339*
cnet:arena_barrier    13864*  13864*    13864
cnet:camp_ration      15386*  15386     15386*
cnet:confetti         32533   32533*    32533
cnet:hub_stone        24846   24846     24846
...

Blocks: vanilla_block_data block_id per server (* = client-only, - = not sent)
identifier          lobby   survival  minigames  states  state network IDs (first server)
cnet:amber_ore      10004*  10004     10004*     1       18278
cnet:arena_barrier  10000*  10000*    10000      1       2869
cnet:hub_stone      10003   10003     10003      1       18058
...

OK: 3 servers send identical custom definitions; network fingerprint 1d9f0c9d523f301963e8e55da99562fc88ae278b40ce4d3cc7c201a2c29a11a2
```

Item network IDs come from the identifier (an FNV-1a slot between 8192 and 32767),
so they are the same on every host. `block_id` is 10000 plus the block's position in
the client's palette order. State network IDs depend on the host's vanilla palette
and on the block network ID mode.

Exit codes: 0 when everything matches, 1 on any difference, 2 when a report is
missing. A `Note:` line repeats a `These servers last started without ...` warning;
it does not fail the check when the fingerprints match.

## Troubleshooting

**Different fingerprints.** Run `tools/check_network.py` on all servers. Usually a
server started before the others had written their files: restart the servers it
lists as not sending an item or block. If the fingerprints still differ:

- `Different protocols`: every server must run the same Minecraft version.
- `Different block network ID modes`: set `network.block-network-ids-are-hashes` the
  same in every `pocketmine.yml` (Axolotl 5.52.0 and later). Customies also warns
  `Server <name> uses hashed block network IDs, this server offsets`.
- `... is defined differently`: two servers register one identifier with different
  components, for example different plugin versions. Each keeps its own definition
  and both keep warning; install the same plugin version everywhere.
- `Cannot add block ...` or `Cannot add item ...` in a server's log: that entry from
  another server's file was rejected; the warning gives the reason.
- `Network registry disabled: Network registry folder does not exist: <path>`: the
  folder is missing or the path is wrong on that server, which then sends only its own
  content. An invalid `server-name` disables the registry the same way.

**Plugin load order.** It no longer matters: item network IDs come from identifiers
and `block_id` from the palette order, so servers that load plugins in a different
order, or that run other plugins adding items or blocks, still send the same IDs.
What matters is when content registers:

- the content plugin needs `depend: [Customies-Axolotl]`;
- register in `onLoad()` (as this example does) or `onEnable()`. Customies adds the
  other servers' content and fixes item IDs in a task that runs right after startup;
  registering after it fails with `Cannot register 'cnet:x' after Customies startup.
  Register in onLoad()/onEnable() and restart the server.`

**Adding content later.** Restart the server whose content changed first, then every
other server. The changed server's log lists the others in `These servers last
started without this server's current content`, and `check_network.py` reports the
new entries as `not sent by` the others until they restart. Removing content works
the same way. To retire a server, delete its `<server-name>.json` from the folder and
restart the others; while the file exists, the others keep sending its content.

**Every server must run this Customies version.** Customies 1.11.0 and earlier used
PocketMine's internal type IDs as item network IDs, numbered `block_id` in
registration order, write no registry file and log no fingerprint. One such server
behind the proxy breaks items and blocks for players who join through it or switch
to it. Registry files written by another file format are skipped with
`unknown format; update Customies on every server`.

**Without the registry folder** (`folder: ""`), each server sends only its own set.
The fingerprints differ, the shared items keep their network IDs (they come from the
identifier), but the shared blocks get other `block_id` values and, with offset IDs,
other state network IDs, because each server numbers only the blocks it has. A player
who joins the lobby and switches to survival then has no definitions for survival's
own blocks and items, and survival's hub stones and route signs arrive under IDs the
client maps to other blocks. `check_network.py` on such servers:

```text
MISMATCH: 21 problem(s). Players who switch between these servers see wrong items or blocks.
 - Different network fingerprints: lobby 008467b37ba1, survival b564885a3a03, minigames 12ed6005d088
 - Item cnet:amber_ore is not sent by lobby, minigames
 ...
 - Block cnet:hub_stone has different block_id values: lobby 10001, survival 10001, minigames 10003
 - Block cnet:hub_stone states have different network IDs
 ...
 - The block palettes differ (vanilla or custom network IDs)
```

Servers with exactly the same content do not need the folder.

## Test

```bash
python3 tests/servers.py /path/to/axolotl-with-vendor --php /path/to/php --port 19400
```

It builds the plugins and pack, copies `servers/<name>/` for each server (changing only
the ports and the folder path), adds `servers/resource_packs.yml` and the pack, and
starts the three servers at the same time as separate Axolotl processes on ports 19400
to 19402. A test-only plugin (`tests/probe`) stops each server after the report is
written. With one shared folder it restarts all three until the fingerprints match
and checks:

- convergence after exactly one restart, and no `These servers last started without`
  warning on the next restart;
- identical fingerprints in the startup log, the report, `Diagnostics::report()` and
  `Customies::getNetworkSummary()`;
- on every server, all 7 blocks and 14 item entries with identical item network IDs
  (also in the item registry packet a joining client gets), item and block
  definitions, `block_id` values (10000 to 10006), state network IDs and palettes;
  shared content is never client-only, the other sets' content always is;
- each registry file holds only its server's own content;
- an item added to survival later reaches the others after the documented restarts,
  and removing it restores the earlier fingerprint; deleting a retired server's file
  removes its content;
- without the folder: different fingerprints, missing content, shared blocks that
  differ, and the error for a missing folder; this run uses
  `plugins.legacy-data-dir: false`, so configuration and reports are in `plugin_data/`;
- `check_network.py` exit codes (0, 1 and 2) and messages for each case, `/cnet info` on the
  console, the pack loading from `resource_packs.yml`, and every texture the
  definitions reference existing in the pack.

It runs in offset mode and, on hosts whose `pocketmine.yml` has
`network.block-network-ids-are-hashes` (Axolotl 5.52.0 and later), in hashed mode.
It passes on Axolotl 5.51.3, 5.52.0, stable 26.60 and the 1.26.70 development branch.

## Not verified

WaterdogPE and a Bedrock client were never run with this example. The WaterdogPE
snippet uses keys present in WaterdogPE 2.0.4's configuration class, and the
CustomiesProxy plugin compiles against that jar, but neither was loaded by a running
proxy. Textures, the `/cnet kit` command and what players see after a server switch
are untested in game.
