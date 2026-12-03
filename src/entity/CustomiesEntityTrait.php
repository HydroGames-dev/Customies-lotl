<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity;

use customiesdevs\customies\entity\component\ActiveEntityComponent;
use customiesdevs\customies\entity\component\AgeableComponent;
use customiesdevs\customies\entity\component\AttackComponent;
use customiesdevs\customies\entity\component\CollisionBoxComponent;
use customiesdevs\customies\entity\component\DamageSensorComponent;
use customiesdevs\customies\entity\component\DamageSensorTrigger;
use customiesdevs\customies\entity\component\EntityComponent;
use customiesdevs\customies\entity\component\EnvironmentSensorComponent;
use customiesdevs\customies\entity\component\ExperienceRewardComponent;
use customiesdevs\customies\entity\component\FlagComponent;
use customiesdevs\customies\entity\component\HealthComponent;
use customiesdevs\customies\entity\component\IntDataComponent;
use customiesdevs\customies\entity\component\InteractComponent;
use customiesdevs\customies\entity\component\Interaction;
use customiesdevs\customies\entity\component\KnockbackResistanceComponent;
use customiesdevs\customies\entity\component\LootComponent;
use customiesdevs\customies\entity\component\MovementComponent;
use customiesdevs\customies\entity\component\NameableComponent;
use customiesdevs\customies\entity\component\PhysicsComponent;
use customiesdevs\customies\entity\component\ScaleComponent;
use customiesdevs\customies\entity\component\TimerComponent;
use customiesdevs\customies\entity\component\TypeFamilyComponent;
use customiesdevs\customies\entity\event\CustomiesEntityTriggerEvent;
use customiesdevs\customies\item\CustomiesItemFactory;
use LogicException;
use pocketmine\entity\animation\ArmSwingAnimation;
use pocketmine\entity\Attribute;
use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\entity\Living;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\item\Durable;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\NetworkBroadcastUtils;
use pocketmine\network\mcpe\protocol\AddActorPacket;
use pocketmine\network\mcpe\protocol\SetActorDataPacket;
use pocketmine\network\mcpe\protocol\types\entity\Attribute as NetworkAttribute;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataCollection;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataFlags;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\player\Player;
use pocketmine\world\World;
use function array_map;
use function array_values;
use function floor;
use function max;
use function min;
use function round;

/**
 * Adds definition-driven properties, components, component groups and events to an entity class. Use it in a class
 * that extends Entity or Living (not Human), or extend {@see CustomiesEntity} / {@see CustomiesLiving}, implement
 * {@see CustomiesEntityInterface}, and register the class with CustomiesEntityFactory::registerEntity().
 *
 * If your class overrides one of the methods below, call the trait's version through an alias, for example
 * `use CustomiesEntityTrait { initEntity as private customiesInitEntity; }`.
 *
 * Customies owns the entity state that a used component controls (for example the scale when the definition uses
 * minecraft:scale anywhere). State for components the definition never uses is left to your class.
 *
 * @phpstan-require-extends Entity
 * @phpstan-require-implements CustomiesEntityInterface
 */
trait CustomiesEntityTrait {

	private EntityRuntime $customiesRuntime;
	/** @var array<string, EntityComponent> */
	private array $customiesManaged = [];
	/** @var array<string, mixed> state before components were applied, restored when a component is removed */
	private array $customiesBaseline = [];
	private bool $customiesReady = false;
	private ?int $customiesTimerTicks = null;
	private int $customiesAgeTicks = 0;
	private int $customiesSensorTicks = 0;
	private int $customiesDaylightTicks = 0;

