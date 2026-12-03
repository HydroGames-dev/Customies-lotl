<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity;

use customiesdevs\customies\entity\component\InteractComponent;
use customiesdevs\customies\item\CustomiesItemFactory;
use customiesdevs\customies\util\RegistrationGuard;
use pocketmine\entity\Entity;
use pocketmine\entity\EntityDataHelper;
use pocketmine\entity\EntityFactory;
use pocketmine\entity\Human;
use pocketmine\entity\Living;
use pocketmine\item\ItemIdentifier;
use pocketmine\item\ItemTypeIds;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\DoubleTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\network\mcpe\cache\StaticPacketCache;
use pocketmine\network\mcpe\protocol\AvailableActorIdentifiersPacket;
use pocketmine\network\mcpe\protocol\SyncActorPropertyPacket;
use pocketmine\network\mcpe\protocol\types\CacheableNbt;
use pocketmine\utils\SingletonTrait;
use pocketmine\world\World;
use Closure;
use InvalidArgumentException;
use function array_map;
use function array_values;
use function in_array;
use function is_subclass_of;
use function max;
use function str_replace;
use function substr;
use function strrpos;
use function ucwords;

final class CustomiesEntityFactory {
	use SingletonTrait;

	/** @var list<string> */
	private array $identifiers = [];
	/** @var array<string, EntityDefinition> */
	private array $definitions = [];
	/** @var array<string, Closure> */
	private array $creationFuncs = [];
	/** @var array<string, SyncActorPropertyPacket> */
	private array $propertyPackets = [];

	/** @return list<string> */
	public function getRegisteredIdentifiers(): array { return $this->identifiers; }

	/** The identifier of the spawn egg item for an entity: "<entity id>_spawn_egg", as the game names them. */
	public static function spawnEggIdentifier(string $entityIdentifier): string { return $entityIdentifier . '_spawn_egg'; }

	/**
	 * Register an entity to the EntityFactory and all the required mappings. An optional behaviour identifier can be
	 * provided if you want to have your entity behave like a vanilla entity on the client.
	 *
	 * Pass an EntityDefinition for properties, components, component groups, events and a spawn egg. The class must
	 * then implement CustomiesEntityInterface with CustomiesEntityTrait (or extend CustomiesEntity / CustomiesLiving).
	 * A class that uses the trait gets an empty definition when none is given.
	 *
	 * @phpstan-param class-string<Entity> $className
	 * @phpstan-param (Closure(World $world, CompoundTag $nbt) : Entity)|null $creationFunc
	 */
	public function registerEntity(string $className, string $identifier, ?Closure $creationFunc = null, string $behaviourId = "", ?EntityDefinition $definition = null): void {
		RegistrationGuard::assertOpen($identifier);
		RegistrationGuard::validateIdentifier($identifier);
		if(in_array($identifier, $this->identifiers, true)){
			throw new InvalidArgumentException("Entity already registered: $identifier");
		}
		if(!is_subclass_of($className, Entity::class)){
			throw new InvalidArgumentException("Entity class $className must extend " . Entity::class . '.');
		}
		$usesDefinitions = is_subclass_of($className, CustomiesEntityInterface::class);
		if($definition !== null && !$usesDefinitions){
			throw new InvalidArgumentException("Entity '$identifier' has a definition, so $className must implement CustomiesEntityInterface using CustomiesEntityTrait.");
		}
		if($usesDefinitions){
			if(is_subclass_of($className, Human::class)){
				throw new InvalidArgumentException("Entity '$identifier': CustomiesEntityTrait does not support Human entities, which spawn as players.");
			}
			$definition ??= new EntityDefinition();
			if($definition->usesLivingComponents() && !is_subclass_of($className, Living::class)){
				throw new InvalidArgumentException("Entity '$identifier' uses Living-only components (loot, movement, attack, ...), so $className must extend Living.");
			}
			$definition->freeze();
		}
		$creationFunc ??= static fn(World $world, CompoundTag $nbt): Entity => new $className(EntityDataHelper::parseLocation($nbt, $world), $nbt);
		if($definition?->hasSpawnEgg() === true){
			$this->registerSpawnEgg($identifier, $definition);
		}
		EntityFactory::getInstance()->register($className, $creationFunc, [$identifier]);
		$this->creationFuncs[$identifier] = $creationFunc;
		if($definition !== null){
			$this->definitions[$identifier] = $definition;
			$properties = $definition->getNetworkProperties();
			if($properties !== []){
				$this->propertyPackets[$identifier] = SyncActorPropertyPacket::create(new CacheableNbt(CompoundTag::create()
					->setString('type', $identifier)
					->setTag('properties', new ListTag(array_map(static fn($p) => $p->toDefinitionTag(), $properties)))));
			}
		}
		$this->updateStaticPacketCache($identifier, $behaviourId, $definition?->hasSpawnEgg() ?? false, $definition?->isSummonable() ?? true);
		$this->identifiers[] = $identifier;
	}

