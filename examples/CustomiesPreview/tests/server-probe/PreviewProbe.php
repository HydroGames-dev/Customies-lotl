<?php
declare(strict_types=1);
namespace customiesdevs\previewtest;

use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\block\component\CollisionBoxComponent;
use customiesdevs\customies\block\traits\PlacementDirectionTrait;
use customiesdevs\customies\item\CustomiesItemFactory;
use customiesdevs\preview\{ChimeBlock, FrostLocker, LockerTile, PreviewContent, RimeDome, VersionReport};
use pocketmine\block\Block;
use pocketmine\item\{Durable, Item, VanillaItems};
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\format\Chunk;

/**
 * Runs inside a real Axolotl server with CustomiesPreview installed. Cycle 0 places every preview block and fills
 * the Frost Locker; every cycle then checks what native world storage gave back, asks each async worker how it sees
 * the placed states, and shuts the server down.
 */
final class PreviewProbe extends PluginBase {
	private const Y = 65;
	private int $cycle;

	public function onLoad(): void {
		$file = $this->getServer()->getDataPath() . '/preview-cycle.json';
		$this->cycle = is_file($file) ? json_decode(file_get_contents($file), flags: JSON_THROW_ON_ERROR) : 0;
	}

	private function verify(bool $ok, string $message): void {
		if(!$ok){ throw new \RuntimeException('PREVIEW FAIL: ' . $message); }
	}

	/** @return array<string, class-string<Block>> the class each placed identifier must reload as on this host */
	private static function expectedClasses(): array {
		return [
			'preview:rime_dome' => RimeDome::class,
			'preview:frost_locker' => FrostLocker::class,
			'preview:rime_chime' => ChimeBlock::class,
			'preview:echo_chime' => ChimeBlock::class,
			'preview:hoarfrost_spikes' => PreviewContent::convertedClass(PreviewContent::spikesClass(CollisionBoxComponent::getMaxBoxes())),
			'preview:rime_bricks' => PreviewContent::convertedClass('RimeBricks'),
			'preview:powder_drift' => PreviewContent::convertedClass('PowderDrift')
		];
	}

	/** @return array<int, Item> */
	private static function lockerContents(): array {
		$breaker = CustomiesItemFactory::getInstance()->get('preview:icebreaker');
		if($breaker instanceof Durable){ $breaker->setDamage(10); }
		return [
			0 => VanillaItems::BRICK()->setCount(5)->setCustomName('Probe bricks'),
			4 => CustomiesItemFactory::getInstance()->get('preview:ice_ball', 8),
			8 => $breaker
		];
	}

