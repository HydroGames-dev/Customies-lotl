<?php
declare(strict_types=1);
// The example's definitions on any host: client collision equals server collision in every state, models match the
// collision boxes, the version gate picks the box count, and every referenced asset exists.
// Usage: php tests/content.php /path/to/host
require dirname(__DIR__) . '/tools/bootstrap.php';
multiVersionBootstrap($argv, 'php tests/content.php /path/to/host');

use customiesdevs\customies\block\BlockPalette;
use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\block\component\CollisionBoxComponent;
use customiesdevs\customies\item\CustomiesItemFactory;
use customiesdevs\customies\item\ItemComponents;
use customiesdevs\customies\network\BedrockVersion;
use customiesdevs\customies\network\ProtocolRegistry;
use customiesdevs\customies\util\Diagnostics;
use customiesdevs\multiversion\{ClientForms, Content, ExampleBlock, MultiVersionPlugin, Shapes, SluiceGate, SurveyStaff, TerraceRamp, TrailRation};
use pocketmine\math\Facing;
use pocketmine\nbt\tag\CompoundTag;

function check(bool $ok, string $message): void { if(!$ok){ throw new RuntimeException($message); } }
/** @return list<list<float>> */
function boxesOf(?CompoundTag $collision): array {
	$boxes = [];
	foreach($collision?->getListTag('boxes') ?? [] as $box){
		$boxes[] = array_map(static fn(string $k): float => $box->getFloat($k), ['minX', 'minY', 'minZ', 'maxX', 'maxY', 'maxZ']);
	}
	return $boxes;
}
/** @param list<array<int|float>> $boxes @return list<list<float>> */
function floats(array $boxes): array { return array_map(static fn(array $b): array => array_map('floatval', $b), $boxes); }
/** @return list<list<float>> */
function server(ExampleBlock $block): array {
	return array_map(static fn($bb): array => [$bb->minX * 16, $bb->minY * 16, $bb->minZ * 16, $bb->maxX * 16, $bb->maxY * 16, $bb->maxZ * 16], (new ReflectionMethod($block, 'recalculateCollisionBoxes'))->invoke($block));
}

check(class_exists(MultiVersionPlugin::class), 'Plugin entry point must load');
Content::register();
$factory = CustomiesBlockFactory::getInstance();
$report = Diagnostics::report();
check($report['custom_blocks'] === 4 && $report['custom_block_states'] === 7 && $report['custom_item_entries'] === 6, 'Four blocks (seven states), two items and four block items are registered');

// The version gate decides the ramp's box count; without it, 32 boxes fail on hosts before 1.26.70.
$steps = TerraceRamp::steps();
check($steps === (BedrockVersion::supports('collision_box_32') ? 32 : 16), 'Terrace ramp uses 32 steps only where the host accepts 32 collision boxes');
try{
	Shapes::component(Shapes::terrace(32));
	check(BedrockVersion::supports('collision_box_32'), '32 boxes must be rejected before 1.26.70');
}catch(InvalidArgumentException){
	check(!BedrockVersion::supports('collision_box_32'), '32 boxes must be accepted from 1.26.70');
}

// Client definitions: base collision and the open permutation, as Customies builds them for this host.
$definitions = [];
foreach($factory->getBlockPaletteEntries() as $entry){
	$root = $entry->getStates()->getRoot();
	$definitions[$entry->getName()]['default'] = boxesOf($root->getCompoundTag('components')?->getCompoundTag('minecraft:collision_box'));
	foreach($root->getListTag('permutations') ?? [] as $permutation){
		$collision = $permutation->getCompoundTag('components')?->getCompoundTag('minecraft:collision_box');
		if($collision !== null){ $definitions[$entry->getName()][$permutation->getString('condition')] = boxesOf($collision); }
	}
	$shapeFields = $root->getCompoundTag('components')?->getCompoundTag('minecraft:collision_box')?->getTag('shape') !== null;
	check($shapeFields === BedrockVersion::supports('collision_box_shape'), "{$entry->getName()}: shape fields only on 1.26.70 hosts");
}
check(array_keys($definitions) === array_keys(Content::BLOCKS), 'Every example block has a definition');
$expected = [
	'mvshow:survey_marker' => ['default' => Shapes::SURVEY_MARKER],
	'mvshow:trellis_planter' => ['default' => Shapes::TRELLIS_PLANTER],
	'mvshow:sluice_gate' => ['default' => Shapes::SLUICE_GATE_CLOSED, "q.block_state('mvshow:open')" => Shapes::SLUICE_GATE_OPEN],
	'mvshow:terrace_ramp' => ['default' => Shapes::terrace($steps)]
];
foreach($expected as $name => $forms){
	check(array_keys($definitions[$name]) === array_keys($forms), "$name: collision is set on the expected permutations");
	foreach($forms as $key => $boxes){ check($definitions[$name][$key] === floats($boxes), "$name ($key): client boxes keep the voxel coordinates of Shapes"); }
}

