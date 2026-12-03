<?php
declare(strict_types=1);

namespace customiesdevs\customies\recipe;

use InvalidArgumentException;
use JsonException;
use pocketmine\crafting\RecipeIngredient;
use pocketmine\item\Item;
use pocketmine\item\PotionType;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use function array_is_list;
use function array_keys;
use function count;
use function file_get_contents;
use function filesize;
use function get_debug_type;
use function implode;
use function in_array;
use function is_array;
use function is_dir;
use function is_file;
use function is_int;
use function is_string;
use function json_decode;
use function preg_match;
use function sort;
use function str_contains;
use function str_starts_with;
use function strlen;
use function strpos;
use function strtolower;
use function substr;
use const JSON_THROW_ON_ERROR;

/**
 * Reads Bedrock behavior pack recipe files (`recipes/*.json`) into CustomiesRecipes.
 *
 * @internal Use CustomiesRecipes::loadJson(), loadFile() or loadDirectory().
 */
final class BedrockRecipeLoader {

	private const MAX_FILE_BYTES = 1048576;
	private const ANY_DATA = [-1, 32767];

	private const UNSUPPORTED = [
		'minecraft:recipe_smithing_transform' => 'smithing transform recipes are not supported by the server crafting system',
		'minecraft:recipe_smithing_trim' => 'smithing trim recipes are not supported by the server crafting system',
		'minecraft:recipe_material_reduction' => 'material reduction recipes are not supported by the server crafting system',
	];

	public function __construct(private CustomiesRecipes $recipes) {}

