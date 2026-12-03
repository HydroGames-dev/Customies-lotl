<?php
declare(strict_types=1);
// Registers every example entity on a host checkout and checks definitions, spawn eggs, the identifier list,
// property packets and the events that do not need a world.
//     php tests/definitions.php /path/to/axolotl-checkout-with-vendor
require __DIR__ . '/bootstrap.php';

use customiesdevs\customies\entity\component as C;
use customiesdevs\customies\entity\CustomiesEntityFactory;
use customiesdevs\customies\entity\CustomiesSpawnEgg;
use customiesdevs\customies\entity\event\CustomiesEntityTriggerEvent;
use customiesdevs\customies\entity\EntityDefinition;
use customiesdevs\customies\entity\EntityRuntime;
use customiesdevs\customies\item\CustomiesItemFactory;
use customiesdevs\entities\DuskStalker;
use customiesdevs\entities\EmberWisp;
use customiesdevs\entities\Flicker;
use customiesdevs\entities\Menagerie;
use customiesdevs\entities\MenagerieRules;
use customiesdevs\entities\Mossling;
use customiesdevs\entities\PlinthStatue;
use customiesdevs\entities\PrismBeetle;
use customiesdevs\entities\Puffcap;
use customiesdevs\entities\Scuttler;
use customiesdevs\entities\Sprout;
use customiesdevs\entities\Trundle;
use customiesdevs\entities\Waypoint;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\block\utils\DyeColor;
use pocketmine\data\bedrock\DyeColorIdMap;
use pocketmine\inventory\CreativeInventory;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\network\mcpe\cache\StaticPacketCache;
use pocketmine\network\mcpe\protocol\AddActorPacket;
use pocketmine\network\mcpe\protocol\DataPacket;
use pocketmine\network\mcpe\protocol\SetActorDataPacket;

function roundTrip(DataPacket $packet): DataPacket {
	$out = new ByteBufferWriter();
	$packet->encode($out);
	$copy = new ($packet::class)();
	$copy->decode(new ByteBufferReader($out->getData()));
	$again = new ByteBufferWriter();
	$copy->encode($again);
	check($out->getData() === $again->getData(), $packet->getName() . ' must round trip byte-identically');
	return $copy;
}

/** A fresh offline entity with its base components and the minecraft:entity_spawned event applied. */
function spawned(string $class, ?int $seed = null): array {
	if($seed !== null){
		mt_srand($seed);
	}
	[$entity, $runtime] = offlineEntity($class);
	$runtime->initialize();
	$runtime->trigger(EntityDefinition::EVENT_ENTITY_SPAWNED);
	return [$entity, $runtime];
}

/** @return list<string> */
function groups(EntityRuntime $runtime): array {
	$groups = $runtime->getComponentGroups();
	sort($groups);
	return $groups;
}

// ---- Registration ----
$itemsBefore = count(CustomiesItemFactory::getInstance()->getItemTableEntries());
Menagerie::registerAll();
$factory = CustomiesEntityFactory::getInstance();
$ids = array_map(static fn(string $class) => $class::getNetworkTypeId(), Menagerie::ENTITIES);
check(count($ids) === 11 && count(array_unique($ids)) === 11, 'eleven distinct entity identifiers');
check($factory->getRegisteredIdentifiers() === $ids, 'every entity is registered, in order');
check(count(CustomiesItemFactory::getInstance()->getItemTableEntries()) === $itemsBefore + 11, 'one spawn egg item per entity');
check($factory->usesInteractText() && $factory->usesEffectImmunity(), 'the listener hooks for interact text and effect immunity are needed');

