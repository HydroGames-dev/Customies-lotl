# CustomiesProxy for WaterdogPE

A WaterdogPE plugin for networks whose servers run Customies. Read
[Running behind WaterdogPE](../../docs/proxy.md) first: the servers' configuration
matters more than this plugin.

- Adds the `data_driven_items` and `upcoming_creator_features` experiments to the
  resource pack stack WaterdogPE sends when it serves packs itself
  (`enable_packs: true`, the default). Customies servers send them in their own stack.
- When a player switches server, compares the target's custom block definitions with
  those the client received from the first server and logs each difference once,
  naming the blocks. WaterdogPE drops the target's item registry before plugins see
  it; compare the `Network fingerprint` line every Customies server logs instead.

## Build and install

Requires Java 17 or later and the WaterdogPE jar you run (tested against the API of
WaterdogPE 2.0.4, protocol 2225):

```text
proxy/waterdogpe/build.sh /path/to/waterdog.jar
cp proxy/waterdogpe/build/CustomiesProxy.jar /path/to/waterdogpe/plugins/
```

Restart the proxy. It logs `Customies: adding the data_driven_items and
upcoming_creator_features experiments to the proxy's resource pack stack.` Turn on
`use_login_extras` in WaterdogPE's `config.yml` so Customies servers can log that
players come through the proxy.

## Tests

`test/BlockDefinitionsTest.java` checks the definition comparison without
WaterdogPE:

```text
javac -d /tmp/customies-proxy-test proxy/waterdogpe/src/customiesdevs/customies/proxy/BlockDefinitions.java proxy/waterdogpe/test/BlockDefinitionsTest.java
java -cp /tmp/customies-proxy-test BlockDefinitionsTest
```

CI compiles the plugin against a pinned WaterdogPE build. The event hooks have not
been run against a live proxy and Bedrock client.
