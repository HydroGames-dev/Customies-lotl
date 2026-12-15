<?php
declare(strict_types=1);
// Bugs PHPStan found (phpstan.neon.dist), each checked on every host so it cannot come back.
$root = $argv[1] ?? getenv('AXOLOTL_ROOT');
if(!$root || !is_file($root . '/vendor/autoload.php')){ fwrite(STDERR, "Usage: php tests/fixes.php /path/to/axolotl-checkout-with-vendor\n"); exit(1); }
require $root . '/vendor/autoload.php';
spl_autoload_register(static function(string $class): void {
	$prefix = 'customiesdevs\\customies\\';
	if(str_starts_with($class, $prefix)){ require __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php'; }
});
function check(bool $ok, string $message): void { if(!$ok){ throw new RuntimeException($message); } }
/** @param class-string<Throwable> $type */
function throws(Closure $action, string $type, string $message): Throwable {
	try { $action(); } catch(Throwable $e){
		check($e instanceof $type, "$message: expected $type, got " . $e::class . ': ' . $e->getMessage());
		return $e;
	}
	throw new RuntimeException("$message: nothing was thrown");
}

use customiesdevs\customies\block\component\SelectionBoxComponent;
use customiesdevs\customies\block\states\BlockState;
use customiesdevs\customies\block\states\BlockStatesTrait;
use customiesdevs\customies\block\traits\MultiBlockTrait;
use customiesdevs\customies\item\component\FoodComponent;
use customiesdevs\customies\item\component\UseAnimationComponent;
use customiesdevs\customies\item\CreativeInventoryInfo;
use customiesdevs\customies\item\properties\EffectType;
use customiesdevs\customies\util\NBT;
use pocketmine\inventory\CreativeCategory;
use pocketmine\inventory\CreativeGroup;
use pocketmine\inventory\CreativeInventory;
use pocketmine\item\VanillaItems;
use pocketmine\lang\KnownTranslationKeys;
use pocketmine\lang\Translatable;

// Creative groups. Another plugin's group with a plain string name used to crash the first lookup, and every item
// that named the same new group got a group of its own, so the client showed one group per item.
$plain = new CreativeGroup('Plain string group', VanillaItems::STICK());
CreativeInventory::getInstance()->add(VanillaItems::STICK(), CreativeCategory::ITEMS, $plain);
check(CreativeInventoryInfo::get('Plain string group') === $plain, 'a group with a plain string name must be found by that name');
$info = new CreativeInventoryInfo(CreativeInventoryInfo::CATEGORY_ITEMS, 'itemGroup.name.customies_fixes');
foreach([VanillaItems::APPLE(), VanillaItems::BREAD(), VanillaItems::CARROT()] as $item){
	CreativeInventoryInfo::registerCreativeInfo($item, $info);
}
$groups = [];
foreach(CreativeInventory::getInstance()->getAllEntries() as $entry){
	$name = $entry->getGroup()?->getName();
	if($name instanceof Translatable && $name->getText() === 'itemGroup.name.customies_fixes'){
		$groups[spl_object_id($entry->getGroup())] = true;
	}
}
check(count($groups) === 1, 'items that name the same new creative group must share one group, found ' . count($groups));
check(CreativeInventoryInfo::get('itemGroup.name.customies_fixes') !== null, 'a new creative group must be remembered');
// A group another plugin adds after Customies first read the Creative Inventory used to be missed, and the next item
// naming it got a second group of the same name.
$late = new CreativeGroup(new Translatable('itemGroup.name.customies_late'), VanillaItems::STICK());
CreativeInventory::getInstance()->add(VanillaItems::DIAMOND(), CreativeCategory::ITEMS, $late);
CreativeInventoryInfo::registerCreativeInfo(VanillaItems::EMERALD(), new CreativeInventoryInfo(CreativeInventoryInfo::CATEGORY_ITEMS, 'itemGroup.name.customies_late'));
$lateGroups = [];
foreach(CreativeInventory::getInstance()->getAllEntries() as $entry){
	$name = $entry->getGroup()?->getName();
	if($name instanceof Translatable && $name->getText() === 'itemGroup.name.customies_late'){
		$lateGroups[spl_object_id($entry->getGroup())] = true;
	}
}
check(count($lateGroups) === 1 && isset($lateGroups[spl_object_id($late)]), 'an item must join a group another plugin added later, found ' . count($lateGroups) . ' group(s)');

// Food effects: invisibility had no translation key, so adding it threw UnhandledMatchError.
foreach(EffectType::cases() as $effect){
	check($effect->getDescriptionId() !== '', "effect {$effect->name} needs a description ID");
}
check(EffectType::INVISIBILITY->getDescriptionId() === KnownTranslationKeys::POTION_INVISIBILITY, 'invisibility translation key');
(new FoodComponent())->addEffect(EffectType::INVISIBILITY, 30);

// Use animations: an unknown name reached an undefined array key while the item registered.
check((new UseAnimationComponent(UseAnimationComponent::ANIMATION_BRUSH))->getPropertyMapping() === ['use_animation' => 12], 'brush is animation 12');
check((new UseAnimationComponent())->getPropertyMapping() === ['use_animation' => 0], 'none is animation 0');
$e = throws(static fn() => new UseAnimationComponent('glide'), InvalidArgumentException::class, 'unknown use animation');
check(str_contains($e->getMessage(), 'spyglass'), 'the use animation error must list the valid names');

// Selection boxes: passing null for origin or size threw TypeError instead of using the defaults.
check((new SelectionBoxComponent(false, null, null))->getValue() === [
	'enabled' => false, 'origin' => [-8.0, 0.0, -8.0], 'size' => [16.0, 16.0, 16.0]
], 'null origin and size mean the full block');

// Multi-blocks: an unknown direction threw UnhandledMatchError.
$multi = MultiBlockTrait::create('north', 2);
check($multi->getOffsetForPart(1, 'east')->equals(new pocketmine\math\Vector3(1, 0, 0)), 'east offset');
throws(static fn() => $multi->getOffsetForPart(1, 'sideways'), InvalidArgumentException::class, 'unknown multi-block direction');

// requireState() replaces getState()->... where a missing state used to be a null-method Error.
$holder = new class {
	use BlockStatesTrait;
};
$holder->addState(BlockState::bool('test:lit'));
check($holder->requireState('test:lit')->getCurrentValue() === false, 'requireState returns the state');
$e = throws(static fn() => $holder->requireState('test:missing'), LogicException::class, 'missing state');
check(str_contains($e->getMessage(), 'test:missing'), 'the missing state error must name the state');

// NBT::tag() names what could not be converted instead of passing null on to a TypeError.
check(NBT::tag(['a' => 1], 'test value') instanceof pocketmine\nbt\tag\CompoundTag, 'arrays convert');
$e = throws(static fn() => NBT::tag(new stdClass(), "item property 'x'"), InvalidArgumentException::class, 'unconvertible NBT');
check(str_contains($e->getMessage(), "item property 'x'") && str_contains($e->getMessage(), 'stdClass'), 'the NBT error must name the value');

echo "Static analysis fixes passed\n";