$itemTextures = json_decode((string) file_get_contents(EXAMPLE_ROOT . '/resource_pack/textures/item_texture.json'), true, flags: JSON_THROW_ON_ERROR)['texture_data'];
$lang = (string) file_get_contents(EXAMPLE_ROOT . '/resource_pack/texts/en_US.lang');
$creative = CreativeInventory::getInstance();
foreach(Menagerie::ENTITIES as $class){
	$id = $class::getNetworkTypeId();
	check($id === $class::ID && str_starts_with($id, 'menagerie:'), "$class uses its ID constant");
	$definition = $factory->getDefinition($id);
	check($definition !== null && $definition->isFrozen(), "$id definition is stored and frozen");
	check($definition->getComponents() !== [], "$id definition is not empty");
	check(count($class::lore()) >= 3, "$id has lore");
	check($definition->hasSpawnEgg() && $definition->isSummonable(), "$id has a spawn egg and is summonable");
	$egg = CustomiesItemFactory::getInstance()->get(CustomiesEntityFactory::spawnEggIdentifier($id));
	check($egg instanceof CustomiesSpawnEgg && $egg->getEntityIdentifier() === $id, "$id spawn egg item");
	check($egg->getName() === 'Spawn ' . $class::displayName(), "$id spawn egg name");
	check(isset($itemTextures[$definition->getSpawnEggTexture()]), "$id spawn egg icon {$definition->getSpawnEggTexture()} is in item_texture.json");
	check(str_contains($lang, "entity.$id.name=" . $class::displayName() . "\n"), "$id has a language entry");
	$withLore = Menagerie::spawnEgg($class);
	check($withLore->getLore() === Menagerie::loreLines($class), "$id spawn egg lore");
	// Creative lookups ignore NBT, so compare every entry of this item type.
	$entries = array_values(array_filter($creative->getAllEntries(), static fn($entry) => $entry->matchesItem($egg)));
	check(count($entries) === 1 && $entries[0]->getItem()->getLore() === Menagerie::loreLines($class), "$id has one creative spawn egg, with the lore");
	check(Menagerie::find($id) === $class && Menagerie::find(substr($id, 10)) === $class, "$id can be found by full and short name");
}
$living = array_values(array_filter(Menagerie::ENTITIES, static fn(string $class) => is_subclass_of($class, pocketmine\entity\Living::class)));
check(count($living) === 8, 'eight mobs and three objects');

// ---- Actor identifier list ----
$idlist = StaticPacketCache::getInstance()->getAvailableActorIdentifiers()->identifiers->getRoot()->getListTag('idlist');
$entries = [];
$rids = [];
foreach($idlist as $entry){
	$entries[$entry->getString('id')] = $entry;
	$rids[] = $entry->getInt('rid');
}
check(count(array_unique($rids)) === count($rids), 'runtime IDs in the identifier list stay unique');
foreach($ids as $id){
	check(isset($entries[$id]) && $entries[$id]->getByte('hasspawnegg') === 1 && $entries[$id]->getByte('summonable') === 1, "$id identifier list entry");
}
roundTrip(StaticPacketCache::getInstance()->getAvailableActorIdentifiers());

// ---- Property definition packets ----
$packets = [];
foreach($factory->getPropertyPackets() as $packet){
	$root = roundTrip($packet)->getNbt()->getRoot();
	$packets[$root->getString('type')] = array_map(static fn(CompoundTag $tag) => $tag->getString('name'), $root->getListTag('properties')->getValue());
}
$expectedSynced = [
	Mossling::ID => ['menagerie:moss'],
	EmberWisp::ID => ['menagerie:heat'],
	PrismBeetle::ID => ['menagerie:paint'],
	Sprout::ID => ['menagerie:stage'],
	Puffcap::ID => ['menagerie:puffed', 'menagerie:spores'],
	Trundle::ID => ['menagerie:tame'],
	Scuttler::ID => ['menagerie:flipped'],
	PlinthStatue::ID => ['menagerie:finish', 'menagerie:pose'],
	Waypoint::ID => ['menagerie:glow'],
];
ksort($packets);
ksort($expectedSynced);
check($packets === $expectedSynced, 'only client-synced properties are sent, sorted by name: ' . json_encode($packets));

