# Custom entities

Customies registers custom entity types and runs a server-side version of the
behavior pack entity format: **properties**, **components**, **component groups**
and **events**. You write the definition in PHP; the client still needs a resource
pack with the client entity, geometry, textures and render controllers.

What runs where:

| Part | Where it lives | Notes |
| --- | --- | --- |
| Entity type, properties, components, groups, events | PHP `EntityDefinition` | Replaces the behavior pack `minecraft:entity` file. |
| Movement, AI, targeting | Your PHP class | Customies adds no AI goals or navigation. |
| Model, textures, animations, render controllers | Resource pack | Read properties with `q.property('<name>')` and dummy components with queries such as `q.variant`. |

## Quick start

```php
use customiesdevs\customies\entity\component as C;
use customiesdevs\customies\entity\CustomiesEntityFactory;
use customiesdevs\customies\entity\CustomiesLiving;
use customiesdevs\customies\entity\EntityDefinition;
use customiesdevs\customies\entity\event\EntityEvent;
use customiesdevs\customies\entity\property\EnumProperty;
use pocketmine\entity\EntitySizeInfo;

final class Spirit extends CustomiesLiving {
    public static function getNetworkTypeId(): string { return 'mycontent:spirit'; }
    protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(1.2, 0.6); }
    public function getName(): string { return 'Spirit'; }
}

// In your plugin's onEnable():
CustomiesEntityFactory::getInstance()->registerEntity(Spirit::class, 'mycontent:spirit', definition: EntityDefinition::create()
    ->addProperty(new EnumProperty('mycontent:mood', ['calm', 'angry'], 'calm', clientSync: true))
    ->addComponent(new C\HealthComponent(20))
    ->addComponent(new C\CollisionBoxComponent(0.6, 1.2))
    ->addComponentGroup('mycontent:angry', [new C\VariantComponent(1), new C\MovementComponent(0.35)])
    ->addEvent('mycontent:become_angry', EntityEvent::create()
        ->addGroups('mycontent:angry')
        ->setProperty('mycontent:mood', 'angry'))
    ->setSpawnEgg('spirit_spawn_egg'));
```

Register in `onEnable()`. Registration closes when the server finishes starting.
Spawn an entity from code with
`CustomiesEntityFactory::getInstance()->createEntity('mycontent:spirit', $world, $pos)->spawnToAll()`.

Extend `CustomiesLiving` for mobs and `CustomiesEntity` for non-living entities
(displays, markers, objects you move yourself). You can instead add
`CustomiesEntityTrait` and `CustomiesEntityInterface` to your own subclass of
`Entity` or `Living`. `Human` subclasses are rejected, because they spawn as players.
If your class overrides a method the trait also defines (`initEntity`,
`entityBaseTick`, `attack`, `onInteract`, `syncNetworkData`, `saveNBT`), import the
trait method under an alias and call it.

Entity classes registered without a definition keep working as before.

## Properties

Properties are typed values stored per entity, like block states. They are saved
with the entity. Those with `clientSync: true` are also sent to clients, where the
resource pack reads them with `q.property('mycontent:mood')`.

| Class | Behavior pack type | Arguments |
| --- | --- | --- |
| `IntProperty` | `int` | name, min, max, default |
| `FloatProperty` | `float` | name, min, max, default |
| `BoolProperty` | `bool` | name, default |
| `EnumProperty` | `enum` | name, values, default (first value if omitted) |

Every class also takes `clientSync` (default `false`) and `defaultFunc`.

Limits, from the Bedrock documentation:

- At most 32 properties per entity type.
- Names need a namespace other than `minecraft`.
- Enums have 1–16 values. Each value is 1–32 characters: a letter, then letters,
  digits or underscores.
- A direct default must have the right type and be in range.

`defaultFunc` replaces a Molang default expression. It receives the entity when a
new entity is created, or when a saved entity has no value for the property. Its
result is converted to the property type and clamped into range, as the game does
with Molang. Example: `defaultFunc: fn(Entity $e) => mt_rand(0, 3)`.

In PHP:

