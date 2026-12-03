<?php
declare(strict_types=1);
require __DIR__ . '/run.php';

use customiesdevs\customies\entity\component as C;
use customiesdevs\customies\entity\CustomiesEntityFactory;
use customiesdevs\customies\entity\CustomiesEntityInterface;
use customiesdevs\customies\entity\CustomiesEntityListener;
use customiesdevs\customies\entity\CustomiesEntity;
use customiesdevs\customies\entity\CustomiesLiving;
use customiesdevs\customies\entity\EntityDefinition;
use customiesdevs\customies\entity\EntityRuntime;
use customiesdevs\customies\entity\event\EntityEvent;
use customiesdevs\customies\entity\event\EntityFilter;
use customiesdevs\customies\entity\property\BoolProperty;
use customiesdevs\customies\entity\property\EnumProperty;
use customiesdevs\customies\entity\property\FloatProperty;
use customiesdevs\customies\entity\property\IntProperty;
use customiesdevs\customies\item\CustomiesItemFactory;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\event\server\DataPacketSendEvent;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\network\mcpe\cache\StaticPacketCache;
use pocketmine\network\mcpe\protocol\AddActorPacket;
use pocketmine\network\mcpe\protocol\AvailableActorIdentifiersPacket;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\SetActorDataPacket;
use pocketmine\network\mcpe\protocol\SyncActorPropertyPacket;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;
use pocketmine\network\mcpe\protocol\types\entity\PropertySyncData;

function entityRoundTrip(DataPacket $packet): DataPacket {
	$out = new ByteBufferWriter(); $packet->encode($out);
	$copy = new ($packet::class)(); $copy->decode(new ByteBufferReader($out->getData()));
	$again = new ByteBufferWriter(); $copy->encode($again);
	check($out->getData() === $again->getData(), $packet->getName() . ' must round trip byte-identically');
	return $copy;
}
function rejects(callable $fn, string $message): void {
	try{ $fn(); }catch(InvalidArgumentException|LogicException){ return; }
	throw new RuntimeException("Accepted invalid input: $message");
}

// ---- Properties: limits from the Bedrock documentation ----
rejects(fn() => new IntProperty('noprefix', 0, 1), 'property names need a namespace');
rejects(fn() => new IntProperty('minecraft:reserved', 0, 1), 'minecraft namespace is reserved');
rejects(fn() => new IntProperty('test:x', 5, 1), 'int min above max');
rejects(fn() => new IntProperty('test:x', 0, 4, 5), 'int default out of range');
rejects(fn() => new FloatProperty('test:x', 0, 1, 2.0), 'float default out of range');
rejects(fn() => new FloatProperty('test:x', 0, INF), 'float range must be finite');
rejects(fn() => new EnumProperty('test:x', []), 'enum needs values');
rejects(fn() => new EnumProperty('test:x', array_map(fn($i) => "v$i", range(1, 17))), 'enum has at most 16 values');
rejects(fn() => new EnumProperty('test:x', ['1st']), 'enum values start with a letter');
rejects(fn() => new EnumProperty('test:x', [str_repeat('a', 33)]), 'enum values are at most 32 characters');
rejects(fn() => new EnumProperty('test:x', ['a-b']), 'enum values use letters, digits and underscores');
rejects(fn() => new EnumProperty('test:x', ['a', 'a']), 'enum values are unique');
rejects(fn() => new EnumProperty('test:x', ['a'], 'b'), 'enum default must be a value');
new EnumProperty('test:x', array_map(fn($i) => "v$i", range(1, 16)));
new EnumProperty('test:x', [str_repeat('a', 32)]);
$int = new IntProperty('test:count', 0, 10, 3);
check($int->coerce(99) === 10 && $int->coerce(-3) === 0 && $int->coerce(2.6) === 3 && $int->coerce(true) === 1, 'int coercion clamps and rounds like Molang');
rejects(fn() => $int->validate(11), 'explicit int out of range');
rejects(fn() => $int->validate('3'), 'explicit int of the wrong type');
check($int->fromTag(new IntTag(50)) === 10 && $int->fromTag(new FloatTag(1.0)) === null, 'saved ints clamp; wrong tag types are discarded');
$enum = new EnumProperty('test:mood', ['calm', 'angry', 'sleepy'], 'calm', true);
check($enum->toNetwork('sleepy') === 2 && $enum->fromTag(new StringTag('gone')) === null, 'enum network index and removed saved values');
$definition = EntityDefinition::create();
for($i = 0; $i < 32; ++$i){ $definition->addProperty(new BoolProperty("test:p$i")); }
rejects(fn() => $definition->addProperty(new BoolProperty('test:p32')), 'at most 32 properties per entity');
rejects(fn() => EntityDefinition::create()->addProperty(new BoolProperty('test:a'))->addProperty(new BoolProperty('test:a')), 'duplicate property');