	protected function initEntity(CompoundTag $nbt): void {
		$identifier = static::getNetworkTypeId();
		$definition = CustomiesEntityFactory::getInstance()->getDefinition($identifier)
			?? throw new LogicException(static::class . " uses CustomiesEntityTrait, but '$identifier' was not registered with CustomiesEntityFactory.");
		$this->customiesRuntime = new EntityRuntime($definition, $this);
		$this->customiesManaged = $definition->getManagedComponents();
		$saved = $nbt->getCompoundTag(EntityRuntime::TAG_ROOT);
		$isNew = $saved === null && $nbt->getTag('identifier') === null;
		$this->customiesBaseline = [
			'scale' => $this->scale,
			'size' => $this->size->scale(1 / $this->scale),
			'gravity' => $this->gravityEnabled,
			'keepMovement' => $this->keepMovement,
			'maxHealth' => $this->getMaxHealth(),
			'alwaysShowNameTag' => $this->alwaysShowNameTag,
			'saveWithChunk' => $this->canSaveWithChunk(),
			'movement' => $this->attributeMap->get(Attribute::MOVEMENT_SPEED)?->getValue(),
			'knockback' => $this->attributeMap->get(Attribute::KNOCKBACK_RESISTANCE)?->getValue(),
			'attack' => $this->attributeMap->get(Attribute::ATTACK_DAMAGE)?->getValue(),
		];
		if($saved !== null){
			$this->customiesRuntime->load($saved);
		}else{
			$this->customiesRuntime->initialize();
		}
		// Apply before the parent reads saved health, so a saved value above the default maximum is kept.
		$this->applyCustomiesState();
		parent::initEntity($nbt);
		$this->customiesRuntime->setHooks(
			fn(array $added, array $removed) => $this->onCustomiesComponentsChanged($added, $removed),
			fn(string $event, ?object $other) => $this->callCustomiesTriggerEvent($event, $other)
		);
		foreach($this->customiesRuntime->getComponents() as $component){
			$this->startCustomiesComponent($component);
		}
		if($isNew){
			$health = $this->customiesRuntime->getComponent('minecraft:health');
			if($health instanceof HealthComponent){
				$this->setHealth($health->getValue());
			}
			$this->customiesRuntime->trigger(EntityDefinition::EVENT_ENTITY_SPAWNED);
		}
		// The spawn packet carries every value, so nothing is pending yet.
		$this->customiesRuntime->clearDirty();
		$this->customiesReady = true;
	}

	public function saveNBT(): CompoundTag {
		$nbt = parent::saveNBT();
		$nbt->setTag(EntityRuntime::TAG_ROOT, $this->customiesRuntime->save());
		return $nbt;
	}

	// ---- CustomiesEntityInterface ----

	public function getDefinition(): EntityDefinition { return $this->customiesRuntime->getDefinition(); }

	public function getProperty(string $name): int|float|bool|string { return $this->customiesRuntime->getProperty($name); }

	/** @return array<string, int|float|bool|string> */
	public function getProperties(): array { return $this->customiesRuntime->getProperties(); }

	public function setProperty(string $name, int|float|bool|string $value): void {
		if($this->customiesRuntime->setProperty($name, $value)){
			$this->scheduleCustomiesUpdate();
		}
	}

	public function resetProperty(string $name): int|float|bool|string {
		$value = $this->customiesRuntime->resetProperty($name);
		$this->scheduleCustomiesUpdate();
		return $value;
	}

	public function hasComponent(string $name): bool { return $this->customiesRuntime->hasComponent($name); }

	public function getComponent(string $name): ?EntityComponent { return $this->customiesRuntime->getComponent($name); }

	/** @return array<string, EntityComponent> */
	public function getComponents(): array { return $this->customiesRuntime->getComponents(); }

	public function hasComponentGroup(string $name): bool { return $this->customiesRuntime->hasComponentGroup($name); }

	/** @return list<string> */
	public function getComponentGroups(): array { return $this->customiesRuntime->getComponentGroups(); }

	public function addComponentGroup(string $name): void { $this->customiesRuntime->addComponentGroup($name); }

	public function removeComponentGroup(string $name): void { $this->customiesRuntime->removeComponentGroup($name); }

	public function triggerEvent(string $event, ?Entity $other = null): bool {
		$result = $this->customiesRuntime->trigger($event, $other);
		$this->scheduleCustomiesUpdate();
		return $result;
	}

	public function hasFamily(string $family): bool {
		$component = $this->customiesRuntime->getComponent('minecraft:type_family');
		return $component instanceof TypeFamilyComponent && $component->has($family);
	}

	public function meleeAttack(Entity $target): bool {
		$attack = $this->customiesRuntime->getComponent('minecraft:attack');
		$damage = $attack instanceof AttackComponent ? $attack->rollDamage() : ($this->attributeMap->get(Attribute::ATTACK_DAMAGE)?->getValue() ?? 0.0);
		$event = new EntityDamageByEntityEvent($this, $target, EntityDamageEvent::CAUSE_ENTITY_ATTACK, $damage);
		$target->attack($event);
		return !$event->isCancelled();
	}

	// ---- Entity hooks ----

