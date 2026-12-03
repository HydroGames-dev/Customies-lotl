<!-- title: Custom entities | description: The feat/entity-support branch adds server-side entity definitions with properties, components, component groups, events and spawn eggs, plus an example plugin with eleven entities. -->
The `feat/entity-support` branch lets a plugin describe a custom entity in PHP the way a behavior pack entity file does: typed properties, components, component groups, events and a spawn egg. Customies runs that definition on the server and sends the property data the resource pack reads. The branch builds on `feat/ai-made` and [1.11.0](wiki-1-11.html), and is listed under 1.12.0 (unreleased) in the changelog.

## Summary

| Commit | Change |
| --- | --- |
| `e54eb26` | `src/entity/`: `EntityDefinition`, `EntityRuntime`, `CustomiesEntity`, `CustomiesLiving`, `CustomiesEntityTrait`, `CustomiesEntityInterface`, `CustomiesEntityListener`, `CustomiesSpawnEgg`, four property classes, 48 component classes and their base interfaces, `EntityEvent`, `EntityFilter` and `CustomiesEntityTriggerEvent`. `CustomiesEntityFactory::registerEntity()` takes a definition. `Customies` registers the listener at startup. Adds `docs/entities.md`, an Entities section on the website, `tests/entities.php`, `tests/entity-server.py` with its probe plugin, and CI steps. |
| `e53e44a`, `15cb8fb` | Adds `BRANCH-CHANGES.md`. Removes `proxy/waterdogpe/build/CustomiesProxy.jar`, a build output committed by accident. |
| `02bd804`, `86a47b1` | Adds the [CustomiesEntities example plugin](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/entity-support/examples/CustomiesEntities) with a generated resource pack and its own tests. `tests/entity-server.py` and `tests/restart-server.py` take `--port`. CI runs the example tests. `docs/entities.md` gains an example link and three server behavior notes. |
| `09b0f30` | Damage sensor triggers skip a hit that the hurt cooldown will cancel; interactions with `swing` broadcast the player's arm swing; `BurnsInDaylightComponent` no longer says rain protects the entity. See [Damage and taps](#damage-and-taps). |
| `ea6647d` | The [1.11.1 fixes](wiki-1-11.html#after-1110-on-featai-made) from `feat/ai-made`: `tools/doctor.php --server`, readable hash collision messages and converter error paths. |
| `91823a3`, `e3d3aa2` | The example's server probe checks the hurt cooldown and the arm swing. `BRANCH-CHANGES.md` records the example and the fixes. |

The host target stays Axolotl API 5.51.0. No existing public signature was removed. `registerEntity()` gained an optional fifth parameter and rejects a few inputs it used to accept; see [Upgrading](#upgrading).

## What changed and why

### Entities had no server-side definition

Before this branch, `CustomiesEntityFactory::registerEntity()` only registered a class with PocketMine's `EntityFactory` and added an entry to the actor identifier list. Everything a behavior pack entity file describes (health, size, variants, timers, reactions to damage and taps) had to be written by hand in each entity class, and there was no common way to switch behavior on and off.

The branch adds `EntityDefinition`, a PHP version of the `minecraft:entity` file. It holds:

- **properties**: typed per-entity values (`int`, `float`, `bool`, `enum`);
- **components**: base components that are always present;
- **component groups**: named sets of components that events add and remove;
- **events**: response trees with filters, group changes, property changes, triggers, sequences and weighted random choices.

`CustomiesEntityTrait` applies the definition to an entity: it keeps the active components, changes the entity's size, health, attributes, flags and saved state to match them, and fires events from timers, sensors, damage and taps.

### Clients could not see entity properties

Resource packs read entity properties with `q.property('<name>')`. The client only knows the properties of a type if the server sends a `SyncActorPropertyPacket` for it at join, and it only knows the values if spawn and update packets carry them. Customies sent none of these. The branch sends the definitions at join, every synced value in `AddActorPacket`, and changed values in `SetActorDataPacket`.

### The actor identifier list entries were incomplete

Custom entries had only `id` and `bid`. Vanilla entries also carry `hasspawnegg`, `rid` and `summonable`. The branch adds them, with a unique `rid` above the highest vanilla one.

### There was no complete example

The [example plugin](#the-example-plugin) registers eleven entities that together use every component class, all four property types (client-synced and server-only), every event feature and every filter helper. A coverage test fails when any of them stops being used, so the example keeps covering the API as it grows.

## How it works

### Registration

A plugin registers in `onEnable()`:

```php
CustomiesEntityFactory::getInstance()->registerEntity(Mossling::class, 'menagerie:mossling', definition: Mossling::definition());
```

`registerEntity()` in [CustomiesEntityFactory.php](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/entity-support/src/entity/CustomiesEntityFactory.php) runs these steps:

1. `RegistrationGuard::assertOpen()` and `validateIdentifier()`: registration must still be open, and the identifier must be lowercase `namespace:name` outside `minecraft:`.
2. Rejects a duplicate identifier, and a class that does not extend `pocketmine\entity\Entity`.
3. If the class implements `CustomiesEntityInterface`: rejects `Human` subclasses (they spawn as players), uses an empty definition when none was passed, rejects Living-only components on a non-`Living` class, and calls `EntityDefinition::freeze()`. A definition passed for a class without the interface is rejected.
4. `freeze()` checks cross references: every group an event adds or removes, every property it sets (direct values are validated against the property), every `self` trigger target and every event a component fires (`EventSourceComponent::getEventNames()`) must exist. Then the definition is locked.
5. If the definition has a spawn egg, registers a `CustomiesSpawnEgg` item named `<entity id>_spawn_egg` through `CustomiesItemFactory`, with its creative inventory entry.
6. Registers the class with `EntityFactory` under the identifier, using the creation closure or a default one, and stores the closure for `createEntity()`.
7. If the definition has client-synced properties, builds that type's `SyncActorPropertyPacket` once.
8. Appends the entry to the cached `AvailableActorIdentifiersPacket`.

### Server start

`Customies::onEnable()` schedules a task that runs once the server has started. It freezes registration, then calls `CustomiesEntityListener::register()`. The listener registers only the hooks some definition needs:

| Hook | Registered when | Priority | What it does |
| --- | --- | --- | --- |
| `DataPacketSendEvent` | a definition has client-synced properties | `HIGHEST` | Inserts every `SyncActorPropertyPacket` right after the `AvailableActorIdentifiersPacket` in the same batch |
| `DataPacketReceiveEvent` | an interaction has `interactText` | `MONITOR` | On `InteractPacket::ACTION_MOUSEOVER`, sends the interact button text |
| `EntityEffectAddEvent` | a definition uses `minecraft:mob_effect_immunity` | `LOW` | Cancels effects the active component lists |

A server with no custom entity definitions registers none of them.

### Creating and loading an entity

`CustomiesEntityTrait::initEntity()` runs for new and saved entities:

1. Looks up the definition by `static::getNetworkTypeId()`, so the class must be registered under the identifier it returns, and creates an `EntityRuntime` for the entity.
2. Treats the entity as new when its NBT has neither a `CustomiesEntity` tag nor a save `identifier` tag.
3. Records a baseline of the state components can change (scale, size, gravity, collision, maximum health, name tag visibility, saving, movement, knockback resistance and attack damage attributes).
4. Loads the saved state (`EntityRuntime::load()`) or starts fresh (`initialize()`: default property values, base components only).
5. Applies the component state, then calls `parent::initEntity()`. Applying first keeps saved health above the default maximum.
6. Installs the runtime hooks (component changes and `CustomiesEntityTriggerEvent`) and starts every active component: timers roll their countdown, ageable and environment sensor counters reset, `ActiveEntityComponent::onAdd()` runs.
7. For a new entity only: sets health to the active `minecraft:health` value and runs `minecraft:entity_spawned`. This happens before the entity is spawned to anyone.
8. Clears the changed-property list, because the spawn packet carries every value.

### Each tick

`entityBaseTick()` calls the parent, then, while the entity is alive, checks components in this order:

1. `minecraft:instant_despawn`: flags the entity for despawn, without drops, and stops.
2. `minecraft:timer`: counts down; at zero it fires its event and, if looping, rolls a new countdown.
3. `minecraft:ageable`: counts up; at `duration` seconds it fires the grow-up event once.
4. `minecraft:environment_sensor`: every `intervalTicks`, fires each trigger whose filter passes. It stops early if an event removed the sensor.
5. `minecraft:burns_in_daylight`: once per second, sets the entity on fire for 8 seconds in daytime when the block column above the head is open and the sky light there is 15, unless it is fire proof or underwater.
6. `ActiveEntityComponent::onTick()` for each active custom component.

Finally, if any client-synced property changed, it sends one `SetActorDataPacket` with only those values to the players who can see the entity. Calls to `setProperty()`, `resetProperty()`, `triggerEvent()` and group changes schedule an update, so the entity ticks even if it was idle.

### Damage and taps

`attack(EntityDamageEvent $source)` applies `minecraft:damage_sensor` before PocketMine's own handling, when the event is not cancelled and `noDamageTicks` is 0 or less (or the cause is `CAUSE_SUICIDE`). The first trigger whose cause and filter match is used:

1. If the multiplier is not 1 or the modifier is not 0, the base damage becomes `max(0, base * multiplier + modifier)`.
2. If the entity is a `Living` inside PocketMine's 10-tick hurt cooldown (`attackTime` above 0) and the last hit's base damage is at least the new base damage, `Living::applyDamageModifiers()` will cancel the hit, so the trigger stops here: no damage rule and no event. (`09b0f30`; before it, such a hit fired the event and then dealt no damage.)
3. `no` cancels the event. `no_but_side_effects_apply` sets the base damage and every modifier to 0, so knockback and other effects still apply.
4. `onDamage` fires on the entity, with the damaging entity as `other`.

`onInteract(Player $player, Vector3 $clickPos)` checks two things:

1. **Ageable feeding.** If `minecraft:ageable` is active and has not fired yet, and the held item matches one of its feed items, one item is used (in survival and adventure) and the age counter moves forward by that fraction of the duration. The tap ends here.
2. **Interactions.** Otherwise the first `Interaction` whose filter passes handles the tap. In survival and adventure, the held item is damaged (`hurtItem`, durable items only), one item is used (`useItem`, or when `transformToItem` is set), and `transformToItem` goes into the hand or the inventory, or is dropped when there is no room. If the interaction has `swing` (the default, as in Bedrock 1.26.0 and later), the player's arm swing is broadcast to the player and its viewers, because the client does not predict interactions that only the server knows. Then the interaction's event fires with the player as `other`.

The item changes happen before the event, so they also happen when a listener cancels the event.

### Events

`triggerEvent($name, $other)` calls `EntityRuntime::trigger()`:

1. An unknown event returns `false`.
2. Nesting deeper than `EntityRuntime::MAX_EVENT_DEPTH` (32) throws a `LogicException`.
3. `CustomiesEntityTriggerEvent` is called. If a listener cancels it, the event does not run and `trigger()` returns `false`. This applies to every event, including ones fired by timers, sensors, damage, taps and other events.
4. The event tree runs. Each node checks its filter, then:
   1. removes groups;
   2. adds groups;
   3. sets properties, in the order given (closure results are converted and clamped);
   4. calls `run()` callbacks;
   5. fires triggers (`self` events recurse; `other` events run on the other entity if it is a custom entity, with this entity as its `other`);
   6. runs each `sequence()` entry whose own filter passes;
   7. picks one `randomize()` entry by weight. A total weight of 0 picks nothing.

### Group changes

`EntityRuntime` keeps the active groups in the order they were added, and a component map built from the base components and the groups:

- Adding a group replaces components with the same name. Adding a group that is already active re-adds all its components, so its timer restarts.
- Removing a group removes every component name the group lists, even when the base components or another group also define it. Nothing falls back.
- After each change the trait re-applies the component state. For a managed component that is no longer present, the value returns to the baseline from `initEntity()`.

"Managed" means the component name appears somewhere in the definition (`EntityDefinition::getManagedComponents()`). Customies leaves state alone for names the definition never uses. A definition without `minecraft:scale`, for example, never touches the entity's scale.

### Network data

| Data | Packet | When |
| --- | --- | --- |
| Property definitions of each type with client-synced properties | `SyncActorPropertyPacket` | At join, right after `AvailableActorIdentifiersPacket` |
| Every client-synced value | `AddActorPacket` (`syncedProperties`) | When the entity spawns for a player |
| Changed client-synced values | `SetActorDataPacket` (empty metadata) | On the entity's next tick |
| Flag dummy components | `FLAGS` / `FLAGS2` metadata | With PocketMine's normal metadata sync |
| Integer dummy components | `VARIANT`, `MARK_VARIANT`, `SKIN_ID` (int), `COLOR`, `COLOR_2` (byte) metadata | With PocketMine's normal metadata sync |
| `minecraft:physics` collision | `HAS_COLLISION` flag | With PocketMine's normal metadata sync |
| Interact button text | `SetActorDataPacket` to the player, `INTERACTIVE_TAG` on the player's own runtime ID | When the looked-at entity's text changes |

The property list in `SyncActorPropertyPacket` is sorted by name, and a property's position in that list is its index in `PropertySyncData`. Ints, bools (0 or 1) and enum indexes go in the int map, floats in the float map. Each definition entry is a compound with `name` and `type` (0 int, 1 float, 2 bool, 3 enum), plus `min` and `max` (int or float tags) or an `enum` list of strings.

A flag component's flag is set while the component is active and cleared when it is not. An integer component's value is sent while it is active, and 0 otherwise.

### Saved data

`saveNBT()` adds this compound to the entity NBT:

```text
CustomiesEntity
  properties        compound: property name => IntTag, FloatTag, ByteTag (bool) or StringTag (enum value)
  component_groups  list of StringTag, in the order the groups were added
```

Server-only properties are saved too. Timer countdowns and the ageable counter are not saved: they start again when the entity loads. `minecraft:transient` turns off saving with the chunk, so the entity is gone after a restart.

When the definition changed between save and load, `load()` follows the game's rules:

- unknown properties are dropped;
- a tag of the wrong type, or an enum value that no longer exists, becomes the default (the default function runs again if there is one);
- numbers are clamped into the current range;
- unknown groups and repeated group names are dropped.

## API reference

All classes are in the `customiesdevs\customies\entity` namespace or below it. Classes marked internal are public for the trait and the factory, and may change.

### CustomiesEntityFactory (changed)

| Signature | Behavior |
| --- | --- |
| `public function registerEntity(string $className, string $identifier, ?Closure $creationFunc = null, string $behaviourId = "", ?EntityDefinition $definition = null): void` | Registers the class, its definition, spawn egg, property packet and identifier list entry. Throws `LogicException` after startup and `InvalidArgumentException` for the cases in [Registration](#registration). New: `$definition`, the class checks and the full identifier list entry. |
| `public function getDefinition(string $identifier): ?EntityDefinition` | New. The registered definition, or `null` for a class registered without one. |
| `public function createEntity(string $identifier, World $world, Vector3 $pos, float $yaw = 0.0, float $pitch = 0.0): Entity` | New. Builds position, motion and rotation NBT and calls the creation closure. Does not spawn the entity; call `spawnToAll()`. Throws `InvalidArgumentException` for an identifier not registered with Customies. Works for classes with or without a definition. |
| `public static function spawnEggIdentifier(string $entityIdentifier): string` | New. Returns `$entityIdentifier . '_spawn_egg'`. |
| `public function getRegisteredIdentifiers(): array` | Unchanged. `list<string>` in registration order. |
| `public function getPropertyPackets(): array` | New, internal. `list<SyncActorPropertyPacket>`. |
| `public function usesInteractText(): bool` | New, internal. True when any interaction has button text. |
| `public function usesEffectImmunity(): bool` | New, internal. True when any definition uses `minecraft:mob_effect_immunity`. |

Identifier list entries now have `bid` (the `$behaviourId`), `hasspawnegg` (1 when the definition has a spawn egg), `id`, `rid` (the highest existing `rid` plus 1) and `summonable` (from the definition, 1 without one).

### EntityDefinition

`final class EntityDefinition`. Every builder method returns `self` and throws `LogicException` once the definition is frozen.

| Signature | Behavior |
| --- | --- |
| `public const EVENT_ENTITY_SPAWNED = 'minecraft:entity_spawned'` | Runs once for a new entity; not when a saved entity loads. |
| `public static function create(): self` | A new, empty definition. |
| `public function addProperty(EntityProperty $property): self` | Throws for a duplicate name or a 33rd property. |
| `public function addComponent(EntityComponent $component): self` | Adds a base component; a second component with the same name replaces the first. Names must be lowercase `namespace:name`. |
| `public function addComponentGroup(string $name, array $components): self` | `$components` is a `list<EntityComponent>`. Group names are 1-128 letters, digits, `_`, `.`, `:`, `/` or `-`. Throws for a duplicate group or a non-component entry. |
| `public function addEvent(string $name, EntityEvent $event): self` | Same name rules as groups. Throws for a duplicate. |
| `public function setSummonable(bool $summonable): self` | `summonable` in the identifier list. Default `true`. |
| `public function setSpawnEgg(string $texture, ?string $displayName = null, ?CreativeInventoryInfo $creativeInfo = null): self` | Registers `<entity id>_spawn_egg` at registration. `$texture` is a key in the pack's `item_texture.json`. The default name is "Spawn " plus the identifier's name part in title case (`demo:glass_lantern` gives "Spawn Glass Lantern"). The default creative entry is category `nature`, group `itemGroup.name.mobEgg`. Throws for an empty texture. |
| `public function getProperties(): array` | `array<string, EntityProperty>` |
| `public function hasProperty(string $name): bool` | |
| `public function getProperty(string $name): ?EntityProperty` | |
| `public function getNetworkProperties(): array` | `list<EntityProperty>`: client-synced properties sorted by name, in network index order. |
| `public function getComponents(): array` | Base components, `array<string, EntityComponent>`. |
| `public function getComponentGroups(): array` | `array<string, array<string, EntityComponent>>` |
| `public function hasComponentGroup(string $name): bool` | |
| `public function getComponentGroup(string $name): array` | Throws `InvalidArgumentException` for an unknown group. |
| `public function getEvents(): array` | `array<string, EntityEvent>` |
| `public function hasEvent(string $name): bool` | |
| `public function getEvent(string $name): ?EntityEvent` | |
| `public function isSummonable(): bool` | |
| `public function hasSpawnEgg(): bool` | |
| `public function getSpawnEggTexture(): ?string` | |
| `public function getSpawnEggName(): ?string` | The name passed to `setSpawnEgg()`, or `null`. |
| `public function getSpawnEggCreativeInfo(): CreativeInventoryInfo` | The given or the default creative entry. |
| `public function getManagedComponents(): array` | Every component name the definition can give the entity, with the first component seen for it. |
| `public function usesLivingComponents(): bool` | True if any managed component implements `LivingComponent`. |
| `public function isFrozen(): bool` | |
| `public function freeze(): void` | Internal. Validates cross references and locks the definition. Called by the factory. |

### CustomiesEntityInterface

Implemented by every class that uses the trait.

| Signature | Behavior |
| --- | --- |
| `public function getDefinition(): EntityDefinition` | |
| `public function getProperty(string $name): int|float|bool|string` | Throws `InvalidArgumentException` for an unknown property. |
| `public function getProperties(): array` | `array<string, int|float|bool|string>` |
| `public function setProperty(string $name, int|float|bool|string $value): void` | The value must have the exact type and be in range; throws `InvalidArgumentException` otherwise. A changed synced value is sent on the next tick. |
| `public function resetProperty(string $name): int|float|bool|string` | Restores the default (running the default function again) and returns it. |
| `public function hasComponent(string $name): bool` | |
| `public function getComponent(string $name): ?EntityComponent` | |
| `public function getComponents(): array` | Active components, `array<string, EntityComponent>`. |
| `public function hasComponentGroup(string $name): bool` | |
| `public function getComponentGroups(): array` | Active groups, `list<string>`, in the order added. |
| `public function addComponentGroup(string $name): void` | Throws `InvalidArgumentException` for a group the definition does not have. |
| `public function removeComponentGroup(string $name): void` | Does nothing if the group is not active. |
| `public function triggerEvent(string $event, ?Entity $other = null): bool` | Runs a definition event. `false` when there is no such event or a listener cancelled it. |
| `public function hasFamily(string $family): bool` | True when the active `minecraft:type_family` lists it. |
| `public function meleeAttack(Entity $target): bool` | Attacks with `AttackComponent::rollDamage()`, or the attack damage attribute without the component. `false` if the damage event was cancelled. |

### CustomiesEntity, CustomiesLiving and CustomiesEntityTrait

| Class | Declaration | You implement |
| --- | --- | --- |
| `CustomiesEntity` | `abstract class CustomiesEntity extends Entity implements CustomiesEntityInterface` | `getNetworkTypeId()`, `getInitialSizeInfo()`, `getInitialDragMultiplier()`, `getInitialGravity()` |
| `CustomiesLiving` | `abstract class CustomiesLiving extends Living implements CustomiesEntityInterface` | `getNetworkTypeId()`, `getInitialSizeInfo()`, `getName()` |
| `CustomiesEntityTrait` | `trait CustomiesEntityTrait` | Use it in your own `Entity` or `Living` subclass (not `Human`) that implements the interface |

Both base classes only `use CustomiesEntityTrait`. Besides the interface methods, the trait overrides these entity methods:

| Method | Change |
| --- | --- |
| `protected function initEntity(CompoundTag $nbt): void` | See [Creating and loading an entity](#creating-and-loading-an-entity). |
| `public function saveNBT(): CompoundTag` | Adds the `CustomiesEntity` tag. |
| `protected function sendSpawnPacket(Player $player): void` | Same packet as `Entity`, plus every synced property value; sends armor for `Living` entities. |
| `protected function syncNetworkData(EntityMetadataCollection $properties): void` | Adds flag, integer and collision metadata for managed components. |
| `protected function entityBaseTick(int $tickDiff = 1): bool` | Ticks components and sends changed properties. |
| `public function attack(EntityDamageEvent $source): void` | Applies the damage sensor, then calls the parent. |
| `public function onInteract(Player $player, Vector3 $clickPos): bool` | Feeding and interactions; the parent runs when neither handles the tap. |
| `public function isFireProof(): bool` | True with `minecraft:fire_immune`, or when the parent says so. |
| `public function canBeRenamed(): bool` | When `minecraft:nameable` is managed: only while it is active and allows renaming. Otherwise the parent's answer. |
| `public function getDrops(): array` | `minecraft:loot`, else the parent (`Living`) or none. |
| `public function getXpDropAmount(): int` | `minecraft:experience_reward`, else the parent (`Living`) or 0. |
| `public function getPickedItem(): ?Item` | The spawn egg when the definition has one. |

If your class overrides one of these, import the trait's method under an alias and call it:

```php
use CustomiesEntityTrait {
	initEntity as private customiesInitEntity;
	entityBaseTick as private customiesEntityBaseTick;
}
```

### CustomiesSpawnEgg

`final class CustomiesSpawnEgg extends SpawnEgg implements ItemComponents`, created by the factory for `setSpawnEgg()`.

| Signature | Behavior |
| --- | --- |
| `public function __construct(ItemIdentifier $identifier, string $name, private readonly string $entityIdentifier, string $texture)` | Sets the item's icon and name components. |
| `public function getEntityIdentifier(): string` | The entity the egg spawns. |
| `protected function createEntity(World $world, Vector3 $pos, float $yaw, float $pitch): Entity` | Calls `CustomiesEntityFactory::createEntity()`, so `minecraft:entity_spawned` runs. |

Get an egg with `CustomiesItemFactory::getInstance()->get(CustomiesEntityFactory::spawnEggIdentifier($id), $count)`. The creative inventory entry has no lore; the example shows how to replace it.

### Properties

`abstract class EntityProperty` in `entity\property`:

| Member | Behavior |
| --- | --- |
| `public const MAX_PER_ENTITY = 32` | Properties per entity type. |
| `public const TYPE_INT = 0`, `TYPE_FLOAT = 1`, `TYPE_BOOL = 2`, `TYPE_ENUM = 3` | Network type IDs. |
| `public function __construct(private readonly string $name, private readonly bool $clientSync, private readonly ?Closure $defaultFunc)` | The name must be lowercase `namespace:name` and not in `minecraft:`. |
| `public function getName(): string`, `public function isClientSync(): bool` | |
| `abstract public function getTypeId(): int` | |
| `abstract public function getDefault(): int|float|bool|string` | The static default. |
| `abstract public function validate(mixed $value): int|float|bool|string` | For values set directly: exact type and range, else `InvalidArgumentException`. |
| `abstract public function coerce(mixed $value): int|float|bool|string` | For closure results: converts and clamps like Molang. |
| `abstract public function toNetwork(int|float|bool|string $value): int|float` | |
| `abstract public function toTag(int|float|bool|string $value): Tag` | |
| `abstract public function fromTag(Tag $tag): int|float|bool|string|null` | `null` when the saved tag no longer fits. |
| `final public function toDefinitionTag(): CompoundTag` | Internal. One entry of the property packet. |
| `final public function createDefault(object $entity): int|float|bool|string` | The default function's result passed through `coerce()`, or the static default. |

The four classes:

| Class | Constructor | `validate()` | `coerce()` | Saved as | Sent as |
| --- | --- | --- | --- | --- | --- |
| `IntProperty` | `__construct(string $name, int $min, int $max, int $default = 0, bool $clientSync = false, ?Closure $defaultFunc = null)` | int in range | bool to 0/1, float or numeric string rounded, then clamped | `IntTag`, clamped on load | int |
| `FloatProperty` | `__construct(string $name, float $min, float $max, float $default = 0.0, bool $clientSync = false, ?Closure $defaultFunc = null)` | int or float in range, finite | bool to 0/1, numbers and numeric strings, then clamped | `FloatTag`, clamped on load | float |
| `BoolProperty` | `__construct(string $name, bool $default = false, bool $clientSync = false, ?Closure $defaultFunc = null)` | bool | bool, or a number (non-zero is true) | `ByteTag` | int 0/1 |
| `EnumProperty` | `__construct(string $name, array $values, ?string $default = null, bool $clientSync = false, ?Closure $defaultFunc = null)` | one of the values | one of the values; anything else throws | `StringTag` | int index |

The range constructors throw when `min > max` or the default is outside the range. `EnumProperty` has `MAX_VALUES = 16` and `MAX_VALUE_LENGTH = 32`. Each value is a letter followed by letters, digits or underscores; the default is the first value. `IntProperty` and `FloatProperty` have `getMin()` and `getMax()`, `EnumProperty` has `getValues()`. A default function receives the entity: `defaultFunc: static fn(Entity $e): float => mt_rand(0, 30) / 100`.

### Component interfaces

All in `entity\component`.

| Type | Declaration | Purpose |
| --- | --- | --- |
| `EntityComponent` | `interface EntityComponent { public function getName(): string; }` | Every component. Components are immutable and shared by all entities of the type. |
| `ActiveEntityComponent` | `interface ActiveEntityComponent extends EntityComponent` with `onAdd(Entity $entity): void`, `onRemove(Entity $entity): void`, `onTick(Entity $entity, int $tickDiff): void` | Your own server logic. `onAdd()` also runs when a group re-adds the component and when the entity loads; `onRemove()` runs when it is removed or replaced. Keep per-entity state on the entity. |
| `EventSourceComponent` | `interface EventSourceComponent extends EntityComponent { public function getEventNames(): array; }` | Components that fire events; registration checks the names. |
| `LivingComponent` | `interface LivingComponent extends EntityComponent {}` | Needs a `Living` class. |
| `FlagComponent` | `abstract class FlagComponent implements EntityComponent` with `abstract public function getFlag(): int` | A metadata flag while active. |
| `IntDataComponent` | `abstract class IntDataComponent implements EntityComponent`, `__construct(int $value)`, `getValue(): int`, `abstract getMetadataKey(): int`, `isByte(): bool`, `getMinValue(): int`, `getMaxValue(): int` | A metadata value while active; the constructor throws outside the range. |

### Behavior components

| Name | Constructor | Checks | Server effect |
| --- | --- | --- | --- |
| `minecraft:health` | `HealthComponent(int $value, ?int $max = null)` | `1 <= value <= max`; `max` defaults to `value` | Maximum health; a new entity starts at `value`. Adding it later lowers current health only if above the new maximum. |
| `minecraft:collision_box` | `CollisionBoxComponent(float $width, float $height, ?float $eyeHeight = null)` | width and height 0-64 blocks; eye height 0 to height | Hitbox before scale. |
| `minecraft:scale` | `ScaleComponent(float $value)` | above 0, at most 64 | Scale and hitbox. |
| `minecraft:physics` | `PhysicsComponent(bool $hasGravity = true, bool $hasCollision = true)` | | Gravity; without collision the server moves it through blocks and the client gets no `HAS_COLLISION`. |
| `minecraft:movement` ¹ | `MovementComponent(float $value)` | 0 or more | Movement speed attribute. |
| `minecraft:knockback_resistance` ¹ | `KnockbackResistanceComponent(float $value)` | 0-1 | Knockback resistance attribute. |
| `minecraft:attack` ¹ | `AttackComponent(float $minDamage, ?float $maxDamage = null)` | 0 or more, min ≤ max | Attack damage attribute (the maximum) and `rollDamage()` for `meleeAttack()`. |
| `minecraft:fire_immune` | `FireImmuneComponent()` | | `isFireProof()`; `FIRE_IMMUNE` flag. Extends `FlagComponent`. |
| `minecraft:type_family` | `TypeFamilyComponent(array $families)` | 1-64 lowercase letters, digits, `_ . : -` | `hasFamily()` and family filters; `has(string $family): bool`. |
| `minecraft:loot` ¹ | `LootComponent(array|Closure $drops)` | items only | `getDrops()`; a closure receives the entity per death. |
| `minecraft:experience_reward` ¹ | `ExperienceRewardComponent(int|Closure $onDeath)` | 0 or more | `getXpDropAmount()`; a closure result below 0 counts as 0. |
| `minecraft:nameable` | `NameableComponent(bool $alwaysShow = false, bool $allowNameTagRenaming = true)` | | Name tag visibility and renaming. |
| `minecraft:damage_sensor` | `DamageSensorComponent(array $triggers)` | `DamageSensorTrigger` objects | See [Damage and taps](#damage-and-taps). |
| `minecraft:interact` | `InteractComponent(array $interactions)` | `Interaction` objects | See [Damage and taps](#damage-and-taps). |
| `minecraft:timer` | `TimerComponent(float $time, string $timeDownEvent, bool $looping = true, ?float $maxTime = null)` | time 0 or more, `maxTime >= time` | Fires after `time` seconds, or a random time up to `maxTime`. `rollTicks(): int`. |
| `minecraft:environment_sensor` | `EnvironmentSensorComponent(array $triggers, int $intervalTicks = 1)` | `[Closure $filter, string $event]` pairs; interval 1 or more | Fires each event while its filter passes. |
| `minecraft:ageable` | `AgeableComponent(float $duration, string $growUpEvent, array $feedItems = [])` | duration above 0; feed fractions above 0, at most 1 | Grow-up event after `duration` seconds; `['minecraft:wheat' => 0.25]` skips 25% per item. |
| `minecraft:burns_in_daylight` | `BurnsInDaylightComponent()` | | Sets the entity on fire in sunlight, checked once a second. |
| `minecraft:mob_effect_immunity` ¹ | `MobEffectImmunityComponent(array $mobEffects)` | known effect names | Blocks those effects; `isImmuneTo(Effect $effect): bool`. |
| `minecraft:transient` | `TransientComponent()` | | Not saved with the chunk. |
| `minecraft:instant_despawn` | `InstantDespawnComponent()` | | Removed on its next tick, without drops. |

¹ Implements `LivingComponent`.

`DamageSensorTrigger`:

```php
public function __construct(
	private readonly ?int $cause = null,                    // an EntityDamageEvent::CAUSE_* constant, null for any
	private readonly string $dealsDamage = self::DEALS_DAMAGE_YES,
	private readonly ?string $onDamage = null,              // event fired on the entity
	private readonly ?Closure $filter = null,               // (Entity $entity, ?Entity $damager, EntityDamageEvent $event): bool
	private readonly float $damageMultiplier = 1.0,         // 0 or more
	private readonly float $damageModifier = 0.0            // finite
)
```

Constants: `DEALS_DAMAGE_YES = 'yes'`, `DEALS_DAMAGE_NO = 'no'`, `DEALS_DAMAGE_NO_BUT_SIDE_EFFECTS_APPLY = 'no_but_side_effects_apply'`. Getters: `getCause()`, `getDealsDamage()`, `getOnDamage()`, `getFilter()`, `getDamageMultiplier()`, `getDamageModifier()`.

`Interaction`:

```php
public function __construct(
	private readonly ?string $onInteract = null,            // event fired with the player as "other"
	private readonly ?Closure $filter = null,               // (Entity $entity, Player $player, Item $held): bool
	private readonly bool $useItem = false,                 // use one held item (not in creative)
	private readonly int $hurtItem = 0,                     // durability damage, 0 or more (not in creative)
	private readonly ?Item $transformToItem = null,         // replaces one held item (not in creative)
	private readonly string $interactText = '',             // touch button text, at most 64 characters
	private readonly bool $swing = true
)
```

Getters: `getOnInteract()`, `getFilter()`, `isUseItem()`, `getHurtItem()`, `getTransformToItem()` (a clone), `getInteractText()`, `isSwing()`. `swing` plays `ArmSwingAnimation` for the player when the interaction runs.

### Dummy components

None take arguments except the integer ones. The resource pack reads them with the query shown.

| Name | Class | Metadata | Query |
| --- | --- | --- | --- |
| `minecraft:variant` | `VariantComponent(int $value)` | `VARIANT` (int) | `q.variant` |
| `minecraft:mark_variant` | `MarkVariantComponent(int $value)` | `MARK_VARIANT` (int) | `q.mark_variant` |
| `minecraft:skin_id` | `SkinIdComponent(int $value)` | `SKIN_ID` (int) | `q.skin_id` |
| `minecraft:color` | `ColorComponent(int $value)`, `ColorComponent::fromDye(DyeColor $color): static` | `COLOR` (byte, 0-15) | material colors |
| `minecraft:color2` | `Color2Component(int $value)`, `Color2Component::fromDye(DyeColor $color)` | `COLOR_2` (byte, 0-15) | material colors |
| `minecraft:is_baby` | `IsBabyComponent` | `BABY` | `q.is_baby` |
| `minecraft:is_charged` | `IsChargedComponent` | `POWERED` | `q.is_powered` |
| `minecraft:is_chested` | `IsChestedComponent` | `CHESTED` | `q.is_chested` |
| `minecraft:is_saddled` | `IsSaddledComponent` | `SADDLED` | `q.is_saddled` |
| `minecraft:is_sheared` | `IsShearedComponent` | `SHEARED` | `q.is_sheared` |
| `minecraft:is_tamed` | `IsTamedComponent` | `TAMED` | `q.is_tamed` |
| `minecraft:is_stunned` | `IsStunnedComponent` | `STUNNED` | `q.is_stunned` |
| `minecraft:is_ignited` | `IsIgnitedComponent` | `IGNITED` | `q.is_ignited` |
| `minecraft:is_illager_captain` | `IsIllagerCaptainComponent` | `ILLAGER_CAPTAIN` | `q.is_illager_captain` |
| `minecraft:is_pregnant` | `IsPregnantComponent` | `PREGNANT` | `q.is_pregnant` |
| `minecraft:can_climb` | `CanClimbComponent` | `CAN_CLIMB` | `q.can_climb` |
| `minecraft:can_fly` | `CanFlyComponent` | `CAN_FLY` | `q.can_fly` |
| `minecraft:can_power_jump` | `CanPowerJumpComponent` | `CAN_POWER_JUMP` | `q.can_power_jump` |
| `minecraft:out_of_control` | `OutOfControlComponent` | `OUT_OF_CONTROL` | `q.out_of_control` |
| `minecraft:is_stackable` | `IsStackableComponent` | `STACKABLE` | client collision |
| `minecraft:is_collidable` | `IsCollidableComponent` | `COLLIDABLE` | client collision |
| `minecraft:renders_when_invisible` | `RendersWhenInvisibleComponent` | `RENDER_WHEN_INVISIBLE` | invisibility rendering |
| `minecraft:is_hidden_when_invisible` | `IsHiddenWhenInvisibleComponent` | `HIDDEN_WHEN_INVISIBLE` | invisibility rendering |
| `minecraft:body_rotation_blocked` | `BodyRotationBlockedComponent` | `BODY_ROTATION_BLOCKED` | body rotation |
| `minecraft:body_rotation_always_follows_head` | `BodyRotationAlwaysFollowsHeadComponent` | `BODY_ROTATION_ALWAYS_FOLLOWS_HEAD` | body rotation |
| `minecraft:body_rotation_axis_aligned` | `BodyRotationAxisAlignedComponent` | `ROTATION_AXIS_ALIGNED` | body rotation |
| `minecraft:rotation_locked_to_vehicle` | `RotationLockedToVehicleComponent` | `ROTATION_LOCKED_TO_VEHICLE` | body rotation |

Flag names are `EntityMetadataFlags` constants and metadata keys are `EntityMetadataProperties` constants. `ColorComponent` is the only non-final dummy class; `Color2Component` extends it.

### EntityEvent

`final class EntityEvent` in `entity\event`. Builder methods return `self`.

| Signature | Behavior |
| --- | --- |
| `public const TARGET_SELF = 'self'`, `public const TARGET_OTHER = 'other'` | Trigger targets. |
| `public static function create(): self` | An empty node. |
| `public static function sequence(EntityEvent ...$entries): self` | A node that runs every entry whose filter passes, in order. |
| `public static function randomize(EntityEvent ...$entries): self` | A node that runs one entry picked by weight. |
| `public function filter(Closure $filter): self` | `(Entity $entity, ?Entity $other): bool`. The node runs only when it returns true. |
| `public function addGroups(string ...$groups): self` | |
| `public function removeGroups(string ...$groups): self` | |
| `public function setProperty(string $name, int|float|bool|string|Closure $value): self` | A direct value is validated at registration; a closure `(Entity, ?Entity)` result is coerced when the event runs. |
| `public function trigger(string $event, string $target = self::TARGET_SELF): self` | Throws for a target other than `self` or `other`. |
| `public function run(Closure $callback): self` | `(Entity $entity, ?Entity $other): void`, for anything the data actions cannot do. |
| `public function withSequence(EntityEvent ...$entries): self` | Appends sequence entries to any node. |
| `public function withRandomize(EntityEvent ...$entries): self` | Appends randomize entries to any node. |
| `public function weight(float $weight): self` | Weight inside a randomize list; default 1; throws below 0 or for a non-finite value. |
| Getters | `getFilter(): ?Closure`, `getAddGroups(): array`, `getRemoveGroups(): array`, `getSetProperties(): array`, `getTriggers(): array` (`list<array{string, string}>`), `getCallbacks(): array`, `getSequence(): array`, `getRandomize(): array`, `getWeight(): float`, `isEmpty(): bool` |

### EntityFilter

`final class EntityFilter` in `entity\event`. Each method returns a `Closure(Entity $entity, ?Entity $other = null): bool`. `$subject` is `EntityFilter::SUBJECT_SELF` (`'self'`) or `SUBJECT_OTHER` (`'other'`); a filter on a missing `other` returns false. Operators are `==`, `!=`, `<`, `<=`, `>`, `>=`; any other throws.

| Signature | Test |
| --- | --- |
| `allOf(Closure ...$filters)`, `anyOf(Closure ...$filters)`, `noneOf(Closure ...$filters)` | Combine filters. |
| `hasComponent(string $component, string $subject = self::SUBJECT_SELF)` | `has_component`. |
| `hasComponentGroup(string $group, string $subject = self::SUBJECT_SELF)` | Active group (a Customies addition). |
| `isFamily(string $family, string $subject = self::SUBJECT_SELF)` | `is_family`; `'player'` also matches players. |
| `property(string $name, string $operator, int|float|bool|string $value, string $subject = self::SUBJECT_SELF)` | The `*_property` filters; false when the entity lacks the property. Only `==` and `!=` work for bools and strings. |
| `isDaytime(bool $value = true)` | World time outside night (13000-23000). |
| `inWater(bool $value = true, string $subject = self::SUBJECT_SELF)` | The block at the entity's position is water. |
| `isUnderwater(bool $value = true, string $subject = self::SUBJECT_SELF)` | `Entity::isUnderwater()`. |
| `onGround(bool $value = true, string $subject = self::SUBJECT_SELF)` | |
| `onFire(bool $value = true, string $subject = self::SUBJECT_SELF)` | |
| `health(string $operator, float $value, string $subject = self::SUBJECT_SELF)` | `actor_health`. |
| `distanceToNearestPlayer(string $operator, float $value)` | Nearest player in the same world; false with no players. |
| `isSneaking(bool $value = true, string $subject = self::SUBJECT_OTHER)` | Player subject only. |
| `holdsItem(string $identifier, string $subject = self::SUBJECT_OTHER)` | Main-hand item by identifier, ignoring damage and NBT; player subject only. |
| `randomChance(int $chance)` | True 1 time in `$chance`; throws below 1. |
| `probability(float $probability)` | True with that probability (0-1). |

### CustomiesEntityTriggerEvent

`final class CustomiesEntityTriggerEvent extends \pocketmine\event\entity\EntityEvent implements Cancellable`.

| Signature | Behavior |
| --- | --- |
| `public function __construct(Entity $entity, private readonly string $definitionEvent, private readonly ?Entity $other)` | Called by the trait. |
| `public function getDefinitionEvent(): string` | For example `minecraft:entity_spawned`. |
| `public function getOther(): ?Entity` | The attacker, the tapping player, or the entity that triggered the event. |
| `getEntity()`, `cancel()`, `uncancel()`, `isCancelled()` | Inherited. |

### Internal classes

`EntityRuntime` (`final`, internal) holds one entity's state and runs events without a world. Its public API is what the trait uses:

```php
public const TAG_ROOT = 'CustomiesEntity';
public const MAX_EVENT_DEPTH = 32;
public function __construct(private readonly EntityDefinition $definition, private readonly object $owner)
public function setHooks(?Closure $onComponentsChanged, ?Closure $beforeEvent): void
public function getDefinition(): EntityDefinition
public function initialize(): void
public function load(CompoundTag $tag): void
public function save(): CompoundTag
public function getProperties(): array
public function getProperty(string $name): int|float|bool|string
public function setProperty(string $name, int|float|bool|string $value): bool      // true if it changed
public function setComputedProperty(string $name, mixed $value): bool              // coerce() instead of validate()
public function resetProperty(string $name): int|float|bool|string
public function getSyncData(): PropertySyncData
public function takeDirtySyncData(): ?PropertySyncData                             // null when nothing synced changed
public function clearDirty(): void
public function getComponents(): array
public function getComponent(string $name): ?EntityComponent
public function hasComponent(string $name): bool
public function getComponentGroups(): array
public function hasComponentGroup(string $name): bool
public function addComponentGroup(string $name): void
public function removeComponentGroup(string $name): void
public function trigger(string $name, ?object $other = null): bool
```

`CustomiesEntityListener` (`final`, internal) has `__construct()`, `public static function register(Plugin $plugin): void` and the three handlers `onDataPacketSend()`, `onDataPacketReceive()` and `onEffectAdd()` described in [Server start](#server-start).

## The example plugin

[examples/CustomiesEntities](https://github.com/HydroGames-dev/Customies-lotl/tree/feat/entity-support/examples/CustomiesEntities) (plugin name `CustomiesEntities`, depends on `Customies-Axolotl`) registers eleven entities in `onEnable()` and gives each a spawn egg with lore. Its [README](https://github.com/HydroGames-dev/Customies-lotl/blob/feat/entity-support/examples/CustomiesEntities/README.md) has the full feature table.

| Entity | Class kind | Main features |
| --- | --- | --- |
| `menagerie:mossling` | `CustomiesLiving` | Weighted spawn roll (baby 3, adult 1), ageable with feed items, groups that replace base health and scale, shearing (`hurtItem`), bone meal (`useItem`), a litter `sequence` with a `probability` twin, loot and experience closures, cancelled by `MenagerieRules` at a per-world cap |
| `menagerie:ember_wisp` | `CustomiesLiving` | Attack, heat counter that adds a `flaring` group, environment sensor quench, fire and effect immunity, `instant_despawn` from a group |
| `menagerie:prism_beetle` | `CustomiesLiving` | `variant` and `mark_variant` in one sequence of two randomizes, dye interactions that swap `paint_*` groups with `color` and `color2`, `transformToItem` |
| `menagerie:sprout` | `CustomiesLiving` | Looping timer with a random interval, enum stage, a `rooted` group that replaces five base components |
| `menagerie:puffcap` | `CustomiesLiving` | Every damage sensor feature, a trigger on the attacker, three interactions |
| `menagerie:dusk_stalker` | `CustomiesLiving` | Environment sensor with day, distance and water filters, `burns_in_daylight`, `randomChance` leader, renaming turned off |
| `menagerie:trundle` | `CustomiesLiving` | Coats by `skin_id`, taming through a nested randomize with an empty entry, a float property with a default function, tame-only interactions |
| `menagerie:scuttler` | own `Living` subclass + trait | Trait methods imported under aliases; the base class keeps its own NBT |
| `menagerie:plinth_statue` | `CustomiesEntity` | Int pose property that picks one of four geometries, enum finish, `deals_damage: no`, sneak-hit packing guarded by a permission |
| `menagerie:waypoint` | `CustomiesEntity` | Transient, a one-second countdown, `instant_despawn` at zero |
| `menagerie:flicker` | `CustomiesEntity` | `instant_despawn` as a base component; its spawn event leaves particles and a sound |

`/menagerie list|info|egg|kit|spawn|inspect` lists, gives and spawns the entities and shows the state of the nearest one. `config.yml` sets `max-mosslings-per-world` (default 24).

The resource pack (`resource_pack/`) is generated by `tools/generate_assets.py` with Pillow: 11 client entities, 14 geometries, 31 textures, 11 render controllers, spawn egg icons and `en_US.lang`. The textures are original box-model art; running the generator twice gives identical files.

## Tools and tests

| Command | What it checks |
| --- | --- |
| `php tests/entities.php /path/to/axolotl` | Property limits, definition validation, groups, events, saving and loading, the three packets and registration, without a server. |
| `python3 tests/entity-server.py /path/to/axolotl --php php [--port 19266]` | Two real server processes with a probe plugin: spawning, events, timers, components, metadata, damage sensors and spawn eggs, then what loads after the restart. |
| `python3 tests/restart-server.py /path/to/axolotl --php php [--port 19265] [--cycles N]` | The existing restart test; only `--port` is new. |
| `php examples/CustomiesEntities/tests/definitions.php /path/to/axolotl` | Registers the example: ids, spawn eggs and their lore, the identifier list, property packets, packet round trips, events of every entity without a world, persistence. |
| `php examples/CustomiesEntities/tests/coverage.php /path/to/axolotl` | Finds every component and property class by reflection and fails if the example stops using one, a property type in synced or server-only form, an event feature or a filter helper. |
| `python3 examples/CustomiesEntities/tests/verify_pack.py` | Pack JSON, manifest UUIDs, one client entity per entity id, texture sizes, UV bounds and overlaps, coplanar faces, render controller references, and that properties read by controllers are client-synced. |
| `python3 examples/CustomiesEntities/tests/entity-server.py /path/to/axolotl --php php [--port 19267]` | Two server processes with a probe that drives all eleven entities and the commands, then compares every entity's groups, properties, health and metadata after the restart. |
| `python3 examples/CustomiesEntities/tools/build.py --php php [--output dist]` | Builds `CustomiesEntities.phar`, `Customies-Axolotl.phar`, `CustomiesEntities.mcpack`, `CustomiesEntities-install.zip` and `SHA256SUMS.txt`. |

The probe in the example's server test uses a player object with no network session (`ProbePlayer`). It drives taps through `Player::interactEntity()` and hits through `Entity::attack()`. Results on the four hosts used for this branch:

| Test | Axolotl 5.51.3 | 5.51.4 | 5.52.0 | 1.26.70 build (protocol 2259) |
| --- | --- | --- | --- | --- |
| `tests/entities.php` | pass | pass | pass | pass |
| `tests/entity-server.py` | pass | pass | pass | pass |
| `tests/restart-server.py --cycles 3` | pass | pass | pass | pass |
| example `definitions.php` | pass | pass | pass | pass |
| example `coverage.php` | pass | pass | pass | pass |
| example `entity-server.py` (16 scenarios, then the restart) | pass, 15 s + 8 s | pass, 15 s + 7 s | pass, 13 s + 7 s | pass, 14 s + 7 s |
| example `verify_pack.py` | pass (host independent) | | | |

The two probe checks added in `91823a3` (the hurt cooldown and the arm swing) were run on 5.51.4; the other cells of that row are from the run just before that commit.

The coverage test prints:

```text
PASS CustomiesEntities coverage: 21 behaviour and 27 data components, 4 property types (synced and server-only), 14 event features, 18 filter helpers
```

CI runs the core tests and the example tests in `.github/workflows/compatibility.yml`, and changes under `examples/CustomiesEntities/` trigger the workflow.

## Worked examples

All output below comes from runs on Axolotl 5.51.3. Short scripts used the example's `tests/bootstrap.php` and its `offlineEntity()` helper, which attaches an `EntityRuntime` to an entity object without a world.

### Registering and what the client receives

The example registers every class with its definition:

```php
public static function registerAll(): void {
	$factory = CustomiesEntityFactory::getInstance();
	foreach(self::ENTITIES as $class){
		$factory->registerEntity($class, $class::getNetworkTypeId(), definition: $class::definition());
	}
	self::addLoreToCreativeEggs();
}
```

Before registration the highest vanilla `rid` was 257. After it, the mossling and waypoint entries read:

```text
idlist entry: TAG_Compound={
  "bid" => TAG_String=""
  "hasspawnegg" => TAG_Byte=1
  "id" => TAG_String="menagerie:mossling"
  "rid" => TAG_Int=258
  "summonable" => TAG_Byte=1
}
idlist entry: TAG_Compound={
  ...
  "id" => TAG_String="menagerie:waypoint"
  "rid" => TAG_Int=267
  ...
}
```

Nine of the eleven types have client-synced properties, so `getPropertyPackets()` returns nine packets. The puffcap declares two synced bools and one server-only int:

```php
->addProperty(new BoolProperty('menagerie:puffed', false, clientSync: true))
->addProperty(new BoolProperty('menagerie:spores', true, clientSync: true))
->addProperty(new IntProperty('menagerie:strikes', 0, 9999))
```

Its packet lists only the synced ones, sorted by name, which also fixes their network indexes (0 `puffed`, 1 `spores`):

```text
SyncActorPropertyPacket for puffcap: TAG_Compound={
  "type" => TAG_String="menagerie:puffcap"
  "properties" => TAG_List={
    TAG_Compound={ "name" => TAG_String="menagerie:puffed"  "type" => TAG_Int=2 }
    TAG_Compound={ "name" => TAG_String="menagerie:spores"  "type" => TAG_Int=2 }
  }
}
```

A new puffcap's spawn data is `ints [0,1]`. After the `menagerie:poke` event, `takeDirtySyncData()` returns only index 0 (`ints [1]`), a second call returns `NULL`, and the server-only `strikes` value (1) is never sent.

### Groups that replace base components

The mossling's base health is 12. The `baby` group replaces it and the scale; the `adult` group adds both back, because removing `baby` removes `minecraft:health` completely:

```php
->addComponentGroup('menagerie:baby', [
	new C\IsBabyComponent(),
	new C\ScaleComponent(0.5),
	new C\HealthComponent(6),
	new C\AgeableComponent(60.0, 'menagerie:grow_up', ['minecraft:wheat' => 0.25, 'minecraft:wheat_seeds' => 0.1]),
])
->addComponentGroup('menagerie:adult', [new C\ScaleComponent(1.0), new C\HealthComponent(12, 16)])
->addEvent(EntityDefinition::EVENT_ENTITY_SPAWNED, EntityEvent::randomize(
	EntityEvent::create()->weight(3)->addGroups('menagerie:baby'),
	EntityEvent::create()->weight(1)->addGroups('menagerie:adult')
))
->addEvent('menagerie:grow_up', EntityEvent::create()->removeGroups('menagerie:baby')->addGroups('menagerie:adult'))
```

On the server the probe checks that a baby has the `BABY` flag, scale 0.5 and maximum health 6, and gives no experience (the reward closure returns 0 for babies). Four wheat taps (4 × 25%) make it an adult: no `BABY` flag, scale 1, maximum health 16, and a fifth wheat is refused. `definitions.php` runs the spawn event with 200 seeds and checks the roughly 3:1 split.

What removal does on its own, from a short script with a base scale of 2 and a group with a scale and a timer:

```text
added minecraft:scale,minecraft:timer removed minecraft:scale                   (add: replaces the base scale)
added minecraft:scale,minecraft:timer removed minecraft:scale,minecraft:timer   (add again: both re-added)
added  removed minecraft:scale,minecraft:timer                                  (remove)
components after removal:                                                       (the base scale is gone too)
```

### Damage sensor triggers

The puffcap uses every damage sensor feature. Triggers are tried in order and the first match wins:

```php
new C\DamageSensorComponent([
	new C\DamageSensorTrigger(cause: EntityDamageEvent::CAUSE_FALL, dealsDamage: C\DamageSensorTrigger::DEALS_DAMAGE_NO),
	new C\DamageSensorTrigger(cause: EntityDamageEvent::CAUSE_PROJECTILE, damageMultiplier: 2.0),
	new C\DamageSensorTrigger(
		cause: EntityDamageEvent::CAUSE_ENTITY_ATTACK,
		dealsDamage: C\DamageSensorTrigger::DEALS_DAMAGE_NO_BUT_SIDE_EFFECTS_APPLY,
		onDamage: 'menagerie:puff',
		filter: EntityFilter::property('menagerie:puffed', '==', false)
	),
	new C\DamageSensorTrigger(cause: EntityDamageEvent::CAUSE_ENTITY_ATTACK, onDamage: 'menagerie:struck', damageModifier: -1.0),
])
```

On the server: 5 fall damage is cancelled and health stays 16; 2 projectile damage removes 4 (health 12); the wisp's first melee hit is not cancelled but deals nothing, and the puffcap is puffed (scale 1.5, `POWERED` flag); the wisp's next hit deals its 2-4 damage minus 1, and `strikes` counts 2. A weaker hit right after it, inside the hurt cooldown, is cancelled and `strikes` stays 2.

The puff event also reaches the attacker. A sequence entry filtered on the other entity's family triggers an event on it:

```php
->addEvent('menagerie:puff', EntityEvent::sequence(
	EntityEvent::create()
		->addGroups('menagerie:puffed')
		->setProperty('menagerie:puffed', true)
		->setProperty('menagerie:strikes', static fn(self $e): int => $e->getProperty('menagerie:strikes') + 1),
	EntityEvent::create()
		->filter(EntityFilter::isFamily('monster', EntityFilter::SUBJECT_OTHER))
		->trigger('menagerie:spored', EntityEvent::TARGET_OTHER)
))
```

The probe made the wisp flare first; after its hit the wisp had no `flaring` group and `heat` 0, which is what its own `menagerie:spored` event does.

### Cancelling events with CustomiesEntityTriggerEvent

`MenagerieRules` caps mosslings per world by cancelling the litter event, and lets only players with a permission pack statues:

```php
public function onEntityTrigger(CustomiesEntityTriggerEvent $event): void {
	match($event->getDefinitionEvent()){
		'menagerie:conceive' => $this->limitMosslings($event),
		'menagerie:pack_up' => $this->requirePackPermission($event),
		default => null,
	};
}
```

The server test sets the cap to 3. With three mosslings in the world, a bone meal tap still returns true and still uses one bone meal, because interaction item changes happen before the event. The `expecting` group is not added, and the player gets the message "This world already has 3 mosslings (limit 3)."

### The trait on your own class

`HoppingCreature` is a plain PocketMine `Living` class that saves a hop counter in its own NBT tag. `Scuttler` extends it and adds the definition with the trait:

```php
final class Scuttler extends HoppingCreature implements CustomiesEntityInterface, Specimen {
	use CustomiesEntityTrait {
		initEntity as private customiesInitEntity;
		entityBaseTick as private customiesEntityBaseTick;
	}

	protected function initEntity(CompoundTag $nbt): void {
		$this->customiesInitEntity($nbt);
		if($this->getProperty('menagerie:flipped') !== $this->hasComponentGroup('menagerie:flipped')){
			$this->setProperty('menagerie:flipped', $this->hasComponentGroup('menagerie:flipped'));
		}
	}

	public function canHop(): bool { return !$this->hasComponent('minecraft:is_stunned'); }
}
```

The trait calls `parent::` for each method it overrides, so `HoppingCreature::initEntity()`, `saveNBT()` and `entityBaseTick()` still run. After the restart the probe finds the same hop count, the `flipped` group and property, and sees the `right_itself` timer fire again.

### Timers, transient entities and instant despawn

The waypoint counts down once a second. Properties are set in the order given, so the glow closure reads the new `ttl`:

```php
->addComponent(new C\TransientComponent())
->addComponent(new C\TimerComponent(1.0, 'menagerie:pulse', looping: true))
->addComponentGroup('menagerie:expired', [new C\InstantDespawnComponent()])
->addEvent('menagerie:pulse', EntityEvent::sequence(
	EntityEvent::create()
		->setProperty('menagerie:ttl', static fn(self $e): int => $e->getProperty('menagerie:ttl') - 1)
		->setProperty('menagerie:glow', static fn(self $e): float => $e->getProperty('menagerie:ttl') / self::LIFETIME),
	EntityEvent::create()
		->filter(EntityFilter::property('menagerie:ttl', '<=', 0))
		->addGroups('menagerie:expired')
))
```

Three pulses on a fresh waypoint (lifetime 30) give `{"menagerie:glow":0.9,"menagerie:ttl":27}`. On the server it is gone after its countdown, and a waypoint that is still alive at shutdown is not in the world after the restart. The flicker has `instant_despawn` as a base component: it exists for one tick, long enough for its `entity_spawned` callback to add particles and a sound.

### Saving and loading

A puffcap after one poke saves:

```text
TAG_Compound={
  "properties" => TAG_Compound={
    "menagerie:puffed" => TAG_Byte=1
    "menagerie:spores" => TAG_Byte=1
    "menagerie:strikes" => TAG_Int=1
  }
  "component_groups" => TAG_List={
    TAG_String="menagerie:puffed"
  }
}
```

Loading data written by a different definition (`strikes` 50000, `puffed` saved as a string, a property and a group the definition no longer has, a repeated group):

```php
$old = CompoundTag::create()
	->setTag('properties', CompoundTag::create()
		->setTag('menagerie:strikes', new IntTag(50000))
		->setTag('menagerie:puffed', new StringTag('yes'))
		->setTag('menagerie:removed_later', new IntTag(3)))
	->setTag('component_groups', new ListTag([new StringTag('menagerie:puffed'), new StringTag('menagerie:gone'), new StringTag('menagerie:puffed')]));
$runtime->load($old);
```

```text
loaded: groups ["menagerie:puffed"] properties {"menagerie:puffed":false,"menagerie:spores":true,"menagerie:strikes":9999}
```

Across a real restart, the example's probe saves a snapshot of ten tagged entities, then compares it after loading. The puffcap entry, for example:

```json
{"groups": ["menagerie:puffed"], "properties": {"menagerie:puffed": true, "menagerie:spores": false, "menagerie:strikes": 4}, "health": 10.958}
```

After loading, the beetle's `COLOR` metadata, the trundle's `TAMED`, `SADDLED` and `CHESTED` flags and the sprout's rooted health and scale are rebuilt from the saved groups, and the puffcap's deflate timer runs again.

### Errors

Messages from short scripts, for reference:

```text
InvalidArgumentException: Int property 'menagerie:strikes' value 10000 is outside [0, 9999].
InvalidArgumentException: Bool property 'menagerie:puffed' needs a bool, got int.
InvalidArgumentException: Entity has no property 'menagerie:nope'.
LogicException: An entity definition cannot change after it is registered.
InvalidArgumentException: Event 'a:b' uses unknown component group 'a:missing'.
InvalidArgumentException: Component minecraft:timer fires unknown event 'demo:missing'.
InvalidArgumentException: Entity 'demo:b' uses Living-only components (loot, movement, attack, ...), so DemoB must extend Living.
InvalidArgumentException: Entity 'demo:human': CustomiesEntityTrait does not support Human entities, which spawn as players.
InvalidArgumentException: Entity class stdClass must extend pocketmine\entity\Entity.
InvalidArgumentException: An entity type can have at most 32 properties.
LogicException: Entity event 'a:ping' nested more than 32 levels deep; check for events that trigger each other.
```

A default function that returns 7.5 for a float property with range 0-1 gives 1.0, and a closure that returns 3.6 for an int property gives 4.

## Upgrading

- Existing `registerEntity()` calls keep working. Pass a definition with the named argument `definition:`.
- `registerEntity()` now throws `InvalidArgumentException` for a class that does not extend `Entity`. Entity classes without the interface behave as before.
- A class that implements `CustomiesEntityInterface` gets an empty definition when registered without one. Such a class must not extend `Human`.
- Classes registered before this version now have `hasspawnegg` 0, a unique `rid` and `summonable` 1 in the identifier list.
- If your class already overrides `initEntity()`, `entityBaseTick()`, `attack()`, `onInteract()`, `syncNetworkData()`, `saveNBT()` or another method in the trait table, import the trait method under an alias and call it.
- Entities saved before their class had a definition have a save `identifier` tag but no `CustomiesEntity` tag. By the code, they load with default property values and no groups, and `minecraft:entity_spawned` does not run for them. This path was not run in the tests.
- Spawn eggs are added to the creative inventory without lore. To add lore, remove the entry and add a copy with lore in the same category and group, as `Menagerie::addLoreToCreativeEggs()` does. `CreativeInventory::getItemIndex()` ignores NBT, so look the entry up with the plain egg.
- Interactions that should not run with an empty hand need an item filter. PocketMine runs the held item's own action before `onInteract()`; a named name tag renames the entity and is used up first.
- The website gains an Entities section with `docs/entities.md`. Merging this branch with another feature branch conflicts in `CHANGELOG.md`, `README.md`, `website/build.py` and the CI workflow; the conflicts are additive, so keep both sides.

## Limits and what was not verified

- No Bedrock client was connected. Rendering, geometry, textures, render controllers, animations, spawn egg icons and names, lore display and the client's handling of `SyncActorPropertyPacket` were not checked in game. The packets were checked by encoding and decoding them with each host's protocol library.
- The interact button text (`DataPacketReceiveEvent` hook) never ran: it needs a real `InteractPacket` from a connected touch client.
- `minecraft:burns_in_daylight` reads the sky light the server has calculated, and the server calculates it only for chunks that are ticked, normally near a player. In the test, a stalker in a loaded chunk without light data did not burn; after the chunk was registered for ticking it did. Rain is not checked because PocketMine has no weather; the class comment said otherwise until `09b0f30`.
- The arm swing was checked by recording the animations broadcast for the probe player; no client saw it.
- An entity has at most one component of each name, so two active groups with a `minecraft:timer` replace each other. The mossling's filters keep shearing and litters apart for this reason.
- Ageable growth was tested through feeding; the full 60-second wait without food was not. The mossling's 30-second regrow timer was seen active after the restart but not waited for. `setSummonable()`, `resetProperty()` and the property limits were checked with short scripts, not on a running server. No test implements `ActiveEntityComponent`, so its hooks were not run.
- Customies adds no AI, navigation, pathfinding, targeting or riding, and no inventories, breeding, taming, trading, projectiles or `queue_command`. The example mobs move with a small `MobBehaviour` trait. Molang does not run on the server; closures replace Molang defaults, filters and values.

See also the [overview](wiki.html), [1.11.0](wiki-1-11.html) and the [tools page](wiki-tools.html).
