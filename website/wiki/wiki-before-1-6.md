<!-- title: Before 1.6: traits, presets and Showcase | description: The 1.5.40 to 1.5.42 line (2026-10-24/25): block trait runtime, states, permutations, presets, the CustomiesShowcase plugin and the documentation site. -->
This page covers sixteen commits, from `a682a1d` to `d608a29` (24 and 25 October 2026). They took the library from 1.5.40 to 1.5.42 and added a working runtime for Bedrock block traits, presets, stricter block states and the CustomiesShowcase example plugin. They also added the first GitHub Pages documentation site. The [changelog wiki overview](wiki.html) lists all releases. The next release is [1.6.0](wiki-1-6.html).

## Release line at a glance

| Commit | Date | Library | What it did |
| --- | --- | --- | --- |
| `a682a1d` | 2026-10-24 | 1.5.40 | Added the block trait runtime (`TraitBlock`), presets and permutation/state fixes, with tests in `tests/run.php` |
| `9915ddd` | 2026-10-24 | 1.5.40 | Multi-block placement checks that the block implements `BlockStates` |
| `8c576f9` | 2026-10-24 | 1.5.40 | Corner updates for `minecraft:corner_and_cardinal_direction` go through the `BlockStates` interface |
| `eb32588` | 2026-10-24 | 1.5.40 | Added the CustomiesShowcase plugin (Showcase 1.0.0) and its original resource pack |
| `5c1a73f` | 2026-10-24 | 1.5.41 | Selection-box origin and size are now sent as float NBT (Showcase 1.0.1) |
| `73dd0be` | 2026-10-24 | 1.5.41 | Showcase 1.0.2: descriptive lore on every specimen |
| `ca60de2` | 2026-10-24 | 1.5.42 | Showcase 1.1.0: combined specimens, corner-stair models and vertical halves |
| `6f5683e` | 2026-10-24 | 1.5.42 | Showcase 1.2.0: multi-block structures, miniatures, animated gear |
| `b3ada1a` | 2026-10-24 | 1.5.42 | Showcase 1.3.0: six footprint structures of 9 to 32 cells |
| `1143c52` | 2026-10-25 | 1.5.42 | Showcase 1.4.0: houses and large prefabs (64 to 96 cells) |
| `ac0ad2f` … `d608a29` | 2026-10-25 | 1.5.42 | GitHub Pages site: guide, wiki articles, component reference, local tools |

