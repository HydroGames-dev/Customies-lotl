<?php
declare(strict_types=1);
namespace customiesdevs\multiversion;

use customiesdevs\customies\item\{ItemComponents, ItemComponentsTrait};
use customiesdevs\customies\item\component as I;
use customiesdevs\customies\item\preset\ItemPresets;
use customiesdevs\customies\network\ProtocolRegistry;
use pocketmine\item\{Durable, ItemIdentifier, ItemUseResult};
use pocketmine\math\Vector3;
use pocketmine\player\Player;

/**
 * An item with many components. Clients from 1.21.60 read its definition from the item registry packet; older clients
 * find it in the StartGame item table and read the same component NBT from the legacy item component packet.
 * Using it in the air tells the player which of the two their client version gets.
 */
final class SurveyStaff extends Durable implements ItemComponents {
	use ItemComponentsTrait;

	public const COOLDOWN = 'mvshow:survey';

	public function __construct(int $id){
		parent::__construct(new ItemIdentifier($id), 'Survey Staff');
		ItemPresets::basic($this, 'mvshow_survey_staff', 'Survey Staff', 1);
		$this->addComponent(new I\HandEquippedComponent());
		$this->addComponent(new I\DurabilityComponent($this->getMaxDurability()));
		$this->addComponent(new I\CooldownComponent(self::COOLDOWN, 1.0));
		$this->addComponent(new I\GlintComponent());
		$this->addComponent(new I\HoverTextColorComponent('aqua'));
		$this->addComponent(new I\ItemTagsComponent(['mvshow:survey_tools']));
		$this->addComponent(new I\CanDestroyInCreativeComponent(false));
		$this->addComponent(new I\InteractButtonComponent('Survey'));
		$this->addComponent(new I\EnchantableComponent(I\EnchantableComponent::SLOT_TOOL_GENERIC, 10));
		$this->addComponent(new I\AllowOffHandComponent(false));
		$this->setLore(['Use in the air: shows which definition', 'formats your client version receives.']);
	}

	public function getMaxStackSize(): int { return 1; }
	public function getMaxDurability(): int { return 250; }
	public function getCooldownTicks(): int { return 20; }
	public function getCooldownTag(): ?string { return self::COOLDOWN; }

	public function onClickAir(Player $player, Vector3 $directionVector, array &$returnedItems): ItemUseResult {
		foreach(ClientForms::lines(ProtocolRegistry::getSessionProtocol($player->getNetworkSession())) as $line){
			$player->sendMessage($line);
		}
		$this->applyDamage(1);
		return ItemUseResult::SUCCESS;
	}
}
