<?php
declare(strict_types=1);
namespace customiesdevs\menagerietest;

use pocketmine\entity\animation\Animation;
use pocketmine\entity\effect\EffectManager;
use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\entity\Living;
use pocketmine\entity\Location;
use pocketmine\inventory\PlayerInventory;
use pocketmine\item\Item;
use pocketmine\lang\Translatable;
use pocketmine\permission\DefaultPermissions;
use pocketmine\permission\PermissibleBase;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\world\World;

/**
 * A player object without a network session, for driving interactions and attacks on a server with no client.
 * Only the parts the entity code reads are set: position, inventory, game mode, permissions, effects and sneaking.
 * It is never added to a world, except briefly by MenagerieProbe::withPlayerInWorld().
 */
final class ProbePlayer extends Player {
	/** @var list<string> */
	public array $messages = [];
	/** @var list<class-string<Animation>> Animations broadcast for this player; there is no session to send them to. */
	public array $animations = [];

	public static function create(World $world, bool $operator, \Logger $logger): self {
		$player = (new \ReflectionClass(self::class))->newInstanceWithoutConstructor();
		$set = static function(string $class, string $property, mixed $value) use ($player): void {
			(new \ReflectionProperty($class, $property))->setValue($player, $value);
		};
		$set(Entity::class, 'id', Entity::nextRuntimeId());
		$set(Entity::class, 'server', $world->getServer());
		$set(Entity::class, 'size', new EntitySizeInfo(1.8, 0.6, 1.62));
		$player->moveTo(new Location(0, 0, 0, $world, 0, 0));
		$set(\pocketmine\entity\Human::class, 'inventory', new PlayerInventory($player));
		$set(Living::class, 'effectManager', new EffectManager($player));
		$set(Player::class, 'gamemode', GameMode::SURVIVAL);
		$set(Player::class, 'perm', new PermissibleBase([($operator ? DefaultPermissions::ROOT_OPERATOR : DefaultPermissions::ROOT_USER) => true]));
		$set(Player::class, 'logger', $logger);
		return $player;
	}

	/** Sets the position without any movement checks or packets. */
	public function moveTo(Location $location): void {
		(new \ReflectionProperty(Entity::class, 'location'))->setValue($this, $location);
		(new \ReflectionMethod(Entity::class, 'recalculateBoundingBox'))->invoke($this);
	}

	/** Stands two blocks north of the entity, facing it, so Player::interactEntity() accepts the reach check. */
	public function standBefore(Entity $entity): void {
		$pos = $entity->getPosition();
		$this->moveTo(new Location($pos->x, $pos->y, $pos->z - 2, $pos->getWorld(), 0.0, 0.0));
	}

	public function hold(Item $item): self {
		$this->getInventory()->setItemInHand($item);
		return $this;
	}

	public function held(): Item {
		return $this->getInventory()->getItemInHand();
	}

	public function sneak(bool $sneaking): void {
		(new \ReflectionProperty(Living::class, 'sneaking'))->setValue($this, $sneaking);
	}

	/** Uses the held item on the entity through the same path as an InventoryTransactionPacket. */
	public function use(Entity $entity): bool {
		$this->standBefore($entity);
		return $this->interactEntity($entity, $entity->getPosition());
	}

	public function broadcastAnimation(Animation $animation, ?array $targets = null): void {
		$this->animations[] = $animation::class;
	}

	public function sendMessage(Translatable|string $message): void {
		$this->messages[] = $message instanceof Translatable ? $message->getText() : $message;
	}

	public function __destruct() {}
}
