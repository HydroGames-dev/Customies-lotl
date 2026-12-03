<?php
declare(strict_types=1);
namespace customiesdevs\networkexample;

use customiesdevs\customies\block\component\BlockTagsComponent;
use customiesdevs\customies\block\component\DestructibleByMiningComponent;
use customiesdevs\customies\block\component\DisplayNameComponent;
use customiesdevs\customies\block\component\GeometryComponent;
use customiesdevs\customies\block\component\LightEmissionComponent;
use customiesdevs\customies\block\component\MapColorComponent;
use customiesdevs\customies\block\component\MaterialInstancesComponent;
use customiesdevs\customies\block\permutations\BlockPermutation;
use customiesdevs\customies\block\preset\BlockPresets;
use customiesdevs\customies\block\properties\Material;
use customiesdevs\customies\block\states\BlockState;
use customiesdevs\customies\block\TraitBlock;
use pocketmine\block\BlockBreakInfo;
use pocketmine\block\BlockIdentifier;
use pocketmine\block\BlockTypeInfo;
use pocketmine\item\Item;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

/**
 * A full-cube custom block. Route signs turn to face the player (four states), welcome lamps switch on and off and score
 * panels count from 0 to 3 when used.
 */
final class NetworkBlock extends TraitBlock {
	public const LIT = 'cnet:lit';
	public const SCORE = 'cnet:score';

	public function __construct(int $typeId, private readonly string $identifier, string $name) {
		$texture = ContentSets::texture($identifier);
		$this->addComponent(new DisplayNameComponent($name));
		$this->addComponent(new GeometryComponent(GeometryComponent::GEOMETRY_FULL_BLOCK));
		$this->addComponent(new BlockTagsComponent(['cnet:network_example']));
		$this->addComponent(new DestructibleByMiningComponent(1.0));
		$this->addComponent(new MapColorComponent(self::MAP_COLORS[$identifier] ?? '#7a7f8c'));
		switch($identifier){
			case 'cnet:route_sign':
				// The arrow face points away from the player who placed it.
				BlockPresets::cardinal($this, 180);
				$this->addComponent(new MaterialInstancesComponent([new Material('*', $texture), new Material('north', $texture . '_front')]));
				break;
			case 'cnet:welcome_lamp':
				$this->addState(BlockState::bool(self::LIT));
				$this->addComponent(self::material($texture));
				$this->addPermutation(new BlockPermutation("q.block_state('" . self::LIT . "')", new LightEmissionComponent(15), [self::material($texture . '_lit')]));
				break;
			case 'cnet:score_panel':
				$this->addState(BlockState::range(self::SCORE, 0, 3));
				$this->addComponent(self::material($texture . '_0'));
				for($score = 1; $score <= 3; ++$score){
					$this->addPermutation(new BlockPermutation("q.block_state('" . self::SCORE . "') == $score", self::material($texture . '_' . $score), [new LightEmissionComponent($score * 4)]));
				}
				break;
			default:
				$this->addComponent(self::material($texture));
		}
		parent::__construct(new BlockIdentifier($typeId), $name, new BlockTypeInfo(new BlockBreakInfo(1.0)));
	}

	private const MAP_COLORS = [
		'cnet:hub_stone' => '#8e95a6', 'cnet:route_sign' => '#4f7cc2', 'cnet:welcome_lamp' => '#e3b341',
		'cnet:amber_ore' => '#c9822b', 'cnet:moss_brick' => '#5f8f4e', 'cnet:score_panel' => '#2c3440', 'cnet:arena_barrier' => '#b8444a',
	];

	private static function material(string $texture): MaterialInstancesComponent {
		return new MaterialInstancesComponent([new Material('*', $texture)]);
	}

	public function getIdentifier(): string {
		return $this->identifier;
	}

	public function onInteract(Item $item, int $face, Vector3 $clickVector, ?Player $player = null, array &$returnedItems = []): bool {
		$state = match($this->identifier){ 'cnet:welcome_lamp' => self::LIT, 'cnet:score_panel' => self::SCORE, default => null };
		if($state === null){ return parent::onInteract($item, $face, $clickVector, $player, $returnedItems); }
		$property = $this->getState($state);
		$values = $property->getValues();
		$property->setCurrentValue($values[(array_search($property->getCurrentValue(), $values, true) + 1) % count($values)]);
		$this->getPosition()->getWorld()->setBlock($this->getPosition(), $this);
		return true;
	}
}
