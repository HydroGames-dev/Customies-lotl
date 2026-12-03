<?php
declare(strict_types=1);
// Loads a host checkout, the Customies library and this example without starting a server. Used by tools and tests.

use pocketmine\network\mcpe\convert\BlockStateDictionary;
use pocketmine\network\mcpe\convert\TypeConverter;

/**
 * @param list<string> $argv
 * @return array{host: string, options: array<string, string|true>}
 */
function multiVersionBootstrap(array $argv, string $usage): array {
	$host = null;
	$options = [];
	foreach(array_slice($argv, 1) as $argument){
		if(preg_match('/^--([a-z-]+)(?:=(.*))?$/', $argument, $match) === 1){
			$options[$match[1]] = $match[2] ?? true;
		}else{
			$host ??= $argument;
		}
	}
	$host ??= getenv('AXOLOTL_ROOT') ?: null;
	if($host === null || !is_file($host . '/vendor/autoload.php')){
		fwrite(STDERR, "Usage: $usage\n");
		exit(2);
	}
	require $host . '/vendor/autoload.php';
	$repository = dirname(__DIR__, 3);
	spl_autoload_register(static function(string $class) use ($repository): void {
		foreach(['customiesdevs\\customies\\' => $repository . '/src/', 'customiesdevs\\multiversion\\' => dirname(__DIR__) . '/src/'] as $prefix => $base){
			if(str_starts_with($class, $prefix)){
				require $base . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
				return;
			}
		}
	});
	// Protocol-aware encode/decode helpers shared with the library tests.
	require_once $repository . '/tests/packets.php';
	if(isset($options['hashed'])){
		if(!method_exists(BlockStateDictionary::class, 'useBlockNetworkIdsHashes')){
			echo "SKIP: this host has no hashed block network IDs (added in Axolotl 5.52.0)\n";
			exit(0);
		}
		// What the server does at startup with network.block-network-ids-are-hashes, before plugins load.
		TypeConverter::setInstance(new TypeConverter(true));
	}
	return ['host' => $host, 'options' => $options];
}