The library targeted `api: 5.49.0` throughout. [`docs/traits-and-presets.md`](https://github.com/HydroGames-dev/Customies-lotl/blob/d608a29337d4f97e785384fb3a1d44c55f215606/docs/traits-and-presets.md) at `d608a29` says it was validated against Axolotl with the locked `bedrock-protocol 63.0.1+bedrock-1.26.50` (protocol 2193). The CHANGELOG on `feat/ai-made` starts at 1.6.0, so it does not list these commits.

## What changed and why

### Block trait runtime (a682a1d)

**Problem.** The trait classes (`PlacementDirectionTrait`, `PlacementPositionTrait`, `ConnectionTrait`, `MultiBlockTrait`) only described NBT. Plugins still had to do several jobs themselves:

- register the trait-owned states
- set them on placement
- refresh them when a neighbor changed
- encode them in PocketMine's runtime state ID
- clone them safely
- save them to disk

Several smaller bugs made this harder:

- `Permutations::getCartesianProduct()` stopped iterating when a state value was `false`, because `next()` returns `false` both for "end of array" and for a `false` element. A Boolean state therefore lost permutations.
- `toMeta()`/`fromMeta()` built the whole Cartesian product just to find one index.
- `CollisionBoxComponent`/`BlockPermutation` allowed only one component per permutation.
- `BlockComponentsTrait::$components` and `ItemComponentsTrait::$components` were uninitialized typed properties, so reading them on a new object failed.
- Registering the same identifier twice was silently accepted.

**Change.**

- New `customiesdevs\customies\block\TraitBlock`, a `Block` subclass that implements `BlockTraits`, `BlockPermutations` and `BlockComponents`. It initializes traits, encodes every state in the runtime state ID, applies traits on placement, refreshes them on neighbor updates, deep-clones states and traits, and reports multi-block parts for breaking.
- The trait classes gained real behavior:
  - every trait clones its own `BlockState` objects
  - `ConnectionTrait` now computes its four states on placement and update (before, the plugin had to call `refresh()` itself)
  - `MultiBlockTrait` places the extra parts and follows the cardinal direction
  - `PlacementDirectionTrait` computes corner shapes, uses pitch for `up`/`down` facing, and rotates the offset counterclockwise (it was clockwise, `$index + $offset`)
  - `PlacementPositionTrait` uses the clicked face for the vertical half, as vanilla slabs do (it used only `clickY >= 0.5`)
  - duplicate enabled states are rejected
- `BlockTraitContext` gained an optional eighth argument, the block being placed.
- New presets: `BlockPresets` (`cardinal`, `facing`, `placementPosition`, `connections`, `multiBlock`) and `ItemPresets::basic()`.
- New `MovableComponent` (`minecraft:movable`), added automatically to multi-blocks.
- `BlockState` validates its values. `BlockStatesTrait` rejects duplicate states and gains generic `getCurrentStates()`, `serializeState()` and `deserializeState()`.
- `Permutations::toMeta()`/`fromMeta()` use mixed-radix arithmetic. `getCartesianProduct()` is rewritten without `next()`.
- `BlockPermutation` accepts additional components.
- `BlockPalette::insertStates()` inserts all states of a block in one sort instead of one sort per state.
- `CustomiesBlockFactory::registerBlock()` and `CustomiesItemFactory::registerItem()`/`registerBlockItem()` reject duplicate identifiers.
- The stateless deserializer returns `clone $block` instead of the shared prototype.
- `vanilla_block_data.block_id` is written once for the new entry instead of rewriting every entry on each registration.
- `CustomiesListener` merges its experiments into the packet's experiments instead of replacing them. The palette cache is rebuilt when the number of custom blocks changes.
- `ProjectileComponent::__construct()` no longer has a default before a required parameter (`float $minimumCriticalPower, string $projectileEntity`).

### Multi-block and corner fixes (9915ddd, 8c576f9)

`MultiBlockTrait::applyPlacement()` and the corner update in `PlacementDirectionTrait::update()` used to assume the context block had states. `9915ddd` makes multi-block placement throw `LogicException("Multi-block placement requires a block implementing BlockStates")` and requires the `minecraft:multi_block_part` state. It also keeps part 0 on the origin block. `8c576f9` makes corner detection accept any neighbor that implements `BlockStates` (before, it required `BlockTraits` plus a `getState()` method), and it requires the same interface on the block itself. It also accepts only `north`/`east`/`south`/`west` as neighbor directions. The corner calculation runs without a player, for example from `onNearbyBlockChange()`.

A third library change came with the Showcase stairs. `ca60de2` (library 1.5.42) stopped writing `minecraft:cardinal_direction = 1` in `enabled_states` for a corner-and-cardinal trait. Only `minecraft:corner_and_cardinal_direction` is enabled now, which matches the native trait definition. Both commits added cases to `tests/run.php`: `'invalid context must explain the required interface'`, `'placing extra parts must preserve origin index'`, `'corner update without a player'` and `'non-state neighbors must be ignored'`.

### Selection boxes as floats (5c1a73f)

**Problem.** `SelectionBoxComponent::getValue()` returned the `Vector3` coordinates as they were stored. Integer pixel vectors such as `new Vector3(-8, 0, -8)` were therefore encoded as `IntTag` lists. Canonical data-driven block definitions use `FloatTag` lists for `origin` and `size`. The Showcase slab and bench could not be targeted correctly ("Fix slab and bench targeting" in the commit message).

**Change.** All six coordinates are cast with `(float)`. The library version became 1.5.41. See the worked example [below](#selection-box-float-fix).

### CustomiesShowcase (eb32588 … 1143c52)

`examples/CustomiesShowcase` is a separate PocketMine plugin (`customiesdevs\showcase`) with an original resource pack. At `d608a29` it is version 1.4.0 and registers 73 blocks and 66 items (139 specimens). Its `ComponentCatalog` has a fixture for every one of the 33 block and 42 item component classes. Details are in [CustomiesShowcase](#customiesshowcase).

### Documentation site (ac0ad2f … d608a29)

`website/build.py` generates a static, searchable site from the repository's Markdown, the Showcase sources and an exported API reference. The `pages.yml` workflow builds and deploys it to GitHub Pages. Details are in [Documentation site](#documentation-site).

## How it works

### Construction order

PocketMine computes a block's state layout inside `Block::__construct()` by calling `describeBlockOnlyState()`. Traits and states must therefore exist before `parent::__construct()` runs. `TraitBlock::describeBlockOnlyState()` calls `initializeTraits()` first, so a trait added before the parent constructor is always included:

```php
protected function describeBlockOnlyState(RuntimeDataDescriber $w): void {
	$this->initializeTraits();
	foreach($this->getStates() as $state){
		$values = $state->getValues();
		$index = array_search($state->getCurrentValue(), $values, true);
		if(count($values) > 1){ $w->boundedIntAuto(0, count($values) - 1, $index); }
		$state->setCurrentValue($values[$index]);
	}
}
```

Each state is stored as an index into its value list using `boundedIntAuto()`, so a state with three values uses two bits, not a fixed width. Single-value states take no bits. After initialization, `addTrait()` throws `LogicException("Traits are frozen after initialization")`.

`initializeTraits()` does the following, once:

1. It requires the block to implement `BlockPermutations`.
2. If a `minecraft:multi_block` trait is present:
   - It adds `MovableComponent` (`immovable`) unless one exists. The movement type must be `immovable` or `popped`.
   - It rejects permutations that contain `minecraft:movable`, `minecraft:placement_filter`, `minecraft:replaceable` or `minecraft:random_offset`.
   - It rejects any other trait except a cardinal-only `PlacementDirectionTrait`.
3. It adds every trait's `BlockState` objects to the block's state list (`addState()`). A name that already exists throws `InvalidArgumentException("Trait state '…' conflicts with an existing block state.")`.

The trait and the block share the same `BlockState` objects. Changing a trait state changes the block state, and the reverse. `TraitBlock::__clone()` clones every state and trait, then rebinds the cloned trait states into the cloned block so the two never share mutable state.

### Registration to client

`CustomiesBlockFactory::registerBlock()` at `d608a29` does the following:

1. Rejects a duplicate identifier and calls the factory closure.
2. Calls `initializeTraits()` and registers the block with `RuntimeBlockStateRegistry` and as a block item.
3. Builds the block definition NBT:
   - `components` holds every component's value converted with `NBT::getTagType()`. A failure throws `RuntimeException("Failed to get tag type for component: …")`.
   - `traits` is a `ListTag` of `BlockTrait::toNBT()`.
   - `menu_category` comes from the `CreativeInventoryInfo`.
   - `permutations` holds `BlockPermutation::toArray()` per permutation.
   - `properties` holds each state's `{enum, name}`, in reverse order.
   - `minecraft:on_player_placing`, `blockTags` and `molangVersion: 13` are also set.
4. Builds one palette entry per state combination from `Permutations::getCartesianProduct()` and inserts them with `BlockPalette::insertStates()`. That method:
   - re-sorts the runtime `BlockStateDictionary` by FNV-1 64-bit name hash (`hash('fnv164', …)`), keeping the order of states inside a block
   - replaces the dictionary's lookup tables through reflection
   - resets `idMetaToStateIdLookupCache`
5. Maps the serializer/deserializer. By default they call `serializeState()`/`deserializeState()` on a fresh copy of the registered prototype.
6. Appends a `BlockPaletteEntry` whose root carries `vanilla_block_data.block_id = 10000 + index`.

When a player joins, `CustomiesListener::onDataPacketSend()` rewrites the `StartGamePacket`:

- It merges the cached static palette with the custom entries, sorted by FNV-1 64 hash. The merged list is cached until the number of custom blocks changes.
- It merges the Customies experiments (`data_driven_items`, among others) into `levelSettings->experiments`.

`ResourcePackStackPacket` gets the same experiment merge. The client then receives:

- the block definitions (components, traits, permutations, properties) in the StartGame block palette
- the state dictionary order, which must match the server's runtime IDs

### Placement, updates and breaking

- `TraitBlock::place()` calls `applyTraitPlacement()`, which builds a `BlockTraitContext` and calls `applyPlacement()` on every trait in insertion order. A `RuntimeException` from a trait (for example an obstructed multi-block) makes `place()` return `false`. Otherwise `Block::place()` runs.
- `PlacementDirectionTrait::applyPlacement()` takes the player's horizontal facing and pitch. Cardinal values rotate counterclockwise by `y_rotation_offset` (`($index - $offset) & 3` over `south, west, north, east`). Facing uses `down`/`up` when `abs(pitch) >= 45` (`down` for positive pitch). The sixteen-way rotation uses `round(yaw / 22.5)`, minus 4 per 90 degrees of offset. Without a player, only the corner update runs.
- `PlacementPositionTrait` sets `minecraft:block_face` from the clicked face. It sets `minecraft:vertical_half` to `top` when the face is `DOWN`, or when the face is not `UP` and the click Y is above 0.5.
- `ConnectionTrait` reads the four horizontal neighbors through the transaction (`$tx->fetchBlock()`). By default it connects when the neighbor `isSolid()`, or it calls the resolver closure.
- `MultiBlockTrait` sets part 0 on the placed block. It clones the block for parts 1 to n-1 and adds each clone at `getOffsetForPart()` in the same transaction. If a target cannot be replaced it throws `RuntimeException("Multi-block placement is obstructed")`, so nothing is placed.
- `TraitBlock::onNearbyBlockChange()` calls `updateTraitState()` with a transaction on the block's world, and writes the block back only if its state ID changed. Connections and corners refresh this way.
- `TraitBlock::getAffectedBlocks()` returns every part that has the same type, the expected part index and the same cardinal direction. PocketMine breaks all of them together, so one drop is produced.

### Saving and loading

`BlockStatesTrait::serializeState()` writes each state with `writeBool`, `writeInt` or `writeString`, depending on the PHP type of its current value. `deserializeState()` reads with the type of the first allowed value and validates it through `setCurrentValue()`. A value that is not allowed throws `InvalidArgumentException("Invalid value '…' for state '…'. Allowed values: …")`. The rotation helper traits (`BlockFaceRotationTrait`, `CardinalDirectionRotationTrait`, `FacingDirectionRotationTrait`, `LogRotationTrait`) now derive `getCurrentStates()` from their own `serializeState()`. Their values therefore match what is saved.

## API reference

Signatures below are copied from `d608a29`. All of them are unchanged on `feat/ai-made` except where noted. [Source tree at d608a29](https://github.com/HydroGames-dev/Customies-lotl/tree/d608a29337d4f97e785384fb3a1d44c55f215606/src/block).

### TraitBlock

[`src/block/TraitBlock.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/d608a29337d4f97e785384fb3a1d44c55f215606/src/block/TraitBlock.php)

```php
class TraitBlock extends Block implements BlockTraits, BlockPermutations, \customiesdevs\customies\block\component\BlockComponents
```

| Member | Behavior |
| --- | --- |
| `public function __clone()` | Clones every `BlockState` and `BlockTrait`, then rebinds trait states into the block's state map |
| `protected function describeBlockOnlyState(RuntimeDataDescriber $w): void` | Initializes traits, then writes each state index with `boundedIntAuto(0, count - 1)` |
| `public function place(BlockTransaction $tx, Item $item, Block $blockReplace, Block $blockClicked, int $face, Vector3 $clickVector, ?Player $player = null): bool` | Applies traits. Returns `false` if a trait threw `RuntimeException` |
| `public function getAffectedBlocks(): array` | For `minecraft:multi_block`: every intact part with the same type, part index and cardinal direction. Otherwise the parent result |
| `public function onNearbyBlockChange(): void` | Calls `updateTraitState()` and `World::setBlock()` when the state ID changed |

### BlockTrait, BlockTraits, BlockTraitsTrait

[`src/block/traits/`](https://github.com/HydroGames-dev/Customies-lotl/tree/d608a29337d4f97e785384fb3a1d44c55f215606/src/block/traits)

```php
interface BlockTrait {
	public function getName(): string;
	public function getStates(): array;
	public function toNBT(): CompoundTag;
	public function applyPlacement(BlockTraitContext $context): void;
	public function update(BlockTraitContext $context): void;
}
interface BlockTraits {
	public function getTraits(): array;
	public function addTrait(BlockTrait $trait): void;
	public function hasTrait(string $name): bool;
	public function getTrait(string $name): ?BlockTrait;
	public function initializeTraits(): void;
	public function applyTraitPlacement(BlockTransaction $tx, Item $item, Block $blockReplace, Block $blockClicked, int $face, Vector3 $clickVector, ?Player $player): bool;
	public function updateTraitState(): void;
	public function serializeTraitState(BlockStateWriter $out): void;
	public function deserializeTraitState(BlockStateReader $in): void;
}
```

| `BlockTraitsTrait` method | Exceptions and behavior |
| --- | --- |
| `addTrait()` | `LogicException` after initialization. `InvalidArgumentException("Trait '…' is already registered.")` on a duplicate name |
| `initializeTraits()` | Idempotent. `LogicException("Trait blocks must implement BlockPermutations")`. Multi-block checks throw `InvalidArgumentException` with `"Multi-block movement must be immovable or popped"`, `"Multi-block permutation cannot contain …"` or `"Multi-block only supports cardinal placement direction"` |
| `applyTraitPlacement()` | Builds a context with `$this` as the block. Always returns `true`. Exceptions from traits propagate |
| `updateTraitState()` | Context: `new BlockTransaction($this->getPosition()->getWorld())`, the block as replace/clicked/block, face 0, zero click, no player |
| `serializeTraitState()` / `deserializeTraitState()` | Write or read only trait-owned states, by value type |

### BlockTraitContext

```php
final class BlockTraitContext {
	public function __construct(
		private readonly BlockTransaction $transaction,
		private readonly Item $item,
		private readonly Block $blockReplace,
		private readonly Block $blockClicked,
		private readonly int $face,
		private readonly Vector3 $clickVector,
		private readonly ?Player $player,
		private readonly ?Block $block = null
	) {}
	public function getBlock(): Block { return $this->block ?? $this->blockReplace; }
}
```

The getters are `getTransaction()`, `getItem()`, `getBlockReplace()`, `getBlockClicked()`, `getFace()`, `getClickVector()` and `getPlayer()`. The eighth argument, `$block`, was added in `a682a1d` so that traits can see the block being placed instead of the block being replaced.

### PlacementDirectionTrait

Trait name `minecraft:placement_direction`.

| Constant | Value | Values of the state |
| --- | --- | --- |
| `CARDINAL_DIRECTION` | `minecraft:cardinal_direction` | `south`, `west`, `north`, `east` |
| `FACING_DIRECTION` | `minecraft:facing_direction` | `down`, `up`, `south`, `north`, `west`, `east` |
| `SIXTEEN_WAY_ROTATION` | `minecraft:sixteen_way_rotation` | `0` to `15` |
| `CORNER_AND_CARDINAL_DIRECTION` | `minecraft:corner_and_cardinal_direction` | enables the cardinal state plus private `minecraft:corner`: `none`, `inner_left`, `inner_right`, `outer_left`, `outer_right` |

```php
public function __construct(array $enabledStates, int $yRotationOffset = 0, array $blocksToCornerWith = [])
public static function cardinal(int $yRotationOffset = 0): self
public static function facing(int $yRotationOffset = 0): self
public static function sixteenWay(int $yRotationOffset = 0): self
public static function cornerAndCardinal(array $blocksToCornerWith = [], int $yRotationOffset = 0): self
public static function create(array $enabledStates, int $yRotationOffset = 0, array $blocksToCornerWith = []): self
```

The constructor throws `InvalidArgumentException` in these cases:

- a duplicate enabled state (`"Duplicate enabled state"`)
- an empty list
- an unknown state
- corner combined with another state
- `blocks_to_corner_with` without corner
- an offset that is not a multiple of 90

`toNBT()` writes:

- `enabled_states` as four bytes
- `y_rotation_offset` as a float
- `blocks_to_corner_with` as a string list

Corner shape (`update()`):

1. The trait looks at two neighbors: the one on the side the cardinal direction points to, and the one on the opposite side.
2. Only neighbors of the same block type that implement `BlockStates` and have the same `minecraft:vertical_half` are considered.
3. A perpendicular neighbor on the first side gives `outer_left` or `outer_right`. On the opposite side it gives `inner_left` or `inner_right`. The side is `left` when the neighbor's direction is the next one counterclockwise.
4. A guard neighbor that already continues the same direction cancels the corner.

`blocks_to_corner_with` is only sent to the client. The server compares the block type only. Since `ca60de2`, a corner trait writes `minecraft:cardinal_direction = 0` and `minecraft:corner_and_cardinal_direction = 1` in `enabled_states`.

### PlacementPositionTrait

Trait name `minecraft:placement_position`. Constants `BLOCK_FACE = "minecraft:block_face"` (`down`, `up`, `south`, `north`, `west`, `east`) and `VERTICAL_HALF = "minecraft:vertical_half"` (`bottom`, `top`).

```php
public function __construct(array $enabledStates)
public static function blockFace(): self
public static function verticalHalf(): self
public static function both(): self
public static function create(array $enabledStates): self
```

### ConnectionTrait

Trait name `minecraft:connection`. Constants `CARDINAL_CONNECTIONS = "minecraft:cardinal_connections"` (the enabled-state selector in `toNBT()`), and the four Boolean states `NORTH`, `SOUTH`, `WEST` and `EAST` (`minecraft:connection_north` etc.).

```php
public function __construct(bool $cardinalConnections = true, ?Closure $connectionResolver = null)
public static function cardinal(?Closure $connectionResolver = null): self
public function refresh(Block $self, ?Block $north, ?Block $south, ?Block $west, ?Block $east): void
```

The resolver signature is `Closure(Block $self, Block $neighbor, int $face): bool`. A `null` neighbor never connects. `false` for `$cardinalConnections` throws `InvalidArgumentException`.

### MultiBlockTrait

Trait name `minecraft:multi_block`. Constant `PART = "minecraft:multi_block_part"`, an int state `0` to `parts - 1`.

```php
public function __construct(private readonly string $direction, private readonly int $parts)
public static function create(string $direction, int $parts): self
public static function vertical(int $parts = 2): self   // "up"
public static function down(int $parts = 2): self
public static function north(int $parts = 2): self
public static function south(int $parts = 2): self
public static function west(int $parts = 2): self
public static function east(int $parts = 2): self
public function getDirection(): string
public function getParts(): int
public function getOffsetForPart(int $part, ?string $cardinalDirection = null): Vector3
```

`parts` must be 2 to 4. `getOffsetForPart()` throws `InvalidArgumentException` for a part outside the range. For a horizontal trait, a given cardinal direction replaces the configured direction, so a bench that faces east extends east. `toNBT()` writes `enabled_states` (`minecraft:multi_block_part`), `direction` and `parts`.

### BlockState, BlockStates, BlockStatesTrait

[`src/block/states/BlockState.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/d608a29337d4f97e785384fb3a1d44c55f215606/src/block/states/BlockState.php)

```php
public function __construct(protected readonly string $name, protected readonly array $values)
public static function range(string $name, int $min, int $max): self
public static function bool(string $name): self
public function setCurrentValue(mixed $value): self
public function getCurrentValue(): mixed
public function getValues(): array
public function getName(): string
public function getValue(): array   // ["enum" => values, "name" => name], for the properties list
```

The constructor throws `InvalidArgumentException` in two cases:

- an empty name, an empty value list or a non-list array (`"States require a name and a non-empty list of values"`)
- values that are not all one scalar type (`bool`, `int` or `string`) or are not unique (`"State values must have one scalar type and be unique"`)

The current value starts at the first value.

```php
interface BlockStates {
	public function addState(BlockState $trait): void;
	public function hasState(string $name): bool;
	public function getState(string $name): ?BlockState;
	public function getStates(): array;
	public function getCurrentStates(): array;
	public function serializeState(BlockStateWriter $blockStateOut): void;
	public function deserializeState(BlockStateReader $blockStateIn): void;
}
```

`BlockStatesTrait::addState()` throws `InvalidArgumentException("Duplicate block state: …")`. At `d608a29`, `serializeState()`/`deserializeState()` use the array key as the state name. 1.6.0 changed both to `$state->getName()` so numeric PHP keys cannot leak in (see [1.6](wiki-1-6.html)).

### BlockPermutation and Permutations

```php
public function __construct(private readonly string $condition, private readonly BlockComponent $components, private readonly array $additionalComponents = [])
public function toArray(): array   // ["condition" => …, "components" => [name => value, …]]
public static function fromMeta(BlockPermutations $block, int $meta): array
public static function toMeta(BlockPermutations $block): int
public static function getStateBitmask(BlockPermutations $block): int
public static function getCartesianProduct(array $arrays): array
```

- Each element of `$additionalComponents` must implement `BlockComponent`, or `InvalidArgumentException` is thrown. When two components have the same name, the later one replaces the earlier one.
- `toMeta()` computes `meta = meta * count(values) + index` over the states in order. It throws `Exception("Invalid value for state …")`.
- `fromMeta()` reverses it and throws `Exception("Negative block meta")` or `Exception("Block meta exceeds state range")`.
- `getStateBitmask()` returns the product of value counts minus one.
- `getCartesianProduct([[true, false], [false, true]])` returns `[[true,false],[true,true],[false,false],[false,true]]`, which is a regression case in `tests/run.php`.

### BlockPresets, ItemPresets, MovableComponent

[`src/block/preset/BlockPresets.php`](https://github.com/HydroGames-dev/Customies-lotl/blob/d608a29337d4f97e785384fb3a1d44c55f215606/src/block/preset/BlockPresets.php). Call presets in your constructor **before** `parent::__construct()`.

| Signature | Adds |
| --- | --- |
| `public static function cardinal(TraitBlock $block, int $offset = 0): void` | `PlacementDirectionTrait::cardinal($offset)` and four `TransformationComponent` permutations: north 0, west 90, south 180, east 270 degrees on Y |
| `public static function facing(TraitBlock $block, int $offset = 0): void` | `PlacementDirectionTrait::facing($offset)` and six permutations: north/west/south/east as above, `up` = X 90, `down` = X 270 |
| `public static function placementPosition(TraitBlock $block): void` | `PlacementPositionTrait::both()` |
| `public static function connections(TraitBlock $block, ?\Closure $resolver = null): void` | `ConnectionTrait::cardinal($resolver)` |
| `public static function multiBlock(TraitBlock $block, string $direction = 'up', int $parts = 2): void` | `MultiBlockTrait::create($direction, $parts)` |

1.8.0 added `BlockPresets::slab()` ([1.8](wiki-1-8.html)). `$offset` is passed to the trait. The permutations stay the same, so the rotation offset changes which state value is chosen, not the model angle for each value.

```php
// src/item/preset/ItemPresets.php
public static function basic(ItemComponents $item, string $texture, string $name, int $stackSize = 64): void
// src/block/component/MovableComponent.php
public function __construct(private readonly string $movementType = 'immovable')
```

`ItemPresets::basic()` adds `IconComponent`, `DisplayNameComponent` and `MaxStackSizeComponent`. The server stack limit still needs `getMaxStackSize()` in your `Item` subclass. `MovableComponent` accepts `immovable`, `popped`, `push_pull` or `push`, and throws `InvalidArgumentException('Invalid movement_type')` otherwise. Its value is `['movement_type' => …]`.

### Factory, palette and listener changes

| Method | Change |
| --- | --- |
| `CustomiesBlockFactory::registerBlock(Closure $blockFunc, string $identifier, CreativeInventoryInfo $creativeInfo = new CreativeInventoryInfo(CreativeInventoryInfo::CATEGORY_CONSTRUCTION), ?Closure $serializer = null, ?Closure $deserializer = null): void` | `InvalidArgumentException("Block already registered: …")`. Calls `initializeTraits()`. Batched palette insertion. Stateless deserializer returns a clone |
| `CustomiesItemFactory::registerItem()` / `registerBlockItem(string $identifier, Block $block): void` | `InvalidArgumentException("Item already registered: …")` |
| `BlockPalette::insertStates(array $states): void` | New. `@param array<array{CompoundTag, int}>`. Throws `RuntimeException("Block states require name and states tags")`. `insertState()` delegates to it |

### SelectionBoxComponent (5c1a73f)

`getValue()` returns `enabled`, `origin` and `size`, with every coordinate cast to `float`. The constructor was not changed.

## CustomiesShowcase

[`examples/CustomiesShowcase`](https://github.com/HydroGames-dev/Customies-lotl/tree/d608a29337d4f97e785384fb3a1d44c55f215606/examples/CustomiesShowcase) is an optional plugin for testing and learning. It is not needed to use the library.

### Structure

| Path | Purpose |
| --- | --- |
| `plugin.yml` | `CustomiesShowcase` 1.4.0, `api: 5.49.0`, `load: POSTWORLD`, `depend: [Customies-Axolotl]`. Command `/cshow <list\|give\|kit\|inspect\|debug>` with permission `customiesshowcase.command` (default `op`) |
| `src/ShowcasePlugin.php` | Registers every specimen in `onEnable()` and handles `/cshow`. Release 1.9.1 later moved registration to `onLoad()` ([1.9.1](wiki-1-9-1.html)) |
| `src/ShowcaseBlock.php` | One `TraitBlock` subclass for all blocks. The specimen name chooses traits, states and permutations. `PLAYABLE` lists the 40 playable blocks |
| `src/ShowcaseItem.php`, `Prism*.php`, `FrostBlade.php`, `MoonMochi.php`, `EnergizedRation.php` | Item specimens (armor, food, tools, weapons) |
| `src/ComponentCatalog.php` | One fixture per component class. `ShowcasePlugin` registers one `showcase:lab_block_*` block per block component (33) and one `showcase:lab_item_*` item per item component (42) |
| `src/ExpansionBlocks.php`, `resources/expansion_blocks.json` | Data for 22 expansion blocks: multi-block machines, miniatures, structures |
| `src/StructureLayout.php` | Server-managed footprints larger than four cells |
| `src/StairShapes.php` | One shape table for server collision and client collision permutations |
| `src/SpecimenDescriptions.php`, `src/DebugMessages.php` | Lore text and bounded `/cshow inspect` output |
| `resource_pack/` | Original textures (Pillow), geometry, attachables, animations and Ogg audio (409 files) |
| `tests/` | `verify.php` (which includes `lore.php`, `breaking.php`, `combined.php`, `expansion.php`, `asset_refs.php`), `guide.php`, `verify_assets.py` |
| `tools/` | `build.py`, `build.php`, `generate_assets.py`, `generate_gear.py`, `generate_buildings.py`, `benchmark.php` |

### Specimens by release

These are taken from `VALIDATION.md` at `d608a29`:

| Showcase | Commit | Specimens | Added |
| --- | --- | --- | --- |
| 1.0.0 | `eb32588` | 98 | 46 blocks and 52 items: the component laboratory and 13 playable blocks (`prism_lamp`, `machine`, `orienter`, `face_marker`, `slab`, `cable`, `corner_stairs`, `totem`, `bench`, `rotor`, `phase_block`, `ice_tile`, `glow_flower`) |
| 1.0.1 | `5c1a73f` | 98 | Float selection boxes. Slab halves and both bench parts are targetable and breakable |
| 1.0.2 | `73dd0be` | 98 | Descriptive lore for every specimen |
| 1.1.0 | `ca60de2` | 108 | Combined specimens (`signal_lamp`, `lumen_cable`, `phase_gate`, `spring_pad`, `prism_workbench`), corrected corner-stair models, vertical halves for stairs |
| 1.2.0 | `6f5683e` | 125 | Multi-block machines (`sky_obelisk`, `crystal_reactor`, `suspended_chandelier`, `holo_bench`, `prism_bridge`, `prism_telescope`), miniatures, `runic_pedestal`, animated gear |
| 1.3.0 | `b3ada1a` | 136 | Six footprint structures of 9, 12, 26, 15, 16 and 32 cells, powered abilities |
| 1.4.0 | `1143c52` | 139 | `prism_cottage` and `market_hall` (96 cells), `grand_gateway` (64 cells), banked part states |

### Corner stairs

`corner_stairs` combines two traits. `PlacementPositionTrait::verticalHalf()` is added first, so the half is known before the corner is calculated and top and bottom stairs never join:

```php
case 'corner_stairs':
	// Set the half before corner calculation so top/bottom neighbors never join.
	$this->addTrait(PlacementPositionTrait::verticalHalf());
	$this->addTrait(PlacementDirectionTrait::cornerAndCardinal());
	foreach(['north'=>0,'west'=>90,'south'=>180,'east'=>270] as $face=>$angle){
		$this->addPermutation(new BlockPermutation("q.block_state('minecraft:cardinal_direction') == '$face'",new B\TransformationComponent(new Vector3(0,$angle,0))));
	}
	foreach(['bottom','top'] as $half){
		foreach(StairShapes::SHAPES as $shape){
			// geometry.showcase.stairs_{$shape}_{$half} plus matching collision boxes
		}
	}
```

`StairShapes::boxes(string $shape, string $half = 'bottom', string $direction = 'north'): array` returns block-local `AxisAlignedBB`s:

- one half slab
- plus the quarter blocks for the shape (two for `none`, one for `outer_*`, three for `inner_*`)
- rotated by quarter turns for the direction

The same table builds the server `getCollisionBoxes()` and the client collision permutation for each of the 10 shape/half models. `ShowcaseBlock::deserializeState()` reads stairs saved before vertical halves existed. A missing `minecraft:vertical_half` (the reader's "is missing" error) becomes `bottom`. Other errors are rethrown.

The stair models were changed again in Showcase 1.4.2 ([1.8](wiki-1-8.html)) after 1.7 adopted the 26.60 X mirror for collision boxes.

### Structures

`StructureLayout` places footprints that the native `minecraft:multi_block` trait cannot express. That trait has 2 to 4 cells in a line. `StructureLayout` deliberately does not emit a multi-block trait:

- `PART = 'showcase:structure_part'`. For banked layouts it holds the low 16 values, and `BANK = 'showcase:structure_bank'` holds `intdiv(part, 16)`. `part()` combines them as `PART + 16 * BANK`.
- `validate(array $definition)` requires:
  - 2 to 32 cells for a legacy layout, or up to 128 for a banked one, in multiples of 16
  - a cell count that matches `parts` and `segments`
  - the origin `[0,0,0]` first
  - integer offsets between -8 and 8, with no duplicates
- `place()` checks every cell for world bounds and `canBeReplaced()` before adding any part. A blocked cell sends an action-bar message and returns `false`.
- `affected()` returns only cells with the same type, part index and direction, so unrelated blocks in missing cells are kept.
- `offset()` rotates a layout cell by quarter turns: north 0, west 1, south 2, east 3.

### Showcase tools

| Command | Output |
| --- | --- |
| `python examples/CustomiesShowcase/tools/build.py --php php` | Library and Showcase PHARs, `CustomiesShowcase.mcpack`, an install ZIP and `SHA256SUMS` in `examples/CustomiesShowcase/dist` (`--output` changes the directory) |
| `python examples/CustomiesShowcase/tools/generate_assets.py` | Regenerates textures, models, flipbooks and the manifest (Pillow; audio uses ffmpeg) |
| `generate_gear.py`, `generate_buildings.py` | Attachable gear rigs and the house/market/gateway layouts used by `generate_assets.py` |
| `php examples/CustomiesShowcase/tools/benchmark.php /path/to/host` | JSON with median/p95 times for 30 place/toggle/break operations per structure in an in-memory world. The JSON says itself that it is not a capacity test |

## Documentation site

The site was added in `ac0ad2f` and grew until `d608a29`.

| File | Role |
| --- | --- |
| `website/build.py` | `--output` (default `website/dist`) and `--downloads DIR`. Renders `core-guide.md`, `docs/customies-guide.md`, `walkthroughs.md`, `showcase-walkthroughs.md`, 13 `articles/*.md`, component pages from `api-reference.json` + `reference.py`, the Showcase catalog, gallery and downloads |
| `website/check.py` | Static checks of the generated pages, links, scopes and metadata freshness |
| `website/export-api.php` | `php website/export-api.php /path/to/axolotl` writes `api-reference.json` from the real PHP classes |
| `website/tool_pages.py`, `tools-lib.js`, `tools.js`, `tools.test.cjs` | Five local tools: state calculator (`tool-states`), box converter (`tool-boxes`), identifier audit (`tool-identifiers`), component inspector (`tool-components`), plugin starter (`tool-starter`) |
| `website/check-php.php` | Evaluates generated starter code against a host |
| `.github/workflows/pages.yml` | Builds the Showcase bundle, builds and checks the site, runs the JS tests and deploys with `actions/deploy-pages@v4` |

The articles are `accessibility`, `block-permutations`, `block-states`, `block-traits`, `blocks`, `data-guide`, `how-it-works`, `items`, `toolchain`, `tutorial-data`, `tutorial-debugging`, `tutorial-equipment` and `updating-customies`. At `d608a29` the workflow deployed on pushes to `master`, `main` and `feat/block-traits-presets`. Later releases changed the branch list, and `feat/ai-made` publishes the site today. In 1.8.0 the five tools were replaced by the authoring tools ([1.8](wiki-1-8.html)).

## Tools and tests

Every command was run from a checkout of `d608a29`. `HOST` is an Axolotl source checkout with `vendor/`.

| Command | Checks | Result |
| --- | --- | --- |
| `php tests/run.php HOST` | Clone isolation, meta round trip, 16 connection states, Cartesian product with `false`, Bool NBT, multi-block offsets and cardinal override, empty item components, atomic multi-block placement and obstruction, connection refresh, half selection, batched palette insertion, counterclockwise offset, multi-component permutations, 19 states for a 3-part block, corner without player | `All regression checks passed` on Axolotl 5.51.3 and 5.51.4 |
| `php examples/CustomiesShowcase/tests/verify.php HOST` | All 139 specimens register; every state round-trips; lore, breaking, combined, expansion, structure and asset-reference checks | Seven `PASS` lines on both hosts |
| `php examples/CustomiesShowcase/tests/guide.php HOST` | Every PHP block in the guide loads, registers and executes; all 75 components are documented | `PASS` on both hosts |
| `python examples/CustomiesShowcase/tests/verify_assets.py` | 10 stair models against server collision, every geometry/material/icon reference, 17 animations, 13 animated textures | Three `PASS` lines |
| `python examples/CustomiesShowcase/tools/build.py --php php` | Builds the PHARs, mcpack, ZIP and checksums | Built |
| `python website/build.py && python website/check.py` | Site generation and static checks | 114 pages built. `check.py` passed on 115 pages |
| `node website/tools.test.cjs --fixtures out/tool-starters.json` | Tool calculations, valid and invalid inputs. Writes the generated starter plugins as fixtures | `PASS: calculator, conversion/rotation, identifier audit, wrapper inspection and both starter kinds, including invalid inputs.` |
| `php website/check-php.php HOST out/tool-starters.json` | Evaluates both generated starter plugins and the charged-item tutorial against the host | `PASS: both generated plugin classes/register paths and charged-item tutorial, invalid data, clone ownership and saved NBT.` (Axolotl 5.51.4) |

The Showcase verify output on Axolotl 5.51.4 was:

```text
PASS: all 139 specimens have descriptive lore in creative inventory and saved stacks; Prism data appends correctly.
PASS: both slab halves and either bench part in all four directions are targetable and break through World::useBreakOn().
PASS: 40 corner/half/direction cases, legacy stairs, combined-block interactions, spring, crafting, repair, effects, blade and food.
PASS: expansion placement, every-part breaking, directions, bounds/obstructions, grouped toggles, miniatures, offerings, armor, staff, fan and food.
PASS: arbitrary footprints in four directions, every-part breaks, powered abilities, cell consumption, unrelated-block protection and bounded diagnostics.
PASS: hollow house entrance, preserved furniture and banked high-part indices.
PASS: 33 block components, 42 item components, 73 blocks, 66 items; every block state round-trips.
```

## Worked examples

The examples below were run as one standalone script, `php traits.php CUSTOMIES_CHECKOUT HOST`. The script loads the host's Composer autoloader and the Customies `src/` directory from a checkout. It prints with a small helper:

```php
function show(string $label, mixed $value): void { echo str_pad($label, 34), ' ', is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_SLASHES), PHP_EOL; }
```

It ran at `d608a29` and at `feat/ai-made` on Axolotl 5.51.3, with identical output.

### A rotating block with a preset

The `Lamp` class is the example from `docs/traits-and-presets.md`:

```php
use customiesdevs\customies\block\TraitBlock;
use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\block\BlockPalette;
use customiesdevs\customies\block\preset\BlockPresets;
use customiesdevs\customies\block\permutations\Permutations;
use pocketmine\block\{BlockIdentifier, BlockTypeIds, BlockTypeInfo, BlockBreakInfo};

final class Lamp extends TraitBlock {
	public function __construct(int $typeId) {
		BlockPresets::cardinal($this, 180);
		parent::__construct(new BlockIdentifier($typeId), "Lamp",
			new BlockTypeInfo(BlockBreakInfo::instant()));
	}
}
$lampId = BlockTypeIds::newId();
CustomiesBlockFactory::getInstance()->registerBlock(static fn() => new Lamp($lampId), 'docs:lamp');
$lamp = CustomiesBlockFactory::getInstance()->get('docs:lamp');
foreach($lamp->getStates() as $state){ show('state ' . $state->getName(), $state->getValues()); }
$root = CustomiesBlockFactory::getInstance()->getBlockPaletteEntries()[0]->getStates()->getRoot();
show('network traits[0]', (string) $root->getListTag('traits')->get(0));
show('network permutations', count($root->getListTag('permutations')));
show('permutation[1] condition', $root->getListTag('permutations')->get(1)->getString('condition'));
show('custom palette states', count(BlockPalette::getInstance()->getCustomStates()));
$lamp->getState('minecraft:cardinal_direction')->setCurrentValue('north');
show('toMeta(north)', Permutations::toMeta($lamp));
show('fromMeta(3)', Permutations::fromMeta($lamp, 3));
```

The type ID is allocated once, outside the closure. The factory closure can then be called again, for example on async workers, and still give the same block type. Output:

```text
state minecraft:cardinal_direction ["south","west","north","east"]
network traits[0]                  TAG_Compound={
  "name" => TAG_String="minecraft:placement_direction"
  "enabled_states" => TAG_Compound={
    "minecraft:cardinal_direction" => TAG_Byte=1
    "minecraft:corner_and_cardinal_direction" => TAG_Byte=0
    "minecraft:facing_direction" => TAG_Byte=0
    "minecraft:sixteen_way_rotation" => TAG_Byte=0
  }
  "y_rotation_offset" => TAG_Float=180
  "blocks_to_corner_with" => TAG_List={
  }
}
network permutations               4
permutation[1] condition           q.block_state('minecraft:cardinal_direction') == 'west'
custom palette states              4
toMeta(north)                      2
fromMeta(3)                        ["east"]
```

Step by step:

1. `BlockPresets::cardinal($this, 180)` adds the trait and four transformation permutations before the parent constructor.
2. Registration writes the trait (offset as a float), four permutations and one `properties` entry, and inserts four palette states.
3. `north` is index 2 of `south, west, north, east`, so its meta is 2. Meta 3 decodes to `east`.

### A three-part multi-block

This follows `tests/run.php`. `MemoryWorld` is a minimal `ChunkManager` that stores blocks in an array:

```php
final class Totem extends TraitBlock {
	public function __construct(int $typeId) {
		BlockPresets::multiBlock($this, 'up', 3);
		parent::__construct(new BlockIdentifier($typeId), 'Totem', new BlockTypeInfo(BlockBreakInfo::instant()));
	}
}
$world = new MemoryWorld();
$tx = new BlockTransaction($world);
$air = VanillaBlocks::AIR();
$totem = new Totem(BlockTypeIds::newId());
show('totem place()', $totem->place($tx, $air->asItem(), $air, $air, 1, Vector3::zero()));
foreach($tx->getBlocks() as [$x, $y, $z, $part]){ show("  part at $x,$y,$z", $part->getState(MultiBlockTrait::PART)->getCurrentValue()); }
show('movable component (auto)', $totem->getComponent('minecraft:movable')->getValue());
$world->blocks['0:1:0'] = VanillaBlocks::STONE();
show('obstructed place()', (new Totem(BlockTypeIds::newId()))->place(new BlockTransaction($world), $air->asItem(), $air, $air, 1, Vector3::zero()));
```

The face argument `1` is `Facing::UP`.

Output:

```text
totem place()                      true
  part at 0,1,0                    1
  part at 0,2,0                    2
  part at 0,0,0                    0
movable component (auto)           {"movement_type":"immovable"}
obstructed place()                 false
```

Parts 1 and 2 are added to the same transaction as the origin. The origin keeps part 0 (`9915ddd`). The `minecraft:movable` component was added by `initializeTraits()`. With stone at `0,1,0`, `MultiBlockTrait` throws "Multi-block placement is obstructed". `TraitBlock::place()` turns that into `false`, and nothing is placed.

### A corner without a player

This follows the `8c576f9` test:

```php
final class Stair extends TraitBlock {
	public function __construct() {
		static $id = null;
		$this->addTrait(PlacementDirectionTrait::cornerAndCardinal());
		parent::__construct(new BlockIdentifier($id ??= BlockTypeIds::newId()), 'Stair', new BlockTypeInfo(BlockBreakInfo::instant()));
	}
}
$stair = new Stair();
$stair->getState(PlacementDirectionTrait::CARDINAL_DIRECTION)->setCurrentValue('north');
$neighbor = clone $stair;
$neighbor->getState(PlacementDirectionTrait::CARDINAL_DIRECTION)->setCurrentValue('west');
$world->blocks = ['0:0:-1' => $neighbor];
$context = new BlockTraitContext(new BlockTransaction($world), $air->asItem(), $air, $air, 1, Vector3::zero(), null, $stair);
$stair->getTrait('minecraft:placement_direction')->applyPlacement($context);
show('corner with west-facing neighbor', $stair->getState('minecraft:corner')->getCurrentValue());
show('corner trait enabled_states', (string) $stair->getTrait('minecraft:placement_direction')->toNBT()->getCompoundTag('enabled_states'));
```

Output:

```text
corner with west-facing neighbor   outer_left
corner trait enabled_states        TAG_Compound={
  "minecraft:cardinal_direction" => TAG_Byte=0
  "minecraft:corner_and_cardinal_direction" => TAG_Byte=1
  "minecraft:facing_direction" => TAG_Byte=0
  "minecraft:sixteen_way_rotation" => TAG_Byte=0
}
```

The stair faces north. The neighbor on its north side (`z = -1`) faces west, the next direction counterclockwise, and no guard neighbor continues the run, so the shape is `outer_left`. No player is involved, so `applyPlacement()` goes straight to `update()`.

### Selection-box float fix

A second script, `selection.php`, encodes the Showcase slab's selection box:

```php
$component = new SelectionBoxComponent(true, new Vector3(-8, 0, -8), new Vector3(16, 8, 16));
$tag = NBT::getTagType($component->getValue());
foreach(['origin', 'size'] as $key){
	$list = $tag->getListTag($key);
	show($key . ' element tag', get_class($list->get(0)));
	show($key . ' values', $list->getAllValues());
}
```

Output at `a682a1d` (Axolotl 5.51.3):

```text
origin element tag                 pocketmine\nbt\tag\IntTag
origin values                      [-8,0,-8]
size element tag                   pocketmine\nbt\tag\IntTag
size values                        [16,8,16]
```

Output at `d608a29`:

```text
origin element tag                 pocketmine\nbt\tag\FloatTag
origin values                      [-8,0,-8]
size element tag                   pocketmine\nbt\tag\FloatTag
size values                        [16,8,16]
```

Only the tag type changes, not the values.

## Upgrade notes

- Move your trait and state setup before `parent::__construct()`. A trait added later throws `LogicException`.
- Allocate the block type ID once (outside the factory closure, or in a static), then register.
- A plugin that implemented `BlockTraits` itself (without `TraitBlock`) must provide the same lifecycle:
  - `initializeTraits()` from `describeBlockOnlyState()`
  - trait placement in `place()`
  - `updateTraitState()` in `onNearbyBlockChange()`
  - deep cloning
- Do not use a rotation helper trait (`CardinalDirectionRotationTrait` and the others) together with a placement-direction trait on the same state name. The state conflict check throws.
- Duplicate `registerBlock()`/`registerItem()` calls now throw. Remove double registrations.
- `new BlockState()` now rejects mixed-type or duplicate values that were accepted before.
- Replace the plugin PHAR and restart so the corrected selection-box NBT (1.5.41) reaches clients.

## Limits and what was not verified

- A Bedrock client was never connected. Rendering, placement prediction, corner models and animations were checked only through server state, emitted NBT and asset references.
- **Known issue in this release line, fixed in 1.6.0.** `BlockPalette` re-sorted the state dictionary but did not clear `BlockTranslator::networkIdCache`. A script warmed the translator cache with all 849 `VanillaBlocks` states, registered one custom block with four Boolean states, and compared the cached network IDs with fresh dictionary lookups. At `d608a29` on Axolotl 5.51.4, 481 of 849 cached vanilla IDs were stale. At 1.6.0 none were. See [1.6](wiki-1-6.html).
- `blocks_to_corner_with` is sent to the client but not evaluated on the server. Sixteen-way geometry must be authored separately. Molang permutation conditions are not evaluated server-side.
- Multi-block integrity after explosions, pistons and external block edits was not tested in a live world.
- These parts of Showcase `VALIDATION.md` were not repeated:
  - packaged-server startups
  - the Windows benchmark sample
  - the in-game claims
- `benchmark.php` ran on a Linux host and produced the documented JSON. Its timings depend on the machine and are not quoted here.
- `generate_assets.py` was not re-run; it needs ffmpeg. Asset validation used the committed files.
- GitHub Pages deployment was not checked. Only the local build and `check.py` ran.
- The tests ran on current hosts (Axolotl 5.51.3 and 5.51.4, protocol 2225). The 26.50 host (protocol 2193) named in the documentation of this period was not available.
