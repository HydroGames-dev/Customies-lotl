<!-- title: 1.10.0: Redstone conductivity and version gates | description: Customies 1.10.0 adds RedstoneConductivityComponent, Bedrock version gates with a host-dependent collision box limit, a component coverage tool and converter support for 26.60 and 1.26.70 fields. -->
Customies 1.10.0 (2026-11-11, commits `6f78767` and `ace343d`) wraps the last block component that
Mojang's 26.60 server sends to clients for vanilla blocks, and adds version gates so behavior that
changes in a later Bedrock release switches on only when Axolotl moves to that release. It also adds a
tool that compares Mojang's component schemas with the wrapped components, converter support for new
fields, a Bedrock version support record and a Showcase 1.5.0 specimen.

## Summary

| Problem | Change | Where |
| --- | --- | --- |
| `minecraft:redstone_conductivity` is networked for vanilla 26.60 blocks but Customies could not send it, so clients predicted redstone wire differently from the server | New `RedstoneConductivityComponent` with the networked field names | `block\component\RedstoneConductivityComponent` |
| Mojang's 1.26.70 schema raises the collision box limit from 16 to 32; a hard-coded 16 would reject valid content once Axolotl updates | `BedrockVersion` gates keyed on the host's network version; `CollisionBoxComponent::getMaxBoxes()` | `network\BedrockVersion`, `block\component\CollisionBoxComponent` |
| No quick way to see which new Mojang components Customies neither wraps nor explains | `tools/component-coverage.php` | `tools/` |
| The converter dropped format 1.26.70 `base_time_to_destroy`, giving converted blocks a zero mining time, and gave only a generic note for server-side components | Converts the field; specific notes per component | `website/authoring-lib.js` |
| No single record of what each Bedrock release means for Customies | [`docs/bedrock-version-support.md`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/docs/bedrock-version-support.md), published as the "Bedrock version support" page | `docs/`, `website/build.py` |

The target stays Axolotl API 5.51.0 / protocol 2225 (Minecraft 26.60). No host supported 1.26.70 at
release, so the 1.26.70 parts are gates and converter handling only.

## RedstoneConductivityComponent

### Why

Mojang's server sends a block's components to the client in processed form. Among the 26.60 vanilla
data-driven block definitions in the host's `data_driven_blocks.nbt`, `minecraft:redstone_conductivity`
was the only networked component without a Customies wrapper. Without it the client assumes Mojang's
default (not a conductor) for every custom block, while Axolotl 5.51 computes redstone wire
connections on the server and treats `isFullCube() && !isTransparent()` blocks as conductors. The two
then disagree about how wire next to the block should look.

### How it works

The component is added like any other block component. `getValue()` returns the two fields with the
processed names the client receives (`redstoneConductor`, `allowsWireToStepDown`), not the
behavior-pack JSON names (`redstone_conductor`, `allows_wire_to_step_down`). Customies converts the
booleans to byte tags when it builds the block's `components` compound, and the compound travels in
the block palette entry of `StartGamePacket`.

`tests/mc2660.php` reads every vanilla definition in the host's data that has the component (96 on
26.60 hosts, 107 on the 2259 host), builds a wrapper with the same values and requires the NBT to be
equal. It also checks Mojang's defaults and that a block registered through the factory publishes
the component.

### API

[`src/block/component/RedstoneConductivityComponent.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/src/block/component/RedstoneConductivityComponent.php),
`final class RedstoneConductivityComponent implements BlockComponent`.

| Member | Signature | Behavior |
| --- | --- | --- |
| Constructor | `public function __construct(private bool $redstoneConductor = false, private bool $allowsWireToStepDown = true)` | Defaults follow Mojang: not a conductor, wire may step down |
| `getName` | `public function getName(): string` | `'minecraft:redstone_conductivity'` |
| `getValue` | `public function getValue(): array` | `["allowsWireToStepDown" => bool, "redstoneConductor" => bool]` |
| `isRedstoneConductor` | `public function isRedstoneConductor(): bool` | The first constructor argument |
| `allowsWireToStepDown` | `public function allowsWireToStepDown(): bool` | The second constructor argument |

The Showcase registers it on a laboratory specimen in
[`ComponentCatalog.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/examples/CustomiesShowcase/src/ComponentCatalog.php):