	protected function sendSpawnPacket(Player $player): void {
		// Same as Entity::sendSpawnPacket(), plus property values, so the first frame already uses them.
		$session = $player->getNetworkSession();
		$session->sendDataPacket(AddActorPacket::create(
			$this->getId(),
			$this->getId(),
			static::getNetworkTypeId(),
			$this->getOffsetPosition($this->location->asVector3()),
			$this->getMotion(),
			$this->location->pitch,
			$this->location->yaw,
			$this->location->yaw,
			$this->location->yaw,
			array_map(static fn(Attribute $attr) => new NetworkAttribute($attr->getId(), $attr->getMinValue(), $attr->getMaxValue(), $attr->getValue()), array_values($this->attributeMap->getAll())),
			$this->getAllNetworkData(),
			$this->customiesRuntime->getSyncData(),
			[],
			null
		));
		if($this instanceof Living){
			$session->getEntityEventBroadcaster()->onMobArmorChange([$session], $this);
		}
	}

	protected function syncNetworkData(EntityMetadataCollection $properties): void {
		parent::syncNetworkData($properties);
		if(!isset($this->customiesRuntime)){
			return;
		}
		foreach($this->customiesManaged as $name => $prototype){
			$active = $this->customiesRuntime->getComponent($name);
			if($prototype instanceof FlagComponent){
				$properties->setGenericFlag($prototype->getFlag(), $active !== null);
			}elseif($prototype instanceof IntDataComponent){
				$value = $active instanceof IntDataComponent ? $active->getValue() : 0;
				if($prototype->isByte()){
					$properties->setByte($prototype->getMetadataKey(), $value);
				}else{
					$properties->setInt($prototype->getMetadataKey(), $value);
				}
			}elseif($prototype instanceof PhysicsComponent){
				$properties->setGenericFlag(EntityMetadataFlags::HAS_COLLISION, !$active instanceof PhysicsComponent || $active->hasCollision());
			}
		}
	}

	protected function entityBaseTick(int $tickDiff = 1): bool {
		$hasUpdate = parent::entityBaseTick($tickDiff);
		if(!isset($this->customiesRuntime) || $this->isClosed()){
			return $hasUpdate;
		}
		if($this->isAlive() && $this->tickCustomiesComponents($tickDiff)){
			$hasUpdate = true;
		}
		$changed = $this->customiesRuntime->takeDirtySyncData();
		if($changed !== null && $this->hasSpawned !== []){
			NetworkBroadcastUtils::broadcastPackets($this->hasSpawned, [SetActorDataPacket::create($this->getId(), [], $changed, 0)]);
		}
		return $hasUpdate;
	}

	public function attack(EntityDamageEvent $source): void {
		if(isset($this->customiesRuntime) && !$source->isCancelled() && ($this->noDamageTicks <= 0 || $source->getCause() === EntityDamageEvent::CAUSE_SUICIDE)){
			$sensor = $this->customiesRuntime->getComponent('minecraft:damage_sensor');
			if($sensor instanceof DamageSensorComponent){
				$this->applyCustomiesDamageSensor($sensor, $source);
			}
		}
		parent::attack($source);
	}

	public function onInteract(Player $player, Vector3 $clickPos): bool {
		if(isset($this->customiesRuntime) && $this->handleCustomiesInteraction($player)){
			return true;
		}
		return parent::onInteract($player, $clickPos);
	}

	public function isFireProof(): bool {
		return (isset($this->customiesRuntime) && $this->customiesRuntime->hasComponent('minecraft:fire_immune')) || parent::isFireProof();
	}

	public function canBeRenamed(): bool {
		if(isset($this->customiesManaged['minecraft:nameable'])){
			$nameable = $this->customiesRuntime->getComponent('minecraft:nameable');
			return $nameable instanceof NameableComponent && $nameable->allowsNameTagRenaming();
		}
		return parent::canBeRenamed();
	}

	/** @return Item[] */
	public function getDrops(): array {
		$loot = isset($this->customiesRuntime) ? $this->customiesRuntime->getComponent('minecraft:loot') : null;
		if($loot instanceof LootComponent){
			return $loot->getDrops($this);
		}
		return $this instanceof Living ? parent::getDrops() : [];
	}

	public function getXpDropAmount(): int {
		$reward = isset($this->customiesRuntime) ? $this->customiesRuntime->getComponent('minecraft:experience_reward') : null;
		if($reward instanceof ExperienceRewardComponent){
			return $reward->getOnDeath($this);
		}
		return $this instanceof Living ? parent::getXpDropAmount() : 0;
	}

