<?php
declare(strict_types=1);

namespace customiesdevs\customies\entity;

use customiesdevs\customies\entity\component\InteractComponent;
use customiesdevs\customies\entity\component\MobEffectImmunityComponent;
use pocketmine\event\entity\EntityEffectAddEvent;
use pocketmine\event\EventPriority;
use pocketmine\event\server\DataPacketReceiveEvent;
use pocketmine\event\server\DataPacketSendEvent;
use pocketmine\network\mcpe\protocol\AvailableActorIdentifiersPacket;
use pocketmine\network\mcpe\protocol\InteractPacket;
use pocketmine\network\mcpe\protocol\SetActorDataPacket;
use pocketmine\network\mcpe\protocol\types\entity\EntityMetadataProperties;
use pocketmine\network\mcpe\protocol\types\entity\PropertySyncData;
use pocketmine\network\mcpe\protocol\types\entity\StringMetadataProperty;
use pocketmine\player\Player;
use pocketmine\plugin\Plugin;
use WeakMap;

/**
 * @internal Network and event hooks for custom entities. Each hook is registered only when a registered definition
 * needs it, so servers without custom entities pay nothing.
 */
final class CustomiesEntityListener {

	/** @var WeakMap<Player, string> */
	private WeakMap $interactText;

	public function __construct() {
		$this->interactText = new WeakMap();
	}

	public static function register(Plugin $plugin): void {
		$factory = CustomiesEntityFactory::getInstance();
		$listener = new self();
		$manager = $plugin->getServer()->getPluginManager();
		if($factory->getPropertyPackets() !== []){
			$manager->registerEvent(DataPacketSendEvent::class, $listener->onDataPacketSend(...), EventPriority::HIGHEST, $plugin);
		}
		if($factory->usesInteractText()){
			$manager->registerEvent(DataPacketReceiveEvent::class, $listener->onDataPacketReceive(...), EventPriority::MONITOR, $plugin);
		}
		if($factory->usesEffectImmunity()){
			$manager->registerEvent(EntityEffectAddEvent::class, $listener->onEffectAdd(...), EventPriority::LOW, $plugin);
		}
	}

	/** Sends the property definitions right after the actor identifier list, as the game does. */
	public function onDataPacketSend(DataPacketSendEvent $event): void {
		$packets = $event->getPackets();
		$out = [];
		$changed = false;
		foreach($packets as $packet){
			$out[] = $packet;
			if($packet instanceof AvailableActorIdentifiersPacket){
				foreach(CustomiesEntityFactory::getInstance()->getPropertyPackets() as $propertyPacket){
					$out[] = $propertyPacket;
				}
				$changed = true;
			}
		}
		if($changed){
			$event->setPackets($out);
		}
	}

	/** Shows the interact button text while a touch player looks at a custom entity. */
	public function onDataPacketReceive(DataPacketReceiveEvent $event): void {
		$packet = $event->getPacket();
		if(!$packet instanceof InteractPacket || $packet->action !== InteractPacket::ACTION_MOUSEOVER){
			return;
		}
		$player = $event->getOrigin()->getPlayer();
		if($player === null || !$player->isConnected()){
			return;
		}
		$text = '';
		$target = $player->getWorld()->getEntity($packet->targetActorRuntimeId);
		if($target instanceof CustomiesEntityInterface && $target->getPosition()->distance($player->getPosition()) <= 8){
			$interact = $target->getComponent('minecraft:interact');
			if($interact instanceof InteractComponent){
				$item = $player->getInventory()->getItemInHand();
				foreach($interact->getInteractions() as $interaction){
					$filter = $interaction->getFilter();
					if($filter === null || $filter($target, $player, $item)){
						$text = $interaction->getInteractText();
						break;
					}
				}
			}
		}
		if(($this->interactText[$player] ?? '') === $text){
			return;
		}
		$this->interactText[$player] = $text;
		$player->getNetworkSession()->sendDataPacket(SetActorDataPacket::create(
			$player->getId(),
			[EntityMetadataProperties::INTERACTIVE_TAG => new StringMetadataProperty($text)],
			new PropertySyncData([], []),
			0
		));
	}

	public function onEffectAdd(EntityEffectAddEvent $event): void {
		$entity = $event->getEntity();
		if($entity instanceof CustomiesEntityInterface){
			$immunity = $entity->getComponent('minecraft:mob_effect_immunity');
			if($immunity instanceof MobEffectImmunityComponent && $immunity->isImmuneTo($event->getEffect()->getType())){
				$event->cancel();
			}
		}
	}
}