// ---- Definition validation ----
rejects(fn() => EntityDefinition::create()->addEvent('test:e', EntityEvent::create()->addGroups('missing'))->freeze(), 'events must name defined groups');
rejects(fn() => EntityDefinition::create()->addEvent('test:e', EntityEvent::create()->trigger('test:missing'))->freeze(), 'events must trigger defined events');
rejects(fn() => EntityDefinition::create()->addProperty($int)->addEvent('test:e', EntityEvent::create()->setProperty('test:count', 11))->freeze(), 'direct set_property values are range checked');
rejects(fn() => EntityDefinition::create()->addEvent('test:e', EntityEvent::create()->setProperty('test:none', 1))->freeze(), 'set_property needs a defined property');
rejects(fn() => EntityDefinition::create()->addComponent(new C\TimerComponent(1, 'test:missing'))->freeze(), 'timers must fire defined events');
rejects(fn() => EntityDefinition::create()->addComponentGroup('g', [new C\DamageSensorComponent([new C\DamageSensorTrigger(onDamage: 'test:missing')])])->freeze(), 'damage sensors in groups must fire defined events');
rejects(fn() => new C\ColorComponent(16), 'colors are 0-15');
rejects(fn() => new C\HealthComponent(10, 5), 'health max below value');
rejects(fn() => new C\ScaleComponent(0), 'scale must be positive');
rejects(fn() => new C\MobEffectImmunityComponent(['not_an_effect']), 'unknown effect names');
rejects(fn() => new C\DamageSensorTrigger(dealsDamage: 'maybe'), 'deals_damage values');
rejects(fn() => EntityEvent::create()->trigger('x', 'target'), 'trigger targets are self or other');
$frozen = EntityDefinition::create(); $frozen->freeze();
rejects(fn() => $frozen->addComponent(new C\IsBabyComponent()), 'registered definitions are immutable');

