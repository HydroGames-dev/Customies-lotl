import customiesdevs.customies.proxy.BlockDefinitions;

import java.util.Map;
import java.util.TreeMap;

/** Run: javac -d out proxy/waterdogpe/src/customiesdevs/customies/proxy/BlockDefinitions.java proxy/waterdogpe/test/BlockDefinitionsTest.java && java -cp out BlockDefinitionsTest */
public final class BlockDefinitionsTest {

    private static void check(boolean ok, String message) {
        if (!ok) {
            throw new AssertionError(message);
        }
    }

    public static void main(String[] args) {
        Map<String, String> lobby = Map.of("proxy:lamp", "A", "proxy:pillar", "B");
        check(BlockDefinitions.describe(lobby, new TreeMap<>(lobby)) == null, "equal definitions in another map order must match");
        check(BlockDefinitions.describe(Map.of(), Map.of()) == null, "servers without custom blocks match");
        check(BlockDefinitions.describe(lobby, Map.of("proxy:lamp", "A", "proxy:pillar", "B", "proxy:rune", "C"))
                .equals("1 unknown to the client (proxy:rune)"), "block only the target sends");
        check(BlockDefinitions.describe(lobby, Map.of("proxy:lamp", "X", "proxy:pillar", "B"))
                .equals("1 defined differently (proxy:lamp)"), "changed definition");
        check(BlockDefinitions.describe(lobby, Map.of("proxy:lamp", "A"))
                .equals("1 missing on this server, which shifts palette-offset block IDs (proxy:pillar)"), "block only the client holds");
        Map<String, String> many = new TreeMap<>();
        for (int i = 0; i < 12; i++) {
            many.put("proxy:b" + (char) ('a' + i), "v");
        }
        String text = BlockDefinitions.describe(Map.of(), many);
        check(text.startsWith("12 unknown to the client (proxy:ba, proxy:bb,") && text.endsWith(", ...)"), "long lists are shortened: " + text);
        System.out.println("BlockDefinitions tests passed");
    }
}
