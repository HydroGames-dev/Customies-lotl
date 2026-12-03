<?php
declare(strict_types=1);

namespace customiesdevs\entities;

use customiesdevs\customies\entity\event\CustomiesEntityTriggerEvent;
use pocketmine\event\Listener;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;

/**
 * Server rules applied by cancelling definition events. CustomiesEntityTriggerEvent is called before every event of
 * a custom entity runs, including events fired by timers, sensors, interactions and other events.
 */
final class MenagerieRules implements Listener {

	public const PACK_PERMISSION = 'customiesentities.statue.pack';

	public function __construct(private readonly int $maxMosslingsPerWorld) {}

	public function onEntityTrigger(CustomiesEntityTriggerEvent $event): void {
		match($event->getDefinitionEvent()){
			'menagerie:conceive' => $this->limitMosslings($event),
			'menagerie:pack_up' => $this->requirePackPermission($event),
			default => null,
		};
	}

	/** No new litters once the world holds the configured number of mosslings. */
	private function limitMosslings(CustomiesEntityTriggerEvent $event): void {
		$count = 0;
		foreach($event->getEntity()->getWorld()->getEntities() as $entity){
			if($entity instanceof Mossling && $entity->isAlive()){
				++$count;
			}
		}
		if($count >= $this->maxMosslingsPerWorld){
			$event->cancel();
			$other = $event->getOther();
			if($other instanceof Player){
				$other->sendMessage(TextFormat::YELLOW . "This world already has $count mosslings (limit $this->maxMosslingsPerWorld).");
			}
		}
	}

	/** Only players with the permission can pack statues; the hit itself was already cancelled by the damage sensor. */
	private function requirePackPermission(CustomiesEntityTriggerEvent $event): void {
		$other = $event->getOther();
		if(!$other instanceof Player || !$other->hasPermission(self::PACK_PERMISSION)){
			$event->cancel();
		}
	}
}