// ---- Runtime: properties, groups and events, without a world ----
$owner = new stdClass();
$owner->log = [];
$def = EntityDefinition::create()
	->addProperty(new IntProperty('test:count', 0, 10, 3, clientSync: true))
	->addProperty(new FloatProperty('test:speed', 0.0, 2.0, 0.5, clientSync: true))
	->addProperty(new BoolProperty('test:angry', false, clientSync: true))
	->addProperty($enum)
	->addProperty(new IntProperty('test:secret', 0, 100, 0))
	->addProperty(new IntProperty('test:rolled', 0, 100, 0, defaultFunc: static fn(object $e) => 42.4))
	->addComponent(new C\ScaleComponent(2.0))
	->addComponent(new C\VariantComponent(1))
	->addComponentGroup('test:baby', [new C\IsBabyComponent(), new C\ScaleComponent(0.5), new C\TimerComponent(1, 'test:grow', false)])
	->addComponentGroup('test:adult', [new C\VariantComponent(2), new C\HealthComponent(30)])
	->addComponentGroup('test:scale_only', [new C\ScaleComponent(3.0)])
	->addEvent(EntityDefinition::EVENT_ENTITY_SPAWNED, EntityEvent::sequence(
		EntityEvent::create()->addGroups('test:baby'),
		EntityEvent::create()->filter(static fn($e, $o) => false)->setProperty('test:count', 9),
		EntityEvent::create()->setProperty('test:count', static fn($e, $o) => 99)->run(static function(object $e, ?object $o): void { $e->log[] = 'spawned'; })
	))
	->addEvent('test:grow', EntityEvent::create()->removeGroups('test:baby')->addGroups('test:adult')->setProperty('test:mood', 'angry')->trigger('test:note'))
	->addEvent('test:note', EntityEvent::create()->run(static function(object $e, ?object $o): void { $e->log[] = 'note:' . ($o?->name ?? 'none'); }))
	->addEvent('test:loop', EntityEvent::create()->trigger('test:loop'))
	->addEvent('test:never', EntityEvent::randomize(EntityEvent::create()->weight(0)->setProperty('test:angry', true), EntityEvent::create()->weight(1)))
	->addEvent('test:always', EntityEvent::randomize(EntityEvent::create()->weight(5)->setProperty('test:angry', true)));
$def->freeze();
check(array_map(fn($p) => $p->getName(), $def->getNetworkProperties()) === ['test:angry', 'test:count', 'test:mood', 'test:speed'], 'network properties are the client-synced ones, sorted by name');
$runtime = new EntityRuntime($def, $owner);
$changes = [];
$runtime->setHooks(function(array $added, array $removed) use (&$changes): void { $changes[] = [array_keys($added), array_keys($removed)]; }, null);
$runtime->initialize();
check($runtime->getProperty('test:rolled') === 42 && $runtime->getProperty('test:count') === 3, 'defaults, including default functions converted like Molang');
check($runtime->getComponent('minecraft:scale')->getValue() === 2.0 && !$runtime->hasComponent('minecraft:is_baby'), 'base components only at start');
check($runtime->takeDirtySyncData() === null, 'initial values are not pending updates');
check($runtime->trigger(EntityDefinition::EVENT_ENTITY_SPAWNED), 'spawn event runs');
check($runtime->getComponentGroups() === ['test:baby'] && $runtime->getComponent('minecraft:scale')->getValue() === 0.5, 'groups replace components with the same name');
check($runtime->getProperty('test:count') === 10, 'filtered sequence entries are skipped; closure values are clamped');
check($owner->log === ['spawned'], 'run callbacks receive the owner');
check($changes === [[['minecraft:is_baby', 'minecraft:scale', 'minecraft:timer'], ['minecraft:scale']]], 'group changes report added and replaced components');
$sync = $runtime->takeDirtySyncData();
check($sync !== null && $sync->getIntProperties() === [1 => 10] && $sync->getFloatProperties() === [], 'only changed synced properties are sent, by network index');
$runtime->setProperty('test:secret', 7);
check($runtime->takeDirtySyncData() === null, 'server-only properties are never sent');
$changes = [];
$runtime->addComponentGroup('test:baby');
check($changes === [[['minecraft:is_baby', 'minecraft:scale', 'minecraft:timer'], ['minecraft:is_baby', 'minecraft:scale', 'minecraft:timer']]] && $runtime->getComponentGroups() === ['test:baby'], 'adding an active group re-initializes its components');
$runtime->addComponentGroup('test:scale_only');
$runtime->removeComponentGroup('test:scale_only');
check(!$runtime->hasComponent('minecraft:scale'), 'removing a group removes its components completely, as the game does');
$other = new stdClass(); $other->name = 'player';
check($runtime->trigger('test:grow', $other) && $owner->log === ['spawned', 'note:player'], 'nested triggers keep the other entity');
check($runtime->getComponentGroups() === ['test:adult'], 'grow removed the baby group then added the adult group');
check($runtime->getComponent('minecraft:variant')->getValue() === 2 && $runtime->getProperty('test:mood') === 'angry', 'grow event effects');
check(!$runtime->trigger('test:unknown'), 'unknown events report false');
rejects(fn() => $runtime->trigger('test:loop'), 'runaway recursive events are stopped');
for($i = 0; $i < 200; ++$i){ $runtime->trigger('test:never'); }
check($runtime->getProperty('test:angry') === false, 'weight 0 randomize entries never run');
$runtime->trigger('test:always');
check($runtime->getProperty('test:angry') === true, 'single weighted entry always runs');
$sync = $runtime->getSyncData();
check($sync->getIntProperties() === [0 => 1, 1 => 10, 2 => 1] && $sync->getFloatProperties() === [3 => 0.5], 'full sync: bools as 0/1, enums as index, floats separately');
rejects(fn() => $runtime->setProperty('test:mood', 'furious'), 'enum values are checked');
rejects(fn() => $runtime->setProperty('test:speed', 3.0), 'float range is checked');
rejects(fn() => $runtime->addComponentGroup('test:missing'), 'unknown groups');
$runtime->setHooks(null, static fn(string $event, ?object $o) => $event !== 'test:always');
$runtime->setProperty('test:angry', false);
check(!$runtime->trigger('test:always') && $runtime->getProperty('test:angry') === false, 'a cancelled trigger runs nothing');

