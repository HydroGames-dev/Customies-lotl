<?php
declare(strict_types=1);
// Shared setup for the example's PHP tests: php tests/<test>.php /path/to/axolotl-checkout-with-vendor
$axolotl = $argv[1] ?? getenv('AXOLOTL_ROOT');
if(!$axolotl || !is_file($axolotl . '/vendor/autoload.php')){
	fwrite(STDERR, "Usage: php " . ($argv[0] ?? 'test.php') . " /path/to/axolotl-checkout-with-vendor\n");
	exit(1);
}
require $axolotl . '/vendor/autoload.php';
const EXAMPLE_ROOT = __DIR__ . '/..';
define('REPOSITORY_ROOT', dirname(__DIR__, 3));
spl_autoload_register(static function(string $class): void {
	foreach(['customiesdevs\\customies\\' => REPOSITORY_ROOT . '/src/', 'customiesdevs\\entities\\' => EXAMPLE_ROOT . '/src/'] as $prefix => $base){
		if(str_starts_with($class, $prefix)){
			require $base . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
			return;
		}
	}
});

function check(bool $condition, string $message): void {
	if(!$condition){
		throw new RuntimeException($message);
	}
}

/**
 * An entity object without a world, for running definition events offline: the trait's runtime is set directly and
 * the object is marked closed so its destructor does nothing.
 * @template T of \pocketmine\entity\Entity
 * @param class-string<T> $class
 * @return array{T, \customiesdevs\customies\entity\EntityRuntime}
 */
function offlineEntity(string $class): array {
	$entity = (new ReflectionClass($class))->newInstanceWithoutConstructor();
	$definition = customiesdevs\customies\entity\CustomiesEntityFactory::getInstance()->getDefinition($class::getNetworkTypeId());
	check($definition !== null, "$class is not registered");
	$runtime = new customiesdevs\customies\entity\EntityRuntime($definition, $entity);
	// The trait's private properties belong to the class that uses the trait.
	for($owner = new ReflectionClass($class); !in_array(customiesdevs\customies\entity\CustomiesEntityTrait::class, $owner->getTraitNames(), true); $owner = $owner->getParentClass()){}
	$owner->getProperty('customiesRuntime')->setValue($entity, $runtime);
	(new ReflectionProperty(pocketmine\entity\Entity::class, 'closed'))->setValue($entity, true);
	return [$entity, $runtime];
}
