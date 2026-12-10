<?php
declare(strict_types=1);
// Registers every CustomiesPreview specimen on one host and checks the version-gated behavior for that host:
// collision box counts, show_ui_on_interaction, sounds, the converted classes, models and pack references.
$axolotl = $argv[1] ?? getenv('AXOLOTL_ROOT');
if(!$axolotl || !is_file($axolotl . '/vendor/autoload.php')){ fwrite(STDERR, "Usage: php tests/verify.php /path/to/axolotl-checkout\n"); exit(1); }
require $axolotl . '/vendor/autoload.php';
$example = dirname(__DIR__);
$repository = dirname($example, 2);
require $example . '/src/PreviewContent.php';
$prefixes = ['customiesdevs\\customies\\' => $repository . '/src/', 'customiesdevs\\preview\\' => $example . '/src/'];
foreach(customiesdevs\preview\PreviewContent::convertedNamespaces($example . '/converted') as $namespace => $directory){ $prefixes[$namespace . '\\'] = $directory . '/'; }
spl_autoload_register(static function(string $class) use ($prefixes): void {
	foreach($prefixes as $prefix => $base){
		if(str_starts_with($class, $prefix)){ require $base . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php'; return; }
	}
});
function check(bool $condition, string $message): void { if(!$condition){ throw new RuntimeException($message); } }

use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\block\component\CollisionBoxComponent;
use customiesdevs\customies\block\properties\Box;
use customiesdevs\customies\item\{CustomiesItemFactory, ItemComponents};
use customiesdevs\customies\item\properties\SoundEvent;
use customiesdevs\customies\network\BedrockVersion;
use customiesdevs\preview\{ChimeBlock, FrostLocker, LockerInventory, LockerMenu, LockerTile, PreviewContent, PreviewSounds, RimeDome, VersionReport};
use pocketmine\block\tile\TileFactory;
use pocketmine\item\VanillaItems;
use pocketmine\nbt\tag\{ByteTag, CompoundTag, FloatTag, ListTag};
use pocketmine\network\mcpe\protocol\types\LevelSoundEvent;
use pocketmine\world\Position;

$host = BedrockVersion::host();
$modern = BedrockVersion::isAtLeast('1.26.70');
$max = CollisionBoxComponent::getMaxBoxes();
check($max === ($modern ? 32 : 16), "host $host must allow " . ($modern ? 32 : 16) . " collision boxes, got $max");

TileFactory::getInstance()->register(LockerTile::class, [LockerTile::SAVE_ID, 'preview:frost_locker']);
PreviewContent::register();

/** @return CompoundTag the networked components of one registered block */
function components(string $identifier): CompoundTag {
	foreach(CustomiesBlockFactory::getInstance()->getBlockPaletteEntries() as $entry){
		if($entry->getName() === $identifier){ return $entry->getStates()->getRoot()->getCompoundTag('components'); }
	}
	throw new RuntimeException("$identifier is not in the block palette");
}
/** @return list<array{float, float, float, float, float, float}> boxes of a networked collision_box, in pixels */
function networkBoxes(CompoundTag $components): array {
	$boxes = [];
	foreach($components->getCompoundTag('minecraft:collision_box')->getListTag('boxes') as $box){
		$boxes[] = array_map(static fn(string $k): float => $box->getFloat($k), ['minX', 'minY', 'minZ', 'maxX', 'maxY', 'maxZ']);
	}
	return $boxes;
}
/** Server collision boxes, in pixels, without needing a world position. */
function serverBoxes(pocketmine\block\Block $block): array {
	$method = new ReflectionMethod($block, 'recalculateCollisionBoxes');
	return array_map(static fn($bb): array => [$bb->minX * 16, $bb->minY * 16, $bb->minZ * 16, $bb->maxX * 16, $bb->maxY * 16, $bb->maxZ * 16], $method->invoke($block));
}
/** Model cubes as voxel min/max boxes (geometry X is mirrored: voxel X = 8 - geometry X). */
function modelBoxes(string $file): array {
	$model = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
	$boxes = [];
	foreach($model['minecraft:geometry'][0]['bones'][0]['cubes'] as $cube){
		[$x, $y, $z] = $cube['origin']; [$w, $h, $d] = $cube['size'];
		$boxes[] = array_map('floatval', [8 - $x - $w, $y, $z + 8, 8 - $x, $y + $h, $z + $d + 8]);
	}
	return $boxes;
}
$asPixels = static fn(Box $box): array => array_values($box->toNbtArray());

// ---- Collision boxes: as many as the host allows, identical on client, server and model.
$dome = CustomiesBlockFactory::getInstance()->get('preview:rime_dome');
check($dome instanceof RimeDome && $dome->getTiers() === $max, "rime dome must use $max tiers on $host");
$domeNbt = components('preview:rime_dome');
check(count(networkBoxes($domeNbt)) === $max, "rime dome must network $max boxes");
check(networkBoxes($domeNbt) === array_map($asPixels, RimeDome::boxes($max)), 'networked dome boxes match RimeDome::boxes()');
check(serverBoxes($dome) === networkBoxes($domeNbt), 'server dome collision matches the client boxes');
check($domeNbt->getCompoundTag('minecraft:geometry')->getString('identifier') === 'geometry.preview.rime_dome_' . $max, 'dome geometry matches its tier count');
check(($domeNbt->getCompoundTag('minecraft:collision_box')->getTag('useVoxelShapes') !== null) === $modern, 'collision_box carries shape/useVoxelShapes exactly on 1.26.70 hosts');
foreach(RimeDome::MODELS as $tiers){
	check(modelBoxes("$example/resource_pack/models/blocks/rime_dome_$tiers.geo.json") === array_map($asPixels, RimeDome::boxes($tiers)), "rime_dome_$tiers model matches RimeDome::boxes($tiers)");
	check(RimeDome::halfWidths($tiers)[0] === 8.0 && count(array_unique(array_map('strval', RimeDome::halfWidths($tiers)))) > 8, "dome $tiers narrows from a full base");
}
check(RimeDome::tiersFor(16) === 16 && RimeDome::tiersFor(32) === 32 && RimeDome::tiersFor(64) === 32, 'tier choice follows the limit and the shipped models');
try {
	(new CollisionBoxComponent())->addBoxes(RimeDome::boxes(32));
	check($modern, '32 dome boxes must be rejected on 26.60 hosts');
}catch(InvalidArgumentException){
	check(!$modern, '32 dome boxes must be accepted on 1.26.70 hosts');
}

$spikes = CustomiesBlockFactory::getInstance()->get('preview:hoarfrost_spikes');
$spikeClass = PreviewContent::convertedClass($modern ? 'HoarfrostSpikes' : 'HoarfrostSpikesLegacy');
check($spikes instanceof $spikeClass, "hoarfrost spikes must come from $spikeClass on $host");
$spikeNbt = components('preview:hoarfrost_spikes');
check(count(networkBoxes($spikeNbt)) === $max, "hoarfrost spikes must network $max boxes");
check(serverBoxes($spikes) === networkBoxes($spikeNbt), 'converted spikes: server collision matches the client boxes');
foreach(['hoarfrost_spikes.block.json' => 32, 'hoarfrost_spikes_legacy.block.json' => 16] as $file => $count){
	$definition = json_decode(file_get_contents("$example/definitions/$file"), true, flags: JSON_THROW_ON_ERROR)['minecraft:block']['components'];
	$boxes = [];
	foreach($definition['minecraft:collision_box'] as $box){
		$boxes[] = isset($box['min']) ? array_map('floatval', [...$box['min'], ...$box['max']])
			: array_map('floatval', [8 - $box['origin'][0] - $box['size'][0], $box['origin'][1], $box['origin'][2] + 8, 8 - $box['origin'][0], $box['origin'][1] + $box['size'][1], $box['origin'][2] + $box['size'][2] + 8]);
	}
	check(count($boxes) === $count, "$file has $count boxes");
	check(modelBoxes("$example/resource_pack/models/blocks/hoarfrost_spikes_$count.geo.json") === $boxes, "hoarfrost_spikes_$count model matches $file");
	if($count === $max){ check(networkBoxes($spikeNbt) === $boxes, "registered spikes network the boxes of $file"); }
}

// ---- show_ui_on_interaction: sent to 1.26.70+ clients only; the locker opens a PHP menu there.
$entity = FrostLocker::blockEntity();
check(($entity->getValueFor('1.26.70')['container']['show_ui_on_interaction'] ?? null) === false, '1.26.70 clients are told not to open the container screen');
check(($entity->getValueFor('1.27.0')['container']['show_ui_on_interaction'] ?? null) === false, 'later clients keep the field');
check(!array_key_exists('show_ui_on_interaction', $entity->getValueFor('1.26.60')['container']), '26.60 clients never receive the field');
check($entity->getValueFor('1.26.60')['container'] === ['slot_count' => 9, 'title' => 'Frost Locker'], '26.60 clients still get the 9-slot titled container');
$container = components('preview:frost_locker')->getCompoundTag('minecraft:block_entity')->getCompoundTag('container');
check($container->getInt('slot_count') === 9 && $container->getString('title') === 'Frost Locker', 'locker networks a 9-slot titled container');
$showUi = $container->getTag('show_ui_on_interaction');
check($modern ? $showUi instanceof ByteTag && $showUi->getValue() === 0 : $showUi === null, 'registered locker carries show_ui_on_interaction: false exactly on 1.26.70 hosts');
check(FrostLocker::interactionMode() === ($modern ? FrostLocker::MODE_MENU : FrostLocker::MODE_INVENTORY), 'locker opens the PHP menu on 1.26.70 hosts and the inventory window on 26.60');
check(FrostLocker::interactionMode('1.26.70') === FrostLocker::MODE_MENU && FrostLocker::interactionMode('1.26.60') === FrostLocker::MODE_INVENTORY, 'interaction mode follows the container_show_ui gate');
check(CustomiesBlockFactory::getInstance()->get('preview:frost_locker')->getIdInfo()->getTileClass() === LockerTile::class, 'placing a locker creates its tile');
$locker = new LockerInventory(new Position(0, 64, 0, null));
$leftover = LockerMenu::store($locker, VanillaItems::SNOWBALL()->setCount(16));
check($leftover->isNull() && $locker->getItem(0)->getCount() === 16, 'store moves the whole held stack');
$locker->setContents(array_fill(0, 9, VanillaItems::BRICK()->setCount(64)));
check(LockerMenu::store($locker, VanillaItems::CLAY()->setCount(5))->getCount() === 5, 'a full locker hands the stack back');
$target = new pocketmine\inventory\SimpleInventory(2);
check(LockerMenu::takeAll($locker, $target) === 128 && count($locker->getContents()) === 7, 'take everything moves only what fits');
$form = LockerMenu::describe($locker);
check($form['type'] === 'form' && count($form['buttons']) === 4 && str_starts_with($form['content'], '7/9 slots used'), 'menu form lists the contents');

// ---- Sounds: every name sent must be one the host's protocol knows.
// The host's sound map (BedrockData level_sound_id_map.json) lists every sound name its client version knows.
$hostSounds = json_decode(file_get_contents(\pocketmine\BEDROCK_DATA_PATH . 'level_sound_id_map.json'), true, flags: JSON_THROW_ON_ERROR);
check(isset($hostSounds['convert_to_stray']) && count($hostSounds) > 500, 'host sound map loads');
$protocolNames = array_flip((new ReflectionClass(LevelSoundEvent::class))->getConstants());
check(array_diff_key($hostSounds, $protocolNames) === [], 'the host protocol has a LevelSoundEvent name for every mapped sound');
$newSounds = array_map(static fn(string $name): string => constant(SoundEvent::class . '::' . $name)->value, array_keys(PreviewSounds::FALLBACKS));
foreach($newSounds as $sound){ check(isset($hostSounds[$sound]) === $modern, "$sound is " . ($modern ? '' : 'not ') . "in the $host sound list"); }
foreach(PreviewSounds::FALLBACKS as $fallback){ check(isset($hostSounds[$fallback->value]), "fallback {$fallback->value} must exist on $host"); }
foreach(PreviewSounds::OLDER_IMITATIONS as $sound){ check(isset($hostSounds[$sound->value]), "{$sound->value} must exist on $host"); }
$sent = [];
$collect = static function(array $value) use (&$collect, &$sent): void {
	foreach($value as $key => $v){
		if(is_array($v)){ $collect($v); }
		elseif(is_string($v) && in_array($key, ['up', 'down', 'start_sound', 'attack_critical_hit', 'attack_hit', 'attack_miss', 'sound_event'], true)){ $sent[$v] = true; }
	}
};
foreach(PreviewContent::ITEMS as $identifier){
	$item = CustomiesItemFactory::getInstance()->get($identifier);
	check($item instanceof ItemComponents, "$identifier is component based");
	foreach($item->getComponents() as $component){ $collect($component->getValue()); }
}
foreach(['preview:rime_chime', 'preview:echo_chime'] as $identifier){
	$instrument = components($identifier)->getCompoundTag('minecraft:instrument_sound');
	$collect(['up' => $instrument->getString('up'), 'down' => $instrument->getString('down')]);
	foreach(ChimeBlock::sounds(substr($identifier, 8, 4)) as $sound){ $sent[$sound->value] = true; }
}
foreach(array_keys($sent) as $sound){ check(isset($hostSounds[$sound]), "specimens send $sound, which $host does not know"); }
check(count(array_intersect($newSounds, array_keys($sent))) === ($modern ? 6 : 0), 'the six 1.26.70 sounds are used exactly on 1.26.70 hosts');
check(PreviewSounds::pick(SoundEvent::CRACK, '1.26.70') === SoundEvent::CRACK && PreviewSounds::pick(SoundEvent::CRACK, '1.26.60') === SoundEvent::BLOCK_TURTLE_EGG_CRACK, 'pick() follows the client version');
check(PreviewSounds::pick(SoundEvent::IMITATE_WOLF, '1.26.60') === SoundEvent::IMITATE_WOLF, 'older sounds never fall back');
// SoundEvent lists every sound in the host's map; only ice_ball.break (26.60 only) was left out.
$enum = array_flip(array_map(static fn(SoundEvent $case): string => $case->value, SoundEvent::cases()));
$missing = array_keys(array_diff_key($hostSounds, $enum));
check($missing === ($modern ? [] : ['ice_ball.break']), 'SoundEvent misses ' . json_encode($missing) . " on $host");

// ---- Converted blocks: format 1.26.70 data passes through unchanged.
$bricks = components('preview:rime_bricks');
check($bricks->getCompoundTag('minecraft:destructible_by_mining')->getTag('value') instanceof FloatTag && $bricks->getCompoundTag('minecraft:destructible_by_mining')->getFloat('value') === 1.0, 'base_time_to_destroy 1.0 is networked unchanged (1.10/1.11 sent 0.05)');
check(networkBoxes($bricks) === [[0.0, 0.0, 0.0, 16.0, 16.0, 16.0]], 'minecraft:unit_cube became one full box');
check(CustomiesBlockFactory::getInstance()->get('preview:rime_bricks')->isSolid(), 'rime bricks are a solid full cube on the server');
$drift = CustomiesBlockFactory::getInstance()->get('preview:powder_drift');
check(components('preview:powder_drift')->getCompoundTag('minecraft:collision_box')->getByte('enabled') === 0 && networkBoxes(components('preview:powder_drift')) === [], 'minecraft:empty became disabled collision');
check(serverBoxes($drift) === [] && $drift->canBeReplaced() && !$drift->isSolid(), 'powder drift has no server collision and can be replaced');
foreach(PreviewContent::CONVERTED as $class){
	$report = json_decode(file_get_contents("$example/converted/$class/conversion-report.json"), true, flags: JSON_THROW_ON_ERROR);
	check($report['class'] === PreviewContent::convertedClass($class), "$class report names the generated class");
}

// ---- Startup report, state round trips and resource pack references.
$lines = VersionReport::lines();
foreach(BedrockVersion::describe() as $gate => ['enabled' => $enabled]){
	check(count(array_filter($lines, static fn(string $line): bool => str_starts_with($line, "gate $gate") && str_ends_with($line, $enabled ? ' active' : ' inactive'))) === 1, "report shows gate $gate as " . ($enabled ? 'active' : 'inactive'));
}
check(str_contains(implode("\n", VersionReport::lines('1.26.70')), 'show_ui_on_interaction sent') && str_contains(implode("\n", VersionReport::lines('1.26.60')), '26.60 fallbacks'), 'report describes both client versions');
$terrain = json_decode(file_get_contents("$example/resource_pack/textures/terrain_texture.json"), true)['texture_data'];
$itemTextures = json_decode(file_get_contents("$example/resource_pack/textures/item_texture.json"), true)['texture_data'];
$geometries = [];
foreach(glob("$example/resource_pack/models/blocks/*.geo.json") as $file){ $geometries[json_decode(file_get_contents($file), true)['minecraft:geometry'][0]['description']['identifier']] = true; }
$states = 0;
foreach(PreviewContent::BLOCKS as $identifier){
	$block = CustomiesBlockFactory::getInstance()->get($identifier);
	foreach($block->generateStatePermutations() as $permutation){
		$serialized = pocketmine\world\format\io\GlobalBlockStateHandlers::getSerializer()->serialize($permutation->getStateId());
		check(pocketmine\world\format\io\GlobalBlockStateHandlers::getDeserializer()->deserialize($serialized) === $permutation->getStateId(), "state round trip: $identifier");
		++$states;
	}
	$nbt = components($identifier);
	$geometry = $nbt->getCompoundTag('minecraft:geometry')->getString('identifier');
	check($geometry === 'minecraft:geometry.full_block' || isset($geometries[$geometry]), "$identifier geometry $geometry is in the pack");
	foreach($nbt->getCompoundTag('minecraft:material_instances')->getCompoundTag('materials') as $material){
		$texture = $material->getString('texture');
		check(isset($terrain[$texture]) && is_file("$example/resource_pack/" . $terrain[$texture]['textures'] . '.png'), "$identifier texture $texture is in the pack");
	}
}
foreach(PreviewContent::ITEMS as $identifier){
	$icon = CustomiesItemFactory::getInstance()->get($identifier)->getComponent('minecraft:icon')->getValue()['textures']['default'];
	check(isset($itemTextures[$icon]) && is_file("$example/resource_pack/" . $itemTextures[$icon]['textures'] . '.png'), "$identifier icon $icon is in the pack");
}
echo 'PASS: CustomiesPreview on ', $host, ': ', count(PreviewContent::BLOCKS), ' blocks (', $states, ' states), ', count(PreviewContent::ITEMS), ' items; ', $max, ' collision boxes (dome and converted spikes), show_ui_on_interaction ', $modern ? 'sent' : 'withheld', ', ', count($sent), ' sound names known to the host', $modern ? ' including the six 1.26.70 sounds' : ' (1.26.70 sounds replaced)', '.', PHP_EOL;
