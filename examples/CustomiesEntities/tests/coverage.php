<?php
declare(strict_types=1);
// Fails if the example stops using any entity component class, property type or event feature of the library.
// Component and property classes are discovered from src/entity, so a new class must also be used here.
//     php tests/coverage.php /path/to/axolotl-checkout-with-vendor
require __DIR__ . '/bootstrap.php';

use customiesdevs\customies\entity\component as C;
use customiesdevs\customies\entity\CustomiesEntity;
use customiesdevs\customies\entity\CustomiesEntityFactory;
use customiesdevs\customies\entity\CustomiesEntityTrait;
use customiesdevs\customies\entity\CustomiesLiving;
use customiesdevs\customies\entity\EntityDefinition;
use customiesdevs\customies\entity\event\CustomiesEntityTriggerEvent;
use customiesdevs\customies\entity\event\EntityEvent;
use customiesdevs\customies\entity\event\EntityFilter;
use customiesdevs\customies\entity\property\EntityProperty;
use customiesdevs\entities\Menagerie;
use customiesdevs\entities\MenagerieRules;

$failures = [];
function need(bool $condition, string $message): void {
	global $failures;
	if(!$condition){
		$failures[] = $message;
	}
}

/** @return list<class-string> Instantiable classes in a library folder that implement or extend $base. */
function libraryClasses(string $folder, string $namespace, string $base): array {
	$classes = [];
	foreach(glob(REPOSITORY_ROOT . "/src/entity/$folder/*.php") as $file){
		$class = $namespace . '\\' . basename($file, '.php');
		$reflection = new ReflectionClass($class);
		if($reflection->isInstantiable() && $reflection->isSubclassOf($base)){
			$classes[] = $class;
		}
	}
	sort($classes);
	return $classes;
}

function privateValue(object $object, string $property): mixed {
	return (new ReflectionProperty($object, $property))->getValue($object);
}

Menagerie::registerAll();
$factory = CustomiesEntityFactory::getInstance();
/** @var array<string, EntityDefinition> $definitions */
$definitions = [];
foreach(Menagerie::ENTITIES as $class){
	$definitions[$class::getNetworkTypeId()] = $factory->getDefinition($class::getNetworkTypeId());
}

// ---- Every component class, in base components or a group ----
/** @var list<C\EntityComponent> $components */
$components = [];
$overrides = [];
foreach($definitions as $id => $definition){
	foreach($definition->getComponents() as $component){
		$components[] = $component;
	}
	foreach($definition->getComponentGroups() as $group => $groupComponents){
		foreach($groupComponents as $component){
			$components[] = $component;
			if(isset($definition->getComponents()[$component->getName()])){
				$overrides[] = "$id $group {$component->getName()}";
			}
		}
	}
}
$used = array_unique(array_map(static fn(object $component) => $component::class, $components));
$all = libraryClasses('component', 'customiesdevs\\customies\\entity\\component', C\EntityComponent::class);
// Data (dummy) components only set actor metadata. minecraft:fire_immune is a flag too, but the server acts on it.
$dummy = array_values(array_filter($all, static fn(string $class) => $class !== C\FireImmuneComponent::class && (is_subclass_of($class, C\FlagComponent::class) || is_subclass_of($class, C\IntDataComponent::class))));
$behaviour = array_values(array_diff($all, $dummy));
foreach($all as $class){
	need(in_array($class, $used, true), "component $class is not used by any example entity");
}
need(count($behaviour) >= 21 && count($dummy) >= 27, 'expected at least 21 behaviour and 27 data components, found ' . count($behaviour) . ' and ' . count($dummy));
need(count($overrides) > 0, 'no component group overrides a base component');