	public function getPickedItem(): ?Item {
		$identifier = static::getNetworkTypeId();
		if(CustomiesEntityFactory::getInstance()->getDefinition($identifier)?->hasSpawnEgg() === true){
			return CustomiesItemFactory::getInstance()->get(CustomiesEntityFactory::spawnEggIdentifier($identifier));
		}
		return parent::getPickedItem();
	}

	// ---- Internals ----

	private function scheduleCustomiesUpdate(): void {
		if($this->customiesReady && !$this->isClosed()){
			$this->scheduleUpdate();
		}
	}

	private function callCustomiesTriggerEvent(string $event, ?object $other): bool {
		$ev = new CustomiesEntityTriggerEvent($this, $event, $other instanceof Entity ? $other : null);
		$ev->call();
		return !$ev->isCancelled();
	}

	/**
	 * @param array<string, EntityComponent> $added
	 * @param array<string, EntityComponent> $removed
	 */
	private function onCustomiesComponentsChanged(array $added, array $removed): void {
		foreach($removed as $name => $component){
			if($component instanceof ActiveEntityComponent){
				$component->onRemove($this);
			}
			match($name){
				'minecraft:timer' => $this->customiesTimerTicks = null,
				default => null,
			};
		}
		$this->applyCustomiesState();
		foreach($added as $component){
			$this->startCustomiesComponent($component);
		}
		$this->scheduleCustomiesUpdate();
	}

	private function startCustomiesComponent(EntityComponent $component): void {
		if($component instanceof TimerComponent){
			$this->customiesTimerTicks = $component->rollTicks();
		}elseif($component instanceof AgeableComponent){
			$this->customiesAgeTicks = 0;
		}elseif($component instanceof EnvironmentSensorComponent){
			$this->customiesSensorTicks = 0;
		}
		if($component instanceof ActiveEntityComponent){
			$component->onAdd($this);
		}
	}

	/** Applies the state that the active components control, restoring the baseline for removed ones. */
	private function applyCustomiesState(): void {
		$managed = $this->customiesManaged;
		$runtime = $this->customiesRuntime;
		if(isset($managed['minecraft:collision_box']) || isset($managed['minecraft:scale'])){
			$box = $runtime->getComponent('minecraft:collision_box');
			$scale = $runtime->getComponent('minecraft:scale');
			$baseSize = match(true){
				$box instanceof CollisionBoxComponent => new EntitySizeInfo($box->getHeight(), $box->getWidth(), $box->getEyeHeight()),
				isset($managed['minecraft:collision_box']) => $this->customiesBaseline['size'],
				default => $this->size->scale(1 / $this->scale),
			};
			$this->scale = match(true){
				$scale instanceof ScaleComponent => $scale->getValue(),
				isset($managed['minecraft:scale']) => $this->customiesBaseline['scale'],
				default => $this->scale,
			};
			$this->setSize($baseSize->scale($this->scale));
		}
		if(isset($managed['minecraft:physics'])){
			$physics = $runtime->getComponent('minecraft:physics');
			$this->setHasGravity($physics instanceof PhysicsComponent ? $physics->hasGravity() : $this->customiesBaseline['gravity']);
			$this->keepMovement = $physics instanceof PhysicsComponent ? !$physics->hasCollision() : $this->customiesBaseline['keepMovement'];
		}
		if(isset($managed['minecraft:health'])){
			$health = $runtime->getComponent('minecraft:health');
			$max = $health instanceof HealthComponent ? $health->getMax() : $this->customiesBaseline['maxHealth'];
			$this->setMaxHealth($max);
			if($this->getHealth() > $max){
				$this->setHealth($max);
			}
		}
		$this->applyCustomiesAttribute('minecraft:movement', Attribute::MOVEMENT_SPEED, 'movement', static fn(EntityComponent $c) => $c instanceof MovementComponent ? $c->getValue() : null);
		$this->applyCustomiesAttribute('minecraft:knockback_resistance', Attribute::KNOCKBACK_RESISTANCE, 'knockback', static fn(EntityComponent $c) => $c instanceof KnockbackResistanceComponent ? $c->getValue() : null);
		$this->applyCustomiesAttribute('minecraft:attack', Attribute::ATTACK_DAMAGE, 'attack', static fn(EntityComponent $c) => $c instanceof AttackComponent ? $c->getMaxDamage() : null);
		if(isset($managed['minecraft:nameable'])){
			$nameable = $runtime->getComponent('minecraft:nameable');
			$this->setNameTagAlwaysVisible($nameable instanceof NameableComponent ? $nameable->isAlwaysShow() : $this->customiesBaseline['alwaysShowNameTag']);
		}
		if(isset($managed['minecraft:transient'])){
			$this->setCanSaveWithChunk($runtime->hasComponent('minecraft:transient') ? false : $this->customiesBaseline['saveWithChunk']);
		}
		$this->networkPropertiesDirty = true;
	}