// Server collision equals client collision in every state. The turned gate uses the quarter-turned boxes.
$stateCount = 0;
foreach(Content::BLOCKS as $name => $_){
	foreach($factory->get($name)->generateStatePermutations() as $block){
		check($block instanceof ExampleBlock, "$name: example block class");
		++$stateCount;
		$open = $block instanceof SluiceGate && $block->isOpen();
		$client = $definitions[$name][$open ? "q.block_state('mvshow:open')" : 'default'];
		if($block instanceof SluiceGate && $block->getState(SluiceGate::AXIS)->getCurrentValue() === 'z'){ $client = floats(Shapes::quarterTurn($client)); }
		check(server($block) === $client, "$name: server and client collision agree in every state");
	}
}
check($stateCount === count(BlockPalette::getInstance()->getCustomStates()), 'Every palette state was checked');
$turned = floats(Shapes::quarterTurn(Shapes::SLUICE_GATE_CLOSED));
check(floats(Shapes::quarterTurn(Shapes::quarterTurn(Shapes::quarterTurn($turned)))) === floats(Shapes::SLUICE_GATE_CLOSED), 'Four quarter turns return the gate');
$sorted = static function(array $boxes): array { sort($boxes); return $boxes; };
check($sorted(floats(Shapes::quarterTurn(Shapes::SLUICE_GATE_CLOSED))) === $sorted(floats(array_map(static fn(array $b): array => [$b[2], $b[1], 16 - $b[3], $b[5], $b[4], 16 - $b[0]], Shapes::SLUICE_GATE_CLOSED))), 'The gate is symmetric under both quarter turns, so the client turn direction does not matter');
check(SluiceGate::axisFacing(Facing::NORTH) === 'x' && SluiceGate::axisFacing(Facing::EAST) === 'z', 'The closed panel faces the placing player');

// Models: same voxels as the collision, with the trellis cut at the 16-pixel model height and the ramp's 16 visual steps.
$pack = dirname(__DIR__) . '/resource_pack';
$models = [];
foreach(glob($pack . '/models/blocks/*.geo.json') as $path){
	$geometry = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR)['minecraft:geometry'][0];
	$cubes = [];
	foreach($geometry['bones'] as $bone){
		foreach($bone['cubes'] as $cube){
			[$x, $y, $z] = $cube['origin']; [$w, $h, $d] = $cube['size'];
			$cubes[] = [8.0 - $x - $w, (float) $y, $z + 8.0, 8.0 - $x, (float) ($y + $h), $z + $d + 8.0];
		}
	}
	$models[$geometry['description']['identifier']] = $cubes;
}
$clip = static fn(array $boxes): array => array_map(static fn(array $b): array => [$b[0], $b[1], $b[2], $b[3], min(16.0, $b[4]), $b[5]], floats($boxes));
check($models['geometry.mvshow.survey_marker'][0] === floats(Shapes::SURVEY_MARKER)[0] && count($models['geometry.mvshow.survey_marker']) === 2, 'Survey marker model: the collision slab plus a pin');
check($models['geometry.mvshow.trellis_planter'] === $clip(Shapes::TRELLIS_PLANTER), 'Trellis planter model matches its collision up to 16 pixels');
check($models['geometry.mvshow.sluice_gate_closed'] === floats(Shapes::SLUICE_GATE_CLOSED) && $models['geometry.mvshow.sluice_gate_open'] === floats(Shapes::SLUICE_GATE_OPEN), 'Sluice gate models match both collision states');
check($models['geometry.mvshow.terrace_ramp'] === floats(Shapes::terrace(16)), 'Terrace ramp model has 16 steps');
foreach(Shapes::terrace($steps) as $box){
	check(array_filter($models['geometry.mvshow.terrace_ramp'], static fn(array $c): bool => $c[0] <= $box[0] && $c[1] <= $box[1] && $c[2] <= $box[2] && $box[3] <= $c[3] && $box[4] <= $c[4] && $box[5] <= $c[5]) !== [], 'Every ramp collision step lies inside a visual step');
}