```php
'redstone_conductivity' => new B\RedstoneConductivityComponent(redstoneConductor: true),
```

Showcase 1.5.0 (resource pack 1.5.0, 140 specimens) adds this specimen with its own texture.

The component only tells the client how to predict. Server behavior is unchanged: for a block that
wire should connect to, implement `pocketmine\block\utils\RedstoneSignalEmitter` in PHP.

## Bedrock version gates

### Why

Customies uses the host's packet codec and never negotiates a protocol, so the host's network version
(`ProtocolInfo::MINECRAFT_VERSION_NETWORK`) is the version every connected client runs. A client
limit that changes in a later release should therefore follow the host, not a constant: content that
is valid on 26.60 keeps loading after the host updates, and content that needs the new limit is
rejected on an older host.

### API

[`src/network/BedrockVersion.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/src/network/BedrockVersion.php),
`final class BedrockVersion` with a private constructor; every member is static.

| Member | Signature | Behavior |
| --- | --- | --- |
| `FEATURES` | `public const FEATURES` | Feature key => first network version that has it. 1.10.0: `['collision_box_32' => '1.26.70']` |
| `COLLISION_BOX_LIMIT` | `public const COLLISION_BOX_LIMIT = 16` | Limit before 1.26.70 |
| `COLLISION_BOX_LIMIT_1_26_70` | `public const COLLISION_BOX_LIMIT_1_26_70 = 32` | Limit from 1.26.70 |
| `host` | `public static function host(): string` | The host's network version, for example `"1.26.60"` |
| `isAtLeast` | `public static function isAtLeast(string $minimum, ?string $version = null): bool` | `version_compare()` of the normalized versions; `$version` defaults to the host. Build numbers are ignored |
| `supports` | `public static function supports(string $feature, ?string $version = null): bool` | Whether `$version` (default: host) has the feature. Unknown keys throw `InvalidArgumentException` "Unknown Bedrock feature gate <key>" |
| `getCollisionBoxLimit` | `public static function getCollisionBoxLimit(?string $version = null): int` | 32 when `collision_box_32` is supported, else 16 |
| `describe` | `public static function describe(?string $version = null): array` | `array<string, array{minimum: string, enabled: bool}>` for every gate |
| `normalize` | `public static function normalize(string $version): string` | Returns `1.minor.patch` (see below). Invalid input throws `InvalidArgumentException` `Invalid Bedrock version "<input>"` |

`normalize()` accepts network versions with or without a build number and two-part display versions:

| Input | Result |
| --- | --- |
| `1.26.60` | `1.26.60` |
| `1.26.70.21` | `1.26.70` |
| `1.26` | `1.26.0` |
| `26.60`, `v26.60` | `1.26.60` |
| `''`, `abc`, `1`, `1.x.0`, `26.60.30`, `v1.26.60`, `1.26.60-beta` | `InvalidArgumentException` |

Later changes: 1.11.0 added the gate `collision_box_shape` (1.26.70); see [1.11.0](wiki-1-11.html).
1.12.0 adds `container_show_ui` (1.26.70), from `feat/preview_updates`, and the unreleased
`feat/multi-version` branch adds `item_registry_packet` (1.21.60) and `collision_box_list` (1.21.130); see
[1.12.0](wiki-1-12.html), [Bedrock previews](wiki-preview.html) and [Multi-version hosts](wiki-multi-version.html).

### CollisionBoxComponent limit

| Member | 1.9.1 | 1.10.0 |
| --- | --- | --- |
| `MAX_BOXES` | `public const MAX_BOXES = 16;` | `public const MAX_BOXES = BedrockVersion::COLLISION_BOX_LIMIT;` (still 16) |
| `getMaxBoxes` | (none) | `public static function getMaxBoxes(): int`, returns `BedrockVersion::getCollisionBoxLimit()` for the host |
| `addBox` | `public function addBox(Box $box): self`, limit 16 | Same signature; limit `getMaxBoxes()` |
| `addBoxes` | `public function addBoxes(array $boxes): self`, limit 16 | Same signature; limit `getMaxBoxes()` |
| Error | `At most 16 collision boxes are allowed` | `At most <limit> collision boxes are allowed on Bedrock <host version>` |

`MAX_BOXES` is kept at 16 so code that read it keeps compiling and behaving the same on 26.60 hosts.
Code that enforces the limit itself should call `getMaxBoxes()`.

### Diagnostics

`RuntimeCompatibility::describe()`, and so `Diagnostics::report()` and `tools/doctor.php`, gain
`bedrock_features` with the output of `BedrockVersion::describe()`. On a 26.60 host
(`php tools/doctor.php /path/to/axolotl`, output from Axolotl 5.52.0, current sources, shortened):

```json
{
    "protocol": 2225,
    "minecraft": "1.26.60",
    "profile": "26.60 (stable API target)",
    "bedrock_features": {
        "collision_box_32": {
            "minimum": "1.26.70",
            "enabled": false
        },
        "collision_box_shape": {
            "minimum": "1.26.70",
            "enabled": false
        }
    }
}
```

On Axolotl's `bedrock-1.26.70` branch (protocol 2259) both gates show `"enabled": true`. The
`collision_box_shape` entry exists from 1.11.0.

## tools/component-coverage.php

[`tools/component-coverage.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/tools/component-coverage.php)
reads Mojang's block and item component JSON schemas from a `bedrock-samples` git checkout through
`git -C <path> ...` (so sparse or partial clones work), picks the newest schema version at the given
ref, and sorts each schema component into groups:

| Group | Meaning |
| --- | --- |
| supported | A Customies component class returns this name from `getName()` |
| server-side | Listed in the tool's `NOT_CLIENT_COMPONENTS` with the PHP equivalent (for example `minecraft:tick`: use `onScheduledUpdate()`/`onRandomTick()`) |
| deprecated | Marked `deprecated` in the schema |
| new | None of the above: review these after a Bedrock update |

```bash
php tools/component-coverage.php /path/to/bedrock-samples [git-ref] [--beta] [--strict]
```

| Argument | Effect |
| --- | --- |
| `/path/to/bedrock-samples` | Required; must contain `.git`. Missing or wrong: usage message on stderr, exit 2 |
| `git-ref` | Branch, tag or commit to read; default `HEAD`. Use `origin/preview` after `git fetch origin preview` |
| `--beta` | Also consider the beta schema files |
| `--strict` | Exit 1 when the "new" group is not empty |

Exit status is 0 otherwise. More detail is on [Tools and tests](wiki-tools.html).

## Converter changes

The block converter in
[`website/authoring-lib.js`](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/ai-made/website/authoring-lib.js),
used by the browser authoring tools and the Migration Lab, gained:

| Input | 1.10.0 result |
| --- | --- |
| `minecraft:redstone_conductivity` | `new B\RedstoneConductivityComponent(<redstone_conductor>, <allows_wire_to_step_down>)`, with a review note about Axolotl's conductor rule |
| `minecraft:vibration_properties`, `minecraft:neighbor_change`, `minecraft:enchantment_power_transmitter` (26.60) | Not converted; a specific review note names the PHP equivalent or the missing host support |
| `minecraft:jukebox_playlist_source` (1.26.70 preview) | Not converted; review note |
| `destructible_by_mining.base_time_to_destroy` (format 1.26.70) | Divided by 20 and sent as seconds to `DestructibleByMiningComponent`, with a review note; giving it together with `seconds_to_destroy` is an error |
| More than 16 collision boxes | Still an error (generated PHP targets 26.60); the text now reads `at most 16 boxes on Bedrock 26.60 (1.26.70 hosts allow 32).` |