// Saving and loading follow the game's rules for changed definitions.
$saved = $runtime->save();
check($saved->getCompoundTag('properties')->getTag('test:mood') instanceof StringTag, 'enums save as strings');
$restored = new EntityRuntime($def, $owner); $restored->initialize();
$restored->load($saved);
check($restored->getProperties() === $runtime->getProperties() && $restored->getComponentGroups() === ['test:adult'], 'save/load round trip');
check($restored->getComponent('minecraft:scale')->getValue() === 2.0, 'loading rebuilds components from base and active groups');
$tampered = CompoundTag::create()->setTag('properties', CompoundTag::create()
		->setTag('test:count', new IntTag(500))
		->setTag('test:speed', new IntTag(1))
		->setTag('test:mood', new StringTag('gone'))
		->setTag('test:removed', new ByteTag(1)))
	->setTag('component_groups', new ListTag([new StringTag('test:old_group'), new StringTag('test:adult'), new StringTag('test:adult')]));
$restored->load($tampered);
check($restored->getProperty('test:count') === 10, 'saved numbers are clamped into the new range');
check($restored->getProperty('test:speed') === 0.5 && $restored->getProperty('test:mood') === 'calm', 'type changes and removed enum values use the default');
check(!array_key_exists('test:removed', $restored->getProperties()) && $restored->getComponentGroups() === ['test:adult'], 'unknown properties and groups are dropped');

// ---- Wire format ----
$packetNbt = CompoundTag::create()->setString('type', 'test:mob')->setTag('properties', new ListTag(array_map(fn($p) => $p->toDefinitionTag(), $def->getNetworkProperties())));
$decoded = entityRoundTrip(SyncActorPropertyPacket::create(new pocketmine\network\mcpe\protocol\types\CacheableNbt($packetNbt)))->getNbt()->getRoot();
$props = $decoded->getListTag('properties')->getValue();
check($decoded->getString('type') === 'test:mob' && count($props) === 4, 'property definition packet');
check($props[0]->getString('name') === 'test:angry' && $props[0]->getInt('type') === 2, 'bool definition');
check($props[1]->getInt('type') === 0 && $props[1]->getInt('min') === 0 && $props[1]->getInt('max') === 10, 'int definition');
check($props[2]->getInt('type') === 3 && array_map(fn($t) => $t->getValue(), $props[2]->getListTag('enum')->getValue()) === ['calm', 'angry', 'sleepy'], 'enum definition');
check($props[3]->getInt('type') === 1 && $props[3]->getFloat('max') === 2.0, 'float definition');
$add = entityRoundTrip(AddActorPacket::create(1, 1, 'test:mob', new pocketmine\math\Vector3(0, 64, 0), null, 0, 0, 0, 0, [], [], $runtime->getSyncData(), [], null));
check($add->syncedProperties->getIntProperties() === $runtime->getSyncData()->getIntProperties(), 'spawn packets carry property values');
$set = entityRoundTrip(SetActorDataPacket::create(1, [], new PropertySyncData([1 => 4], [3 => 1.5]), 0));
check($set->syncedProperties->getFloatProperties() === [3 => 1.5], 'update packets carry changed values');

