<?php
declare(strict_types=1);

namespace customiesdevs\entities;

use customiesdevs\customies\entity\component as C;
use customiesdevs\customies\entity\CustomiesLiving;
use customiesdevs\customies\entity\EntityDefinition;
use customiesdevs\customies\entity\event\EntityEvent;
use customiesdevs\customies\entity\event\EntityFilter;
use customiesdevs\customies\entity\property\EnumProperty;
use customiesdevs\customies\entity\property\IntProperty;
use pocketmine\block\utils\DyeColor;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\item\VanillaItems;
use function array_filter;
use function array_keys;
use function array_map;
use function array_values;

/**
 * A beetle with variant shells that players repaint with dyes.
 *
 * Shows: weighted randomize at spawn choosing minecraft:variant and minecraft:mark_variant groups, colour and
 * colour2 groups switched by interactions, an enum property mirroring the paint for the pack, an interaction that
 * swaps the held item (water bucket to bucket), a server-only int property and list-based loot.
 */
final class PrismBeetle extends CustomiesLiving implements Specimen {
	use MobBehaviour;

	public const ID = 'menagerie:prism_beetle';

	/** Paint name => [colour, colour2, dye item]. */
	public const PAINTS = [
		'crimson' => [DyeColor::RED, DyeColor::PINK, 'minecraft:red_dye'],
		'azure' => [DyeColor::BLUE, DyeColor::LIGHT_BLUE, 'minecraft:blue_dye'],
		'verdant' => [DyeColor::GREEN, DyeColor::LIME, 'minecraft:green_dye'],
		'amber' => [DyeColor::ORANGE, DyeColor::YELLOW, 'minecraft:orange_dye'],
	];

	public static function getNetworkTypeId(): string { return self::ID; }
	protected function getInitialSizeInfo(): EntitySizeInfo { return new EntitySizeInfo(0.4, 0.7); }
	public function getName(): string { return self::displayName(); }
	public static function displayName(): string { return 'Prism Beetle'; }

	public static function lore(): array {
		return [
			'Variant mob: 4 shells (variant) x 2 markings (mark_variant).',
			'Shell weights 4:3:2:1 and markings 1:1, rolled at spawn.',
			'Red, blue, green or orange dye repaints it (color, color2).',
			'A water bucket washes the paint off and gives a bucket back.',
			'The paint is mirrored in an enum property for the pack.',
		];
	}

	/** @return list<string> */
	public static function paintGroups(): array {
		return array_map(static fn(string $paint) => "menagerie:paint_$paint", array_keys(self::PAINTS));
	}

	public static function definition(): EntityDefinition {
		$definition = EntityDefinition::create()
			->addProperty(new EnumProperty('menagerie:paint', ['natural', ...array_keys(self::PAINTS)], 'natural', clientSync: true))
			->addProperty(new IntProperty('menagerie:repaints', 0, 1000))
			->addComponent(new C\HealthComponent(8))
			->addComponent(new C\CollisionBoxComponent(0.7, 0.4))
			->addComponent(new C\TypeFamilyComponent(['beetle', 'arthropod', 'mob']))
			->addComponent(new C\MovementComponent(0.15))
			->addComponent(new C\LootComponent([VanillaItems::PRISMARINE_CRYSTALS()]));

		$interactions = [];
		foreach(self::PAINTS as $paint => [$colour, $colour2, $dye]){
			$interactions[] = new C\Interaction(
				onInteract: "menagerie:paint_$paint",
				filter: EntityFilter::allOf(EntityFilter::holdsItem($dye), EntityFilter::property('menagerie:paint', '!=', $paint)),
				useItem: true,
				interactText: 'Paint ' . $paint
			);
			$definition
				->addComponentGroup("menagerie:paint_$paint", [C\ColorComponent::fromDye($colour), C\Color2Component::fromDye($colour2)])
				->addEvent("menagerie:paint_$paint", EntityEvent::create()
					->removeGroups(...array_values(array_filter(self::paintGroups(), static fn(string $g) => $g !== "menagerie:paint_$paint")))
					->addGroups("menagerie:paint_$paint")
					->setProperty('menagerie:paint', $paint)
					->setProperty('menagerie:repaints', static fn(self $e): int => $e->getProperty('menagerie:repaints') + 1));
		}
		$interactions[] = new C\Interaction(
			onInteract: 'menagerie:wash',
			filter: EntityFilter::allOf(EntityFilter::holdsItem('minecraft:water_bucket'), EntityFilter::property('menagerie:paint', '!=', 'natural')),
			transformToItem: VanillaItems::BUCKET(),
			interactText: 'Wash'
		);

		for($shell = 0; $shell < 4; ++$shell){
			$definition->addComponentGroup("menagerie:shell_$shell", [new C\VariantComponent($shell)]);
		}
		return $definition
			->addComponent(new C\InteractComponent($interactions))
			->addComponentGroup('menagerie:spotted', [new C\MarkVariantComponent(1)])
			->addComponentGroup('menagerie:smooth', [new C\MarkVariantComponent(0)])
			->addEvent(EntityDefinition::EVENT_ENTITY_SPAWNED, EntityEvent::sequence(
				EntityEvent::randomize(
					EntityEvent::create()->weight(4)->addGroups('menagerie:shell_0'),
					EntityEvent::create()->weight(3)->addGroups('menagerie:shell_1'),
					EntityEvent::create()->weight(2)->addGroups('menagerie:shell_2'),
					EntityEvent::create()->weight(1)->addGroups('menagerie:shell_3')
				),
				EntityEvent::randomize(
					EntityEvent::create()->addGroups('menagerie:spotted'),
					EntityEvent::create()->addGroups('menagerie:smooth')
				)
			))
			->addEvent('menagerie:wash', EntityEvent::create()
				->removeGroups(...self::paintGroups())
				->setProperty('menagerie:paint', 'natural'))
			->setSpawnEgg('menagerie_prism_beetle_egg', 'Spawn ' . self::displayName());
	}

	protected function entityBaseTick(int $tickDiff = 1): bool {
		$hasUpdate = parent::entityBaseTick($tickDiff);
		if(!$this->isAlive() || $this->isClosed()){
			return $hasUpdate;
		}
		$this->wander($tickDiff);
		return true;
	}
}