```php
$entity->getProperty('mycontent:mood');           // 'calm'
$entity->setProperty('mycontent:mood', 'angry');  // checked against the definition
$entity->resetProperty('mycontent:mood');         // back to the default
```

`setProperty()` throws for an unknown property, the wrong type or a value out of
range. Changed client-synced values are sent to viewers on the entity's next tick,
in one update.

## Components

Components are immutable objects. An entity has at most one component of each name.
Built-in components are applied by Customies:

| Component | Class | Effect in Customies |
| --- | --- | --- |
| `minecraft:health` | `HealthComponent(value, max)` | Maximum health. A new entity starts at `value`. |
| `minecraft:collision_box` | `CollisionBoxComponent(width, height)` | Hitbox size before scale. |
| `minecraft:scale` | `ScaleComponent(value)` | Visual and hitbox scale. |
| `minecraft:physics` | `PhysicsComponent(hasGravity, hasCollision)` | Gravity, and block collision on the server and client. |
| `minecraft:movement` ¹ | `MovementComponent(value)` | Movement speed attribute. |
| `minecraft:knockback_resistance` ¹ | `KnockbackResistanceComponent(value)` | Knockback resistance attribute. |
| `minecraft:attack` ¹ | `AttackComponent(min, max)` | Attack damage, used by `meleeAttack()`. |
| `minecraft:fire_immune` | `FireImmuneComponent` | No fire or lava damage; no flames on the client. |
| `minecraft:type_family` | `TypeFamilyComponent([...])` | Families for `hasFamily()` and filters. |
| `minecraft:loot` ¹ | `LootComponent(items or closure)` | Death drops. |
| `minecraft:experience_reward` ¹ | `ExperienceRewardComponent(int or closure)` | Death experience. |
| `minecraft:nameable` | `NameableComponent(alwaysShow, allowNameTagRenaming)` | Name tag rules. |
| `minecraft:damage_sensor` | `DamageSensorComponent([DamageSensorTrigger ...])` | Cancel or scale damage by cause and filter; fire events. |
| `minecraft:interact` | `InteractComponent([Interaction ...])` | Tap handling: filter, event, use or damage the held item, replace it, button text. |
| `minecraft:timer` | `TimerComponent(time, event, looping, maxTime)` | Fire an event after a fixed or random time. |
| `minecraft:environment_sensor` | `EnvironmentSensorComponent([[filter, event] ...])` | Fire events while filters pass. |
| `minecraft:ageable` | `AgeableComponent(duration, growUpEvent, feedItems)` | Grow-up event after a time; feeding speeds it up. |
| `minecraft:burns_in_daylight` | `BurnsInDaylightComponent` | Catch fire in sunlight. |
| `minecraft:mob_effect_immunity` ¹ | `MobEffectImmunityComponent(['poison', ...])` | Block those effects. |
| `minecraft:transient` | `TransientComponent` | Never saved. |
| `minecraft:instant_despawn` | `InstantDespawnComponent` | Removed on its next tick. |

¹ Needs a `Living` entity. Registration rejects these on a non-living class.

### Dummy components

Dummy components do nothing on the server; they set actor metadata the resource
pack reads. The Bedrock Wiki recommends properties for new content. Use dummy
components when you need a vanilla query or material behavior.