	/** @param \Closure(EntityComponent) : ?float $read */
	private function applyCustomiesAttribute(string $component, string $attributeId, string $baselineKey, \Closure $read): void {
		if(!isset($this->customiesManaged[$component]) || ($attribute = $this->attributeMap->get($attributeId)) === null){
			return;
		}
		$active = $this->customiesRuntime->getComponent($component);
		$value = ($active !== null ? $read($active) : null) ?? $this->customiesBaseline[$baselineKey];
		if($value !== null){
			$attribute->setValue(max($attribute->getMinValue(), min($attribute->getMaxValue(), $value)), true);
		}
	}

	/** Returns true while a component needs the entity to keep ticking. */
	private function tickCustomiesComponents(int $tickDiff): bool {
		$runtime = $this->customiesRuntime;
		if($runtime->hasComponent('minecraft:instant_despawn')){
			$this->flagForDespawn();
			return false;
		}
		$active = false;
		$timer = $runtime->getComponent('minecraft:timer');
		if($timer instanceof TimerComponent && $this->customiesTimerTicks !== null){
			$active = true;
			$this->customiesTimerTicks -= $tickDiff;
			if($this->customiesTimerTicks <= 0){
				$this->customiesTimerTicks = $timer->isLooping() ? max(1, $timer->rollTicks()) : null;
				$runtime->trigger($timer->getTimeDownEvent());
			}
		}
		$ageable = $runtime->getComponent('minecraft:ageable');
		if($ageable instanceof AgeableComponent && $this->customiesAgeTicks >= 0){
			$active = true;
			$this->customiesAgeTicks += $tickDiff;
			if($this->customiesAgeTicks >= (int) round($ageable->getDuration() * 20)){
				$this->customiesAgeTicks = -1;
				$runtime->trigger($ageable->getGrowUpEvent());
			}
		}
		$sensor = $runtime->getComponent('minecraft:environment_sensor');
		if($sensor instanceof EnvironmentSensorComponent){
			$active = true;
			$this->customiesSensorTicks += $tickDiff;
			if($this->customiesSensorTicks >= $sensor->getIntervalTicks()){
				$this->customiesSensorTicks = 0;
				foreach($sensor->getTriggers() as [$filter, $event]){
					if($runtime->getComponent('minecraft:environment_sensor') !== $sensor){
						break;
					}
					if($filter($this, null)){
						$runtime->trigger($event);
					}
				}
			}
		}
		if($runtime->hasComponent('minecraft:burns_in_daylight')){
			$active = true;
			$this->customiesDaylightTicks += $tickDiff;
			if($this->customiesDaylightTicks >= 20){
				$this->customiesDaylightTicks = 0;
				$this->burnInCustomiesDaylight();
			}
		}
		foreach($runtime->getComponents() as $component){
			if($component instanceof ActiveEntityComponent){
				$active = true;
				$component->onTick($this, $tickDiff);
			}
		}
		return $active;
	}

	private function burnInCustomiesDaylight(): void {
		$world = $this->getWorld();
		$time = $world->getTimeOfDay();
		if(($time >= World::TIME_NIGHT && $time < World::TIME_SUNRISE) || $this->isFireProof() || $this->isUnderwater()){
			return;
		}
		$x = (int) floor($this->location->x);
		$z = (int) floor($this->location->z);
		$head = (int) floor($this->location->y + $this->getEyeHeight());
		$highest = $world->getHighestBlockAt($x, $z);
		if(($highest === null || $highest < $head) && $world->getPotentialBlockSkyLightAt($x, $head, $z) >= 15){
			$this->setOnFire(8);
		}
	}