// Every geometry, material and icon the definitions reference exists in the pack.
$terrain = json_decode(file_get_contents($pack . '/textures/terrain_texture.json'), true, flags: JSON_THROW_ON_ERROR)['texture_data'];
$itemAtlas = json_decode(file_get_contents($pack . '/textures/item_texture.json'), true, flags: JSON_THROW_ON_ERROR)['texture_data'];
$references = 0;
foreach($factory->getBlockPaletteEntries() as $entry){
	$root = $entry->getStates()->getRoot();
	foreach([$root->getCompoundTag('components'), ...array_map(static fn($p) => $p->getCompoundTag('components'), $root->getListTag('permutations')?->getValue() ?? [])] as $components){
		$geometry = $components?->getCompoundTag('minecraft:geometry')?->getString('identifier');
		if($geometry !== null){ check(isset($models[$geometry]), "{$entry->getName()}: geometry $geometry exists"); ++$references; }
		foreach($components?->getCompoundTag('minecraft:material_instances')?->getCompoundTag('materials')?->getValue() ?? [] as $material){
			$texture = $material->getString('texture');
			check(isset($terrain[$texture]) && is_file($pack . '/' . $terrain[$texture]['textures'] . '.png'), "{$entry->getName()}: texture $texture exists");
			++$references;
		}
	}
}
foreach(Content::ITEMS as $name => $_){
	$item = CustomiesItemFactory::getInstance()->get($name);
	check($item instanceof ItemComponents, "$name has components");
	$icon = $item->getComponent('minecraft:icon')->getValue()['textures']['default'];
	check(isset($itemAtlas[$icon]) && is_file($pack . '/' . $itemAtlas[$icon]['textures'] . '.png'), "$name: icon $icon exists");
	++$references;
}
$staff = CustomiesItemFactory::getInstance()->get('mvshow:survey_staff');
check($staff instanceof SurveyStaff && $staff->getMaxStackSize() === 1 && $staff->getComponent('minecraft:durability')->getValue()['max_durability'] === $staff->getMaxDurability() && count($staff->getComponents()) === 13, 'Survey staff: 13 components, server stack size and durability match');
$ration = CustomiesItemFactory::getInstance()->get('mvshow:trail_ration');
check($ration instanceof TrailRation && $ration->getComponent('minecraft:food')->getValue()['nutrition'] === $ration->getFoodRestore() && count($ration->getComponents()) === 8, 'Trail ration: 8 components, server and client nutrition match');

// The pack declares the version the plugin checks against, and the check flags a server that accepts older clients.
$manifest = json_decode(file_get_contents($pack . '/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
check(implode('.', $manifest['header']['min_engine_version']) === Content::PACK_MIN_ENGINE_VERSION, 'manifest.json min_engine_version matches Content::PACK_MIN_ENGINE_VERSION');
$oldest = ProtocolRegistry::getMinecraftVersion(ProtocolRegistry::getAcceptedProtocols()[0]);
check(MultiVersionPlugin::packWarnings($oldest) === [], "The pack's min_engine_version covers the oldest accepted client ($oldest)");
check(count(MultiVersionPlugin::packWarnings('1.19.80')) === 1, 'A server accepting clients older than the pack gets a warning');
foreach(ProtocolRegistry::getAcceptedProtocols() as $protocol){ check(count(ClientForms::lines($protocol)) === 3, "Client description for protocol $protocol"); }

check($references === 11, "Five geometries, four block textures and two icons are referenced, found $references");
printf("PASS: %d blocks (%d states) with server collision equal to client collision in every state, models match, ramp %d steps (host %s, collision limit %d); %d items; %d asset references resolve; pack min_engine_version %s covers clients from %s.%s",
	count(Content::BLOCKS), $stateCount, $steps, BedrockVersion::host(), CollisionBoxComponent::getMaxBoxes(), count(Content::ITEMS), $references, Content::PACK_MIN_ENGINE_VERSION, $oldest, PHP_EOL);