| Component | Class | Client query |
| --- | --- | --- |
| `minecraft:variant` | `VariantComponent(int)` | `q.variant` |
| `minecraft:mark_variant` | `MarkVariantComponent(int)` | `q.mark_variant` |
| `minecraft:skin_id` | `SkinIdComponent(int)` | `q.skin_id` |
| `minecraft:color`, `minecraft:color2` | `ColorComponent(0-15)`, `Color2Component(0-15)` | material colors |
| `minecraft:is_baby` | `IsBabyComponent` | `q.is_baby` |
| `minecraft:is_charged` | `IsChargedComponent` | `q.is_powered` |
| `minecraft:is_chested` | `IsChestedComponent` | `q.is_chested` |
| `minecraft:is_saddled` | `IsSaddledComponent` | `q.is_saddled` |
| `minecraft:is_sheared` | `IsShearedComponent` | `q.is_sheared` |
| `minecraft:is_tamed` | `IsTamedComponent` | `q.is_tamed` |
| `minecraft:is_stunned` | `IsStunnedComponent` | `q.is_stunned` |
| `minecraft:is_ignited` | `IsIgnitedComponent` | `q.is_ignited` |
| `minecraft:is_illager_captain` | `IsIllagerCaptainComponent` | `q.is_illager_captain` |
| `minecraft:is_pregnant` | `IsPregnantComponent` | `q.is_pregnant` |
| `minecraft:can_climb` | `CanClimbComponent` | `q.can_climb` |
| `minecraft:can_fly` | `CanFlyComponent` | `q.can_fly` |
| `minecraft:can_power_jump` | `CanPowerJumpComponent` | `q.can_power_jump` |
| `minecraft:out_of_control` | `OutOfControlComponent` | `q.out_of_control` |
| `minecraft:is_stackable`, `minecraft:is_collidable` | `IsStackableComponent`, `IsCollidableComponent` | client collision |
| `minecraft:renders_when_invisible`, `minecraft:is_hidden_when_invisible` | `RendersWhenInvisibleComponent`, `IsHiddenWhenInvisibleComponent` | invisibility rendering |
| `minecraft:body_rotation_blocked`, `minecraft:body_rotation_always_follows_head`, `minecraft:body_rotation_axis_aligned`, `minecraft:rotation_locked_to_vehicle` | matching `...Component` classes | body rotation |

Customies only manages state for components the definition uses somewhere. For
example, if no base component or group has `minecraft:scale`, your class keeps full
control of its scale.

### Your own components

Implement `EntityComponent` for data your code reads with `getComponent()`. Implement
`ActiveEntityComponent` for server logic: `onAdd()`, `onRemove()` and `onTick()` run
for each entity that has the component. One component object is shared by every
entity of the type, so keep per-entity state on the entity.

## Component groups

Groups follow the game's rules:

- Adding a group replaces components with the same name.
- Adding a group that is already active re-initializes its components; for example,
  its timer restarts.
- Removing a group removes **every** component it lists, even one the base
  components or another group also define. The value does not fall back. If a base
  `minecraft:scale` is 2 and a removed group set 1.5, the entity has no scale
  component afterwards (scale 1). Re-add what you need in the next group.
- When an entity loads, its components are rebuilt from the base components plus the
  saved groups, in the order they were added.

```php
$entity->addComponentGroup('mycontent:angry');
$entity->removeComponentGroup('mycontent:angry');
$entity->hasComponentGroup('mycontent:angry');
$entity->getComponentGroups(); // active groups, in order
```

## Events

`EntityEvent` builds the same response tree as a behavior pack event:

```php
EntityEvent::sequence(
    EntityEvent::create()->removeGroups('mycontent:baby')->addGroups('mycontent:adult'),
    EntityEvent::create()
        ->filter(EntityFilter::property('mycontent:mood', '==', 'angry'))
        ->trigger('mycontent:roar'),
    EntityEvent::randomize(
        EntityEvent::create()->weight(3)->setProperty('mycontent:mood', 'calm'),
        EntityEvent::create()->weight(1)   // 25%: do nothing
    )
)
```

A node checks its filter, then runs, in this order:

1. remove groups
2. add groups
3. set properties
4. `run()` callbacks
5. triggers
6. each `sequence()` entry whose filter passes
7. one `randomize()` entry, picked by weight

Filters, callbacks and property closures receive `(Entity $entity, ?Entity $other)`.
`$other` is the attacker for damage sensors, the player for interactions, and is
passed along by `trigger()`. `trigger($event, 'other')` runs the event on the other
entity when it is also a custom entity.

Rules:

- Direct property values are checked at registration. Closure values are converted
  and clamped like Molang.
- Events that trigger each other more than 32 levels deep throw a `LogicException`.
- Registration rejects events that name unknown groups, properties or events, and
  components that fire unknown events.
- `minecraft:entity_spawned` runs once, when a new entity is created (including from a
  spawn egg). It runs before the entity is added to the world, so use it to set
  groups and properties. Use PocketMine's `EntitySpawnEvent` for world changes. It
  does not run when a saved entity loads.

