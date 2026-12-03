<?php
declare(strict_types=1);
namespace customiesdevs\preview;

use customiesdevs\customies\item\properties\SoundEvent;
use customiesdevs\customies\network\BedrockVersion;
use pocketmine\network\mcpe\protocol\LevelSoundEventPacket;
use pocketmine\world\Position;

/**
 * Picks sounds the connected clients know. Customies sends every sound by name, and a 26.60 client has no
 * entry for the six sounds Bedrock 1.26.70 added, so 26.60 hosts get the closest older sound instead.
 */
final class PreviewSounds {
	/** First Bedrock version whose clients know the sounds below. */
	public const MINIMUM = '1.26.70';

	/** 1.26.70 sound => the older sound used on 26.60 hosts. */
	public const FALLBACKS = [
		'CONVERT_TO_FROSTBITE' => SoundEvent::CONVERT_TO_STRAY,
		'CONVERT_TO_ZOMBIE' => SoundEvent::MOB_HUSK_CONVERT_TO_ZOMBIE,
		'CRACK' => SoundEvent::BLOCK_TURTLE_EGG_CRACK,
		'ICE_BALL_THROW' => SoundEvent::THROW,
		// No 26.60 music disc matches; record.null starts no music.
		'RECORD_FLURRY' => SoundEvent::RECORD_NULL,
		'IMITATE_FROSTBITE' => SoundEvent::IMITATE_STRAY
	];

	/** Older imitation sounds that SoundEvent gained with the 1.27.0.20 sound list; every 26.60 client knows them. */
	public const OLDER_IMITATIONS = [SoundEvent::IMITATE_POLAR_BEAR, SoundEvent::IMITATE_STRAY, SoundEvent::IMITATE_SKELETON, SoundEvent::IMITATE_WOLF, SoundEvent::IMITATE_GHAST, SoundEvent::IMITATE_SHULKER];

	private function __construct() {}

	/** Whether clients on $version (default: the host) know the 1.26.70 sounds. */
	public static function hasNewSounds(?string $version = null): bool {
		return BedrockVersion::isAtLeast(self::MINIMUM, $version);
	}

	/** $sound itself, or its older fallback when clients on $version (default: the host) do not know it. */
	public static function pick(SoundEvent $sound, ?string $version = null): SoundEvent {
		return isset(self::FALLBACKS[$sound->name]) && !self::hasNewSounds($version) ? self::FALLBACKS[$sound->name] : $sound;
	}

	/** @return list<SoundEvent> the six 1.26.70 sounds, or their fallbacks. */
	public static function newSounds(?string $version = null): array {
		return array_map(static fn(string $name): SoundEvent => self::pick(constant(SoundEvent::class . '::' . $name), $version), array_keys(self::FALLBACKS));
	}

	/**
	 * Plays a sound at an exact position for every player who can see it. LevelSoundEventPacket carries the sound
	 * name on both protocol 2225 and 2259, so no numeric sound ID is involved.
	 */
	public static function play(Position $position, SoundEvent $sound): void {
		$position->getWorld()->broadcastPacketToViewers($position, LevelSoundEventPacket::nonActorSound($sound->value, $position->asVector3(), false));
	}
}
