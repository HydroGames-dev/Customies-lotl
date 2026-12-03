<?php
declare(strict_types=1);
namespace customiesdevs\menagerietest;

use Closure;
use customiesdevs\customies\entity\component as C;
use customiesdevs\customies\entity\CustomiesEntityInterface;
use customiesdevs\customies\entity\CustomiesSpawnEgg;
use customiesdevs\entities\DuskStalker;
use customiesdevs\entities\EmberWisp;
use customiesdevs\entities\Flicker;
use customiesdevs\entities\Menagerie;
use customiesdevs\entities\Mossling;
use customiesdevs\entities\PlinthStatue;
use customiesdevs\entities\PrismBeetle;
use customiesdevs\entities\Puffcap;
use customiesdevs\entities\Scuttler;
use customiesdevs\entities\Sprout;
use customiesdevs\entities\Trundle;
use customiesdevs\entities\Waypoint;
use customiesdevs\customies\entity\CustomiesEntityFactory;
use pocketmine\block\utils\DyeColor;
use pocketmine\block\VanillaBlocks;
use pocketmine\console\ConsoleCommandSender;
use pocketmine\data\bedrock\DyeColorIdMap;
use pocketmine\entity\Attribute;
use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\entity\Entity;
use pocketmine\entity\Living;
use pocketmine\entity\object\ItemEntity;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\protocol\types\entity\ByteMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;
use pocketmine\network\mcpe\protocol\types\entity\IntMetadataProperty;
use pocketmine\network\mcpe\protocol\types\entity\LongMetadataProperty;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\ChunkLoader;
use pocketmine\world\ChunkTicker;
use pocketmine\world\World;
use RuntimeException;

/**
 * Drives the CustomiesEntities example on a real server. Cycle 0 runs every scenario in parallel, records the state
 * of the entities it keeps and saves the world; cycle 1 (a new server process) checks that state after loading.
 * Every failure is logged as "ENTITY FAIL" and stops the server.
 */
final class MenagerieProbe extends PluginBase {
	private const CHUNK_RADIUS = 3;

	private int $cycle;
	private World $world;
	private ChunkLoader $loader;
	private bool $failed = false;
	/** @var array<string, true> */
	private array $running = [];
	/** @var list<Closure> run right before the world is saved */
	private array $beforeSave = [];
	/** @var list<string> */
	private array $passed = [];
	/** @var list<string> */
	public array $observations = [];

	protected function onEnable(): void {
		$file = $this->cycleFile();
		$this->cycle = is_file($file) ? json_decode((string) file_get_contents($file), flags: JSON_THROW_ON_ERROR) : 0;
		// Customies freezes registration on the first tick; start after it.
		$this->after(2, fn() => $this->prepare());
	}

	// ---- Harness ----

	private function cycleFile(): string { return $this->getServer()->getDataPath() . 'menagerie-cycle.json'; }
	private function stateFile(): string { return $this->getServer()->getDataPath() . 'menagerie-state.json'; }