// ---- Component options ----
$byName = static fn(string $class) => array_values(array_filter($components, static fn(object $c) => $c instanceof $class));
$loot = array_map(static fn(C\LootComponent $c) => privateValue($c, 'drops') instanceof Closure, $byName(C\LootComponent::class));
need(in_array(true, $loot, true) && in_array(false, $loot, true), 'minecraft:loot is used with an item list and with a closure');
$xp = array_map(static fn(C\ExperienceRewardComponent $c) => privateValue($c, 'onDeath') instanceof Closure, $byName(C\ExperienceRewardComponent::class));
need(in_array(true, $xp, true) && in_array(false, $xp, true), 'minecraft:experience_reward is used with a number and with a closure');
$damage = [];
foreach($byName(C\DamageSensorComponent::class) as $sensor){
	foreach($sensor->getTriggers() as $trigger){
		$damage['deals_' . $trigger->getDealsDamage()] = true;
		if($trigger->getCause() === null){ $damage['any cause'] = true; }
		if($trigger->getDamageMultiplier() !== 1.0){ $damage['multiplier'] = true; }
		if($trigger->getDamageModifier() !== 0.0){ $damage['modifier'] = true; }
		if($trigger->getFilter() !== null){ $damage['filter'] = true; }
		if($trigger->getOnDamage() !== null){ $damage['event'] = true; }
	}
}
foreach(['deals_yes', 'deals_no', 'deals_no_but_side_effects_apply', 'any cause', 'multiplier', 'modifier', 'filter', 'event'] as $feature){
	need(($damage[$feature] ?? null) === true, "damage sensor feature '$feature' is not used");
}
$interact = [];
foreach($byName(C\InteractComponent::class) as $component){
	foreach($component->getInteractions() as $interaction){
		if($interaction->isUseItem()){ $interact['use_item'] = true; }
		if($interaction->getHurtItem() > 0){ $interact['hurt_item'] = true; }
		if($interaction->getTransformToItem() !== null){ $interact['transform_to_item'] = true; }
		if($interaction->getInteractText() !== ''){ $interact['interact_text'] = true; }
		if($interaction->getFilter() !== null){ $interact['filter'] = true; }
	}
}
foreach(['use_item', 'hurt_item', 'transform_to_item', 'interact_text', 'filter'] as $feature){
	need(isset($interact[$feature]), "interaction option '$feature' is not used");
}
$timers = $byName(C\TimerComponent::class);
need(count(array_filter($timers, static fn($t) => $t->isLooping())) > 0 && count(array_filter($timers, static fn($t) => !$t->isLooping())) > 0, 'looping and one-shot timers');
need(count(array_filter($timers, static fn($t) => $t->getMaxTime() !== null)) > 0, 'a timer with a random interval');
need(count(array_filter($byName(C\EnvironmentSensorComponent::class), static fn($s) => $s->getIntervalTicks() > 1 && count($s->getTriggers()) > 1)) > 0, 'an environment sensor with several triggers and an interval');
need(count(array_filter($byName(C\AgeableComponent::class), static fn($a) => count($a->getFeedItems()) > 1)) > 0, 'an ageable component with feed items');
$nameable = array_map(static fn($n) => [$n->isAlwaysShow(), $n->allowsNameTagRenaming()], $byName(C\NameableComponent::class));
need(in_array([true, true], $nameable, true) && in_array([false, false], $nameable, true), 'nameable with and without name tags');
need(count(array_filter($byName(C\PhysicsComponent::class), static fn($p) => !$p->hasCollision())) > 0, 'physics without collision');

// ---- Every property type, synced and server-only, plus a default function ----
$properties = [];
$defaultFunc = false;
foreach($definitions as $definition){
	foreach($definition->getProperties() as $property){
		$properties[$property::class][$property->isClientSync() ? 'synced' : 'server-only'] = true;
		$defaultFunc = $defaultFunc || (new ReflectionProperty(EntityProperty::class, 'defaultFunc'))->getValue($property) !== null;
	}
}
foreach(libraryClasses('property', 'customiesdevs\\customies\\entity\\property', EntityProperty::class) as $class){
	need(isset($properties[$class]['synced']), "$class is not used as a client-synced property");
	need(isset($properties[$class]['server-only']), "$class is not used as a server-only property");
}
need($defaultFunc, 'no property uses a default function');