	/** The definition of a registered entity, or null if it was registered without one. */
	public function getDefinition(string $identifier): ?EntityDefinition {
		return $this->definitions[$identifier] ?? null;
	}

	/**
	 * Creates (but does not spawn) a registered entity. Call spawnToAll() on the result.
	 */
	public function createEntity(string $identifier, World $world, Vector3 $pos, float $yaw = 0.0, float $pitch = 0.0): Entity {
		$creationFunc = $this->creationFuncs[$identifier] ?? throw new InvalidArgumentException("Entity '$identifier' is not registered with Customies.");
		$nbt = CompoundTag::create()
			->setTag(Entity::TAG_POS, new ListTag([new DoubleTag($pos->x), new DoubleTag($pos->y), new DoubleTag($pos->z)]))
			->setTag(Entity::TAG_MOTION, new ListTag([new DoubleTag(0.0), new DoubleTag(0.0), new DoubleTag(0.0)]))
			->setTag(Entity::TAG_ROTATION, new ListTag([new FloatTag($yaw), new FloatTag($pitch)]));
		return $creationFunc($world, $nbt);
	}

	/**
	 * @internal Property definitions sent to joining players after the actor identifier list.
	 * @return list<SyncActorPropertyPacket>
	 */
	public function getPropertyPackets(): array { return array_values($this->propertyPackets); }

	/** @internal True when a registered definition shows interact button text. */
	public function usesInteractText(): bool {
		foreach($this->definitions as $definition){
			foreach($definition->getManagedComponents() as $component){
				if($component instanceof InteractComponent){
					foreach($component->getInteractions() as $interaction){
						if($interaction->getInteractText() !== ''){ return true; }
					}
				}
			}
		}
		return false;
	}

	/** @internal True when a registered definition has minecraft:mob_effect_immunity. */
	public function usesEffectImmunity(): bool {
		foreach($this->definitions as $definition){
			if(isset($definition->getManagedComponents()['minecraft:mob_effect_immunity'])){
				return true;
			}
		}
		return false;
	}

	private function registerSpawnEgg(string $identifier, EntityDefinition $definition): void {
		$texture = $definition->getSpawnEggTexture() ?? throw new InvalidArgumentException('Missing spawn egg texture.');
		$name = $definition->getSpawnEggName() ?? ('Spawn ' . ucwords(str_replace('_', ' ', substr($identifier, (strrpos($identifier, ':') ?: -1) + 1))));
		$typeId = ItemTypeIds::newId();
		CustomiesItemFactory::getInstance()->registerItem(
			static fn() => new CustomiesSpawnEgg(new ItemIdentifier($typeId), $name, $identifier, $texture),
			self::spawnEggIdentifier($identifier),
			$definition->getSpawnEggCreativeInfo()
		);
	}

	/**
	 * Adds the entity to the AvailableActorIdentifiersPacket, with the same fields as vanilla entries.
	 */
	private function updateStaticPacketCache(string $identifier, string $behaviourId, bool $hasSpawnEgg, bool $summonable): void {
		$instance = StaticPacketCache::getInstance();
		/** @var AvailableActorIdentifiersPacket $packet */
		$packet = $instance->getAvailableActorIdentifiers();
		/** @var CompoundTag $root */
		$root = clone $packet->identifiers->getRoot();
		$list = $root->getListTag("idlist") ?? new ListTag();
		$nextRuntimeId = 0;
		foreach($list as $entry){
			if($entry instanceof CompoundTag){
				if($entry->getString("id", "") === $identifier){
					throw new InvalidArgumentException("Entity identifier '$identifier' is already in the actor identifier list.");
				}
				$nextRuntimeId = max($nextRuntimeId, $entry->getInt("rid", 0));
			}
		}
		$list->push(CompoundTag::create()
			->setString("bid", $behaviourId)
			->setByte("hasspawnegg", $hasSpawnEgg ? 1 : 0)
			->setString("id", $identifier)
			->setInt("rid", $nextRuntimeId + 1)
			->setByte("summonable", $summonable ? 1 : 0));
		$root->setTag("idlist", $list);
		$packet->identifiers = new CacheableNbt($root);
	}
}