// ---- Factory registration ----
final class TestMob extends CustomiesLiving {
	public static function getNetworkTypeId(): string { return 'test:mob'; }
	protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(1.0, 0.5); }
	public function getName(): string { return 'Test mob'; }
}
final class TestDisplay extends CustomiesEntity {
	public static function getNetworkTypeId(): string { return 'test:display'; }
	protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(1.0, 1.0); }
	protected function getInitialDragMultiplier(): float { return 0.0; }
	protected function getInitialGravity(): float { return 0.0; }
}
final class PlainEntity extends pocketmine\entity\Entity {
	public static function getNetworkTypeId(): string { return 'test:plain'; }
	protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(1.0, 1.0); }
	protected function getInitialDragMultiplier(): float { return 0.0; }
	protected function getInitialGravity(): float { return 0.0; }
}
final class TestNpc extends pocketmine\entity\Human implements CustomiesEntityInterface {
	use customiesdevs\customies\entity\CustomiesEntityTrait;
}
// ---- Filters ----
final class FilterDummy extends pocketmine\entity\Entity {
	public static function getNetworkTypeId(): string { return 'test:filter'; }
	protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(1.0, 1.0); }
	protected function getInitialDragMultiplier(): float { return 0.0; }
	protected function getInitialGravity(): float { return 0.0; }
	public function __destruct() {}
}
$dummy = (new ReflectionClass(FilterDummy::class))->newInstanceWithoutConstructor();
check(EntityFilter::allOf(static fn() => true, EntityFilter::anyOf(static fn() => false, static fn() => true))($dummy, null), 'all_of / any_of');
check(!EntityFilter::noneOf(static fn() => false, static fn() => true)($dummy, null), 'none_of');
check(!EntityFilter::isFamily('monster', EntityFilter::SUBJECT_OTHER)($dummy, null), 'a missing other subject fails the filter');
rejects(fn() => EntityFilter::health('=~', 1), 'filter operators');
rejects(fn() => EntityFilter::onGround(true, 'target'), 'filter subjects');

$entities = CustomiesEntityFactory::getInstance();
rejects(fn() => $entities->registerEntity(PlainEntity::class, 'test:plain', definition: EntityDefinition::create()), 'definitions need CustomiesEntityTrait');
rejects(fn() => $entities->registerEntity(TestDisplay::class, 'test:display', definition: EntityDefinition::create()->addComponent(new C\LootComponent([]))), 'living-only components need a Living class');
rejects(fn() => $entities->registerEntity(TestNpc::class, 'test:npc'), 'Human entities are not supported');
check($entities->getRegisteredIdentifiers() === [], 'rejected registrations leave nothing behind');
$idlistBefore = StaticPacketCache::getInstance()->getAvailableActorIdentifiers()->identifiers->getRoot()->getListTag('idlist')->count();
$mobDefinition = EntityDefinition::create()
	->addProperty(new EnumProperty('test:mood', ['calm', 'angry'], 'calm', true))
	->addProperty(new IntProperty('test:hidden', 0, 3))
	->addComponent(new C\HealthComponent(30, 40))
	->addComponent(new C\LootComponent([pocketmine\item\VanillaItems::BONE()]))
	->addComponent(new C\InteractComponent([new C\Interaction(onInteract: 'test:pet', interactText: 'Pet')]))
	->addEvent('test:pet', EntityEvent::create()->setProperty('test:mood', 'calm'))
	->setSpawnEgg('test_mob_spawn_egg');