The Migration Lab's support matrix (`website/migration_pages.py`, `ace343d`) gained a "Bedrock 26.60
and 1.26.70 definitions" table listing these rules.

Later change: 1.12.0 (from `feat/preview_updates`) passes `base_time_to_destroy` through unchanged.
Mojang's own 1.26.70 packs keep the old second values in that field and the 2259 host sends them
unchanged, so dividing by 20 made converted blocks break 20 times too fast. See
[Bedrock previews](wiki-preview.html). The released 1.10.0 and 1.11.0 still divide by 20.

## Tools and tests

| Command | Checks |
| --- | --- |
| `php tests/versions.php /path/to/host` | New. Version comparison and normalization, the 16/32 limits, that `MAX_BOXES` stays 16, that gates follow the host, the doctor report, the limit error text |
| `php tests/mc2660.php /path/to/host` | Extended. Redstone conductivity against every vanilla definition that has it, Mojang's defaults, and the factory's published NBT |
| `php tools/component-coverage.php /path/to/bedrock-samples [ref] [--beta] [--strict]` | New. Schema coverage, see above |
| `node website/authoring.test.cjs`, `php website/check-php.php /path/to/host .compat/authoring.json` | Extended. Converter output for the new fields loads on the host |

`tests/versions.php` on a 26.60 host prints:

```text
PASS: Bedrock version gates on host 1.26.60 (collision limit 16); 1.26.70 and later raise it to 32.
```

On the 2259 host the same line says `host 1.26.70 (collision limit 32)`. `tests/mc2660.php` ends with
`... and native redstone conductivity (96 vanilla definitions).` on 26.60 hosts and `(107 vanilla
definitions)` on the 2259 host. Both tests take the host path as the first argument or from the
`AXOLOTL_ROOT` environment variable.

## Worked examples

### Gates, limits and the redstone component