	private function applyCustomiesDamageSensor(DamageSensorComponent $sensor, EntityDamageEvent $source): void {
		$damager = $source instanceof EntityDamageByEntityEvent ? $source->getDamager() : null;
		foreach($sensor->getTriggers() as $trigger){
			if($trigger->getCause() !== null && $trigger->getCause() !== $source->getCause()){
				continue;
			}
			$filter = $trigger->getFilter();
			if($filter !== null && !$filter($this, $damager, $source)){
				continue;
			}
			if($trigger->getDamageMultiplier() !== 1.0 || $trigger->getDamageModifier() !== 0.0){
				$source->setBaseDamage(max(0.0, $source->getBaseDamage() * $trigger->getDamageMultiplier() + $trigger->getDamageModifier()));
			}
			if($this->customiesHurtCooldownCancels($source)){
				// The host is about to cancel this hit, so it is not a hit: no damage rule and no event.
				return;
			}
			match($trigger->getDealsDamage()){
				DamageSensorTrigger::DEALS_DAMAGE_NO => $source->cancel(),
				DamageSensorTrigger::DEALS_DAMAGE_NO_BUT_SIDE_EFFECTS_APPLY => $this->zeroCustomiesDamage($source),
				default => null,
			};
			if($trigger->getOnDamage() !== null){
				$this->customiesRuntime->trigger($trigger->getOnDamage(), $damager);
			}
			return;
		}
	}

	/**
	 * Living::applyDamageModifiers() cancels a hit during the hurt cooldown (attackTime, 10 ticks after a hit) unless
	 * its base damage is higher than the last hit's. noDamageTicks is checked by attack() itself.
	 */
	private function customiesHurtCooldownCancels(EntityDamageEvent $source): bool {
		if(!$this instanceof Living || $this->attackTime <= 0){
			return false;
		}
		$last = $this->getLastDamageCause();
		return $last !== null && $last->getBaseDamage() >= $source->getBaseDamage();
	}

	private function zeroCustomiesDamage(EntityDamageEvent $source): void {
		$source->setBaseDamage(0.0);
		foreach($source->getModifiers() as $type => $_){
			$source->setModifier(0.0, $type);
		}
	}

	private function handleCustomiesInteraction(Player $player): bool {
		$runtime = $this->customiesRuntime;
		$item = $player->getInventory()->getItemInHand();
		$ageable = $runtime->getComponent('minecraft:ageable');
		if($ageable instanceof AgeableComponent && $this->customiesAgeTicks >= 0 && !$item->isNull()){
			foreach($ageable->getFeedItems() as $identifier => $growth){
				$food = StringToItemParser::getInstance()->parse($identifier);
				if($food !== null && $item->equals($food, false, false)){
					if($player->hasFiniteResources()){
						$item->pop();
						$player->getInventory()->setItemInHand($item);
					}
					$this->customiesAgeTicks += (int) round($ageable->getDuration() * 20 * $growth);
					$this->scheduleCustomiesUpdate();
					return true;
				}
			}
		}
		$interact = $runtime->getComponent('minecraft:interact');
		if(!$interact instanceof InteractComponent){
			return false;
		}
		foreach($interact->getInteractions() as $interaction){
			$filter = $interaction->getFilter();
			if($filter !== null && !$filter($this, $player, $item)){
				continue;
			}
			$this->applyCustomiesInteractionItem($player, $interaction);
			if($interaction->isSwing()){
				// The client only predicts the swing for interactions it knows about; these run on the server.
				$player->broadcastAnimation(new ArmSwingAnimation($player));
			}
			if($interaction->getOnInteract() !== null){
				$this->triggerEvent($interaction->getOnInteract(), $player);
			}
			return true;
		}
		return false;
	}

	private function applyCustomiesInteractionItem(Player $player, Interaction $interaction): void {
		if(!$player->hasFiniteResources()){
			return;
		}
		$inventory = $player->getInventory();
		$item = $inventory->getItemInHand();
		if($item->isNull()){
			return;
		}
		$changed = false;
		if($interaction->getHurtItem() > 0 && $item instanceof Durable){
			$item->applyDamage($interaction->getHurtItem());
			$changed = true;
		}
		$transform = $interaction->getTransformToItem();
		if($interaction->isUseItem() || $transform !== null){
			$item->pop();
			$changed = true;
		}
		if($changed){
			$inventory->setItemInHand($item);
		}
		if($transform !== null){
			if($inventory->getItemInHand()->isNull()){
				$inventory->setItemInHand($transform);
			}else{
				foreach($inventory->addItem($transform) as $leftover){
					$player->getWorld()->dropItem($player->getLocation(), $leftover);
				}
			}
		}
	}
}