// ---- Event features ----
$features = [];
$walk = static function(EntityEvent $event, bool $nested) use (&$walk, &$features): void {
	if($event->getFilter() !== null){ $features['filter'] = true; }
	if($event->getAddGroups() !== []){ $features['add groups'] = true; }
	if($event->getRemoveGroups() !== []){ $features['remove groups'] = true; }
	if($event->getAddGroups() !== [] && $event->getRemoveGroups() !== []){ $features['replace groups'] = true; }
	foreach($event->getSetProperties() as $value){
		$features[$value instanceof Closure ? 'set property from closure' : 'set property value'] = true;
	}
	foreach($event->getTriggers() as [, $target]){
		$features["trigger $target"] = true;
	}
	if($event->getCallbacks() !== []){ $features['run callback'] = true; }
	if($event->getSequence() !== []){ $features['sequence'] = true; }
	if($event->getRandomize() !== []){
		$features['randomize'] = true;
		foreach($event->getRandomize() as $option){
			if($option->getWeight() !== 1.0){ $features['weights'] = true; }
			if($option->isEmpty()){ $features['empty randomize entry'] = true; }
		}
	}
	if($nested && ($event->getSequence() !== [] || $event->getRandomize() !== [])){ $features['nested'] = true; }
	foreach([...$event->getSequence(), ...$event->getRandomize()] as $child){
		$walk($child, true);
	}
};
$spawnEvents = 0;
foreach($definitions as $definition){
	foreach($definition->getEvents() as $name => $event){
		$walk($event, false);
		$spawnEvents += $name === EntityDefinition::EVENT_ENTITY_SPAWNED ? 1 : 0;
	}
}
foreach(['filter', 'add groups', 'remove groups', 'replace groups', 'set property value', 'set property from closure', 'trigger self', 'trigger other', 'run callback', 'sequence', 'randomize', 'weights', 'empty randomize entry', 'nested'] as $feature){
	need(isset($features[$feature]), "event feature '$feature' is not used");
}
need($spawnEvents >= 5, 'several entities use minecraft:entity_spawned');

// ---- Every EntityFilter helper appears in the example source ----
$source = '';
foreach(glob(EXAMPLE_ROOT . '/src/*.php') as $file){
	$source .= file_get_contents($file);
}
$helpers = array_filter((new ReflectionClass(EntityFilter::class))->getMethods(ReflectionMethod::IS_STATIC), static fn(ReflectionMethod $m) => $m->isPublic());
foreach($helpers as $method){
	need(str_contains($source, 'EntityFilter::' . $method->getName() . '('), "EntityFilter::{$method->getName()}() is not used");
}
need(str_contains($source, 'EntityFilter::SUBJECT_OTHER') && str_contains($source, 'EntityEvent::TARGET_OTHER'), 'other-entity filter subjects and trigger targets');

// ---- Entity class kinds and the trigger event ----
$kinds = [];
foreach(Menagerie::ENTITIES as $class){
	if(is_subclass_of($class, CustomiesLiving::class)){
		$kinds['CustomiesLiving'] = true;
	}elseif(is_subclass_of($class, CustomiesEntity::class)){
		$kinds['CustomiesEntity'] = true;
	}elseif(in_array(CustomiesEntityTrait::class, (new ReflectionClass($class))->getTraitNames(), true)){
		$kinds['own class with CustomiesEntityTrait'] = true;
	}
}
foreach(['CustomiesLiving', 'CustomiesEntity', 'own class with CustomiesEntityTrait'] as $kind){
	need(isset($kinds[$kind]), "no example entity is a $kind");
}
$handler = new ReflectionMethod(MenagerieRules::class, 'onEntityTrigger');
need((string) $handler->getParameters()[0]->getType() === CustomiesEntityTriggerEvent::class, 'MenagerieRules listens for CustomiesEntityTriggerEvent');

// ---- Documentation and resource pack cover every entity ----
$readme = (string) file_get_contents(EXAMPLE_ROOT . '/README.md');
foreach($definitions as $id => $definition){
	need(str_contains($readme, "`$id`"), "README.md does not describe $id");
	$file = EXAMPLE_ROOT . '/resource_pack/entity/' . substr($id, 10) . '.entity.json';
	$client = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
	need(($client['minecraft:client_entity']['description']['identifier'] ?? null) === $id, "no client entity file for $id");
}

if($failures !== []){
	fwrite(STDERR, "Coverage gaps:\n - " . implode("\n - ", $failures) . "\n");
	exit(1);
}
printf("PASS CustomiesEntities coverage: %d behaviour and %d data components, %d property types (synced and server-only), %d event features, %d filter helpers\n",
	count($behaviour), count($dummy), count($properties), count($features), count($helpers));
