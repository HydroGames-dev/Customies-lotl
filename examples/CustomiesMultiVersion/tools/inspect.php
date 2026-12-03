<?php
declare(strict_types=1);
// Lists every client protocol a host accepts and what each one receives for the example definitions.
// Usage: php tools/inspect.php /path/to/host [--protocol=589,2225] [--as=1.21.120,1.26.0] [--hashed] [--summary|--markdown|--json]
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/Inspector.php';

use customiesdevs\customies\network\BedrockVersion;
use customiesdevs\multiversion\Content;

['options' => $options] = multiVersionBootstrap($argv, 'php tools/inspect.php /path/to/host [--protocol=589,2225] [--as=1.21.120,1.26.0] [--hashed] [--summary|--markdown|--json]');
Content::register();
$report = MultiVersionInspector::report();
if(is_string($options['as'] ?? null)){
	$report['hypothetical'] = [];
	foreach(explode(',', $options['as']) as $version){
		try{
			$report['hypothetical'][BedrockVersion::normalize(trim($version))] = MultiVersionInspector::hypothetical(trim($version));
		}catch(InvalidArgumentException $e){
			fwrite(STDERR, $e->getMessage() . PHP_EOL);
			exit(2);
		}
	}
}
if(is_string($options['protocol'] ?? null)){
	$keep = array_map('intval', explode(',', $options['protocol']));
	$report['protocols'] = array_filter($report['protocols'], static fn(int $protocol): bool => in_array($protocol, $keep, true), ARRAY_FILTER_USE_KEY);
}
if(isset($options['json'])){
	echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
	exit(0);
}
$summary = MultiVersionInspector::summary($report);
if(isset($options['markdown'])){
	echo MultiVersionInspector::markdown($summary);
	exit(0);
}