	public function loadDirectory(string $path): RecipeLoadResult {
		if(!is_dir($path)){
			throw new InvalidArgumentException("Recipe directory '$path' does not exist");
		}
		$files = [];
		foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS)) as $file){
			if($file instanceof \SplFileInfo && $file->isFile() && strtolower($file->getExtension()) === 'json'){
				$files[] = $file->getPathname();
			}
		}
		sort($files);
		$result = new RecipeLoadResult();
		foreach($files as $file){
			$result = $result->merge($this->loadFile($file));
		}
		return $result;
	}

	public function loadFile(string $path): RecipeLoadResult {
		if(!is_file($path)){
			throw new InvalidArgumentException("Recipe file '$path' does not exist");
		}
		if(filesize($path) > self::MAX_FILE_BYTES){
			throw new InvalidArgumentException("$path: recipe files are limited to 1 MiB");
		}
		$contents = file_get_contents($path);
		if($contents === false){
			throw new InvalidArgumentException("Cannot read recipe file '$path'");
		}
		return $this->load($contents, $path);
	}

	public function load(string $json, string $source): RecipeLoadResult {
		if(strlen($json) > self::MAX_FILE_BYTES){
			throw new InvalidArgumentException("$source: recipe files are limited to 1 MiB");
		}
		if(str_starts_with($json, "\xEF\xBB\xBF")){
			$json = substr($json, 3);
		}
		try{
			$root = json_decode(self::stripComments($json), true, 64, JSON_THROW_ON_ERROR);
		}catch(JsonException $e){
			throw new InvalidArgumentException("$source: invalid JSON: " . $e->getMessage(), 0, $e);
		}catch(InvalidArgumentException $e){
			// An unterminated /* comment: name the file like every other error.
			throw new InvalidArgumentException("$source: " . $e->getMessage(), 0, $e);
		}
		if(!is_array($root) || array_is_list($root)){
			throw new InvalidArgumentException("$source: a recipe file must contain one JSON object");
		}
		$types = [];
		foreach(array_keys($root) as $key){
			if(str_starts_with((string) $key, 'minecraft:recipe_')){
				$types[] = (string) $key;
			}
		}
		if(count($types) !== 1){
			throw new InvalidArgumentException("$source: expected exactly one minecraft:recipe_* object, found " . count($types));
		}
		$type = $types[0];
		$body = $root[$type];
		if(!is_array($body) || ($body !== [] && array_is_list($body))){
			throw new InvalidArgumentException("$source: $type must be an object");
		}
		$identifier = $body['description']['identifier'] ?? null;
		if(!is_string($identifier) || $identifier === ''){
			throw new InvalidArgumentException("$source: $type needs description.identifier");
		}
		if(isset(self::UNSUPPORTED[$type])){
			return new RecipeLoadResult([], [$identifier => self::UNSUPPORTED[$type]]);
		}
		try{
			$register = match($type){
				'minecraft:recipe_shaped' => $this->shaped($body),
				'minecraft:recipe_shapeless' => $this->shapeless($body),
				'minecraft:recipe_furnace' => $this->furnace($body),
				'minecraft:recipe_brewing_mix' => $this->brewingMix($body),
				'minecraft:recipe_brewing_container' => $this->brewingContainer($body),
				default => throw new RecipeSkipped("$type is not a recipe type this server supports"),
			};
		}catch(RecipeSkipped $e){
			return new RecipeLoadResult([], [$identifier => $e->getMessage()]);
		}catch(InvalidArgumentException $e){
			throw new InvalidArgumentException("$source ($identifier): " . $e->getMessage(), 0, $e);
		}
		try{
			$this->recipes->claimIdentifier($identifier);
		}catch(InvalidArgumentException $e){
			throw new InvalidArgumentException("$source ($identifier): " . $e->getMessage(), 0, $e);
		}
		try{
			$register();
		}catch(InvalidArgumentException $e){
			$this->recipes->releaseIdentifier($identifier);
			throw new InvalidArgumentException("$source ($identifier): " . $e->getMessage(), 0, $e);
		}
		return new RecipeLoadResult([$identifier]);
	}

	/**
	 * @param array<mixed> $body
	 */
	private function shaped(array $body): \Closure {
		$pattern = $body['pattern'] ?? null;
		if(!is_array($pattern) || $pattern === [] || !array_is_list($pattern)){
			throw new InvalidArgumentException('pattern must be a list of rows');
		}
		$rows = [];
		foreach($pattern as $row){
			if(!is_string($row)){
				throw new InvalidArgumentException('pattern rows must be strings');
			}
			$rows[] = $row;
		}
		$keyData = $body['key'] ?? null;
		if(!is_array($keyData) || ($keyData !== [] && array_is_list($keyData))){
			throw new InvalidArgumentException('key must be an object');
		}
		$used = implode('', $rows);
		$key = [];
		foreach($keyData as $symbol => $value){
			$symbol = (string) $symbol;
			if(strlen($symbol) !== 1 || $symbol === ' '){
				throw new InvalidArgumentException("key '$symbol' must be one character other than a space");
			}
			if(str_contains($used, $symbol)){
				$key[$symbol] = $this->ingredient($value, "key '$symbol'");
			}
		}
		$results = $this->results($body['result'] ?? null);
		$tags = $this->tags($body);
		foreach($tags as $tag){
			if(CustomiesRecipes::isKnownStation($tag) && $tag !== CustomiesRecipes::CRAFTING_TABLE){
				throw new InvalidArgumentException("shaped recipes cannot use the '$tag' tag");
			}
		}
		return function() use ($rows, $key, $results, $tags): void {
			foreach($tags as $tag){
				$this->recipes->shaped($rows, $key, $results, $tag);
			}
		};
	}

	/**
	 * @param array<mixed> $body
	 */
	private function shapeless(array $body): \Closure {
		$data = $body['ingredients'] ?? null;
		if(!is_array($data) || $data === [] || !array_is_list($data)){
			throw new InvalidArgumentException('ingredients must be a non-empty list');
		}
		$ingredients = [];
		foreach($data as $i => $value){
			$count = is_array($value) ? ($value['count'] ?? 1) : 1;
			if(!is_int($count) || $count < 1 || $count > 9){
				throw new InvalidArgumentException("ingredients[$i].count must be 1-9");
			}
			$ingredient = $this->ingredient($value, "ingredients[$i]");
			for($n = 0; $n < $count; ++$n){
				$ingredients[] = $ingredient;
			}
		}
		if(count($ingredients) > 9){
			throw new InvalidArgumentException('shapeless recipes take at most 9 ingredients');
		}
		$results = $this->results($body['result'] ?? null);
		$tags = $this->tags($body);
		foreach($tags as $tag){
			if(CustomiesRecipes::isKnownStation($tag) && $tag !== CustomiesRecipes::CRAFTING_TABLE && !CustomiesRecipes::isShapelessStation($tag)){
				throw new InvalidArgumentException("shapeless recipes cannot use the '$tag' tag");
			}
		}
		return function() use ($ingredients, $results, $tags): void {
			foreach($tags as $tag){
				$this->recipes->shapeless($ingredients, $results, $tag);
			}
		};
	}

	/**
	 * @param array<mixed> $body
	 */
	private function furnace(array $body): \Closure {
		$input = $this->ingredient($body['input'] ?? null, 'input');
		$output = $this->results($body['output'] ?? null);
		if(count($output) !== 1){
			throw new InvalidArgumentException('output must be one item');
		}
		$tags = $this->tags($body);
		foreach($tags as $tag){
			if(!in_array($tag, CustomiesRecipes::furnaceTagNames(), true)){
				throw new InvalidArgumentException("unknown furnace tag '$tag'; use " . implode(', ', CustomiesRecipes::furnaceTagNames()));
			}
		}
		return fn() => $this->recipes->furnace($input, $output[0], $tags);
	}

	/**
	 * @param array<mixed> $body
	 */
	private function brewingMix(array $body): \Closure {
		$this->assertBrewingTags($body);
		$reagent = $this->ingredient($body['reagent'] ?? null, 'reagent');
		$input = $body['input'] ?? null;
		$output = $body['output'] ?? null;
		$inputIsType = is_string($input) && str_starts_with(strtolower($input), RecipeItem::POTION_TYPE_PREFIX);
		$outputIsType = is_string($output) && str_starts_with(strtolower($output), RecipeItem::POTION_TYPE_PREFIX);
		if($inputIsType !== $outputIsType){
			throw new InvalidArgumentException('input and output must both be potion types or both be items');
		}
		if($inputIsType){
			$from = $this->potionType((string) $input);
			$to = $this->potionType((string) $output);
			return fn() => $this->recipes->brewingPotion($from, $reagent, $to);
		}
		$from = $this->ingredient($input, 'input');
		$to = $this->results($output)[0];
		return fn() => $this->recipes->brewingMix($from, $reagent, $to);
	}

	/**
	 * @param array<mixed> $body
	 */
	private function brewingContainer(array $body): \Closure {
		$this->assertBrewingTags($body);
		$reagent = $this->ingredient($body['reagent'] ?? null, 'reagent');
		$input = $this->item($body['input'] ?? null, 'input');
		$output = $this->item($body['output'] ?? null, 'output');
		return fn() => $this->recipes->brewingContainer(RecipeItem::savedId($input), $reagent, RecipeItem::savedId($output));
	}

	/**
	 * @param array<mixed> $body
	 */
	private function assertBrewingTags(array $body): void {
		$tags = $this->tags($body);
		if($tags !== [CustomiesRecipes::BREWING_STAND]){
			throw new InvalidArgumentException("brewing recipes use the tag 'brewing_stand' only");
		}
	}

	private function potionType(string $name): PotionType {
		return RecipeItem::potionType($name) ?? throw new RecipeSkipped("unknown potion type '$name'");
	}

	/**
	 * @param array<mixed> $body
	 * @return list<string>
	 */
	private function tags(array $body): array {
		$tags = $body['tags'] ?? null;
		if(!is_array($tags) || $tags === [] || !array_is_list($tags)){
			throw new InvalidArgumentException('tags must be a non-empty list');
		}
		$list = [];
		foreach($tags as $tag){
			if(!is_string($tag) || !CustomiesRecipes::isValidTableTag($tag)){
				throw new InvalidArgumentException('invalid tag ' . (is_string($tag) ? "'$tag'" : get_debug_type($tag)));
			}
			if(!in_array($tag, $list, true)){
				$list[] = $tag;
			}
		}
		return $list;
	}

	private function ingredient(mixed $value, string $where): RecipeIngredient {
		if(is_array($value) && isset($value['tag'])){
			if(!is_string($value['tag']) || isset($value['item'])){
				throw new InvalidArgumentException("$where: tag must be a string and cannot be combined with item");
			}
			return Ingredient::tag($value['tag']);
		}
		[$identifier, $data] = $this->reference($value, $where);
		if(in_array($data, self::ANY_DATA, true)){
			if(RecipeItem::tryGet($identifier) === null){
				throw new RecipeSkipped("unknown item '$identifier'");
			}
			return Ingredient::anyMeta($identifier);
		}
		return Ingredient::item($this->lookup($identifier, $data, 1));
	}

	/**
	 * @return list<Item>
	 */
	private function results(mixed $value): array {
		$list = is_array($value) && $value !== [] && array_is_list($value) ? $value : [$value];
		$items = [];
		foreach($list as $i => $entry){
			$items[] = $this->item($entry, count($list) > 1 ? "result[$i]" : 'result');
		}
		return $items;
	}

	private function item(mixed $value, string $where): Item {
		if(is_array($value) && isset($value['tag'])){
			throw new InvalidArgumentException("$where: results and potion containers cannot be item tags");
		}
		[$identifier, $data] = $this->reference($value, $where);
		if(in_array($data, self::ANY_DATA, true)){
			throw new InvalidArgumentException("$where: a result needs an exact data value");
		}
		$count = is_array($value) ? ($value['count'] ?? 1) : 1;
		if(!is_int($count) || $count < 1 || $count > 255){
			throw new InvalidArgumentException("$where: count must be 1-255");
		}
		return $this->lookup($identifier, $data, $count);
	}

	/**
	 * @return array{string, int}
	 */
	private function reference(mixed $value, string $where): array {
		if(is_string($value)){
			$value = ['item' => $value];
		}
		if(!is_array($value) || !isset($value['item']) || !is_string($value['item'])){
			throw new InvalidArgumentException("$where must be an item identifier or an object with 'item' or 'tag'");
		}
		$data = $value['data'] ?? 0;
		if(!is_int($data)){
			throw new RecipeSkipped("$where: data values other than numbers (such as Molang) are not supported");
		}
		// "minecraft:wool:4" is {"item": "minecraft:wool", "data": 4}, so -1 and 32767 mean any data in both forms.
		if(preg_match('/^([^:]+:[^:]+):(-1|\d+)$/', $value['item'], $matches) === 1){
			if(isset($value['data'])){
				throw new InvalidArgumentException("$where gives a data value twice");
			}
			return [$matches[1], (int) $matches[2]];
		}
		return [$value['item'], $data];
	}

	private function lookup(string $identifier, int $data, int $count): Item {
		try{
			$item = RecipeItem::tryGet($identifier, $count, in_array($data, self::ANY_DATA, true) ? 0 : $data);
		}catch(InvalidArgumentException $e){
			throw new InvalidArgumentException($e->getMessage(), 0, $e);
		}
		return $item ?? throw new RecipeSkipped("unknown item '$identifier'" . ($data !== 0 ? " with data $data" : ''));
	}

	/**
	 * Removes `//` and `/* *\/` comments outside strings, which Bedrock accepts in pack JSON.
	 */
	public static function stripComments(string $json): string {
		$out = '';
		$length = strlen($json);
		$inString = false;
		for($i = 0; $i < $length; ++$i){
			$char = $json[$i];
			if($inString){
				$out .= $char;
				if($char === '\\' && $i + 1 < $length){
					$out .= $json[++$i];
				}elseif($char === '"'){
					$inString = false;
				}
				continue;
			}
			if($char === '"'){
				$inString = true;
				$out .= $char;
			}elseif($char === '/' && ($json[$i + 1] ?? '') === '/'){
				while($i < $length && $json[$i] !== "\n"){
					++$i;
				}
				$out .= "\n";
			}elseif($char === '/' && ($json[$i + 1] ?? '') === '*'){
				$end = strpos($json, '*/', $i + 2);
				if($end === false){
					throw new InvalidArgumentException('Unterminated /* comment');
				}
				$out .= ' ';
				$i = $end + 1;
			}else{
				$out .= $char;
			}
		}
		return $out;
	}
}
