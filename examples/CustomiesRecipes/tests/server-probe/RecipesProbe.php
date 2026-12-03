<?php
declare(strict_types=1);
namespace customiesdevs\recipesprobe;

use customiesdevs\customies\block\BlockPalette;
use customiesdevs\customies\block\CustomiesBlockFactory;
use customiesdevs\customies\recipe\CustomiesRecipes;
use customiesdevs\customies\recipe\RecipeListener;
use customiesdevs\recipes\RecipesPlugin;
use customiesdevs\recipes\Workshop;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pocketmine\block\inventory\CraftingTableInventory;
use pocketmine\console\ConsoleCommandSender;
use pocketmine\event\EventPriority;
use pocketmine\event\HandlerListManager;
use pocketmine\event\inventory\CraftItemEvent;
use pocketmine\event\server\DataPacketSendEvent;
use pocketmine\network\mcpe\cache\CraftingDataCache;
use pocketmine\network\mcpe\protocol\CraftingDataPacket;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\format\Chunk;
use pocketmine\world\Position;

/**
 * Runs inside a real server after CustomiesRecipes has enabled, checks the live recipe state, then stops the server.
 */
final class RecipesProbe extends PluginBase {
	private function verify(bool $ok, string $message): void {
		if(!$ok){ throw new \RuntimeException('Recipes probe: ' . $message); }
	}

	protected function onEnable(): void {
		// One tick later the server has finished starting and Customies has closed registration.
		$this->getScheduler()->scheduleDelayedTask(new ClosureTask(fn() => $this->probe()), 1);
	}

	private function probe(): void {
		$server = $this->getServer();
		$plugin = $server->getPluginManager()->getPlugin('CustomiesRecipes');
		$this->verify($plugin instanceof RecipesPlugin && $plugin->isEnabled(), 'CustomiesRecipes must be enabled');
		$files = $plugin->getFileResult();
		$this->verify($plugin->getPhpRecipeCount() === 27 && $files !== null && $files->count() === 8 && count($files->getSkipped()) === 5, 'recipe counts');

		$recipes = CustomiesRecipes::getInstance();
		$manager = $server->getCraftingManager();
		$this->verify($recipes->getCraftingManager() === $manager, 'CustomiesRecipes uses the server crafting manager');
		$tags = [];
		foreach($manager->getCraftingRecipeIndex() as $recipe){
			$tag = $recipes->getTableTag($recipe);
			$tags[$tag] = ($tags[$tag] ?? 0) + 1;
		}
		$this->verify(($tags[Workshop::ALCHEMY] ?? 0) === 3 && ($tags[Workshop::JEWELLERY] ?? 0) === 4, 'custom table recipes in the server manager: ' . json_encode($tags));

		// Customies registered RecipeListener for crafting checks.
		$craftHandlers = 0;
		foreach(HandlerListManager::global()->getListFor(CraftItemEvent::class)->getListenersByPriority(EventPriority::LOWEST) as $registered){
			if((new \ReflectionFunction($registered->getHandler()))->getClosureThis() instanceof RecipeListener){ ++$craftHandlers; }
		}
		$this->verify($craftHandlers === 1, 'RecipeListener handles CraftItemEvent once');

		// The crafting packet goes through the real event system, as when a player joins.
		$packet = CraftingDataCache::getInstance()->getCache($manager);
		$event = new DataPacketSendEvent([], [$packet]);
		$event->call();
		$sent = $event->getPackets()[0];
		$this->verify($sent instanceof CraftingDataPacket && $sent !== $packet, 'the crafting packet is retagged');
		$copy = new CraftingDataPacket();
		$buffer = new ByteBufferWriter();
		$sent->encode($buffer);
		$copy->decode(new ByteBufferReader($buffer->getData()));
		$sentTags = [];
		foreach([...$copy->shapedRecipes, ...$copy->shapelessRecipes] as $entry){
			$sentTags[$entry->getBlockName()] = ($sentTags[$entry->getBlockName()] ?? 0) + 1;
		}
		$this->verify(($sentTags[Workshop::ALCHEMY] ?? 0) === 3 && ($sentTags[Workshop::JEWELLERY] ?? 0) === 4, 'sent table tags: ' . json_encode([Workshop::ALCHEMY => $sentTags[Workshop::ALCHEMY] ?? 0, Workshop::JEWELLERY => $sentTags[Workshop::JEWELLERY] ?? 0]));

		// Tables placed in a real world: a crafting window there crafts the table's tags.
		$world = $server->getWorldManager()->getDefaultWorld();
		$this->verify($world !== null, 'the default world must load');
		if($world->loadChunk(0, 0) === null){ $world->setChunk(0, 0, new Chunk([], true)); }
		$expected = ['alchemy_bench' => [Workshop::ALCHEMY], 'jewellers_table' => [Workshop::JEWELLERY, 'crafting_table']];
		$x = 1;
		foreach($expected as $key => $tagsAtTable){
			$world->setBlockAt($x, 70, 1, CustomiesBlockFactory::getInstance()->get(Workshop::PREFIX . $key));
			$window = new CraftingTableInventory(new Position($x, 70, 1, $world));
			$this->verify(RecipeListener::stationTags($window) === $tagsAtTable, "$key crafts " . json_encode(RecipeListener::stationTags($window)));
			$x += 2;
		}

		// The example's command, run from the console.
		$this->verify($server->dispatchCommand(new ConsoleCommandSender($server, $server->getLanguage()), 'crecipes list'), '/crecipes list runs');

		$summary = [
			'php_recipes' => $plugin->getPhpRecipeCount(),
			'files_loaded' => $files->count(),
			'files_skipped' => array_keys($files->getSkipped()),
			'crafting_recipes' => count($manager->getCraftingRecipeIndex()),
			'table_recipes' => [Workshop::ALCHEMY => $tags[Workshop::ALCHEMY], Workshop::JEWELLERY => $tags[Workshop::JEWELLERY]],
			'packet_bytes' => strlen($buffer->getData()),
			'hashed_block_ids' => BlockPalette::usesHashedNetworkIds(),
		];
		file_put_contents($server->getDataPath() . '/recipes-probe.json', json_encode($summary, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
		$this->getLogger()->info('RECIPES SERVER PASS: ' . json_encode($summary));
		$server->shutdown();
	}
}
