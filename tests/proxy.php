<?php
declare(strict_types=1);

// Several servers behind one proxy, each a fresh PHP process. WaterdogPE gives the client the custom block definitions
// and item registry of the first server only, so every server must send identical data and IDs.
$host = $argv[1] ?? '';
if(!is_file($host . '/vendor/autoload.php')){ throw new InvalidArgumentException('Usage: php tests/proxy.php /path/to/host'); }
require $host . '/vendor/autoload.php';
spl_autoload_register(static function(string $class): void {
	$prefix = 'customiesdevs\\customies\\';
	if(str_starts_with($class, $prefix)){ require __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php'; }
});

use customiesdevs\customies\network\ItemNetworkIds;
use customiesdevs\customies\network\ProxyDetector;
use pocketmine\event\server\DataPacketReceiveEvent;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\network\mcpe\JwtUtils;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\network\mcpe\protocol\LoginPacket;
use pocketmine\network\mcpe\protocol\ProtocolInfo;

function check(bool $ok, string $message): void { if(!$ok){ throw new RuntimeException($message); } }

const COMMON = ['proxy:item_1', 'proxy:item_360', 'proxy:wand', 'proxy:lamp', 'proxy:pillar'];
const ONLY_A = ['proxy:a_tile', 'proxy:a_gem'];
const ONLY_B = ['proxy:b_rune', 'proxy:b_slab'];

/** @return array{int, string, ?array<string, mixed>} exit code, stderr/stdout, decoded result */
function node(string $host, array $spec, string $scratch): array {
	$spec += ['folder' => null, 'hashed' => false, 'reverse' => false, 'shift' => 0];
	$output = $scratch . '/node-' . bin2hex(random_bytes(6)) . '.json';
	$process = proc_open([PHP_BINARY, '-d', 'memory_limit=1G', __DIR__ . '/proxy-node.php', $host, json_encode($spec, JSON_THROW_ON_ERROR), $output], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
	if(!is_resource($process)){ throw new RuntimeException('Could not start proxy node'); }
	$text = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
	fclose($pipes[1]); fclose($pipes[2]);
	$code = proc_close($process);
	$result = null;
	if(is_file($output)){
		$result = json_decode((string) file_get_contents($output), true, flags: JSON_THROW_ON_ERROR);
		unlink($output);
	}
	return [$code, $text, $result];
}

/** @return array<string, mixed> */
function run(string $host, array $spec, string $scratch): array {
	[$code, $text, $result] = node($host, $spec, $scratch);
	if($code !== 0 || $result === null){ throw new RuntimeException("Proxy node {$spec['name']} failed ($code):\n$text"); }
	return $result;
}

/** What a client receives, which must be identical on every server behind the proxy. */
function client(array $result): array {
	return [$result['summary']['fingerprint'], $result['items'], $result['blocks'], $result['palette'], $result['custom_states'], $result['hashed']];
}

function sameClientData(array $a, array $b, string $label): void {
	foreach(['fingerprint' => 0, 'item registry' => 1, 'block definitions' => 2, 'block palette' => 3, 'custom block state IDs' => 4, 'block network ID mode' => 5] as $what => $i){
		check(client($a)[$i] === client($b)[$i], "$label: $what differ between servers");
	}
}

function clearFolder(string $folder): void {
	foreach(glob($folder . '/*') ?: [] as $file){ unlink($file); }
	rmdir($folder);
}

$scratch = sys_get_temp_dir() . '/customies-proxy-' . bin2hex(random_bytes(8));
mkdir($scratch);
$hashedSupported = (new ReflectionMethod(TypeConverter::class, '__construct'))->getNumberOfParameters() > 0;
$modes = $hashedSupported ? [false, true] : [false];
$checks = 0;
try {
	foreach($modes as $hashed){
		$mode = $hashed ? 'hashed' : 'offset';

		// 1. Same content, registered in a different order after other plugins moved PocketMine's type IDs.
		$one = run($host, ['name' => 'one', 'hashed' => $hashed, 'content' => COMMON], $scratch);
		$two = run($host, ['name' => 'two', 'hashed' => $hashed, 'reverse' => true, 'shift' => 37, 'content' => COMMON], $scratch);
		check($one['hashed'] === $hashed, "$mode: the node did not use $mode block network IDs");
		check($one['type_ids'] !== $two['type_ids'], "$mode: the type IDs did not change, so the test proves nothing");
		sameClientData($one, $two, "$mode, same content");
		foreach($one['items'] as $name => [$id]){ check($id >= ItemNetworkIds::MIN && $id <= ItemNetworkIds::MAX, "$name has network ID $id outside the custom range"); }
		check(ItemNetworkIds::preferred('proxy:item_1') === ItemNetworkIds::preferred('proxy:item_360'), 'the colliding pair no longer collides');
		check($one['items']['proxy:item_1'][0] === ItemNetworkIds::preferred('proxy:item_1') && $one['items']['proxy:item_360'][0] !== $one['items']['proxy:item_1'][0], "$mode: colliding identifiers must be resolved in sorted order");
		check(count($one['blocks']) === 2 && $one['network_only'] === ['blocks' => [], 'items' => []], "$mode: unexpected content without a network folder");
		$checks += 4;

		// 2. Different content with a shared folder: each server adds the others' content as client-only content.
		$folder = $scratch . '/registry-' . $mode;
		mkdir($folder);
		$a1 = run($host, ['name' => 'lobby', 'folder' => $folder, 'hashed' => $hashed, 'content' => [...COMMON, ...ONLY_A]], $scratch);
		check($a1['summary']['servers'] === [] && $a1['summary']['imported_blocks'] === 0, "$mode: the first server must start alone");
		check(is_file($folder . '/lobby.json'), "$mode: the server did not write its network registry file");
		$b1 = run($host, ['name' => 'survival', 'folder' => $folder, 'hashed' => $hashed, 'shift' => 11, 'content' => [...COMMON, ...ONLY_B]], $scratch);
		check($b1['summary']['servers'] === ['lobby'] && $b1['summary']['imported_blocks'] === 1 && $b1['summary']['imported_items'] === 2, "$mode: survival did not import lobby's block and items: " . json_encode($b1['summary']));
		check($b1['summary']['mismatched'] === ['lobby'], "$mode: survival must report that lobby has not seen its content yet");
		check($a1['summary']['fingerprint'] !== $b1['summary']['fingerprint'], "$mode: different content must give different fingerprints");
		// Restarting lobby once is enough: every server then sends the union.
		$a2 = run($host, ['name' => 'lobby', 'folder' => $folder, 'hashed' => $hashed, 'reverse' => true, 'shift' => 5, 'content' => [...COMMON, ...ONLY_A]], $scratch);
		$b2 = run($host, ['name' => 'survival', 'folder' => $folder, 'hashed' => $hashed, 'content' => [...COMMON, ...ONLY_B]], $scratch);
		check($a2['summary']['mismatched'] === [] && $b2['summary']['mismatched'] === [], "$mode: fingerprints still differ after a restart: " . json_encode([$a2['summary'], $b2['summary']]));
		sameClientData($a2, $b2, "$mode, shared folder");
		check(count($a2['blocks']) === 4 && count($a2['items']) === 9, "$mode: the union must hold 4 blocks and 9 items, got " . count($a2['blocks']) . '/' . count($a2['items']));
		check($a2['network_only'] === ['blocks' => ['proxy:b_slab'], 'items' => ['proxy:b_rune', 'proxy:b_slab']], "$mode: lobby's client-only content: " . json_encode($a2['network_only']));
		check($b2['network_only'] === ['blocks' => ['proxy:a_tile'], 'items' => ['proxy:a_gem', 'proxy:a_tile']], "$mode: survival's client-only content: " . json_encode($b2['network_only']));
		// Diagnostics::inspect() describes another server's block from its definition, with the same states.
		check($b2['inspect']['proxy:a_tile']['network_only'] === true && $b2['inspect']['proxy:a_tile']['class'] === null && $a2['inspect']['proxy:a_tile']['network_only'] === false, "$mode: inspect() must mark client-only blocks: " . json_encode($b2['inspect']['proxy:a_tile']));
		check($b2['inspect']['proxy:a_tile']['states'] !== [] && $b2['inspect']['proxy:a_tile']['states'] === $a2['inspect']['proxy:a_tile']['states'], "$mode: inspect() states of a client-only block: " . json_encode([$a2['inspect']['proxy:a_tile']['states'], $b2['inspect']['proxy:a_tile']['states']]));
		// Exported files hold local content only, so importing never feeds back.
		$lobby = json_decode((string) file_get_contents($folder . '/lobby.json'), true);
		$exported = array_column($lobby['blocks'], 'name');
		sort($exported);
		check($exported === ['proxy:a_tile', 'proxy:lamp', 'proxy:pillar'], "$mode: lobby must export exactly its own blocks: " . json_encode($exported));
		check(!in_array('proxy:b_rune', array_column($lobby['items'], 'name'), true), "$mode: lobby exported an imported item");
		$checks += 11;

		// 3. Broken, foreign and mismatched files are ignored with a warning; the server still starts.
		file_put_contents($folder . '/broken.json', '{"format": 1, "server": "broken"');
		file_put_contents($folder . '/future.json', json_encode(['format' => 99, 'server' => 'future']));
		file_put_contents($folder . '/renamed.json', json_encode(['server' => 'survival'] + $lobby));
		file_put_contents($folder . '/oldproto.json', json_encode(['server' => 'oldproto', 'protocol' => ProtocolInfo::CURRENT_PROTOCOL - 1] + $lobby));
		file_put_contents($folder . '/badnbt.json', json_encode(['server' => 'badnbt', 'blocks' => [['name' => 'proxy:x', 'definition' => '!!', 'states' => ['!!']]]] + $lobby));
		$otherMode = $hashed ? 'offsets' : 'hashed';
		file_put_contents($folder . '/othermode.json', json_encode(['server' => 'othermode', 'block_network_ids' => $otherMode, 'fingerprint' => 'other', 'blocks' => [], 'items' => []] + $lobby));
		$a3 = run($host, ['name' => 'lobby', 'folder' => $folder, 'hashed' => $hashed, 'content' => [...COMMON, ...ONLY_A]], $scratch);
		$warnings = implode("\n", $a3['warnings']);
		foreach(['broken.json', 'future.json: unknown format', 'renamed.json: it names server "survival"', 'Ignoring server oldproto', 'badnbt.json', "Server othermode uses $otherMode block network IDs"] as $expected){
			check(str_contains($warnings, $expected), "$mode: missing warning \"$expected\" in:\n$warnings");
		}
		check($a3['summary']['servers'] === ['othermode', 'survival'], "$mode: only valid files may be read: " . json_encode($a3['summary']['servers']));
		check($a3['summary']['mismatched'] === ['othermode'] && client($a3) === client($a2), "$mode: ignored files must not change what clients receive");
		$checks += 3;

		// 4. Two servers define one identifier differently: each keeps its own and the mismatch stays visible.
		$conflict = $scratch . '/conflict-' . $mode;
		mkdir($conflict);
		run($host, ['name' => 'x', 'folder' => $conflict, 'hashed' => $hashed, 'content' => COMMON], $scratch);
		$y = run($host, ['name' => 'y', 'folder' => $conflict, 'hashed' => $hashed, 'content' => ['proxy:item_1', 'proxy:item_360', 'proxy:wand@16', 'proxy:lamp', 'proxy:pillar']], $scratch);
		$x = run($host, ['name' => 'x', 'folder' => $conflict, 'hashed' => $hashed, 'content' => COMMON], $scratch);
		check($x['summary']['mismatched'] === ['y'] && $y['summary']['mismatched'] === ['x'], "$mode: a conflicting definition must be reported on both servers");
		check($x['items']['proxy:wand'] !== $y['items']['proxy:wand'] && $x['network_only'] === ['blocks' => [], 'items' => []], "$mode: a server must keep its own definition");
		$checks += 2;

		// 5. Configuration errors stop the sync instead of silently splitting the network.
		[$code, $text] = node($host, ['name' => 'lobby', 'folder' => $scratch . '/missing', 'hashed' => $hashed, 'content' => COMMON], $scratch);
		check($code !== 0 && str_contains($text, 'does not exist'), "$mode: a missing folder must fail");
		[$code, $text] = node($host, ['name' => '../escape', 'folder' => $folder, 'hashed' => $hashed, 'content' => COMMON], $scratch);
		check($code !== 0 && str_contains($text, 'must be 1-64 letters') && !is_file($scratch . '/escape.json'), "$mode: a server name with a path must fail");
		$checks += 2;

		clearFolder($folder);
		clearFolder($conflict);
	}
	if($hashedSupported){
		// Mixed modes: the offset server warns about the hashed one, which WaterdogPE would refuse to transfer to.
		$mixed = $scratch . '/mixed';
		mkdir($mixed);
		run($host, ['name' => 'hashed', 'folder' => $mixed, 'hashed' => true, 'content' => COMMON], $scratch);
		$offsets = run($host, ['name' => 'offsets', 'folder' => $mixed, 'content' => COMMON], $scratch);
		check(str_contains(implode("\n", $offsets['warnings']), 'Server hashed uses hashed block network IDs'), 'mixed modes must warn');
		check($offsets['summary']['mismatched'] === ['hashed'], 'mixed modes must give different fingerprints');
		clearFolder($mixed);
		$checks += 2;
	}
	// 6. WaterdogPE's login extras are read from the raw client data token: Axolotl's login handler drops unknown
	// client data fields, so they never reach PlayerInfo.
	$token = static fn(array $claims): string => JwtUtils::b64UrlEncode(json_encode(['alg' => 'ES384'], JSON_THROW_ON_ERROR)) . '.' . JwtUtils::b64UrlEncode(json_encode($claims, JSON_THROW_ON_ERROR)) . '.' . JwtUtils::b64UrlEncode('signature');
	check(ProxyDetector::proxyOf($token(['GameVersion' => '1.26.60', 'Waterdog_IP' => '203.0.113.7', 'Waterdog_XUID' => '2535400000000000'])) === 'WaterdogPE', 'WaterdogPE login extras must be detected');
	check(ProxyDetector::proxyOf($token(['GameVersion' => '1.26.60'])) === null && ProxyDetector::proxyOf('not.a-token') === null && ProxyDetector::proxyOf('') === null, 'direct and malformed logins are not proxied');
	$session = (new ReflectionClass(NetworkSession::class))->newInstanceWithoutConstructor();
	$login = static fn(array $claims): DataPacketReceiveEvent => new DataPacketReceiveEvent($session, LoginPacket::create(ProtocolInfo::CURRENT_PROTOCOL, '{}', $token($claims)));
	$found = [];
	$detector = new ProxyDetector(static function(string $proxy) use (&$found): void { $found[] = $proxy; });
	$detector->onDataPacketReceive($login(['GameVersion' => '1.26.60']));
	check($found === [] && !$detector->isDone(), 'a direct login must not stop detection');
	$detector->onDataPacketReceive($login(['Waterdog_IP' => '203.0.113.7']));
	$detector->onDataPacketReceive($login(['Waterdog_IP' => '203.0.113.8']));
	check($found === ['WaterdogPE'] && $detector->isDone(), 'the first proxied login is reported once');
	$direct = new ProxyDetector(static function(): void { throw new RuntimeException('no proxy here'); });
	for($i = 0; $i < ProxyDetector::MAX_LOGINS; ++$i){ $direct->onDataPacketReceive($login(['GameVersion' => '1.26.60'])); }
	check($direct->isDone(), 'detection stops after ' . ProxyDetector::MAX_LOGINS . ' direct logins');
	$checks += 5;
	echo "Proxy regression passed: $checks checks over " . implode(' and ', array_map(static fn(bool $h) => $h ? 'hashed' : 'offset', $modes)) . " block IDs; equal registries across order/type-ID changes, shared-folder union, bad files, conflicts, config errors and proxied login detection.\n";
} finally {
	foreach(glob($scratch . '/*') ?: [] as $entry){ is_dir($entry) ? clearFolder($entry) : unlink($entry); }
	rmdir($scratch);
}