// ---- Mossling: weighted randomize at spawn, replace groups, timers ----
$babies = 0;
for($seed = 1; $seed <= 200; ++$seed){
	[, $runtime] = spawned(Mossling::class, $seed);
	$groups = groups($runtime);
	check($groups === ['menagerie:baby'] || $groups === ['menagerie:adult'], 'a mossling spawns as a baby or an adult');
	$babies += $groups === ['menagerie:baby'] ? 1 : 0;
}
check($babies > 120 && $babies < 180, "about three in four mosslings spawn as babies ($babies of 200)");
[$mossling, $runtime] = spawned(Mossling::class);
$runtime->trigger('menagerie:become_baby');
check(groups($runtime) === ['menagerie:baby'] && $runtime->hasComponent('minecraft:is_baby') && $runtime->hasComponent('minecraft:ageable'), 'baby group');
check($runtime->getComponent('minecraft:health')->getMax() === 6 && $runtime->getComponent('minecraft:scale')->getValue() === 0.5, 'the baby group replaces health and scale');
$runtime->trigger('menagerie:grow_up');
check(groups($runtime) === ['menagerie:adult'] && !$runtime->hasComponent('minecraft:is_baby') && !$runtime->hasComponent('minecraft:ageable'), 'growing up swaps the groups');
check($runtime->getComponent('minecraft:health')->getMax() === 16 && $runtime->getComponent('minecraft:scale')->getValue() === 1.0, 'adult health and scale');
$runtime->trigger('menagerie:conceive');
check($runtime->hasComponent('minecraft:is_pregnant') && $runtime->getComponent('minecraft:timer')->getTimeDownEvent() === 'menagerie:give_birth', 'conceiving starts the birth timer');
check($runtime->getProperty('menagerie:moss') === 1.0 && $runtime->getProperty('menagerie:litters') === 0, 'mossling property defaults');
$runtime->addComponentGroup('menagerie:sheared');
$runtime->setProperty('menagerie:moss', 0.0);
$runtime->trigger('menagerie:regrow');
check(!$runtime->hasComponentGroup('menagerie:sheared') && $runtime->getProperty('menagerie:moss') === 1.0, 'regrowing restores the moss');

// ---- Prism beetle: shell variants, paint groups replacing each other, colour data ----
$shells = [];
for($seed = 1; $seed <= 100; ++$seed){
	[, $runtime] = spawned(PrismBeetle::class, $seed);
	$shell = $runtime->getComponent('minecraft:variant')->getValue();
	$mark = $runtime->getComponent('minecraft:mark_variant')->getValue();
	check(count($runtime->getComponentGroups()) === 2 && $shell >= 0 && $shell <= 3 && ($mark === 0 || $mark === 1), 'one shell and one marking group');
	$shells[$shell] = ($shells[$shell] ?? 0) + 1;
}
ksort($shells);
check(array_keys($shells) === [0, 1, 2, 3] && $shells[0] > $shells[3], 'every shell appears, weighted toward the first: ' . json_encode($shells));
[$beetle, $runtime] = spawned(PrismBeetle::class, 7);
$runtime->trigger('menagerie:paint_azure');
check($runtime->getProperty('menagerie:paint') === 'azure' && $runtime->getProperty('menagerie:repaints') === 1, 'painting sets the enum property and counts repaints');
check($runtime->getComponent('minecraft:color')->getValue() === DyeColorIdMap::getInstance()->toId(DyeColor::BLUE) && $runtime->getComponent('minecraft:color2')->getValue() === DyeColorIdMap::getInstance()->toId(DyeColor::LIGHT_BLUE), 'azure sets minecraft:color and minecraft:color2');
$runtime->trigger('menagerie:paint_crimson');
check($runtime->hasComponentGroup('menagerie:paint_crimson') && !$runtime->hasComponentGroup('menagerie:paint_azure') && $runtime->getProperty('menagerie:repaints') === 2, 'a new paint replaces the old one');
$runtime->trigger('menagerie:wash');
check(!$runtime->hasComponent('minecraft:color') && !$runtime->hasComponent('minecraft:color2') && $runtime->getProperty('menagerie:paint') === 'natural', 'washing removes the paint');
check(count(array_filter(groups($runtime), static fn($g) => str_starts_with($g, 'menagerie:paint_'))) === 0, 'no paint group remains');