function n(float|int $value): string { return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.'); }
function box(array $b): string { return n($b[0]) . ',' . n($b[1]) . ',' . n($b[2]) . ' to ' . n($b[3]) . ',' . n($b[4]) . ',' . n($b[5]); }
function condition(string $key): string { return $key === 'default' ? 'base' : 'when ' . $key; }

/** @param array<string, mixed> $form @param array<string, mixed>|null $source */
function collision(array $form, ?array $source): string {
	$sourceBoxes = $source['boxes'] ?? [];
	if(!$form['enabled']){ return 'disabled'; }
	if($form['form'] === 'origin_size'){
		$notes = [];
		if(count($sourceBoxes) > 1){ $notes[] = 'encloses the ' . count($sourceBoxes) . ' boxes'; }
		if(array_filter($sourceBoxes, static fn(array $b): bool => $b[4] > 16) !== []){ $notes[] = 'cut at 16 px'; }
		return 'one origin/size box: origin ' . implode(',', array_map('n', $form['origin'])) . ' size ' . implode(',', array_map('n', $form['size'])) . ($notes === [] ? '' : ' (' . implode(', ', $notes) . ')');
	}
	$boxes = $form['boxes'];
	$text = count($boxes) . ' box' . (count($boxes) === 1 ? '' : 'es');
	if(count($boxes) <= 3){
		$text .= ': ' . implode(' | ', array_map('box', $boxes));
	}else{
		$bounds = $boxes[0];
		foreach($boxes as $b){ for($i = 0; $i < 3; ++$i){ $bounds[$i] = min($bounds[$i], $b[$i]); $bounds[$i + 3] = max($bounds[$i + 3], $b[$i + 3]); } }
		$text .= ' within ' . box($bounds);
	}
	if(count($sourceBoxes) > count($boxes)){ $text .= ' (first ' . (count($boxes) - 1) . ' kept, last encloses ' . (count($sourceBoxes) - count($boxes) + 1) . ')'; }
	return $text . ($form['shape_fields'] ? ' + shape/useVoxelShapes' : '');
}

/** @param list<array{state: string, position: int|null, runtime_id: int}> $states */
function states(array $states): string {
	if(count($states) === 1 && $states[0]['state'] === '(no states)'){
		$s = $states[0];
		return $s['position'] === $s['runtime_id'] ? "palette position {$s['position']} = runtime ID" : "palette position {$s['position']}, runtime ID {$s['runtime_id']}";
	}
	$offsets = array_filter($states, static fn(array $s): bool => $s['position'] !== $s['runtime_id']) === [];
	return ($offsets ? 'position = runtime ID: ' : '') . implode(' | ', array_map(static fn(array $s): string => $offsets ? "{$s['state']} {$s['position']}" : "{$s['state']} position {$s['position']} runtime ID {$s['runtime_id']}", $states));
}

$host = $report['host'];
$accepted = customiesdevs\customies\network\ProtocolRegistry::getAcceptedProtocols();
printf("Host %s, network version %s, collision box limit %d\n", $host['name'], $host['network_version'], $host['collision_box_limit']);
$first = customiesdevs\customies\network\ProtocolRegistry::getMinecraftVersion($accepted[0]);
$last = customiesdevs\customies\network\ProtocolRegistry::getMinecraftVersion(end($accepted));
printf("Accepts %d client protocol%s (%s): %s; %d block and %d item dictionaries; block network IDs: %s\n",
	count($accepted), count($accepted) === 1 ? '' : 's', $first === $last ? $first : "$first to $last",
	$host['multi_protocol'] ? 'multi-version host' : 'single-version host', $host['block_dictionaries'], $host['item_dictionaries'], $host['block_network_ids']);
echo "Definitions as built for this host:\n";
foreach($report['definitions'] as $name => $forms){
	printf("  %-24s %s\n", $name, implode('; ', array_map(static fn(string $key, array $form): string => condition($key) . ' ' . collision($form, null), array_keys($forms), $forms)));
}
echo "\nProtocol  Bedrock   Custom item definitions                         Example block collision                    Palette\n";
foreach($summary as $row){
	printf("%-9d %-9s %-47s %-42s %7d\n", $row['protocol'], $row['version'], $row['items'], $row['collision'], $row['palette']);
}
foreach(isset($options['summary']) ? [] : $report['protocols'] as $protocol => $data){
	printf("\nProtocol %d = Bedrock %s\n", $protocol, $data['version']);
	printf("  Join packets: %s\n", implode(', ', $data['packets']));
	printf("  Block palette: %d states, %d custom\n", $data['palette_states'], $data['custom_states']);
	foreach($data['blocks'] as $name => $block){
		$source = $report['definitions'][$name];
		foreach($block['collision'] as $key => $form){
			printf("  %-24s %-6s %s\n", $key === 'default' ? $name : '', $key === 'default' ? 'base' : 'perm', ($key === 'default' ? '' : $key . ': ') . collision($form, $source[$key] ?? null));
		}
		printf("  %-24s %-6s %s\n", '', 'ids', states($block['states']));
	}
	foreach($data['items'] as $name => $item){
		$where = $item['item_registry_packet'] ? 'item registry packet' : ($item['start_game_item_table'] ? 'StartGame item table' : 'not sent');
		$components = $item['components'] === [] ? ($item['block_item'] ? 'block item, no components' : 'no components')
			: count($item['components']) . ' components ' . ($item['legacy_component_packet'] ? 'in the legacy component packet' : 'in the same entry');
		printf("  %-24s item   ID %s via %s; %s\n", $name, $item['network_id'] ?? '-', $where, $components);
	}
}
foreach($report['hypothetical'] ?? [] as $version => $collisions){
	printf("\nHypothetical Bedrock %s client (ProtocolAdapter only; this host does not accept it, so no packets):\n", $version);
	foreach($collisions as $name => $forms){
		foreach($forms as $key => $form){
			printf("  %-24s %-6s %s\n", $key === 'default' ? $name : '', $key === 'default' ? 'base' : 'perm', ($key === 'default' ? '' : $key . ': ') . collision($form, $report['definitions'][$name][$key] ?? null));
		}
	}
}
