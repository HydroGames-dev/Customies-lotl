package customiesdevs.customies.proxy;

import java.util.ArrayList;
import java.util.List;
import java.util.Map;

/** Compares custom block definitions by name. Independent of WaterdogPE, so tests run without the proxy. */
public final class BlockDefinitions {

    private static final int MAX_NAMES = 8;

    private BlockDefinitions() {
    }

    /**
     * The blocks whose definitions differ between those the client holds and those $target sends, or null when they
     * match. Values are compared with equals().
     */
    public static <T> String describe(Map<String, T> held, Map<String, T> target) {
        List<String> missing = new ArrayList<>();
        List<String> changed = new ArrayList<>();
        List<String> extra = new ArrayList<>();
        for (var entry : target.entrySet()) {
            T mine = held.get(entry.getKey());
            if (mine == null) {
                missing.add(entry.getKey());
            } else if (!mine.equals(entry.getValue())) {
                changed.add(entry.getKey());
            }
        }
        for (String name : held.keySet()) {
            if (!target.containsKey(name)) {
                extra.add(name);
            }
        }
        missing.sort(null);
        changed.sort(null);
        extra.sort(null);
        List<String> parts = new ArrayList<>();
        if (!missing.isEmpty()) parts.add(missing.size() + " unknown to the client (" + list(missing) + ")");
        if (!changed.isEmpty()) parts.add(changed.size() + " defined differently (" + list(changed) + ")");
        if (!extra.isEmpty()) parts.add(extra.size() + " missing on this server, which shifts palette-offset block IDs (" + list(extra) + ")");
        return parts.isEmpty() ? null : String.join("; ", parts);
    }

    private static String list(List<String> names) {
        return names.size() <= MAX_NAMES ? String.join(", ", names) : String.join(", ", names.subList(0, MAX_NAMES)) + ", ...";
    }
}