// ---- Ember wisp: counters, filters on properties, re-adding a group restores removed components ----
[$wisp, $runtime] = spawned(EmberWisp::class);
check(groups($runtime) === ['menagerie:burning'] && $runtime->getComponent('minecraft:attack')->getMaxDamage() === 4.0, 'wisps spawn burning');
$runtime->trigger('menagerie:landed_hit');
$runtime->trigger('menagerie:landed_hit');
check($runtime->getProperty('menagerie:heat') === 2 && !$runtime->hasComponentGroup('menagerie:flaring'), 'heat builds with each hit');
$runtime->trigger('menagerie:landed_hit');
check($runtime->hasComponentGroup('menagerie:flaring') && $runtime->getComponent('minecraft:attack')->getMinDamage() === 4.0 && $runtime->getComponent('minecraft:scale')->getValue() === 1.25, 'the third hit flares');
$runtime->trigger('menagerie:landed_hit');
check($runtime->getProperty('menagerie:heat') === 3, 'heat is clamped to its range');
$runtime->trigger('menagerie:spored');
check(!$runtime->hasComponentGroup('menagerie:flaring') && $runtime->getProperty('menagerie:heat') === 0, 'spores cool a flaring wisp through a trigger');
check($runtime->getComponent('minecraft:attack')?->getMaxDamage() === 4.0 && !$runtime->hasComponent('minecraft:scale'), 'removing flaring took the attack; re-adding burning restored it');
$runtime->trigger('menagerie:spored');
check(groups($runtime) === ['menagerie:burning'], 'the spored filter ignores wisps that are not flaring');
$runtime->trigger('menagerie:quench');
check(groups($runtime) === ['menagerie:sputtering'] && $runtime->hasComponent('minecraft:is_stunned') && $runtime->getComponent('minecraft:movement')->getValue() === 0.0, 'water quenches a wisp');
check(!$runtime->hasComponent('minecraft:attack') && $runtime->getComponent('minecraft:timer')->getTimeDownEvent() === 'menagerie:fizzle', 'a quenched wisp cannot attack and fizzles out');
$runtime->trigger('menagerie:quench');
check(groups($runtime) === ['menagerie:sputtering'], 'quench only runs once');

// ---- Sprout: an enum property driving a looping timer ----
[$sprout, $runtime] = spawned(Sprout::class);
check(groups($runtime) === ['menagerie:growing'] && $runtime->getProperty('menagerie:stage') === 'seedling', 'sprouts start growing as seedlings');
$timer = $runtime->getComponent('minecraft:timer');
check($timer->isLooping() && $timer->getMaxTime() === 8.0, 'growth uses a looping timer with a random interval');
for($i = 0; $i < 50; ++$i){
	$ticks = $timer->rollTicks();
	check($ticks >= 80 && $ticks <= 160, 'timer intervals are 4 to 8 seconds');
}
$runtime->trigger('menagerie:grow_tick');
check($runtime->getProperty('menagerie:stage') === 'bud' && $runtime->hasComponentGroup('menagerie:growing'), 'the first growth tick makes a bud');

// ---- Puffcap: sequences, closures that compute properties, triggers on the other entity ----
[$puffcap, $runtime] = spawned(Puffcap::class);
check(groups($runtime) === [] && $runtime->getProperty('menagerie:spores') === true && $runtime->getProperty('menagerie:puffed') === false, 'puffcap defaults');
$runtime->trigger('menagerie:poke');
check($runtime->hasComponentGroup('menagerie:puffed') && $runtime->getProperty('menagerie:puffed') === true && $runtime->getProperty('menagerie:strikes') === 1, 'poking puffs through a trigger');
check($runtime->hasComponent('minecraft:is_charged') && $runtime->getComponent('minecraft:knockback_resistance') !== null, 'puffed components');
$runtime->trigger('menagerie:struck');
check($runtime->getProperty('menagerie:strikes') === 2, 'a closure computes the new strike count');
$runtime->trigger('menagerie:harvest_stew');
check($runtime->getProperty('menagerie:spores') === false, 'harvesting uses up the spores');
$runtime->trigger('menagerie:deflate');
check(groups($runtime) === [] && $runtime->getProperty('menagerie:puffed') === false && $runtime->getProperty('menagerie:spores') === true, 'deflating resets the cap');
[$victim, $victimRuntime] = spawned(EmberWisp::class);
for($i = 0; $i < 3; ++$i){
	$victimRuntime->trigger('menagerie:landed_hit');
}
check($victimRuntime->hasComponentGroup('menagerie:flaring'), 'the wisp is flaring before the spores reach it');
$runtime->trigger('menagerie:puff', $victim);
check(!$victimRuntime->hasComponentGroup('menagerie:flaring') && $victimRuntime->getProperty('menagerie:heat') === 0, 'a puff triggers menagerie:spored on a monster that is the other entity');
[$beetle, $beetleRuntime] = spawned(PrismBeetle::class, 3);
$runtime->trigger('menagerie:deflate');
$runtime->trigger('menagerie:puff', $beetle);
check($runtime->getProperty('menagerie:strikes') === 4, 'the family filter skips the trigger for non-monsters');

