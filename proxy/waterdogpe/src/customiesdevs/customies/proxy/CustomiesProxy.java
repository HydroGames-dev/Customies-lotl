package customiesdevs.customies.proxy;

import dev.waterdog.waterdogpe.event.defaults.InitialServerConnectedEvent;
import dev.waterdog.waterdogpe.event.defaults.PlayerDisconnectedEvent;
import dev.waterdog.waterdogpe.event.defaults.PlayerResourcePackApplyEvent;
import dev.waterdog.waterdogpe.event.defaults.ServerTransferEvent;
import dev.waterdog.waterdogpe.player.ProxiedPlayer;
import dev.waterdog.waterdogpe.plugin.Plugin;
import org.cloudburstmc.nbt.NbtMap;
import org.cloudburstmc.protocol.bedrock.data.BlockPropertyData;
import org.cloudburstmc.protocol.bedrock.data.ExperimentData;
import org.cloudburstmc.protocol.bedrock.packet.ResourcePackStackPacket;

import java.util.ArrayList;
import java.util.List;
import java.util.Map;
import java.util.Set;
import java.util.TreeMap;
import java.util.TreeSet;
import java.util.UUID;
import java.util.concurrent.ConcurrentHashMap;

/**
 * WaterdogPE companion for Customies servers.
 *
 * <ul>
 *     <li>WaterdogPE answers the resource pack negotiation itself (enable_packs: true) with a pack stack that has no
 *     experiments. Customies servers send "data_driven_items" and "upcoming_creator_features" in theirs; this plugin
 *     adds them to the proxy's stack too, so a client joining through the proxy gets what a direct client gets.</li>
 *     <li>WaterdogPE gives the client the custom block definitions of the first server only and keeps them when the
 *     player switches server. This plugin compares the next server's definitions with those the client holds and
 *     logs each difference once, naming the blocks. Item registries cannot be compared here (WaterdogPE drops the
 *     second one before plugins see it): compare the "Network fingerprint" line Customies logs on every server.</li>
 * </ul>
 */
public final class CustomiesProxy extends Plugin {

    /** The experiments Customies sends (CustomiesListener::EXPERIMENTS in the PHP plugin). */
    public static final List<ExperimentData> EXPERIMENTS = List.of(
            new ExperimentData("data_driven_items", true),
            new ExperimentData("upcoming_creator_features", true));

    /** Custom block definitions each client received at login, by name. */
    private final Map<UUID, Map<String, NbtMap>> clientBlocks = new ConcurrentHashMap<>();
    private final Map<UUID, String> loginServer = new ConcurrentHashMap<>();
    private final Set<String> reported = ConcurrentHashMap.newKeySet();
    /** The proxy's shared stack packet and its copy with experiments, rebuilt when WaterdogPE rebuilds the stack. */
    private volatile ResourcePackStackPacket[] stackCache = new ResourcePackStackPacket[2];

    @Override
    public void onEnable() {
        var events = this.getProxy().getEventManager();
        events.subscribe(PlayerResourcePackApplyEvent.class, this::onResourcePackApply);
        events.subscribe(InitialServerConnectedEvent.class, this::onInitialServerConnected);
        events.subscribe(ServerTransferEvent.class, this::onServerTransfer);
        events.subscribe(PlayerDisconnectedEvent.class, event -> this.forget(event.getPlayer()));
        var config = this.getProxy().getConfiguration();
        this.getLogger().info("Customies: adding the {} experiments to the proxy's resource pack stack{}.",
                names(EXPERIMENTS), config.enableResourcePacks() ? "" : " (enable_packs is off: servers negotiate packs themselves)");
        if (!config.useLoginExtras()) {
            this.getLogger().info("Customies: use_login_extras is off, so Customies servers cannot log that players join through WaterdogPE.");
        }
    }

    private void onResourcePackApply(PlayerResourcePackApplyEvent event) {
        ResourcePackStackPacket source = event.getStackPacket();
        ResourcePackStackPacket[] cache = this.stackCache;
        if (cache[0] != source) {
            cache = new ResourcePackStackPacket[]{source, withExperiments(source)};
            this.stackCache = cache;
        }
        event.setStackPacket(cache[1]);
    }

    private void onInitialServerConnected(InitialServerConnectedEvent event) {
        ProxiedPlayer player = event.getPlayer();
        this.clientBlocks.put(player.getUniqueId(), byName(player.getRewriteData().getBlockProperties()));
        this.loginServer.put(player.getUniqueId(), event.getServerInfo().getServerName());
    }

    private void onServerTransfer(ServerTransferEvent event) {
        ProxiedPlayer player = event.getPlayer();
        Map<String, NbtMap> held = this.clientBlocks.get(player.getUniqueId());
        if (held == null) {
            return;
        }
        // WaterdogPE has just stored the target server's StartGame definitions; the client still holds the first.
        String difference = BlockDefinitions.describe(held, byName(player.getRewriteData().getBlockProperties()));
        String source = this.loginServer.getOrDefault(player.getUniqueId(), "the first server");
        String target = event.getTargetServer().getServerName();
        if (difference != null && this.reported.add(source + '\0' + target + '\0' + difference)) {
            this.getLogger().warn("Customies: {} sends other custom block definitions than {}, where {} joined: {}. "
                    + "WaterdogPE keeps the first server's definitions, so these blocks show as other blocks on {}. "
                    + "Every server must log the same Customies network fingerprint; for different content, set "
                    + "network-registry.folder in Customies' config.yml on all servers.", target, source, player.getName(), difference, target);
        }
    }

    private void forget(ProxiedPlayer player) {
        this.clientBlocks.remove(player.getUniqueId());
        this.loginServer.remove(player.getUniqueId());
    }

    /** $source when it already enables every Customies experiment, otherwise a copy that does. */
    public static ResourcePackStackPacket withExperiments(ResourcePackStackPacket source) {
        if (source.getExperiments().containsAll(EXPERIMENTS)) {
            return source;
        }
        // The packet's lists have no setters and clone() shares them, so copy field by field.
        ResourcePackStackPacket copy = new ResourcePackStackPacket();
        copy.setForcedToAccept(source.isForcedToAccept());
        copy.setGameVersion(source.getGameVersion());
        copy.setHasEditorPacks(source.isHasEditorPacks());
        copy.getResourcePacks().addAll(source.getResourcePacks());
        copy.getBehaviorPacks().addAll(source.getBehaviorPacks());
        Set<String> ours = new TreeSet<>();
        EXPERIMENTS.forEach(experiment -> ours.add(experiment.getName()));
        source.getExperiments().stream().filter(experiment -> !ours.contains(experiment.getName())).forEach(copy.getExperiments()::add);
        copy.getExperiments().addAll(EXPERIMENTS);
        copy.setExperimentsPreviouslyToggled(true);
        return copy;
    }

    public static Map<String, NbtMap> byName(List<BlockPropertyData> properties) {
        Map<String, NbtMap> result = new TreeMap<>();
        if (properties != null) {
            for (BlockPropertyData property : properties) {
                result.put(property.getName(), property.getProperties());
            }
        }
        return result;
    }

    private static String names(List<ExperimentData> experiments) {
        List<String> names = new ArrayList<>();
        experiments.forEach(experiment -> names.add(experiment.getName()));
        return String.join(" and ", names);
    }
}