Run with PHP 8.4 against Axolotl 5.51.4 (26.60) and the current `feat/ai-made` sources, using the same
bootstrap as the [1.9.1 example](wiki-1-9-1.html#worked-example):

```php
show('BedrockVersion::host()', BedrockVersion::host());
show('normalize("26.60"), normalize("1.26.70.21")', [BedrockVersion::normalize('26.60'), BedrockVersion::normalize('1.26.70.21')]);
show('isAtLeast("1.26.70", "1.26.100")', BedrockVersion::isAtLeast('1.26.70', '1.26.100'));
show('supports("collision_box_32") on host', BedrockVersion::supports('collision_box_32'));
show('getCollisionBoxLimit() host / "1.26.70"', [BedrockVersion::getCollisionBoxLimit(), BedrockVersion::getCollisionBoxLimit('1.26.70')]);
show('describe()', BedrockVersion::describe());
try{ BedrockVersion::supports('collision_box_64'); }catch(InvalidArgumentException $e){ show('supports(unknown)', $e->getMessage()); }
try{ BedrockVersion::normalize('1.26.60-beta'); }catch(InvalidArgumentException $e){ show('normalize(invalid)', $e->getMessage()); }

// Collision box limit follows the host; the constant stays 16.
show('MAX_BOXES / getMaxBoxes()', [CollisionBoxComponent::MAX_BOXES, CollisionBoxComponent::getMaxBoxes()]);
$full = (new CollisionBoxComponent())->addBoxes(array_fill(0, CollisionBoxComponent::getMaxBoxes(), Box::defaultBox()));
try{ $full->addBox(Box::defaultBox()); }catch(InvalidArgumentException $e){ show('one box too many', $e->getMessage()); }

// Redstone conductivity on a full, opaque cube.
final class ConductiveBlock extends TraitBlock {
	public function __construct(int $id){
		parent::__construct(new BlockIdentifier($id), 'Conductive block', new BlockTypeInfo(BlockBreakInfo::instant()));
		$this->addComponent(new RedstoneConductivityComponent(redstoneConductor: $this->isFullCube() && !$this->isTransparent()));
	}
}
$id = BlockTypeIds::newId();
CustomiesBlockFactory::getInstance()->registerBlock(static fn() => new ConductiveBlock($id), 'demo:conductive');
$component = new RedstoneConductivityComponent();
show('default getValue()', $component->getValue());
show('isRedstoneConductor() / allowsWireToStepDown()', [$component->isRedstoneConductor(), $component->allowsWireToStepDown()]);
$entry = array_values(array_filter(CustomiesBlockFactory::getInstance()->getBlockPaletteEntries(), static fn($e) => $e->getName() === 'demo:conductive'))[0];
$tag = $entry->getStates()->getRoot()->getCompoundTag('components')->getCompoundTag('minecraft:redstone_conductivity');
show('published NBT', (string) $tag);
```

Output:

```text
BedrockVersion::host()                       1.26.60
normalize("26.60"), normalize("1.26.70.21")  ["1.26.60","1.26.70"]
isAtLeast("1.26.70", "1.26.100")             true
supports("collision_box_32") on host         false
getCollisionBoxLimit() host / "1.26.70"      [16,32]
describe()                                   {"collision_box_32":{"minimum":"1.26.70","enabled":false},"collision_box_shape":{"minimum":"1.26.70","enabled":false}}
supports(unknown)                            Unknown Bedrock feature gate collision_box_64
normalize(invalid)                           Invalid Bedrock version "1.26.60-beta"
MAX_BOXES / getMaxBoxes()                    [16,16]
one box too many                             At most 16 collision boxes are allowed on Bedrock 1.26.60
default getValue()                           {"allowsWireToStepDown":true,"redstoneConductor":false}
isRedstoneConductor() / allowsWireToStepDown() [false,true]
published NBT                                TAG_Compound={
  "allowsWireToStepDown" => TAG_Byte=1
  "redstoneConductor" => TAG_Byte=1
}
```

Step by step:

1. The host is 26.60, so `collision_box_32` is off and the limit is 16. Asking for the limit of
   `"1.26.70"` explicitly gives 32 without changing anything.
2. `isAtLeast()` compares numerically: 1.26.100 is later than 1.26.70.
3. Sixteen boxes fit; the seventeenth throws, and the message names the limit and the host version.
4. `TraitBlock` is a full opaque cube by default, so the block declares itself a conductor, matching
   Axolotl's rule. The published palette entry carries both fields as bytes under the networked names.
5. `describe()` lists `collision_box_shape` because these sources are 1.11.0; 1.10.0 had only
   `collision_box_32`.

Against Axolotl's `bedrock-1.26.70` branch (protocol 2259) the first lines change to:

```text
BedrockVersion::host()                       1.26.70
supports("collision_box_32") on host         true
getCollisionBoxLimit() host / "1.26.70"      [32,32]
```

and the overflow message reads `At most 32 collision boxes are allowed on Bedrock 1.26.70`, while
`MAX_BOXES` is still 16.

### Converting a 1.26.70 block definition

This Node script feeds a format 1.26.70 block to the converter (current `feat/ai-made` sources):

```javascript
const A = require(path.join(process.argv[2], 'website/authoring-lib.js'));
const block = {
  format_version: '1.26.70',
  'minecraft:block': {
    description: {identifier: 'demo:relay'},
    components: {
      'minecraft:geometry': 'minecraft:geometry.full_block',
      'minecraft:redstone_conductivity': {redstone_conductor: true, allows_wire_to_step_down: false},
      'minecraft:destructible_by_mining': {base_time_to_destroy: 30},
      'minecraft:vibration_properties': {dampen_vibrations: true},
      'minecraft:neighbor_change': {neighbor_directions: ['up']},
      'minecraft:enchantment_power_transmitter': true,
      'minecraft:jukebox_playlist_source': {}
    }
  }
};
const out = A.convert(block, {className: 'Relay'});
const php = out.files['src/Relay.php'];
for (const line of php.split('\n')) if (/RedstoneConductivity|DestructibleByMining/.test(line)) console.log('PHP: ' + line.trim());
for (const note of out.report.review) console.log('NOTE: ' + note);
```

Output:

```text
PHP: $this->addComponent(new B\RedstoneConductivityComponent(true, false));
PHP: $this->addComponent(new B\DestructibleByMiningComponent(1.5));
NOTE: components.minecraft:redstone_conductivity: Axolotl computes wire states itself and treats full, non-transparent cubes as conductors; keep redstone_conductor equal to that.
NOTE: components.minecraft:destructible_by_mining: base_time_to_destroy (30 ticks, format 1.26.70) converted to 1.5 seconds; set matching PHP hardness.
NOTE: components.minecraft:vibration_properties: Bedrock 26.60 sculk vibration behavior. Axolotl has no vibration system and clients do not receive it; not converted.
NOTE: components.minecraft:neighbor_change: Bedrock 26.60 custom-component event filter. Override onNearbyBlockChange() in PHP instead (Axolotl does not report which side changed); not converted.
NOTE: components.minecraft:enchantment_power_transmitter: Bedrock 26.60 enchanting-table power. Axolotl only counts bookshelves through air gaps, so this needs host support; not converted.
NOTE: components.minecraft:jukebox_playlist_source: Bedrock 1.26.70 preview component (Upcoming Creator Features); 26.60 hosts and clients do not support it; not converted.
NOTE: Server break hardness is initialized to 1.0; tune BlockBreakInfo, tool requirements, drops and explosion policy for your game.
```

Giving both `base_time_to_destroy` and `seconds_to_destroy` throws:

```text
components.minecraft:destructible_by_mining: components.minecraft:destructible_by_mining: use either seconds_to_destroy or base_time_to_destroy, not both.
```

The path prefix appears twice in that message; the text is otherwise correct.

### Coverage against Mojang's schemas

Against a `bedrock-samples` checkout at 1.26.60.5 (counts only; the tool lists every component):

```text
Mojang bedrock-samples HEAD (1.26.60.5)

[block] schema 1.26.60: 52 components; 34 wrapped by Customies
  supported (34):
  server-side (7):
  deprecated (11):

[item] schema 1.26.50: 44 components; 42 wrapped by Customies
  supported (42):
  server-side (2):
```

Exit status 0. The server-side block entries are `enchantment_power_transmitter`, `loot`,
`neighbor_change`, `redstone_consumer`, `redstone_producer`, `tick` and `vibration_properties`, each with
its PHP equivalent. With `origin/preview --beta --strict` (preview 1.27.0.20) the tool lists
`minecraft:climbable` under "new", prints `1 new component(s): check the host's networked definitions,
then wrap or classify them.` and exits 1.

## Upgrading from 1.9.1

- Replace the Customies PHAR and restart. Existing content needs no code changes.
- `CollisionBoxComponent::MAX_BOXES` is still 16. Call `CollisionBoxComponent::getMaxBoxes()` where
  you check the limit yourself. Code that matched the old error text must accept the new message.
- For custom blocks that take part in redstone, add `RedstoneConductivityComponent` with the value
  Axolotl computes (`isFullCube() && !isTransparent()`), and implement
  `pocketmine\block\utils\RedstoneSignalEmitter` on blocks that wire should connect to.
- Convert format 1.26.70 packs that use `base_time_to_destroy` again: 1.9.x gave them a zero mining
  time. (Check the later note above before relying on the divided value.)
- Showcase users: install Showcase 1.5.0 with resource pack 1.5.0 and reconnect, so clients download
  the new pack version.

## Limits and what was not verified

- No Bedrock client was connected. Redstone prediction with the new component is checked only
  against the host's vanilla definitions.
- At release no Axolotl build ran 1.26.70; the 32-box limit came from Mojang's preview schema. The
  examples above were later run against Axolotl's unreleased `bedrock-1.26.70` branch.
- The `base_time_to_destroy` conversion followed the schema's description (server ticks). Mojang's
  own packs contradict it, which `feat/preview_updates` corrects.
- `tools/component-coverage.php` lists schema components. Whether the host networks a component, and
  under which field names, still has to be checked in the host's `data_driven_blocks.nbt`.