Run an event from code with `$entity->triggerEvent('mycontent:become_angry', $player)`.
Every event, including ones fired by components and other events, first calls the
cancellable `CustomiesEntityTriggerEvent`.

`EntityFilter` provides closures named after the filter tests:

- combining: `allOf`, `anyOf`, `noneOf`
- entity state: `hasComponent`, `hasComponentGroup`, `isFamily`, `property` (all
  filter operators), `health`, `onGround`, `inWater`, `isUnderwater`, `onFire`
- world: `isDaytime`, `distanceToNearestPlayer`
- player: `isSneaking`, `holdsItem`
- chance: `randomChance`, `probability`

Most take a `self` or `other` subject. Any closure works as a filter.

## Spawn eggs

`setSpawnEgg('texture_key', 'Display name')` registers the item
`<entity id>_spawn_egg`, the name the game uses. The icon is a key in your
`item_texture.json`. The egg appears in the creative spawn-egg group, spawns the
entity where it is used, and is what pick-block gives in creative.

## Persistence

Property values and active groups are saved in the entity NBT under
`CustomiesEntity`. When a definition changes, loading follows the game's rules:

- unknown properties are dropped;
- a value of the wrong type, or an enum value that no longer exists, becomes the
  default;
- numbers are clamped into the new range;
- unknown groups are dropped.

Enum values are saved as strings, so reordering the values keeps saved data. Health
saved above the default maximum is kept, because components apply before the saved
health is read. Timers restart when an entity loads.

## Network details

- Property definitions go in one `SyncActorPropertyPacket` per entity type with
  client-synced properties. It is sent right after the `AvailableActorIdentifiersPacket`
  when a player joins.
- Definitions are sorted by name; a property's position in that list is its index
  in `PropertySyncData`. Ints, bools (0/1) and enum indexes go in the int list;
  floats go in the float list.
- `AddActorPacket` carries every synced value, so the first frame uses them.
  `SetActorDataPacket` carries only changed values.
- Custom entries in the actor identifier list have the same fields as vanilla ones:
  `bid`, `hasspawnegg`, `id`, `rid` (unique) and `summonable`.
- Interact button text is sent as the player's `INTERACTIVE_TAG` metadata while they
  look at the entity, as the game does for touch controls.

These hooks are registered only when a definition needs them.

## Example plugin

[Customies Entities](../examples/CustomiesEntities/README.md) registers 11 entities
that together use every component class above, all four property types (synced and
server-only) and every event feature, with a generated resource pack. Its tests
check each entity on a real server, including interactions, timers, sensors and
the saved state after a restart.

## Server behavior notes

- `minecraft:burns_in_daylight` reads the sky light the server has calculated. The
  server only calculates light for chunks that are ticked, normally those near a
  player, so entities in other loaded chunks do not catch fire.
- PocketMine runs the held item's own action before `onInteract()`. A named name
  tag renames the entity and is used up first, so an interaction with no item
  filter then runs with an empty hand. Give such interactions an item filter.
- Within 10 ticks of a hit, PocketMine cancels a hit that is not stronger than the
  last one. Damage sensor triggers follow the same rule: after applying their
  multiplier and modifier, they skip such a hit, so its event does not fire.
- Interactions with `swing` (the default, as in Bedrock 1.26.0 and later) play the
  player's arm swing for the player and everyone watching, because the client does
  not predict server-side interactions.
- PocketMine-MP has no weather, so rain never stops `minecraft:burns_in_daylight`.

## Not included

- AI goals, navigation, pathfinding, targeting and riding. Move entities from PHP.
- Inventories, equipment tables, breeding, taming, trading, projectiles and
  `queue_command`.
- Molang on the server: closures replace Molang defaults, filters and values.

`tests/entities.php` checks the definition rules, runtime, wire format and
registration. `tests/entity-server.py` runs two real server processes: it spawns
entities and checks events, timers, components, metadata, damage sensors and spawn
eggs, then checks what loads after a restart. No Bedrock client was connected; check
rendering, animation and the interact button with a real client.
