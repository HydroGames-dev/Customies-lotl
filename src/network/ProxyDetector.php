<?php
declare(strict_types=1);

namespace customiesdevs\customies\network;

use pocketmine\event\HandlerListManager;
use pocketmine\event\Listener;
use pocketmine\event\server\DataPacketReceiveEvent;
use pocketmine\network\mcpe\JwtException;
use pocketmine\network\mcpe\JwtUtils;
use pocketmine\network\mcpe\protocol\LoginPacket;
use Closure;
use function is_array;

/**
 * Notices the first login that came through WaterdogPE, so Customies can tell the operator that every server behind
 * the proxy must send the same definitions.
 *
 * WaterdogPE's `use_login_extras` adds Waterdog_IP and Waterdog_XUID to the client data token. Axolotl's login handler
 * drops client data fields it does not know (it logs "Unexpected JSON property"), so they never reach PlayerInfo; this
 * listener reads the raw LoginPacket instead. It stops listening after the first proxied login or after MAX_LOGINS
 * logins, so it does not add a packet event to every packet for the server's lifetime.
 */
final class ProxyDetector implements Listener {

	public const MAX_LOGINS = 32;

	private int $logins = 0;
	private bool $done = false;

	/** @param Closure(string): void $onProxied receives the proxy name */
	public function __construct(private Closure $onProxied) {}

	/** The proxy that added its login extras to $clientDataJwt, or null for a direct or unreadable login. */
	public static function proxyOf(string $clientDataJwt): ?string {
		try {
			[, $claims, ] = JwtUtils::parse($clientDataJwt);
		} catch(JwtException) {
			return null;
		}
		return is_array($claims) && (isset($claims['Waterdog_IP']) || isset($claims['Waterdog_XUID'])) ? 'WaterdogPE' : null;
	}

	/** Whether this listener has finished: it found a proxied login or checked MAX_LOGINS logins. */
	public function isDone(): bool {
		return $this->done;
	}

	/** @priority MONITOR */
	public function onDataPacketReceive(DataPacketReceiveEvent $event): void {
		$packet = $event->getPacket();
		if($this->done || !$packet instanceof LoginPacket){ return; }
		$proxy = self::proxyOf($packet->clientDataJwt);
		if($proxy !== null){ ($this->onProxied)($proxy); }
		if($proxy !== null || ++$this->logins >= self::MAX_LOGINS){
			$this->done = true;
			HandlerListManager::global()->unregisterAll($this);
		}
	}
}