	protected function onEnable(): void {
		$world = $this->getServer()->getWorldManager()->getDefaultWorld();
		$this->verify($world !== null, 'default test world loads');
		$x = array_flip(PreviewContent::BLOCKS);
		// Chunks are not loaded at startup: load (or, the first time, create) the one that holds the specimens.
		if($world->loadChunk(0, 0) === null){
			$this->verify($this->cycle === 0, 'the specimen chunk reloads from world storage');
			$world->setChunk(0, 0, new Chunk([], true));
		}
		if($this->cycle === 0){
			foreach(PreviewContent::BLOCKS as $index => $identifier){
				$block = CustomiesBlockFactory::getInstance()->get($identifier);
				match($identifier){
					'preview:frost_locker' => $block->getState(PlacementDirectionTrait::CARDINAL_DIRECTION)->setCurrentValue('west'),
					'preview:rime_chime' => $block->getState(ChimeBlock::STATE)->setCurrentValue(3),
					'preview:echo_chime' => $block->getState(ChimeBlock::STATE)->setCurrentValue(5),
					default => null
				};
				$world->setBlockAt($index + 1, self::Y, 1, $block);
			}
			$tile = $world->getTileAt($x['preview:frost_locker'] + 1, self::Y, 1);
			$this->verify($tile instanceof LockerTile, 'placing the Frost Locker creates its LockerTile');
			$tile->setName('Probe locker');
			$tile->getInventory()->setContents(self::lockerContents());
			$world->save(true);
		}

		$maxBoxes = CollisionBoxComponent::getMaxBoxes();
		$this->verify(str_ends_with(VersionReport::lines()[0], 'collision box limit ' . $maxBoxes), 'version report states the host box limit');
		$stateIds = [];
		foreach(self::expectedClasses() as $identifier => $class){
			$block = $world->getBlockAt($x[$identifier] + 1, self::Y, 1);
			$this->verify($block instanceof $class, "$identifier reloads as $class, got " . get_class($block));
			$stateIds[$identifier] = $block->getStateId();
		}
		$dome = $world->getBlockAt($x['preview:rime_dome'] + 1, self::Y, 1);
		$this->verify($dome instanceof RimeDome && $dome->getTiers() === $maxBoxes && count($dome->getCollisionBoxes()) === $maxBoxes, "rime_dome has $maxBoxes server collision boxes");
		$this->verify(count($world->getBlockAt($x['preview:hoarfrost_spikes'] + 1, self::Y, 1)->getCollisionBoxes()) === $maxBoxes, "hoarfrost_spikes has $maxBoxes server collision boxes");
		$this->verify(count($world->getBlockAt($x['preview:rime_bricks'] + 1, self::Y, 1)->getCollisionBoxes()) === 1, 'rime_bricks (minecraft:unit_cube) has one full box');
		$drift = $world->getBlockAt($x['preview:powder_drift'] + 1, self::Y, 1);
		$this->verify($drift->getCollisionBoxes() === [] && $drift->canBeReplaced(), 'powder_drift (minecraft:empty) has no collision and is replaceable');
		$locker = $world->getBlockAt($x['preview:frost_locker'] + 1, self::Y, 1);
		$this->verify($locker->getState(PlacementDirectionTrait::CARDINAL_DIRECTION)->getCurrentValue() === 'west', 'Frost Locker keeps its direction state');
		foreach(['preview:rime_chime' => 3, 'preview:echo_chime' => 5] as $identifier => $tone){
			$this->verify($world->getBlockAt($x[$identifier] + 1, self::Y, 1)->getState(ChimeBlock::STATE)->getCurrentValue() === $tone, "$identifier keeps tone $tone");
		}
		$tile = $world->getTileAt($x['preview:frost_locker'] + 1, self::Y, 1);
		$this->verify($tile instanceof LockerTile && $tile->getName() === 'Probe locker', 'LockerTile and its custom name reload from world storage');
		$saved = $tile->getInventory()->getContents();
		$this->verify(array_keys($saved) === [0, 4, 8], 'locker slots 0, 4 and 8 reload');
		foreach(self::lockerContents() as $slot => $item){
			$this->verify($saved[$slot]->equalsExact($item), "locker slot $slot reloads exactly");
		}

		$this->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($stateIds): void {
			$translator = TypeConverter::getInstance()->getBlockTranslator();
			$expected = [];
			foreach($stateIds as $identifier => $stateId){ $expected[$stateId] = [$translator->internalIdToNetworkId($stateId), self::expectedClasses()[$identifier]]; }
			$pool = $this->getServer()->getAsyncPool();
			$pending = $pool->getSize();
			for($worker = 0; $worker < $pool->getSize(); ++$worker){
				$pool->submitTaskToWorker(new WorkerStateProbe(array_values($stateIds), function(array $result) use (&$pending, $expected, $worker): void {
					$this->verify($result == $expected, "async worker $worker builds the same classes and network IDs: " . json_encode($result));
					if(--$pending > 0){ return; }
					file_put_contents($this->getServer()->getDataPath() . '/preview-cycle.json', json_encode($this->cycle + 1, JSON_THROW_ON_ERROR));
					$this->getLogger()->info('PREVIEW PASS ' . $this->cycle . ': ' . count($expected) . ' blocks reloaded from native world storage with ' . CollisionBoxComponent::getMaxBoxes() . '-box collision, Frost Locker tile and items intact, every async worker built the converted classes');
					$this->getServer()->shutdown();
				}), $worker);
			}
		}), 5);
	}
}