	private function guard(Closure $fn): void {
		if($this->failed){
			return;
		}
		try{
			$fn();
		}catch(\Throwable $e){
			$this->failed = true;
			$this->getLogger()->error('ENTITY FAIL: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
			$this->getLogger()->logException($e);
			$this->getServer()->shutdown();
		}
	}

	private function after(int $ticks, Closure $fn): void {
		$this->getScheduler()->scheduleDelayedTask(new ClosureTask(fn() => $this->guard($fn)), max(1, $ticks));
	}

	/** Polls $condition every two ticks; runs $then once it holds, fails after $timeout ticks. */
	private function waitFor(string $what, int $timeout, Closure $condition, Closure $then): void {
		$this->guard(function() use ($what, $timeout, $condition, $then): void {
			if($condition()){
				$then();
			}elseif($timeout <= 0){
				throw new RuntimeException("timed out waiting for $what");
			}else{
				$this->after(2, fn() => $this->waitFor($what, $timeout - 2, $condition, $then));
			}
		});
	}

	private function verify(bool $ok, string $message): void {
		if(!$ok){
			throw new RuntimeException($message);
		}
	}

	private function begin(string $scenario): void { $this->running[$scenario] = true; }

	private function done(string $scenario): void {
		unset($this->running[$scenario]);
		$this->passed[] = $scenario;
		$this->getLogger()->info("scenario ok: $scenario");
		if($this->running === []){
			$this->after(1, fn() => $this->cycle === 0 ? $this->finishFirstRun() : $this->finishRestart());
		}
	}

	private function player(bool $operator = true): ProbePlayer {
		return ProbePlayer::create($this->world, $operator, $this->getLogger());
	}

	/** Adds the player to the world's entity and player lists, so getDamager() and player filters can find it. */
	private function enterWorld(ProbePlayer $player, Vector3 $at): void {
		$player->moveTo(\pocketmine\entity\Location::fromObject($at, $this->world));
		foreach(['entities', 'players'] as $list){
			$property = new \ReflectionProperty(World::class, $list);
			$value = $property->getValue($this->world);
			$value[$player->getId()] = $player;
			$property->setValue($this->world, $value);
		}
	}

	private function leaveWorld(ProbePlayer $player): void {
		foreach(['entities', 'players'] as $list){
			$property = new \ReflectionProperty(World::class, $list);
			$value = $property->getValue($this->world);
			unset($value[$player->getId()]);
			$property->setValue($this->world, $value);
		}
	}

	/** Attacks as the player, the way Player::attackEntity() builds the event. */
	private function hitAs(ProbePlayer $player, Entity $target, float $damage = 1.0): EntityDamageByEntityEvent {
		$this->enterWorld($player, $target->getPosition()->add(0, 0, -2));
		try{
			$event = new EntityDamageByEntityEvent($player, $target, EntityDamageEvent::CAUSE_ENTITY_ATTACK, $damage);
			$target->attack($event);
		}finally{
			$this->leaveWorld($player);
		}
		return $event;
	}

	/** @return array<int, \pocketmine\network\mcpe\protocol\types\entity\MetadataProperty> what a spawn packet would send */
	private function metadata(Entity $e): array {
		return (new \ReflectionMethod(Entity::class, 'getAllNetworkData'))->invoke($e);
	}

	private function flag(Entity $e, C\FlagComponent $component): bool {
		$flags = $this->metadata($e)[$component->getFlag() >= 64 ? EntityMetadataProperties::FLAGS2 : EntityMetadataProperties::FLAGS] ?? null;
		return $flags instanceof LongMetadataProperty && (($flags->getValue() >> ($component->getFlag() % 64)) & 1) === 1;
	}

	private function data(Entity $e, int $key): ?int {
		$value = $this->metadata($e)[$key] ?? null;
		return $value instanceof IntMetadataProperty || $value instanceof ByteMetadataProperty ? $value->getValue() : null;
	}

	private function ground(int $x, int $z): float {
		return (float) (($this->world->getHighestBlockAt($x, $z) ?? 3) + 1);
	}

	/** @template T of Entity @param class-string<T> $class @return T */
	private function spawn(string $class, float $x, float $z, float $lift = 0.0, string $tag = ''): Entity {
		$entity = CustomiesEntityFactory::getInstance()->createEntity($class::getNetworkTypeId(), $this->world, new Vector3($x, $this->ground((int) floor($x), (int) floor($z)) + $lift, $z));
		$this->verify($entity instanceof $class, "factory creates $class");
		if($tag !== ''){
			$entity->setNameTag($tag);
		}
		$entity->spawnToAll();
		return $entity;
	}

	/** Item entities within 3 blocks that hold $item. */
	private function droppedNear(Entity $entity, Item $item): int {
		$count = 0;
		foreach($this->world->getNearbyEntities($entity->getBoundingBox()->expandedCopy(3, 3, 3)) as $near){
			if($near instanceof ItemEntity && $near->getItem()->equals($item, false, false)){
				$count += $near->getItem()->getCount();
			}
		}
		return $count;
	}

	/** A water source one block deep, level with the ground, so it cannot flow anywhere. */
	private function pit(int $x, int $z): Vector3 {
		$y = (int) $this->ground($x, $z) - 1;
		$this->world->setBlockAt($x, $y, $z, VanillaBlocks::WATER());
		return new Vector3($x + 0.5, $y + 0.05, $z + 0.5);
	}

	private static function sorted(array $values): array {
		sort($values);
		return $values;
	}

	// ---- Setup ----

	private function prepare(): void {
		$world = $this->getServer()->getWorldManager()->getDefaultWorld();
		$this->verify($world !== null, 'default world');
		$this->world = $world;
		$this->loader = new class implements ChunkLoader {};
		// Counted up front: chunks that already exist resolve their promise at once.
		$waiting = (2 * self::CHUNK_RADIUS + 1) ** 2;
		for($x = -self::CHUNK_RADIUS; $x <= self::CHUNK_RADIUS; ++$x){
			for($z = -self::CHUNK_RADIUS; $z <= self::CHUNK_RADIUS; ++$z){
				$world->registerChunkLoader($this->loader, $x, $z);
				$world->orderChunkPopulation($x, $z, $this->loader)->onCompletion(
					function() use (&$waiting): void {
						if(--$waiting === 0){
							$this->guard(fn() => $this->cycle === 0 ? $this->firstRun() : $this->afterRestart());
						}
					},
					fn() => $this->guard(fn() => throw new RuntimeException('chunk population failed'))
				);
			}
		}
	}

	// ---- Cycle 0 ----

	private function firstRun(): void {
		$this->world->setTime(World::TIME_NOON);
		$this->world->stopTime();
		$console = new ConsoleCommandSender($this->getServer(), $this->getServer()->getLanguage());
		$this->verify($this->getServer()->dispatchCommand($console, 'menagerie list'), '/menagerie list runs');
		foreach([
			'spawnEggs', 'mossling', 'puffcap', 'trundle', 'scuttler', 'sprout', 'beetle', 'statue',
			'stalkerDaylight', 'stalkerWater', 'stalkerLeader', 'wispCombat', 'wispWater', 'waypoint', 'flicker', 'commands',
		] as $scenario){
			$this->begin($scenario);
		}
		$this->spawnEggs();
		$this->mossling();
		$this->puffcap();
		$this->trundle();
		$this->scuttler();
		$this->sprout();
		$this->beetle();
		$this->statue();
		$this->stalkerDaylight();
		$this->stalkerWater();
		$this->stalkerLeader();
		$this->wispCombat();
		$this->wispWater();
		$this->waypoint();
		$this->flicker();
		$this->commands($console);
	}

	private function commands(ConsoleCommandSender $console): void {
		$server = $this->getServer();
		$this->verify($server->dispatchCommand($console, 'menagerie info mossling'), '/menagerie info from the console');
		$player = $this->player();
		$player->moveTo(new \pocketmine\entity\Location(20.5, $this->ground(20, -20), -20.5, $this->world, 0.0, 0.0));
		$this->verify($server->dispatchCommand($player, 'menagerie kit'), '/menagerie kit');
		$eggs = [];
		foreach($player->getInventory()->getContents() as $item){
			if($item instanceof CustomiesSpawnEgg){
				$eggs[$item->getEntityIdentifier()] = ($eggs[$item->getEntityIdentifier()] ?? 0) + $item->getCount();
				$this->verify($item->getLore() === Menagerie::loreLines(Menagerie::find($item->getEntityIdentifier())), 'kit eggs carry lore');
			}
		}
		$this->verify(count($eggs) === 11 && array_sum($eggs) === 11, 'the kit holds one egg of each entity');
		$this->verify($server->dispatchCommand($player, 'menagerie egg trundle 3'), '/menagerie egg');
		$trundles = 0;
		foreach($player->getInventory()->getContents() as $item){
			if($item instanceof CustomiesSpawnEgg && $item->getEntityIdentifier() === Trundle::ID){
				$trundles += $item->getCount();
			}
		}
		$this->verify($trundles === 4, "three more trundle eggs (have $trundles)");
		$before = count(array_filter($this->world->getEntities(), static fn(Entity $e) => $e instanceof Sprout));
		$this->verify($server->dispatchCommand($player, 'menagerie spawn menagerie:sprout'), '/menagerie spawn');
		$sprouts = array_values(array_filter($this->world->getEntities(), static fn(Entity $e) => $e instanceof Sprout && $e->getPosition()->distance($player->getPosition()) < 1.0));
		$this->verify(count(array_filter($this->world->getEntities(), static fn(Entity $e) => $e instanceof Sprout)) === $before + 1 && count($sprouts) === 1, 'a sprout spawned at the player');
		$player->messages = [];
		$this->verify($server->dispatchCommand($player, 'menagerie inspect'), '/menagerie inspect');
		$this->verify(count($player->messages) === 4 && str_starts_with($player->messages[0], '§b' . Sprout::ID) && str_contains($player->messages[1], 'menagerie:growing') && str_contains($player->messages[2], 'menagerie:stage=seedling'), 'inspect shows groups and properties: ' . implode(' | ', $player->messages));
		$player->messages = [];
		$server->dispatchCommand($player, 'menagerie egg nothing');
		$this->verify(count($player->messages) === 1 && str_contains($player->messages[0], "Unknown entity 'nothing'"), 'unknown names are reported');
		$sprouts[0]->flagForDespawn();
		$this->done('commands');
	}

	private function spawnEggs(): void {
		$player = $this->player();
		$x = 0;
		foreach(Menagerie::ENTITIES as $class){
			$egg = Menagerie::spawnEgg($class, 2);
			$this->verify($egg instanceof CustomiesSpawnEgg, "$class spawn egg");
			$player->hold($egg);
			$below = $this->world->getBlockAt($x, 3, 24);
			$replace = $this->world->getBlockAt($x, 4, 24);
			$before = array_keys($this->world->getEntities());
			$returned = [];
			$egg->onInteractBlock($player, $replace, $below, 1, new Vector3(0.5, 1, 0.5), $returned);
			$new = array_values(array_filter($this->world->getEntities(), static fn(Entity $e) => !in_array($e->getId(), $before, true) && $e instanceof $class));
			$this->verify(count($new) === 1, "using the $class egg spawns one entity");
			$this->verify($egg->getCount() === 1, 'using an egg uses one item');
			$picked = $new[0]->getPickedItem();
			$this->verify($picked instanceof CustomiesSpawnEgg && $picked->getEntityIdentifier() === $class::getNetworkTypeId(), "$class pick block gives its egg");
			$new[0]->flagForDespawn();
			$x += 2;
		}
		$this->done('spawnEggs');
	}

	private function mossling(): void {
		$m = $this->spawn(Mossling::class, -12.5, -12.5, tag: 'probe:mossling');
		if(!$m->hasComponentGroup('menagerie:baby')){
			$m->triggerEvent('menagerie:become_baby');
		}
		$this->verify($this->flag($m, new C\IsBabyComponent()) && abs($m->getScale() - 0.5) < 1e-6 && $m->getMaxHealth() === 6, 'baby mossling: flag, scale and health');
		$this->verify($m->getXpDropAmount() === 0, 'babies give no experience (closure)');
		$player = $this->player();
		$player->hold(VanillaItems::WHEAT()->setCount(5));
		for($i = 0; $i < 4; ++$i){
			$this->verify($player->use($m), 'feeding wheat is handled');
		}
		$this->verify($player->held()->getCount() === 1, 'each feeding uses one wheat');
		$this->waitFor('the fed mossling to grow up', 10, fn() => $m->hasComponentGroup('menagerie:adult'), function() use ($m, $player): void {
			$this->verify(!$this->flag($m, new C\IsBabyComponent()) && abs($m->getScale() - 1.0) < 1e-6 && $m->getMaxHealth() === 16, 'adult mossling');
			$this->verify(!$player->use($m) && $player->held()->getCount() === 1, 'adults ignore wheat');
			$drops = $m->getDrops();
			$this->verify(count($drops) === 1 && $drops[0]->equals(VanillaBlocks::VINES()->asItem(), false, false) && $drops[0]->getCount() === 2, 'mossy loot');
			$xp = $m->getXpDropAmount();
			$this->verify($xp >= 1 && $xp <= 3, 'adult experience');
			$player->hold(VanillaItems::BONE_MEAL()->setCount(3));
			$this->verify($player->use($m) && $m->hasComponentGroup('menagerie:expecting') && $this->flag($m, new C\IsPregnantComponent()), 'bone meal starts a litter');
			$this->verify($player->held()->getCount() === 2, 'bone meal is used');
			$this->verify(!$player->use($m) && $player->held()->getCount() === 2, 'an expecting mossling takes no more bone meal');
			$this->waitFor('the litter', 300, fn() => $m->getProperty('menagerie:litters') === 1, function() use ($m, $player): void {
				$this->verify(!$m->hasComponentGroup('menagerie:expecting') && !$this->flag($m, new C\IsPregnantComponent()), 'birth ends the expecting group');
				$mosslings = array_values(array_filter($this->world->getEntities(), static fn(Entity $e) => $e instanceof Mossling && $e->isAlive()));
				$babies = count($mosslings) - 1;
				$this->verify($babies === 1 || $babies === 2, "a litter is one or two babies (got $babies)");
				foreach($mosslings as $baby){
					$this->verify($baby === $m || $baby->hasComponentGroup('menagerie:baby'), 'newborns are babies');
				}
				// The test config caps mosslings at 3 per world.
				if(count($mosslings) < 3){
					$this->spawn(Mossling::class, -10.5, -14.5);
				}
				$this->verify($player->use($m), 'bone meal interaction runs at the cap');
				$this->verify($player->held()->getCount() === 1, 'the item is used before the event, even when it is cancelled');
				$this->verify(!$m->hasComponentGroup('menagerie:expecting'), 'MenagerieRules cancelled menagerie:conceive at the cap');
				$this->verify(count($player->messages) === 1 && str_contains($player->messages[0], 'limit 3'), 'the player is told about the cap');
				$player->hold(VanillaItems::SHEARS());
				$this->verify($player->use($m), 'shearing');
				$this->verify($m->hasComponentGroup('menagerie:sheared') && $this->flag($m, new C\IsShearedComponent()) && $m->getProperty('menagerie:moss') === 0.0, 'sheared state');
				$this->verify($player->held()->getDamage() === 1, 'shears take one damage (hurt_item)');
				$vines = $this->droppedNear($m, VanillaBlocks::VINES()->asItem());
				$this->verify($vines === 1 || $vines === 2, "shearing drops one or two vines (got $vines)");
				$drops = $m->getDrops();
				$this->verify(count($drops) === 1 && $drops[0]->equals(VanillaItems::WHEAT_SEEDS(), false, false), 'bare loot (closure reads the property)');
				$this->verify(!$player->use($m), 'a sheared mossling cannot be sheared again');
				$this->done('mossling');
			});
		});
	}

	private function puffcap(): void {
		$p = $this->spawn(Puffcap::class, 0.5, -12.5, tag: 'probe:puffcap');
		$wisp = $this->spawn(EmberWisp::class, 3.5, -12.5, 1.0);
		$fall = new EntityDamageEvent($p, EntityDamageEvent::CAUSE_FALL, 5);
		$p->attack($fall);
		$this->verify($fall->isCancelled() && $p->getHealth() === 16.0, 'no fall damage');
		$arrow = new EntityDamageEvent($p, EntityDamageEvent::CAUSE_PROJECTILE, 2);
		$p->attack($arrow);
		$this->verify(!$arrow->isCancelled() && abs($p->getHealth() - 12.0) < 1e-6, 'projectiles deal double damage');
		$this->after(12, function() use ($p, $wisp): void {
			for($i = 0; $i < 3; ++$i){
				$wisp->triggerEvent('menagerie:landed_hit');
			}
			$this->verify($wisp->hasComponentGroup('menagerie:flaring'), 'the wisp is flaring before it hits the puffcap');
			$this->verify($wisp->meleeAttack($p), 'the first melee hit is not cancelled');
			$this->verify(abs($p->getHealth() - 12.0) < 1e-6, 'no_but_side_effects_apply: no damage');
			$this->verify($p->hasComponentGroup('menagerie:puffed') && $p->getProperty('menagerie:puffed') === true && $this->flag($p, new C\IsChargedComponent()), 'the hit puffs it');
			$this->verify(abs($p->getScale() - 1.5) < 1e-6, 'puffed scale');
			$this->verify(!$wisp->hasComponentGroup('menagerie:flaring') && $wisp->getProperty('menagerie:heat') === 0, 'the attacking monster was spored (trigger on the other entity)');
			$this->after(12, function() use ($p, $wisp): void {
				$before = $p->getHealth();
				$this->verify($wisp->meleeAttack($p), 'second hit');
				$dealt = $before - $p->getHealth();
				$this->verify($dealt >= 1.0 - 1e-6 && $dealt <= 3.0 + 1e-6, "puffed hits deal 1 less (dealt $dealt)");
				$this->verify($p->getProperty('menagerie:strikes') === 2, 'strikes counted');
				// A weaker hit inside the 10-tick hurt cooldown: PocketMine cancels it, and the damage sensor skips it.
				$health = $p->getHealth();
				$weak = new EntityDamageByEntityEvent($wisp, $p, EntityDamageEvent::CAUSE_ENTITY_ATTACK, 1.0);
				$p->attack($weak);
				$this->verify($weak->isCancelled() && $p->getHealth() === $health, 'the hurt cooldown cancels a weaker hit');
				$this->verify($p->getProperty('menagerie:strikes') === 2, 'a hit the hurt cooldown cancels fires no damage sensor event');
				$player = $this->player();
				$player->hold(VanillaItems::BOWL());
				$this->verify($player->use($p) && $player->held()->equals(VanillaItems::MUSHROOM_STEW(), false, false), 'a bowl becomes stew (transform_to_item)');
				$this->verify(in_array(\pocketmine\entity\animation\ArmSwingAnimation::class, $player->animations, true), 'the interaction swings the player\'s arm (swing defaults to true)');
				$this->verify($p->getProperty('menagerie:spores') === false, 'harvesting used the spores');
				$player->hold(VanillaItems::SHEARS());
				$this->verify(!$player->use($p) && $player->held()->getDamage() === 0, 'no trimming without spores');
				$this->waitFor('the puffcap to deflate', 120, fn() => !$p->hasComponentGroup('menagerie:puffed'), function() use ($p, $player): void {
					$this->verify($p->getProperty('menagerie:puffed') === false && $p->getProperty('menagerie:spores') === true && abs($p->getScale() - 1.0) < 1e-6, 'deflated');
					$this->verify($player->use($p) && $player->held()->getDamage() === 2, 'trimming damages shears by 2');
					$this->verify($this->droppedNear($p, VanillaBlocks::BROWN_MUSHROOM()->asItem()) === 2 && $p->getProperty('menagerie:spores') === false, 'trimming drops mushrooms');
					$this->beforeSave[] = function() use ($p): void {
						$poker = $this->player();
						$this->verify($poker->use($p) && $p->hasComponentGroup('menagerie:puffed'), 'an empty hand pokes it');
					};
					$this->done('puffcap');
				});
			});
		});
	}

	private function trundle(): void {
		$t = $this->spawn(Trundle::class, 12.5, -12.5, tag: 'probe:trundle');
		$this->verify($t->hasComponentGroup('menagerie:calm') && abs($t->getAttributeMap()->get(Attribute::MOVEMENT_SPEED)->getValue() - 0.18) < 1e-6, 'calm trundle');
		$coat = $this->data($t, EntityMetadataProperties::SKIN_ID);
		$this->verify($coat !== null && $t->hasComponentGroup("menagerie:coat_$coat"), 'skin_id matches the coat group');
		$trust = $t->getProperty('menagerie:trust');
		$this->verify($trust >= 0.0 && $trust <= 0.3, 'starting trust from the default function');
		$player = $this->player();
		$player->hold(VanillaItems::APPLE()->setCount(8));
		$apples = 0;
		while(!$t->getProperty('menagerie:tame') && $apples < 6){
			$this->verify($player->use($t), 'offering an apple');
			++$apples;
		}
		$this->verify($t->getProperty('menagerie:tame') === true && $apples <= 4 && $player->held()->getCount() === 8 - $apples, "tamed after $apples apples");
		$this->verify($this->flag($t, new C\IsTamedComponent()) && $t->getProperty('menagerie:trust') === 1.0, 'tamed state');
		$this->verify(!$player->use($t) && $player->held()->getCount() === 8 - $apples, 'a tame trundle takes no apples');
		$player->hold(VanillaItems::LEATHER());
		$this->verify($player->use($t) && $this->flag($t, new C\IsSaddledComponent()) && $player->held()->isNull(), 'leather fits a harness');
		$player->hold(VanillaBlocks::CHEST()->asItem()->setCount(2));
		$this->verify($player->use($t) && $this->flag($t, new C\IsChestedComponent()), 'a chest is attached');
		$this->verify(!$player->use($t) && $player->held()->getCount() === 1, 'only one chest');
		$player->hold(VanillaItems::AIR());
		$this->verify(!$player->use($t), 'tapping without sneaking does nothing');
		$player->sneak(true);
		$this->verify($player->use($t) && !$this->flag($t, new C\IsChestedComponent()), 'sneak-tap unpacks');
		$this->verify($this->droppedNear($t, VanillaBlocks::CHEST()->asItem()) === 1, 'the chest is dropped');
		$player->sneak(false);
		$player->hold(VanillaBlocks::CHEST()->asItem());
		$this->verify($player->use($t), 'the chest goes back on');
		$wisp = $this->spawn(EmberWisp::class, 14.5, -12.5, 1.0);
		$this->verify($wisp->meleeAttack($t), 'the trundle is hit');
		$this->verify($t->hasComponentGroup('menagerie:spooked') && $this->flag($t, new C\OutOfControlComponent()) && abs($t->getAttributeMap()->get(Attribute::MOVEMENT_SPEED)->getValue() - 0.4) < 1e-6, 'a hit spooks it');
		$wisp->flagForDespawn();
		$this->waitFor('the trundle to settle', 80, fn() => $t->hasComponentGroup('menagerie:calm'), function() use ($t): void {
			$this->verify(!$this->flag($t, new C\OutOfControlComponent()) && abs($t->getAttributeMap()->get(Attribute::MOVEMENT_SPEED)->getValue() - 0.18) < 1e-6, 'settled');
			$this->done('trundle');
		});
	}

	private function scuttler(): void {
		$s = $this->spawn(Scuttler::class, -12.5, 0.5, tag: 'probe:scuttler');
		$this->verify($this->flag($s, new C\CanClimbComponent()) && $this->flag($s, new C\RotationLockedToVehicleComponent()), 'scuttler flags');
		$this->waitFor('the scuttler to hop and land', 200, fn() => $s->getHops() > 0 && $s->isOnGround(), function() use ($s): void {
			$attacker = $this->player();
			$s->setHealth(8.0);
			$this->hitAs($attacker, $s, 1.0);
			$this->verify(!$s->hasComponentGroup('menagerie:flipped') && abs($s->getHealth() - 7.0) < 1e-6, 'healthy scuttlers do not flip (health filter)');
			$this->after(12, function() use ($s, $attacker): void {
				$this->waitFor('the scuttler on the ground', 100, fn() => $s->isOnGround(), function() use ($s, $attacker): void {
					$s->setHealth(4.0);
					$this->hitAs($attacker, $s, 1.0);
					$this->verify($s->hasComponentGroup('menagerie:flipped') && $s->getProperty('menagerie:flipped') === true && $this->flag($s, new C\IsStunnedComponent()), 'a weak scuttler flips');
					$this->verify(!$s->canHop() && abs($s->getHealth() - 3.0) < 1e-6, 'flipped scuttlers stop hopping');
					$hops = $s->getHops();
					$this->after(40, function() use ($s, $hops): void {
						$this->verify($s->hasComponentGroup('menagerie:flipped') && $s->getHops() === $hops, 'no hops while flipped');
					});
					$this->waitFor('the scuttler to right itself', 100, fn() => !$s->hasComponentGroup('menagerie:flipped'), function() use ($s): void {
						$this->verify($s->getProperty('menagerie:flipped') === false && abs($s->getHealth() - 5.0) < 1e-6, 'righted and healed by 2');
						$this->beforeSave[] = function() use ($s): void {
							$s->triggerEvent('menagerie:flip');
						};
						$this->done('scuttler');
					});
				});
			});
		});
	}

	private function sprout(): void {
		$s = $this->spawn(Sprout::class, 0.5, 0.5, tag: 'probe:sprout');
		$this->verify($s->getProperty('menagerie:stage') === 'seedling' && $s->hasComponentGroup('menagerie:growing'), 'seedling');
		$seen = ['seedling' => true];
		$this->waitFor('the sprout to bloom', 400, function() use ($s, &$seen): bool {
			$seen[$s->getProperty('menagerie:stage')] = true;
			return $s->getProperty('menagerie:stage') === 'bloom';
		}, function() use ($s, &$seen): void {
			$this->verify(isset($seen['bud']), 'the bud stage came first');
			$this->verify($s->hasComponentGroup('menagerie:rooted') && !$s->hasComponentGroup('menagerie:growing') && !$s->hasComponent('minecraft:timer'), 'rooted, timer gone');
			$this->verify($s->getMaxHealth() === 14 && abs($s->getHealth() - 14.0) < 1e-6, 'rooted health, healed by the run() callback');
			$this->verify(abs($s->getScale() - 1.4) < 1e-6 && $s->getAttributeMap()->get(Attribute::MOVEMENT_SPEED)->getValue() === 0.0, 'rooted scale and movement');
			$this->verify($s->getAttributeMap()->get(Attribute::KNOCKBACK_RESISTANCE)->getValue() === 1.0 && $this->flag($s, new C\BodyRotationBlockedComponent()), 'rooted knockback resistance and rotation');
			$this->verify(count($s->getDrops()) === 2, 'rooted loot');
			$this->done('sprout');
		});
	}

	private function beetle(): void {
		$b = $this->spawn(PrismBeetle::class, 12.5, 0.5, tag: 'probe:beetle');
		$variant = $this->data($b, EntityMetadataProperties::VARIANT);
		$mark = $this->data($b, EntityMetadataProperties::MARK_VARIANT);
		$this->verify($variant !== null && $b->hasComponentGroup("menagerie:shell_$variant") && ($mark === 0 || $mark === 1), 'shell and marking metadata');
		$player = $this->player();
		$player->hold(VanillaItems::DYE()->setColor(DyeColor::BLUE)->setCount(3));
		$this->verify($player->use($b) && $b->getProperty('menagerie:paint') === 'azure' && $player->held()->getCount() === 2, 'blue dye paints it azure');
		$ids = DyeColorIdMap::getInstance();
		$this->verify($this->data($b, EntityMetadataProperties::COLOR) === $ids->toId(DyeColor::BLUE) && $this->data($b, EntityMetadataProperties::COLOR_2) === $ids->toId(DyeColor::LIGHT_BLUE), 'color and color2 metadata');
		$this->verify(!$player->use($b) && $player->held()->getCount() === 2, 'the same paint twice does nothing');
		$player->hold(VanillaItems::WATER_BUCKET());
		$this->verify($player->use($b) && $b->getProperty('menagerie:paint') === 'natural' && $player->held()->equals(VanillaItems::BUCKET(), false, false), 'washing gives the bucket back');
		$this->verify($this->data($b, EntityMetadataProperties::COLOR) === 0, 'colour metadata cleared');
		$player->hold(VanillaItems::DYE()->setColor(DyeColor::RED));
		$this->verify($player->use($b) && $b->hasComponentGroup('menagerie:paint_crimson'), 'red dye');
		$player->hold(VanillaItems::DYE()->setColor(DyeColor::BLUE));
		$this->verify($player->use($b) && $b->hasComponentGroup('menagerie:paint_azure') && !$b->hasComponentGroup('menagerie:paint_crimson'), 'repainting replaces the paint group');
		$this->verify($b->getProperty('menagerie:repaints') === 3, 'repaints counted');
		$this->done('beetle');
	}

	private function statue(): void {
		$s = $this->spawn(PlinthStatue::class, -12.5, 12.5, tag: 'probe:statue');
		$this->verify(!$s instanceof Living && !$s->hasGravity() && $s->isNameTagAlwaysVisible(), 'non-living, no gravity, name always shown');
		$this->verify($this->flag($s, new C\IsStackableComponent()) && $this->flag($s, new C\IsCollidableComponent()) && $this->flag($s, new C\BodyRotationAxisAlignedComponent()), 'statue flags');
		$player = $this->player();
		$player->hold(VanillaItems::STICK());
		$this->verify($player->use($s) && $player->use($s) && $s->getProperty('menagerie:pose') === 2, 'a stick changes the pose');
		$player->hold(VanillaItems::GOLD_INGOT()->setCount(2));
		$this->verify($player->use($s) && $s->getProperty('menagerie:finish') === 'gilded' && $player->held()->getCount() === 1, 'gold gilds it');
		$player->hold(VanillaItems::FLINT());
		$this->verify($player->use($s) && $s->getProperty('menagerie:finish') === 'stone' && $player->held()->getCount() === 1, 'flint scrapes it and is kept');
		$player->hold(VanillaItems::EMERALD());
		$this->verify($player->use($s) && $s->getProperty('menagerie:finish') === 'jade', 'emerald');
		$player->hold(VanillaItems::GOLD_INGOT());
		$player->use($s);
		$player->hold(VanillaItems::NAME_TAG()->setCustomName('Plinth'));
		$player->use($s);
		$this->verify($s->getNameTag() === 'Plinth' && $s->getProperty('menagerie:pose') === 2, 'a name tag renames it without changing the pose');
		$s->setNameTag('probe:statue');
		$hit = new EntityDamageEvent($s, EntityDamageEvent::CAUSE_PROJECTILE, 5);
		$s->attack($hit);
		$this->verify($hit->isCancelled() && $s->getHealth() === 20.0, 'statues take no damage');
		$operator = $this->player(true);
		$this->hitAs($operator, $s, 3.0);
		$this->verify(!$s->hasComponentGroup('menagerie:packed'), 'a hit without sneaking does not pack it');
		$visitor = $this->player(false);
		$visitor->sneak(true);
		$this->hitAs($visitor, $s, 3.0);
		$this->verify(!$s->hasComponentGroup('menagerie:packed') && !$s->isClosed(), 'MenagerieRules: no permission, no packing');
		// A second statue is packed by an operator.
		$spare = $this->spawn(PlinthStatue::class, -10.5, 14.5);
		$operator->sneak(true);
		$hit = $this->hitAs($operator, $spare, 3.0);
		$this->verify($hit->isCancelled() && $spare->hasComponentGroup('menagerie:packed'), 'an operator sneak-hit packs it');
		$egg = Menagerie::spawnEgg(PlinthStatue::class);
		$this->verify($this->droppedNear($spare, $egg) === 1, 'the statue drops its spawn egg');
		$this->waitFor('the packed statue to despawn', 6, fn() => $spare->isClosed(), fn() => $this->done('statue'));
	}

	private function stalkerDaylight(): void {
		// Far from the other stalker: the distance filter must only see the watcher placed next to this one.
		$s = $this->spawn(DuskStalker::class, -30.5, 30.5);
		$this->verify($s->getProperty('menagerie:mood') === 'lurking' && $s->hasComponent('minecraft:burns_in_daylight'), 'lurking by day');
		$this->verify($this->flag($s, new C\IsHiddenWhenInvisibleComponent()) && $this->data($s, EntityMetadataProperties::VARIANT) === 0, 'stalker metadata');
		$player = $this->player();
		$player->hold(VanillaItems::NAME_TAG()->setCustomName('Renamed'));
		$player->use($s);
		$this->verify($s->getNameTag() === '' && $player->held()->getCount() === 1, 'name tags cannot rename it (nameable)');
		// Sky light is only calculated for chunks that something ticks (normally a nearby player). Without it,
		// burns_in_daylight finds no sky light and does nothing.
		$chunkX = ((int) floor($s->getPosition()->x)) >> 4;
		$chunkZ = ((int) floor($s->getPosition()->z)) >> 4;
		$this->after(60, function() use ($s, $chunkX, $chunkZ): void {
		$this->verify(!$s->isOnFire() && $this->world->getChunk($chunkX, $chunkZ)?->isLightPopulated() !== true, 'no burning in a chunk without light data');
		$this->observations[] = 'burns_in_daylight needs a ticking chunk with calculated sky light';
		$this->world->registerTickingChunk(new ChunkTicker(), $chunkX, $chunkZ);
		$this->waitFor('the stalker to burn in daylight', 300, fn() => $s->isOnFire(), function() use ($s): void {
			$s->extinguish();
			$s->setHealth($s->getMaxHealth());
			$this->world->setTime(World::TIME_MIDNIGHT);
			$this->after(25, function() use ($s): void {
				$this->verify(!$s->isOnFire() && $s->getProperty('menagerie:mood') === 'lurking', 'no players near: it keeps lurking at night');
				$watcher = $this->player();
				$this->waitFor('a quiet moment for the world time packet', 200, fn() => (new \ReflectionProperty(World::class, 'sendTimeTicker'))->getValue($this->world) < 150, function() use ($s, $watcher): void {
					$this->enterWorld($watcher, $s->getPosition()->add(-12, 0, 0));
					$this->waitFor('the stalker to prowl', 24, fn() => $s->getProperty('menagerie:mood') === 'prowling', function() use ($s, $watcher): void {
						$this->leaveWorld($watcher);
						$this->verify($s->hasComponentGroup('menagerie:prowling') && $this->data($s, EntityMetadataProperties::VARIANT) === 1, 'prowling variant');
						$this->verify(abs($s->getAttributeMap()->get(Attribute::MOVEMENT_SPEED)->getValue() - 0.3) < 1e-6, 'prowling speed');
						$this->world->setTime(World::TIME_NOON);
						$this->waitFor('the stalker to lurk by day', 24, fn() => $s->getProperty('menagerie:mood') === 'lurking', function() use ($s): void {
							$this->verify($this->data($s, EntityMetadataProperties::VARIANT) === 0, 'lurking again');
							$s->flagForDespawn();
							$this->done('stalkerDaylight');
						});
					});
				});
			});
		});
		});
	}

	private function stalkerWater(): void {
		$at = $this->pit(12, 12);
		// A roof keeps the sun off, so this stalker does not burn once it has dried.
		for($x = 11; $x <= 13; ++$x){
			for($z = 11; $z <= 13; ++$z){
				$this->world->setBlockAt($x, (int) $at->y + 3, $z, VanillaBlocks::STONE());
			}
		}
		$s = CustomiesEntityFactory::getInstance()->createEntity(DuskStalker::ID, $this->world, $at);
		$s->setNameTag('probe:stalker');
		$s->spawnToAll();
		$this->waitFor('water to douse the stalker', 40, fn() => $s->getProperty('menagerie:mood') === 'doused', function() use ($s, $at): void {
			$this->verify($s->hasComponentGroup('menagerie:soaked') && !$s->hasComponent('minecraft:burns_in_daylight'), 'soaked, no burning');
			$this->world->setBlockAt((int) floor($at->x), (int) floor($at->y), (int) floor($at->z), VanillaBlocks::AIR());
			$this->waitFor('the stalker to dry', 240, fn() => $s->hasComponentGroup('menagerie:dry_skin'), function() use ($s): void {
				$this->verify($s->getProperty('menagerie:mood') === 'lurking' && !$s->hasComponentGroup('menagerie:soaked'), 'dry again');
				$s->extinguish();
				$this->beforeSave[] = fn() => $s->triggerEvent('menagerie:douse');
				$this->done('stalkerWater');
			});
		});
	}

	private function stalkerLeader(): void {
		$leader = null;
		for($i = 0; $i < 80 && $leader === null; ++$i){
			$s = CustomiesEntityFactory::getInstance()->createEntity(DuskStalker::ID, $this->world, new Vector3(-6.5, $this->ground(-7, 6), 6.5));
			if($s->getProperty('menagerie:leader') === true){
				$leader = $s;
			}else{
				$s->close();
			}
		}
		$this->verify($leader !== null, 'one in five stalkers is a leader');
		$leader->spawnToAll();
		$this->verify($leader->hasComponentGroup('menagerie:leader') && $this->flag($leader, new C\IsIllagerCaptainComponent()), 'leader group and captain flag');
		$this->verify($leader->getMaxHealth() === 30 && abs($leader->getHealth() - 30.0) < 1e-6 && abs($leader->getScale() - 1.15) < 1e-6, 'leader health (run callback) and scale');
		$leader->setOnFire(5);
		$burn = new EntityDamageEvent($leader, EntityDamageEvent::CAUSE_FIRE_TICK, 2);
		$leader->attack($burn);
		$this->verify(abs($leader->getHealth() - 29.0) < 1e-6, 'leaders take half fire damage (filtered damage sensor)');
		$leader->flagForDespawn();
		$this->done('stalkerLeader');
	}

	private function wispCombat(): void {
		$w = $this->spawn(EmberWisp::class, -6.5, -6.5, 1.5, 'probe:wisp');
		$this->verify(!$w->hasGravity() && $this->flag($w, new C\CanFlyComponent()) && $this->flag($w, new C\IsIgnitedComponent()) && $this->flag($w, new C\BodyRotationAlwaysFollowsHeadComponent()), 'wisp flags and physics');
		$fire = new EntityDamageEvent($w, EntityDamageEvent::CAUSE_FIRE, 4);
		$w->attack($fire);
		$this->verify($fire->isCancelled() && $w->isFireProof(), 'fire immune');
		$this->verify(!$w->getEffects()->add(new EffectInstance(VanillaEffects::POISON(), 100)) && !$w->getEffects()->has(VanillaEffects::POISON()), 'poison is blocked (mob_effect_immunity)');
		$this->verify($w->getEffects()->add(new EffectInstance(VanillaEffects::SPEED(), 100)), 'other effects still apply');
		$this->verify(abs($w->getAttributeMap()->get(Attribute::KNOCKBACK_RESISTANCE)->getValue() - 0.3) < 1e-6, 'knockback resistance attribute');
		$victim = $this->spawn(Mossling::class, -4.5, -6.5);
		$w->triggerEvent('menagerie:landed_hit', $victim);
		$w->triggerEvent('menagerie:landed_hit', $victim);
		$this->verify($victim->isOnFire() && $w->getProperty('menagerie:heat') === 2, 'landed hits heat it and set the victim on fire');
		$victim->flagForDespawn();
		$this->done('wispCombat');
	}

	private function wispWater(): void {
		$at = $this->pit(6, 6);
		$w = CustomiesEntityFactory::getInstance()->createEntity(EmberWisp::ID, $this->world, $at);
		$w->spawnToAll();
		$this->waitFor('water to quench the wisp', 20, fn() => $w->hasComponentGroup('menagerie:sputtering'), function() use ($w): void {
			$this->verify($this->flag($w, new C\IsStunnedComponent()) && !$w->hasComponent('minecraft:attack') && $w->getAttributeMap()->get(Attribute::MOVEMENT_SPEED)->getValue() === 0.0, 'quenched: stunned, no attack, no movement');
			$this->waitFor('the quenched wisp to fizzle out', 70, fn() => $w->isClosed(), fn() => $this->done('wispWater'));
		});
	}

	private function waypoint(): void {
		$w = $this->spawn(Waypoint::class, 6.5, -6.5, 1.0);
		$this->verify(!$w->canSaveWithChunk() && !$w->hasGravity() && $this->flag($w, new C\RendersWhenInvisibleComponent()), 'transient, floating, renders when invisible');
		$w->setProperty('menagerie:ttl', 3);
		$glows = [];
		$this->waitFor('the waypoint to expire', 120, function() use ($w, &$glows): bool {
			if(!$w->isClosed()){
				$glows[(string) $w->getProperty('menagerie:glow')] = true;
			}
			return $w->isClosed();
		}, function() use (&$glows): void {
			$this->verify(isset($glows['0.066666666666667']) || count($glows) >= 3, 'glow dimmed as ttl counted down: ' . implode(', ', array_keys($glows)));
			$this->beforeSave[] = fn() => $this->spawn(Waypoint::class, 6.5, -4.5, 1.0, 'probe:waypoint');
			$this->done('waypoint');
		});
	}

	private function flicker(): void {
		$f = $this->spawn(Flicker::class, -6.5, 0.5);
		$this->waitFor('the flicker to despawn', 6, fn() => $f->isClosed(), fn() => $this->done('flicker'));
	}

	// ---- Save and restart ----

	/** @return array<string, array<string, mixed>> state of every tagged example entity, by name tag */
	private function snapshot(): array {
		$state = [];
		foreach($this->world->getEntities() as $entity){
			if($entity instanceof CustomiesEntityInterface && str_starts_with($entity->getNameTag(), 'probe:') && !$entity->isClosed() && !$entity->isFlaggedForDespawn()){
				$state[$entity->getNameTag()] = [
					'class' => $entity::class,
					'groups' => self::sorted($entity->getComponentGroups()),
					'properties' => $entity->getProperties(),
					'health' => round($entity->getHealth(), 3),
					'hops' => $entity instanceof Scuttler ? $entity->getHops() : null,
					'variant' => $this->data($entity, EntityMetadataProperties::VARIANT),
					'color' => $this->data($entity, EntityMetadataProperties::COLOR),
				];
			}
		}
		ksort($state);
		return $state;
	}

	private function finishFirstRun(): void {
		foreach($this->beforeSave as $step){
			$step();
		}
		$state = $this->snapshot();
		$expected = ['probe:beetle', 'probe:mossling', 'probe:puffcap', 'probe:scuttler', 'probe:sprout', 'probe:stalker', 'probe:statue', 'probe:trundle', 'probe:waypoint', 'probe:wisp'];
		$this->verify(array_keys($state) === $expected, 'tagged entities before saving: ' . implode(', ', array_keys($state)));
		$this->verify($state['probe:puffcap']['groups'] === ['menagerie:puffed'] && $state['probe:scuttler']['properties']['menagerie:flipped'] === true, 'timed state to carry over');
		unset($state['probe:waypoint']);
		file_put_contents($this->stateFile(), json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
		$this->world->save(true);
		file_put_contents($this->cycleFile(), json_encode(1));
		foreach($this->observations as $observation){
			$this->getLogger()->info("observation: $observation");
		}
		$this->getLogger()->info('ENTITY PASS 0: ' . count($this->passed) . ' scenarios: ' . implode(', ', $this->passed));
		$this->getServer()->shutdown();
	}

	private function afterRestart(): void {
		$expected = json_decode((string) file_get_contents($this->stateFile()), true, flags: JSON_THROW_ON_ERROR);
		$state = $this->snapshot();
		$this->verify(!isset($state['probe:waypoint']), 'the transient waypoint was not saved');
		foreach($this->world->getEntities() as $entity){
			$this->verify(!$entity instanceof Waypoint && !$entity instanceof Flicker, 'no transient or instant-despawn entity after a restart');
		}
		$this->verify(array_keys($state) === array_keys($expected), 'the same tagged entities after a restart: ' . implode(', ', array_keys($state)));
		foreach($expected as $tag => $before){
			$this->verify($state[$tag] == $before, "$tag state after a restart\n  before " . json_encode($before) . "\n  after  " . json_encode($state[$tag]));
		}
		$byTag = [];
		foreach($this->world->getEntities() as $entity){
			$byTag[$entity->getNameTag()] = $entity;
		}
		$this->begin('restartTimers');
		$beetle = $byTag['probe:beetle'];
		$this->verify($this->data($beetle, EntityMetadataProperties::COLOR) === DyeColorIdMap::getInstance()->toId(DyeColor::BLUE), 'colour metadata rebuilt on load');
		$trundle = $byTag['probe:trundle'];
		$this->verify($this->flag($trundle, new C\IsTamedComponent()) && $this->flag($trundle, new C\IsSaddledComponent()) && $this->flag($trundle, new C\IsChestedComponent()), 'trundle flags rebuilt on load');
		$sprout = $byTag['probe:sprout'];
		$this->verify($sprout->getMaxHealth() === 14 && abs($sprout->getScale() - 1.4) < 1e-6, 'rooted components rebuilt on load');
		$mossling = $byTag['probe:mossling'];
		$this->verify($this->flag($mossling, new C\IsShearedComponent()) && $mossling->hasComponent('minecraft:timer'), 'the regrow timer is active again');
		$puffcap = $byTag['probe:puffcap'];
		$scuttler = $byTag['probe:scuttler'];
		$this->waitFor('timers restarted after loading', 140, fn() => !$puffcap->hasComponentGroup('menagerie:puffed') && !$scuttler->hasComponentGroup('menagerie:flipped'), function() use ($puffcap, $scuttler): void {
			$this->verify($puffcap->getProperty('menagerie:spores') === true && $scuttler->getProperty('menagerie:flipped') === false, 'timer events ran after the restart');
			$this->done('restartTimers');
		});
	}

	private function finishRestart(): void {
		file_put_contents($this->cycleFile(), json_encode(2));
		$this->getLogger()->info('ENTITY PASS 1: properties, groups, health, metadata and timers of 9 entities after a restart; transient waypoint dropped');
		$this->getServer()->shutdown();
	}
}
