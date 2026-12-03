<?php
declare(strict_types=1);

// Usage: php tools/doctor.php HOST [--server=SERVER_DATA]
// HOST is an Axolotl checkout with vendor/. --server points at a server's data folder; its pocketmine.yml decides
// whether block network IDs are hashes, as it does when that server starts. Without it the host default (offsets) is
// reported.
$args = array_slice($argv, 1);
$server = null;
foreach($args as $i => $arg){
	if(str_starts_with($arg, '--server=')){ $server = substr($arg, 9); unset($args[$i]); }
}
$args = array_values($args);
$host = $args[0] ?? getenv('AXOLOTL_ROOT');
if(!$host || !is_file($host . '/vendor/autoload.php') || count($args) > 1){
	fwrite(STDERR, "Usage: php tools/doctor.php /path/to/axolotl-checkout-with-vendor [--server=/path/to/server-data]\n");
	exit(2);
}
if($server !== null && !is_dir($server)){
	fwrite(STDERR, "--server=$server is not a folder. Pass the server's data folder, the one that holds pocketmine.yml.\n");
	exit(2);
}
require $host . '/vendor/autoload.php';
spl_autoload_register(static function(string $class): void {
	$prefix = 'customiesdevs\\customies\\';
	if(str_starts_with($class, $prefix)){
		require dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
	}
});
$configured = null;
if($server !== null){
	$file = rtrim($server, '/\\') . '/pocketmine.yml';
	$config = is_file($file) ? yaml_parse_file($file) : [];
	$configured = (bool) (is_array($config) ? ($config['network']['block-network-ids-are-hashes'] ?? false) : false);
	if($configured){
		$constructor = new ReflectionMethod(pocketmine\network\mcpe\convert\TypeConverter::class, '__construct');
		if($constructor->getNumberOfParameters() === 0){
			fwrite(STDERR, "$file enables network.block-network-ids-are-hashes, but this host does not support hashed block network IDs (Axolotl 5.52.0 or later).\n");
			exit(1);
		}
		// What Server::__construct() does before plugins load.
		pocketmine\network\mcpe\convert\TypeConverter::setInstance(new pocketmine\network\mcpe\convert\TypeConverter(true));
	}
}
$report = customiesdevs\customies\util\Diagnostics::report();
if($server !== null){ $report['server_config'] = ['path' => $server, 'block_network_ids_are_hashes' => $configured]; }
echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($report['contract_errors'] === [] ? 0 : 1);
