# Running behind WaterdogPE

[WaterdogPE](https://github.com/WaterdogMC/WaterdogPE) and other Bedrock proxies
connect a player to the first server and later switch them to others without a new
login. The client receives custom block definitions (StartGame) and the item registry
from the first server only and keeps them for the whole session; WaterdogPE drops
the next server's copies. Every server behind the proxy must therefore send the same
custom definitions and the same network IDs. Otherwise items show as other items,
blocks render as other blocks or the update block, and inventories decode wrongly
after a switch.

Customies makes servers with the same content send identical data, and can share
definitions between servers with different content. This page covers
WaterdogPE 2.0.4 on protocol 2225 (Minecraft 26.60).

## What Customies does

- **Item network IDs come from identifiers.** Each custom item and block item gets
  an ID from the FNV-1a hash of its identifier, between 8192 and 32767 (above every
  vanilla ID). IDs are assigned to the sorted set of identifiers, so two identifiers
  with the same hash resolve the same way everywhere. Customies 1.11.0 and earlier
  sent PocketMine's type ID, which depends on plugin load order and on every other
  plugin that adds items or blocks.
- **Block definitions are ordered by palette.** `vanilla_block_data.block_id` is
  10000 plus the block's position in the client palette order, not its
  registration order, and StartGame lists definitions in that order.
- **A network fingerprint is logged at startup.** The line
  `Network fingerprint <sha256>. Servers behind one proxy must all show the same value.`
  hashes everything a client receives from Customies: protocol, block network ID
  mode, experiments, block definitions and the item registry with IDs. The same
  value is available as `Diagnostics::report()['network_fingerprint']`.
- **Proxied logins are noticed.** With WaterdogPE's `use_login_extras: true`,
  Customies logs once that players join through WaterdogPE and repeats the
  fingerprint. It reads the login token directly, because Axolotl drops WaterdogPE's
  extra client data fields, and stops checking after the first such login or 32
  logins.
- **Different content can share a registry folder.** See below.

## Checklist

1. **Same Minecraft version on every server.** WaterdogPE does not translate
   protocols between the client and servers.
2. **Same `network.block-network-ids-are-hashes` on every server** (Axolotl
   5.52.0 and later). WaterdogPE refuses to switch a player between servers that
   differ (`Incompatible server settings`), and Customies warns when it reads such a
   server's registry file.
3. **Same custom content, or a network registry folder.** Servers that register the
   same blocks and items with the same components already log the same fingerprint,
   whatever their plugin load order. Otherwise configure the folder below.
4. **Resource packs.** With WaterdogPE's default `enable_packs: true` the proxy
   negotiates packs itself and never forwards the servers' packs: put your content
   packs into WaterdogPE's `packs` folder and install the
   [CustomiesProxy plugin](../proxy/waterdogpe/README.md), which adds the experiments
   Customies servers send in their pack stack. With `enable_packs: false` the client
   gets the first server's packs and stack, so every server must carry every pack.
5. **Compare fingerprints.** Restart the servers until all log the same network
   fingerprint, then switch a test player between every pair of servers and check
   custom items in the inventory and placed custom blocks.

## Servers with different content

The [CustomiesNetwork example](../examples/CustomiesNetwork/README.md) is a complete
setup of this kind: lobby, survival and minigames servers with shared and own
content, ready-to-copy configuration for each server and WaterdogPE, and a tool that
compares the servers' fingerprints and IDs.

Set a shared folder in `plugins/Customies-Axolotl/config.yml` (or
`plugin_data/Customies-Axolotl/config.yml` when `plugins.legacy-data-dir` is off) on
every server:

```yaml
network-registry:
  folder: "/srv/minecraft/customies-network"
  server-name: "survival"
```

Use an absolute path every server can read and write, such as a shared volume, and a
fixed, unique server name: letters, digits, `.`, `_` or `-`. Without a name Customies
uses the host name and port, which changes when a container is recreated.

At startup each server:

1. writes the definitions it registers itself to `<folder>/<server-name>.json`;
2. adds the blocks and items of every other file it finds as **client-only** content:
   their palette entries and block states (which also move vanilla palette offsets)
   and their item registry entries;
3. assigns item network IDs over the union of identifiers and logs the fingerprint;
4. lists servers whose files were written with a different fingerprint.

The first server to start cannot know the others' content. Restart each server once
after all have written their files; from then on restarts keep the fingerprints
equal. Restart all servers again after adding, removing or changing content on any
of them. A server that registers an identifier keeps its own definition; when two
servers define one identifier differently, both keep warning until you make the
definitions identical.

Client-only content exists for the client only. Players on a server cannot hold or
place another server's content there: the server has no PHP class for it. A client
that joined another server first already knows it, so inventories and chunks decode
correctly after a switch. Every server must offer the resource packs of all content
in the folder (see step 4).

Files that cannot be read, name another server, use another protocol or format, or
contain invalid NBT are skipped with a warning; the server still starts. A missing
folder or invalid server name disables the registry with an error.

## The CustomiesProxy plugin

[`proxy/waterdogpe`](../proxy/waterdogpe/README.md) is a small WaterdogPE plugin:

- it adds `data_driven_items` and `upcoming_creator_features` to the pack stack
  WaterdogPE sends (`enable_packs: true`);
- when a player switches server it compares the target's custom block definitions
  with those the client received at login and logs each difference once, naming the
  blocks and servers.

WaterdogPE discards the next server's item registry before plugins can read it, so
item differences show only in the servers' fingerprints.

## Verification

```text
php tests/proxy.php /path/to/axolotl-with-vendor
python3 tests/restart-server.py /path/to/axolotl-with-vendor --php php --cycles 2 --network-folder
python3 examples/CustomiesNetwork/tests/servers.py /path/to/axolotl-with-vendor --php php --port 19400
proxy/waterdogpe/build.sh /path/to/waterdog.jar
```

`tests/proxy.php` starts each simulated server as its own PHP process (offset and,
on 5.52.0 and later, hashed block IDs). Servers with the same content registered in
reverse order after other plugins moved PocketMine's type IDs send identical item
registries, block definitions and palettes, including two identifiers whose hashes
collide. Two servers with different content and a shared folder send identical data
after one restart and mark only the other server's content as client-only. Damaged,
renamed, older-protocol and other-mode files, conflicting definitions, a missing
folder and a path in the server name are checked too.

`tests/restart-server.py --network-folder` starts real Axolotl servers with a peer
server's registry file and checks that every async worker, which encodes chunks,
holds the main thread's palette (including the imported blocks) and custom item IDs.

`examples/CustomiesNetwork/tests/servers.py` starts the example's three servers as
separate Axolotl processes with one shared folder, restarts them until their
fingerprints match and checks that they send identical item network IDs, block
definitions, state network IDs and palettes, including after content is added to one
server later.

These tests do not run WaterdogPE or a Bedrock client. The proxy plugin is compiled
against WaterdogPE's API in CI; its pack-stack and transfer hooks have not been
exercised against a running proxy and client. Whether the client needs the
experiments in the proxy's pack stack, in addition to StartGame, has not been tested
in game.