// ---- Dusk stalker: random chance, state swaps by sensor events ----
for($seed = 1; ; ++$seed){
	mt_srand($seed);
	if(mt_rand(1, 5) !== 1){
		break;
	}
}
[$stalker, $runtime] = spawned(DuskStalker::class, $seed);
check(groups($runtime) === ['menagerie:dry_skin', 'menagerie:lurking'] && $runtime->getProperty('menagerie:leader') === false, 'a stalker that did not roll leader');
check($runtime->hasComponent('minecraft:burns_in_daylight') && $runtime->getComponent('minecraft:variant')->getValue() === 0, 'lurking stalkers burn in daylight');
$runtime->trigger('menagerie:prowl');
check(groups($runtime) === ['menagerie:dry_skin', 'menagerie:prowling'] && $runtime->getProperty('menagerie:mood') === 'prowling' && $runtime->getComponent('minecraft:attack')->getMaxDamage() === 6.0, 'prowling');
$runtime->trigger('menagerie:spored');
check($runtime->getProperty('menagerie:mood') === 'lurking', 'spores calm a prowling stalker');
$runtime->trigger('menagerie:prowl');
$runtime->trigger('menagerie:douse');
check(groups($runtime) === ['menagerie:lurking', 'menagerie:soaked'] && !$runtime->hasComponent('minecraft:burns_in_daylight') && $runtime->getProperty('menagerie:mood') === 'doused', 'water douses a stalker');
$runtime->trigger('menagerie:dry');
check(groups($runtime) === ['menagerie:dry_skin', 'menagerie:lurking'] && $runtime->getProperty('menagerie:mood') === 'lurking', 'drying out');

// ---- Trundle: defaultFunc, nested randomize with an empty entry, interaction groups ----
$trusts = [];
for($seed = 1; $seed <= 40; ++$seed){
	[, $runtime] = spawned(Trundle::class, $seed);
	$trust = $runtime->getProperty('menagerie:trust');
	check($trust >= 0.0 && $trust <= 0.3, 'starting trust comes from the default function');
	$trusts[(string) $trust] = true;
	check($runtime->hasComponentGroup('menagerie:calm') && count($runtime->getComponentGroups()) === 2 && $runtime->hasComponent('minecraft:skin_id'), 'calm with one coat');
}
check(count($trusts) > 5, 'the default function gives different starting trust');
$tamedEarly = 0;
for($seed = 1; $seed <= 100; ++$seed){
	[, $runtime] = spawned(Trundle::class, $seed);
	$runtime->setProperty('menagerie:trust', 0.0);
	$runtime->trigger('menagerie:offer_apple');
	if($runtime->getProperty('menagerie:tame')){
		++$tamedEarly;
		check($runtime->getProperty('menagerie:trust') === 1.0 && $runtime->hasComponent('minecraft:is_tamed'), 'taming sets trust to 1');
	}else{
		check($runtime->getProperty('menagerie:trust') === 0.25, 'an apple adds trust');
	}
}
check($tamedEarly > 10 && $tamedEarly < 45, "about one in four first apples tame ($tamedEarly of 100)");
[$trundle, $runtime] = spawned(Trundle::class, 5);
$runtime->setProperty('menagerie:trust', 0.0);
for($apples = 0; $apples < 4 && !$runtime->getProperty('menagerie:tame'); ++$apples){
	$runtime->trigger('menagerie:offer_apple');
}
check($runtime->getProperty('menagerie:tame') === true, 'four apples always tame');
$runtime->trigger('menagerie:fit_harness');
$runtime->trigger('menagerie:fit_chest');
check($runtime->hasComponent('minecraft:is_saddled') && $runtime->hasComponent('minecraft:is_chested'), 'harness and chest');
$runtime->trigger('menagerie:spook');
check($runtime->hasComponent('minecraft:out_of_control') && $runtime->getComponent('minecraft:movement')->getValue() === 0.4 && !$runtime->hasComponentGroup('menagerie:calm'), 'spooked');
$runtime->trigger('menagerie:spook');
check(count(array_filter($runtime->getComponentGroups(), static fn($g) => $g === 'menagerie:spooked')) === 1, 'spooking twice does nothing');
$runtime->trigger('menagerie:settle');
check($runtime->hasComponentGroup('menagerie:calm') && !$runtime->hasComponent('minecraft:out_of_control'), 'settling');