$entities->registerEntity(TestMob::class, 'test:mob', definition: $mobDefinition);
$entities->registerEntity(TestDisplay::class, 'test:display');
rejects(fn() => $entities->registerEntity(TestMob::class, 'test:mob'), 'duplicate entity identifiers');
check($mobDefinition->isFrozen() && $entities->getDefinition('test:mob') === $mobDefinition, 'definitions are stored and locked');
check($entities->getDefinition('test:display') instanceof EntityDefinition && $entities->getDefinition('test:display')->getNetworkProperties() === [], 'trait classes without a definition get an empty one');
check($entities->usesInteractText() && !$entities->usesEffectImmunity(), 'listener hooks are only registered when needed');

$idlist = StaticPacketCache::getInstance()->getAvailableActorIdentifiers()->identifiers->getRoot()->getListTag('idlist');
check($idlist->count() === $idlistBefore + 2, 'both entities are added to the actor identifier list');
$entries = [];
$rids = [];
foreach($idlist as $entry){ $entries[$entry->getString('id')] = $entry; $rids[] = $entry->getInt('rid'); }
check(count(array_unique($rids)) === count($rids), 'runtime IDs in the identifier list stay unique');
check($entries['test:mob']->getByte('hasspawnegg') === 1 && $entries['test:mob']->getByte('summonable') === 1 && $entries['test:display']->getByte('hasspawnegg') === 0, 'identifier entries use the vanilla fields');
check(array_keys($entries['test:mob']->getValue()) === array_keys($entries['minecraft:villager']->getValue()), 'custom entries have the same keys as vanilla entries');
entityRoundTrip(StaticPacketCache::getInstance()->getAvailableActorIdentifiers());

$egg = CustomiesItemFactory::getInstance()->get('test:mob_spawn_egg');
check($egg instanceof customiesdevs\customies\entity\CustomiesSpawnEgg && $egg->getEntityIdentifier() === 'test:mob', 'spawn egg item registered under <entity>_spawn_egg');
check($egg->getName() === 'Spawn Mob', 'spawn egg default name');
$eggEntry = null;
foreach(CustomiesItemFactory::getInstance()->getItemTableEntries() as $entry){ if($entry->getStringId() === 'test:mob_spawn_egg'){ $eggEntry = $entry; } }
check($eggEntry !== null && $eggEntry->isComponentBased(), 'spawn egg is sent in the item registry');
check(str_contains((string) $eggEntry->getComponentNbt()->getRoot(), 'test_mob_spawn_egg'), 'spawn egg uses the given icon');

$packets = $entities->getPropertyPackets();
check(count($packets) === 1 && $packets[0]->getNbt()->getRoot()->getString('type') === 'test:mob', 'a property definition packet only for entities with synced properties');
check(count($packets[0]->getNbt()->getRoot()->getListTag('properties')) === 1, 'server-only properties are not sent to clients');
$listener = new CustomiesEntityListener();
$identifiers = StaticPacketCache::getInstance()->getAvailableActorIdentifiers();
$marker = SetActorDataPacket::create(5, [], new PropertySyncData([], []), 0);
$event = new DataPacketSendEvent([], [$identifiers, $marker]);
$listener->onDataPacketSend($event);
check($event->getPackets() === [$identifiers, $packets[0], $marker], 'property definitions follow the identifier list');
$event = new DataPacketSendEvent([], [$marker]);
$listener->onDataPacketSend($event);
check($event->getPackets() === [$marker], 'other packets are untouched');

echo "PASS entity properties, components, groups, events, persistence rules, wire format and registration\n";
