<?php
declare(strict_types=1);
namespace customiesdevs\preview;

use customiesdevs\customies\item\properties\SoundEvent;
use customiesdevs\customies\network\BedrockVersion;
use pocketmine\network\mcpe\protocol\ProtocolInfo;

/** The startup log: which Bedrock version gates are active on this host and what each specimen does as a result. */
final class VersionReport {
	private function __construct() {}

	/**
	 * @param string|null $version Bedrock version to report for; default the host. Other versions show what a host
	 *                             on that version would do.
	 * @return list<string>
	 */
	public static function lines(?string $version = null): array {
		$version ??= BedrockVersion::host();
		$maxBoxes = BedrockVersion::getCollisionBoxLimit($version);
		$lines = ['Bedrock ' . $version . ($version === BedrockVersion::host() ? ' (protocol ' . ProtocolInfo::CURRENT_PROTOCOL . ')' : '') . ', collision box limit ' . $maxBoxes];
		foreach(BedrockVersion::describe($version) as $gate => ['minimum' => $minimum, 'enabled' => $enabled]){
			$lines[] = sprintf('gate %-20s from %s  %s', $gate, $minimum, $enabled ? 'active' : 'inactive');
		}
		$tiers = RimeDome::tiersFor($maxBoxes);
		$lines[] = 'rime_dome: ' . $tiers . ' collision boxes, geometry.preview.rime_dome_' . $tiers;
		$spikes = PreviewContent::spikesClass($maxBoxes);
		$lines[] = 'hoarfrost_spikes: converted ' . $spikes . ($spikes === 'HoarfrostSpikes' ? ' (format 1.26.70, 32 boxes)' : ' (format 1.26.60, 16 boxes)');
		$sendsField = isset(FrostLocker::blockEntity()->getValueFor($version)['container']['show_ui_on_interaction']);
		$lines[] = 'frost_locker: show_ui_on_interaction ' . ($sendsField ? 'sent' : 'not sent') . ', use opens the ' . (FrostLocker::interactionMode($version) === FrostLocker::MODE_MENU ? 'PHP menu' : 'server inventory window');
		if(PreviewSounds::hasNewSounds($version)){
			$lines[] = 'sounds: 1.26.70 sounds in use (' . implode(', ', array_map(static fn(SoundEvent $sound): string => $sound->value, PreviewSounds::newSounds($version))) . ')';
		}else{
			$pairs = [];
			foreach(PreviewSounds::FALLBACKS as $name => $fallback){ $pairs[] = constant(SoundEvent::class . '::' . $name)->value . ' -> ' . $fallback->value; }
			$lines[] = 'sounds: 26.60 fallbacks (' . implode(', ', $pairs) . ')';
		}
		return $lines;
	}
}