// ---- Scuttler: a CustomiesEntityTrait class on its own Living subclass ----
check(!is_subclass_of(Scuttler::class, customiesdevs\customies\entity\CustomiesLiving::class) && in_array(customiesdevs\customies\entity\CustomiesEntityTrait::class, (new ReflectionClass(Scuttler::class))->getTraitNames(), true), 'Scuttler uses the trait directly');
[$scuttler, $runtime] = spawned(Scuttler::class);
check(groups($runtime) === [] && $scuttler->canHop(), 'scuttlers hop until flipped');
$runtime->trigger('menagerie:flip');
check($runtime->getProperty('menagerie:flipped') === true && $runtime->hasComponent('minecraft:is_stunned') && !$scuttler->canHop(), 'flipped scuttlers stop hopping');

// ---- Plinth statue and waypoint: non-living entities ----
[$statue, $runtime] = spawned(PlinthStatue::class);
foreach([1, 2, 3, 0] as $pose){
	$runtime->trigger('menagerie:next_pose');
	check($runtime->getProperty('menagerie:pose') === $pose, 'poses cycle');
}
$runtime->trigger('menagerie:finish_jade');
check($runtime->getProperty('menagerie:finish') === 'jade', 'finish');
check($runtime->hasComponent('minecraft:is_stackable') && $runtime->hasComponent('minecraft:body_rotation_axis_aligned') && !$runtime->hasComponent('minecraft:instant_despawn'), 'statue components');
[$waypoint, $runtime] = spawned(Waypoint::class);
check($runtime->hasComponent('minecraft:transient') && $runtime->getComponent('minecraft:timer')->isLooping(), 'waypoints are transient and pulse');
for($i = 1; $i <= Waypoint::LIFETIME; ++$i){
	$runtime->trigger('menagerie:pulse');
	check($runtime->getProperty('menagerie:ttl') === Waypoint::LIFETIME - $i, 'ttl counts down');
	check(abs($runtime->getProperty('menagerie:glow') - (Waypoint::LIFETIME - $i) / Waypoint::LIFETIME) < 1e-6, 'glow follows ttl');
	check($runtime->hasComponent('minecraft:instant_despawn') === ($i === Waypoint::LIFETIME), 'expires at zero');
}
[$flicker, $runtime] = offlineEntity(Flicker::class);
$runtime->initialize();
check($runtime->hasComponent('minecraft:instant_despawn'), 'flickers despawn at once');

// ---- Rules: cancelling definition events ----
$rules = new MenagerieRules(4);
[$statue] = spawned(PlinthStatue::class);
$event = new CustomiesEntityTriggerEvent($statue, 'menagerie:pack_up', null);
$rules->onEntityTrigger($event);
check($event->isCancelled(), 'packing a statue needs a player with permission');
$event = new CustomiesEntityTriggerEvent($statue, 'menagerie:next_pose', null);
$rules->onEntityTrigger($event);
check(!$event->isCancelled(), 'other events are left alone');

// ---- Spawn and update packets ----
[$beetle, $runtime] = spawned(PrismBeetle::class, 11);
$runtime->trigger('menagerie:paint_verdant');
$add = roundTrip(AddActorPacket::create(1, 1, PrismBeetle::ID, new Vector3(0, 64, 0), null, 0, 0, 0, 0, [], [], $runtime->getSyncData(), [], null));
check($add->syncedProperties->getIntProperties() === [0 => 3], 'the spawn packet carries the paint as enum index 3');
$runtime->clearDirty();
[$puffcap, $runtime] = spawned(Puffcap::class);
$runtime->clearDirty();
$runtime->trigger('menagerie:poke');
$dirty = $runtime->takeDirtySyncData();
check($dirty !== null && $dirty->getIntProperties() === [0 => 1], 'only the changed synced property is sent: ' . json_encode($dirty?->getIntProperties()));
$set = roundTrip(SetActorDataPacket::create(1, [], $dirty, 0));
check($set->syncedProperties->getIntProperties() === [0 => 1], 'update packet');
check($runtime->takeDirtySyncData() === null, 'nothing is sent twice');

// ---- Persistence ----
[$trundle, $runtime] = spawned(Trundle::class, 9);
$runtime->trigger('menagerie:tame');
$runtime->trigger('menagerie:fit_chest');
$saved = $runtime->save();
[, $restored] = offlineEntity(Trundle::class);
$restored->load($saved);
check(groups($restored) === groups($runtime) && $restored->getProperties() === $runtime->getProperties(), 'groups and properties survive a save');
check($restored->hasComponent('minecraft:is_chested') && $restored->hasComponent('minecraft:is_tamed'), 'saved groups restore their components');

echo "PASS CustomiesEntities definitions: 11 entities, spawn eggs, identifier list, property packets, events and persistence\n";
