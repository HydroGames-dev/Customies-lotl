<?php
declare(strict_types=1);
// Bedrock version gates: explicit versions exercise future releases on the current host.
$root = $argv[1] ?? getenv('AXOLOTL_ROOT');
if(!$root || !is_file($root . '/vendor/autoload.php')){ fwrite(STDERR, "Usage: php tests/versions.php /path/to/axolotl-checkout-with-vendor\n"); exit(1); }
require $root . '/vendor/autoload.php';
spl_autoload_register(static function(string $class): void {
	$prefix = 'customiesdevs\\customies\\';
	if(str_starts_with($class, $prefix)){ require __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php'; }
});
function check(bool $ok, string $message): void { if(!$ok){ throw new RuntimeException($message); } }
function rejectsVersion(Closure $action, string $message): void {
	try { $action(); } catch(InvalidArgumentException){ return; }
	throw new RuntimeException($message);
}

use customiesdevs\customies\block\properties\Material;
use customiesdevs\customies\block\component\CollisionBoxComponent;
use customiesdevs\customies\network\BedrockVersion;
use customiesdevs\customies\network\RuntimeCompatibility;
use pocketmine\network\mcpe\protocol\ProtocolInfo;

foreach([
	'1.26.60' => '1.26.60',
	'1.26.70.21' => '1.26.70',
	'1.26' => '1.26.0',
	'26.60' => '1.26.60',
	'v26.60' => '1.26.60',
	'1.27.0' => '1.27.0'
] as $input => $expected){
	check(BedrockVersion::normalize($input) === $expected, "normalize($input) must be $expected");
}
foreach(['', 'abc', '1', '1.x.0', '26.60.30', 'v1.26.60', '1.26.60-beta'] as $invalid){
	rejectsVersion(static fn() => BedrockVersion::normalize($invalid), "accepted invalid version \"$invalid\"");
}

check(!BedrockVersion::isAtLeast('1.26.70', '1.26.60'), '26.60 is older than 26.70');
check(BedrockVersion::isAtLeast('1.26.70', '1.26.70.21'), 'preview builds of a release meet its gate');
check(BedrockVersion::isAtLeast('1.26.70', '1.26.100'), 'minor versions compare numerically, not as text');
check(BedrockVersion::isAtLeast('1.26.70', '1.27.0'), 'later releases keep earlier gates');
check(BedrockVersion::isAtLeast('1.26.60', '26.60'), 'display versions compare like network versions');

check(BedrockVersion::getCollisionBoxLimit('1.26.60') === 16, '26.60 allows sixteen collision boxes');
check(BedrockVersion::getCollisionBoxLimit('1.26.70') === 32, '1.26.70 allows thirty-two collision boxes');
check(BedrockVersion::getCollisionBoxLimit('1.27.0') === 32, 'later releases keep the higher limit');
check(CollisionBoxComponent::MAX_BOXES === 16, 'the public 26.60 constant must stay unchanged for existing callers');
rejectsVersion(static fn() => BedrockVersion::supports('unknown_feature'), 'accepted an unknown feature gate');

foreach(BedrockVersion::FEATURES as $feature => $minimum){
	check(BedrockVersion::normalize($minimum) === $minimum, "feature $feature needs a normalized network version");
}
check(BedrockVersion::host() === ProtocolInfo::MINECRAFT_VERSION_NETWORK, 'gates follow the host network version');
check(CollisionBoxComponent::getMaxBoxes() === BedrockVersion::getCollisionBoxLimit(), 'collision component must use the host gate');
check(RuntimeCompatibility::describe()['bedrock_features'] === BedrockVersion::describe(), 'doctor report must list version gates');
check(BedrockVersion::describe('1.26.70')['collision_box_32']['enabled'] && !BedrockVersion::describe('1.26.60')['collision_box_32']['enabled'], 'describe() reports per-version state');

// 1.26.70 clients receive the voxel-shape fields vanilla sends; 26.60 clients keep the two-field form.
$collision = (new CollisionBoxComponent())->addBox(customiesdevs\customies\block\properties\Box::defaultBox());
check(array_keys($collision->getValueFor('1.26.60')) === ['boxes', 'enabled'], '26.60 collision envelope is unchanged');
$withShape = $collision->getValueFor('1.26.70');
check($withShape['shape'] === '' && $withShape['useVoxelShapes'] === false, '1.26.70 collision envelope adds an empty voxel shape');
check(customiesdevs\customies\util\NBT::getTagType($withShape)->getTag('useVoxelShapes') instanceof pocketmine\nbt\tag\ByteTag, 'useVoxelShapes is a byte');
check(array_keys((new CollisionBoxComponent(false))->getValueFor('1.27.0')) === ['boxes', 'enabled', 'shape', 'useVoxelShapes'], 'disabled collisions carry the same fields');
check($collision->getValue() === $collision->getValueFor(BedrockVersion::host()), 'getValue() follows the host version');

// Item visual materials keep their own face dimming and random UV rotation flags.
$itemVisual = static fn(Material $m): int => (new customiesdevs\customies\block\component\ItemVisualComponent(new customiesdevs\customies\block\component\GeometryComponent(), [$m]))->getValue()['materialInstancesDescription']['materials'][$m->getTarget()]['packed_bools']->getValue();
check($itemVisual(new Material(Material::TARGET_ALL, 'stone')) === Material::FACE_DIMMING, 'default item visual flags are unchanged');
check($itemVisual(new Material(Material::TARGET_ALL, 'stone', face_dimming: false)) === 0, 'item visual must honor face_dimming: false');
check($itemVisual(new Material(Material::TARGET_ALL, 'stone', isotropic: true)) === (Material::FACE_DIMMING | Material::RANDOMIZE_UV_ROTATION), 'item visual must honor isotropic');
$projectile = (new customiesdevs\customies\item\component\ProjectileComponent(customiesdevs\customies\item\component\ProjectileComponent::NO_CRITICAL_HITS, 'minecraft:arrow'))->getValue();
check($projectile['minimum_critical_power'] === -1.0, 'projectiles can disable critical hits explicitly');

// show_ui_on_interaction is a 1.26.70 container field; earlier clients get the old container shape.
$noUi = new customiesdevs\customies\block\component\BlockEntityComponent(false, 9, false, null, false);
check(!array_key_exists('show_ui_on_interaction', $noUi->getValueFor('1.26.60')['container']), '26.60 containers never carry show_ui_on_interaction');
check($noUi->getValueFor('1.26.70')['container']['show_ui_on_interaction'] === false, '1.26.70 containers can hide their screen');
check(!array_key_exists('show_ui_on_interaction', (new customiesdevs\customies\block\component\BlockEntityComponent(false, 9))->getValueFor('1.27.0')['container']), 'the default (show the screen) is not sent');
check(customiesdevs\customies\util\NBT::getTagType($noUi->getValueFor('1.26.70'))->getCompoundTag('container')->getTag('show_ui_on_interaction') instanceof pocketmine\nbt\tag\ByteTag, 'show_ui_on_interaction is a byte');
check($noUi->getValue() === $noUi->getValueFor(BedrockVersion::host()), 'block entity getValue() follows the host version');
try {
	new customiesdevs\customies\block\component\BlockEntityComponent(false, null, false, null, false);
	throw new RuntimeException('accepted show_ui_on_interaction without a container');
} catch(InvalidArgumentException){
}

// Building 32 boxes must work exactly when the host allows it, and fail with the host's version otherwise.
$box = customiesdevs\customies\block\properties\Box::defaultBox();
$max = CollisionBoxComponent::getMaxBoxes();
$full = (new CollisionBoxComponent())->addBoxes(array_fill(0, $max, $box));
try {
	$full->addBox($box);
	throw new RuntimeException('accepted a box beyond the host limit');
} catch(InvalidArgumentException $e){
	check(str_contains($e->getMessage(), (string) $max) && str_contains($e->getMessage(), BedrockVersion::host()), 'limit errors must name the limit and host version');
}

echo 'PASS: Bedrock version gates on host ', BedrockVersion::host(), ' (collision limit ', $max, '); 1.26.70 and later raise it to 32.', PHP_EOL;
