package main

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"net"
	"os"
	"os/signal"
	"path/filepath"
	"reflect"
	"sort"
	"strconv"
	"strings"
	"syscall"
	"time"
	"unicode"

	"github.com/df-mc/go-nethernet"
	"github.com/df-mc/go-nethernet/endpoint"
	"github.com/google/uuid"
	"github.com/pion/ice/v5"
	"github.com/pion/webrtc/v5"
	"github.com/sandertv/gophertunnel/minecraft"
	"github.com/sandertv/gophertunnel/minecraft/nbt"
	"github.com/sandertv/gophertunnel/minecraft/protocol"
	"github.com/sandertv/gophertunnel/minecraft/protocol/login"
	"github.com/sandertv/gophertunnel/minecraft/protocol/packet"
)

// contentPackets are the packets saved as JSON in json/packets/. They describe game content rather than
// the world or the player. BDS sends them while the client joins.
var contentPackets = map[string]bool{
	"AvailableCommands":      true,
	"BiomeDefinitionList":    true,
	"CameraAimAssistPresets": true,
	"CameraPresets":          true,
	"CraftingData":           true,
	"CreativeContent":        true,
	"DimensionData":          true,
	"ItemComponent":          true,
	"JigsawStructureData":    true,
	"TrimData":               true,
	"UnlockedRecipes":        true,
	"VoxelShapes":            true,
}

// toolName marks summary.json, so that a later fetch only replaces folders this tool wrote.
const toolName = "Customies-lotl tools/fetch-data"

type fetchOptions struct {
	address, transport, label, out string
	auth                           bool
	tokenPath                      string
	namespaces                     map[string]bool
	formats                        []string
	encoding                       string
	wait, timeout                  time.Duration
	bdsVersion                     string
}

func cmdFetch(args []string) error {
	flags := newFlags("fetch", "fetch [--address HOST:PORT] [--namespace minecraft] [flags]")
	address := flags.String("address", "", "fetch from this running server (BDS, Axolotl, PocketMine...) instead of starting the installed BDS")
	transport := flags.String("transport", "", "raknet or nethernet (default: the installed server's setting; raknet with --address)")
	useAuth := flags.Bool("auth", false, "sign in with a Microsoft account; needed for NetherNet and online-mode servers")
	tokenPath := flags.String("token", defaultPath("token.tok"), "file that keeps the Microsoft sign-in (private: do not share or commit it)")
	dir := flags.String("dir", defaultPath("bds"), "folder setup installed servers into")
	version := flags.String("version", "", "installed BDS version to start (default: the last one set up)")
	out := flags.String("out", defaultPath("data"), "folder that holds snapshots")
	label := flags.String("label", "", "snapshot folder name (default: bds-VERSION, or the address)")
	namespaces := flags.String("namespace", "", "write per-item/block/entity files only for these namespaces, e.g. minecraft or nk,customies (the index files list everything)")
	formats := flags.String("formats", "json,nbt,snbt", "formats to write: json, nbt, snbt")
	encoding := flags.String("encoding", "little", "encoding of .nbt files: "+encodingNames())
	wait := flags.Duration("wait", 3*time.Second, "how long to keep reading packets after spawning")
	timeout := flags.Duration("timeout", time.Minute, "time allowed to connect and spawn")
	startTimeout := flags.Duration("start-timeout", 3*time.Minute, "time allowed for BDS to start")
	verbose := flags.Bool("verbose", false, "print the BDS console")
	positional, err := parseArgs(flags, args)
	if err != nil {
		return err
	}
	if len(positional) > 0 {
		return usageErrorf("unexpected argument %q", positional[0])
	}

	opts := fetchOptions{address: *address, transport: *transport, label: *label, out: *out, auth: *useAuth,
		tokenPath: *tokenPath, encoding: *encoding, wait: *wait, timeout: *timeout}
	if _, err := lookupEncoding(opts.encoding); err != nil {
		return err
	}
	for _, f := range strings.Split(*formats, ",") {
		f = strings.TrimSpace(strings.ToLower(f))
		if f != formatJSON && f != formatNBT && f != formatSNBT {
			return usageErrorf("unknown format %q in --formats: use json, nbt and snbt", f)
		}
		opts.formats = append(opts.formats, f)
	}
	if *namespaces != "" {
		opts.namespaces = map[string]bool{}
		for _, ns := range strings.Split(*namespaces, ",") {
			opts.namespaces[strings.TrimSuffix(strings.TrimSpace(ns), ":")] = true
		}
	}

	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()

	if opts.address == "" {
		serverDir, ver, err := serverFor(*dir, *version)
		if err != nil {
			return err
		}
		props, err := readProperties(filepath.Join(serverDir, "server.properties"))
		if err != nil {
			return err
		}
		if opts.transport == "" {
			if opts.transport = props["transport"]; opts.transport == "" {
				opts.transport = "nethernet" // BDS's default since 1.26.60, and its only transport from 1.26.70
			}
			if opts.transport == "raknet" && !hasRakNet(ver) {
				// An install set up by an earlier version of this tool, which still wrote transport=raknet.
				opts.transport = "nethernet"
			}
		} else if opts.transport == "raknet" && !hasRakNet(ver) {
			return usageErrorf("BDS %s has no RakNet: from %s it accepts only NetherNet. Leave out --transport", ver, netherNetOnlyFrom)
		}
		if err := checkTransport(opts); err != nil {
			return err
		}
		port := props["server-port"]
		if port == "" {
			port = "19132"
		}
		opts.address = net.JoinHostPort("127.0.0.1", port)
		opts.bdsVersion = ver
		if opts.label == "" {
			opts.label = "bds-" + ver
		}
		if _, err := checkSnapshotDir(filepath.Join(opts.out, opts.label)); err != nil {
			return err
		}
		if opts.transport == "nethernet" {
			if err := waitPortFree(ctx, port, *startTimeout); err != nil {
				return err
			}
		}
		fmt.Printf("Starting BDS %s from %s\n", ver, serverDir)
		srv, err := startServer(serverDir, *verbose)
		if err != nil {
			return err
		}
		defer srv.stop()
		if err := srv.waitStarted(ctx, *startTimeout); err != nil {
			return err
		}
		if opts.transport == "nethernet" {
			// BDS can report "Server started." before its NetherNet signaling endpoint accepts connections.
			if err := srv.waitListening(ctx, opts.address, *startTimeout); err != nil {
				return err
			}
		}
	} else {
		if opts.transport == "" {
			opts.transport = "raknet"
		}
		if err := checkTransport(opts); err != nil {
			return err
		}
		if opts.label == "" {
			opts.label = safeName(strings.TrimPrefix(strings.TrimPrefix(opts.address, "http://"), "https://"))
		}
		if _, err := checkSnapshotDir(filepath.Join(opts.out, opts.label)); err != nil {
			return err
		}
	}
	return fetch(ctx, opts)
}

func checkTransport(opts fetchOptions) error {
	switch opts.transport {
	case "raknet":
		return nil
	case "nethernet":
		return nil
	}
	return usageErrorf("--transport must be nethernet or raknet, not %q", opts.transport)
}

// captured is what the server sent.
type captured struct {
	game        minecraft.GameData
	entities    map[string]any
	properties  []map[string]any
	packets     map[string]packet.Packet
	packetOrder []string
}

func fetch(ctx context.Context, opts fetchOptions) error {
	dialer := minecraft.Dialer{
		DownloadResourcePack: func(uuid.UUID, string, int, int) bool { return false },
	}
	if opts.auth {
		src, save, err := microsoftTokenSource(ctx, opts.tokenPath)
		if err != nil {
			return err
		}
		defer save()
		dialer.TokenSource = src
	} else {
		dialer.IdentityData = login.IdentityData{DisplayName: "FetchData"}
	}

	dialCtx, cancel := context.WithTimeout(ctx, opts.timeout)
	defer cancel()
	fmt.Printf("Connecting to %s over %s (protocol %d, Minecraft %s)\n", opts.address, opts.transport, protocol.CurrentProtocol, protocol.CurrentVersion)
	var conn *minecraft.Conn
	var err error
	if opts.transport == "nethernet" {
		addr := opts.address
		if !strings.Contains(addr, "://") {
			addr = "http://" + addr
		}
		conn, err = dialer.DialContextNetwork(dialCtx, netherNet(), addr)
	} else {
		conn, err = dialer.DialContext(dialCtx, "raknet", opts.address)
	}
	if err != nil {
		return explainDialError(err, opts)
	}
	defer conn.Close()
	if err := conn.DoSpawnContext(dialCtx); err != nil {
		return fmt.Errorf("spawn: %w", err)
	}
	fmt.Println("Logged in and spawned; reading the data")

	c := captured{game: conn.GameData(), packets: map[string]packet.Packet{}}
	deadline := time.Now().Add(opts.wait)
	for {
		_ = conn.SetReadDeadline(deadline)
		pk, err := conn.ReadPacket()
		if err != nil {
			if time.Now().Before(deadline) && ctx.Err() == nil {
				fmt.Fprintf(os.Stderr, "The connection ended early (%v); saving what was received\n", err)
			}
			break
		}
		switch p := pk.(type) {
		case *packet.AvailableActorIdentifiers:
			var m any
			if err := nbt.UnmarshalEncoding(p.SerialisedEntityIdentifiers, &m, nbt.NetworkLittleEndian); err != nil {
				return fmt.Errorf("entity identifiers: %w", err)
			}
			c.entities, _ = m.(map[string]any)
		case *packet.SyncActorProperty:
			c.properties = append(c.properties, p.PropertyData)
		default:
			name := reflect.TypeOf(pk).Elem().Name()
			if !contentPackets[name] {
				continue
			}
			key := snakeCase(name)
			for i := 2; c.packets[key] != nil; i++ {
				key = snakeCase(name) + "_" + strconv.Itoa(i)
			}
			c.packets[key] = pk
			c.packetOrder = append(c.packetOrder, key)
		}
	}
	_ = conn.Close()
	c.moveLoginPackets()
	c.dropRunValues()
	return writeSnapshot(c, opts)
}

// moveLoginPackets saves content packets that gophertunnel reads itself during login, and keeps only in
// GameData, as packet files like the rest. Since gophertunnel v1.64.0 (protocol 2259) that is VoxelShapes,
// which BDS sends before StartGame; earlier versions passed it on and the tool saved it as a packet.
func (c *captured) moveLoginPackets() {
	shapes := c.game.VoxelShapes
	if c.packets["voxel_shapes"] == nil && (len(shapes.Shapes) > 0 || len(shapes.NameMap) > 0) {
		c.packets["voxel_shapes"] = &packet.VoxelShapes{Shapes: shapes.Shapes, NameMap: shapes.NameMap, CustomShapeCount: shapes.CustomShapeCount}
		c.packetOrder = append([]string{"voxel_shapes"}, c.packetOrder...)
	}
	c.game.VoxelShapes = protocol.VoxelShapes{}
}

// dropRunValues clears values that change on every join and say nothing about the game's content, so two
// fetches from the same server write the same files, apart from fetched_at in summary.json. They are the
// player's unique ID, the world's age (Time and DayCycleLockTime, which grow while the world in bds/ is
// played) and the recipes' UUIDs, which BDS draws at random on each start and the protocol no longer reads.
func (c *captured) dropRunValues() {
	c.game.EntityUniqueID, c.game.Time, c.game.DayCycleLockTime = 0, 0, 0
	if pk, ok := c.packets["crafting_data"].(*packet.CraftingData); ok {
		zeroUUIDs(reflect.ValueOf(pk).Elem())
	}
}

var uuidType = reflect.TypeOf(uuid.UUID{})

// zeroUUIDs sets every uuid.UUID in v, a struct or a slice of them, to the nil UUID.
func zeroUUIDs(v reflect.Value) {
	switch {
	case v.Type() == uuidType:
		if v.CanSet() {
			v.Set(reflect.Zero(uuidType))
		}
	case v.Kind() == reflect.Struct:
		for i := 0; i < v.NumField(); i++ {
			if v.Type().Field(i).IsExported() {
				zeroUUIDs(v.Field(i))
			}
		}
	case v.Kind() == reflect.Slice:
		for i := 0; i < v.Len(); i++ {
			zeroUUIDs(v.Index(i))
		}
	}
}

// waitPortFree waits until BDS can listen on the TCP port. BDS 1.26.70 binds its NetherNet signaling port
// without SO_REUSEADDR and, when the port is still in TIME_WAIT from the last server, starts without it and
// never accepts a connection. TIME_WAIT lasts up to a minute or two.
func waitPortFree(ctx context.Context, port string, timeout time.Duration) error {
	if portBindable(port) {
		return nil
	}
	fmt.Printf("Waiting for port %s: the last server's connections are still closing\n", port)
	deadline := time.Now().Add(timeout)
	for !portBindable(port) {
		if time.Now().After(deadline) {
			return fmt.Errorf("port %s stayed busy for %s. Stop the program that uses it, or set up BDS on another --port", port, timeout)
		}
		select {
		case <-ctx.Done():
			return ctx.Err()
		case <-time.After(time.Second):
		}
	}
	return nil
}

// netherNet is the NetherNet network fetch dials through.
func netherNet() minecraft.NetherNet {
	n := minecraft.NetherNet{Signaling: endpoint.NewClient()}
	// A server in offline mode (online-mode=false, as setup configures BDS) answers without an identity.
	// The tool only reads what the server sends, so it accepts that.
	n.Dialer.AllowIdentitylessServer = true
	// Multicast DNS only hides local addresses from other peers; it is not needed here and logs an error on
	// machines without IPv6. The settings start from NetherNet's own, which keep vanilla's SCTP receive window.
	settings := nethernet.NewSettingEngine()
	settings.SetICEMulticastDNSMode(ice.MulticastDNSModeDisabled)
	n.Dialer.API = webrtc.NewAPI(webrtc.WithSettingEngine(settings))
	return n
}

func explainDialError(err error, opts fetchOptions) error {
	msg := err.Error()
	switch {
	case strings.Contains(msg, "error code: 37"):
		return fmt.Errorf("%w\nThe server refused the client's identity. Check online-mode=false in its server.properties, or sign in with --auth", err)
	case strings.Contains(msg, "outdated") || strings.Contains(msg, "Outdated"):
		return fmt.Errorf("%w\nThe server and this tool speak different protocols. This tool speaks %d (Minecraft %s): "+
			"set up a matching BDS (%s) or update gophertunnel in go.mod", err, protocol.CurrentProtocol, protocol.CurrentVersion, defaultBDSVersion)
	case strings.Contains(msg, "connection refused") || strings.Contains(msg, "i/o timeout") || errors.Is(err, context.DeadlineExceeded):
		return fmt.Errorf("%w\nNothing answered at %s over %s. Check the address, the port and the server's transport setting", err, opts.address, opts.transport)
	}
	return err
}

// snapshot writes one fetch into <out>/<label>/.
type snapshot struct {
	dir     string
	formats []string
	enc     nbt.Encoding
	used    map[string]bool
	files   int
}

// put writes an NBT value as <dir>/<format>/<rel>.<ext> in every format and returns the path used.
func (s *snapshot) put(rel string, v any, header []string) (string, error) {
	base := rel
	for i := 2; s.used[strings.ToLower(rel)]; i++ {
		rel = fmt.Sprintf("%s~%d", base, i) // names that differ only in case share a file on Windows
	}
	s.used[strings.ToLower(rel)] = true
	for _, f := range s.formats {
		data, err := renderValue(v, f, s.enc, header)
		if err != nil {
			return "", fmt.Errorf("%s: %w", rel, err)
		}
		if err := writeFile(filepath.Join(s.dir, f, filepath.FromSlash(rel)+extensionOf(f)), data); err != nil {
			return "", err
		}
		s.files++
	}
	return rel, nil
}

func (s *snapshot) writeJSON(rel string, data []byte) error {
	s.files++
	return writeFile(filepath.Join(s.dir, filepath.FromSlash(rel)), data)
}

func (s *snapshot) has(format string) bool {
	for _, f := range s.formats {
		if f == format {
			return true
		}
	}
	return false
}

// checkSnapshotDir reports whether dir holds a previous snapshot. It refuses a folder that is neither empty
// nor a snapshot this tool wrote, so that no one's files are replaced.
func checkSnapshotDir(dir string) (bool, error) {
	entries, err := os.ReadDir(dir)
	if errors.Is(err, os.ErrNotExist) || err == nil && len(entries) == 0 {
		return false, nil
	}
	if err != nil {
		return false, err
	}
	var previous struct {
		Tool string `json:"tool"`
	}
	data, err := os.ReadFile(filepath.Join(dir, "summary.json"))
	if err != nil || json.Unmarshal(data, &previous) != nil || previous.Tool != toolName {
		return false, fmt.Errorf("%s exists and is not a snapshot from this tool: choose another --out or --label", dir)
	}
	return true, nil
}

// prepareSnapshotDir deletes a previous snapshot of the same name.
func prepareSnapshotDir(dir string) error {
	previous, err := checkSnapshotDir(dir)
	if err != nil || !previous {
		return err
	}
	fmt.Printf("Replacing the previous snapshot in %s\n", dir)
	return os.RemoveAll(dir)
}

type itemIndex struct {
	Name           string `json:"name"`
	RuntimeID      int16  `json:"runtime_id"`
	Version        int32  `json:"version"`
	ComponentBased bool   `json:"component_based"`
	File           string `json:"file,omitempty"`
}

type nameIndex struct {
	Name string `json:"name"`
	File string `json:"file,omitempty"`
}

func writeSnapshot(c captured, opts fetchOptions) error {
	enc, _ := lookupEncoding(opts.encoding)
	s := &snapshot{dir: filepath.Join(opts.out, opts.label), formats: opts.formats, enc: enc, used: map[string]bool{}}
	if err := prepareSnapshotDir(s.dir); err != nil {
		return err
	}
	source := opts.address
	if opts.bdsVersion != "" {
		source = "BDS " + opts.bdsVersion
	}
	wanted := func(name string) bool {
		ns, _, found := strings.Cut(name, ":")
		if !found {
			ns = ""
		}
		return opts.namespaces == nil || opts.namespaces[ns]
	}
	perNamespace := map[string]map[string]int{}
	count := func(name, kind string) {
		ns, _, found := strings.Cut(name, ":")
		if !found {
			ns = "(none)"
		}
		if perNamespace[ns] == nil {
			perNamespace[ns] = map[string]int{}
		}
		perNamespace[ns][kind]++
	}

	// Items: every item is in items.json; items with component data also get their own files.
	items := make([]itemIndex, 0, len(c.game.Items))
	sortedItems := append([]protocol.ItemEntry(nil), c.game.Items...)
	sort.Slice(sortedItems, func(i, j int) bool { return sortedItems[i].Name < sortedItems[j].Name })
	withData := 0
	for _, it := range sortedItems {
		entry := itemIndex{Name: it.Name, RuntimeID: it.RuntimeID, Version: it.Version, ComponentBased: it.ComponentBased}
		count(it.Name, "items")
		if len(it.Data) > 0 {
			withData++
			if wanted(it.Name) {
				header := []string{fmt.Sprintf("item %s · runtime ID %d · version %d · component-based %v · from %s",
					it.Name, it.RuntimeID, it.Version, it.ComponentBased, source)}
				rel, err := s.put("items/"+namePath(it.Name), it.Data, header)
				if err != nil {
					return err
				}
				entry.File = rel
			}
		}
		items = append(items, entry)
	}

	// Blocks: the definitions of data-driven blocks, vanilla and custom.
	blocks := make([]nameIndex, 0, len(c.game.CustomBlocks))
	sortedBlocks := append([]protocol.BlockEntry(nil), c.game.CustomBlocks...)
	sort.Slice(sortedBlocks, func(i, j int) bool { return sortedBlocks[i].Name < sortedBlocks[j].Name })
	for _, b := range sortedBlocks {
		entry := nameIndex{Name: b.Name}
		count(b.Name, "blocks")
		if wanted(b.Name) {
			rel, err := s.put("blocks/"+namePath(b.Name), b.Properties, []string{fmt.Sprintf("block %s · from %s", b.Name, source)})
			if err != nil {
				return err
			}
			entry.File = rel
		}
		blocks = append(blocks, entry)
	}

	// Entities: the identifier list and each entity type's properties.
	entityCount := 0
	if c.entities != nil {
		if list, ok := c.entities["idlist"].([]any); ok {
			entityCount = len(list)
		}
		if _, err := s.put("entities/identifiers", c.entities, []string{fmt.Sprintf("entity identifiers (%d) · from %s", entityCount, source)}); err != nil {
			return err
		}
	}
	var propertyFiles []nameIndex
	for _, p := range c.properties {
		name, _ := p["type"].(string)
		entry := nameIndex{Name: name}
		if wanted(name) {
			rel, err := s.put("entities/properties/"+namePath(name), p, []string{fmt.Sprintf("entity properties of %s · from %s", name, source)})
			if err != nil {
				return err
			}
			entry.File = rel
		}
		propertyFiles = append(propertyFiles, entry)
	}

	// Other content packets, as JSON.
	if s.has(formatJSON) {
		for _, key := range c.packetOrder {
			data, err := marshalJSON(c.packets[key])
			if err != nil {
				return fmt.Errorf("%s: %w", key, err)
			}
			if err := s.writeJSON("json/packets/"+key+".json", data); err != nil {
				return err
			}
		}
	}

	game := c.game
	game.Items, game.CustomBlocks = nil, nil
	startGame, err := marshalStartGame(game)
	if err != nil {
		return fmt.Errorf("start game: %w", err)
	}
	if err := s.writeJSON("start_game.json", startGame); err != nil {
		return err
	}
	for name, v := range map[string]any{"items.json": items, "blocks.json": blocks, "entity_properties.json": propertyFiles} {
		if err := s.writeJSON(name, indexJSON(v)); err != nil {
			return err
		}
	}

	namespaceFilter := []string{}
	for ns := range opts.namespaces {
		namespaceFilter = append(namespaceFilter, ns)
	}
	sort.Strings(namespaceFilter)
	summary := map[string]any{
		"tool":                         toolName,
		"fetched_at":                   time.Now().UTC().Format(time.RFC3339),
		"source":                       source,
		"address":                      opts.address,
		"transport":                    opts.transport,
		"signed_in":                    opts.auth,
		"bds_version":                  opts.bdsVersion,
		"protocol":                     protocol.CurrentProtocol,
		"protocol_version":             protocol.CurrentVersion,
		"base_game_version":            c.game.BaseGameVersion,
		"block_network_ids_are_hashes": c.game.UseBlockNetworkIDHashes,
		"experiments":                  c.game.Experiments,
		"formats":                      opts.formats,
		"nbt_encoding":                 opts.encoding,
		"namespace_filter":             namespaceFilter,
		"namespaces":                   perNamespace,
		"packets":                      c.packetOrder,
		"counts": map[string]int{
			"items":             len(c.game.Items),
			"items_with_data":   withData,
			"blocks":            len(c.game.CustomBlocks),
			"entities":          entityCount,
			"entity_properties": len(c.properties),
			"packets":           len(c.packetOrder),
		},
	}
	s.files++
	if err := writeFile(filepath.Join(s.dir, "summary.json"), indexJSON(summary)); err != nil {
		return err
	}
	fmt.Printf("Saved %d items (%d with component data), %d blocks, %d entities, %d entity property sets and %d packets\n",
		len(c.game.Items), withData, len(c.game.CustomBlocks), entityCount, len(c.properties), len(c.packetOrder))
	fmt.Printf("%d files in %s\n", s.files, s.dir)
	return nil
}

// startGameSkip lists GameData fields left out of start_game.json because they have their own file.
var startGameSkip = map[string]bool{"VoxelShapes": true}

// marshalStartGame writes GameData like marshalJSON, without the fields in startGameSkip.
func marshalStartGame(game minecraft.GameData) ([]byte, error) {
	var b bytes.Buffer
	v := reflect.ValueOf(game)
	b.WriteByte('{')
	n := 0
	for i := 0; i < v.NumField(); i++ {
		f := v.Type().Field(i)
		if !f.IsExported() || startGameSkip[f.Name] {
			continue
		}
		if n > 0 {
			b.WriteByte(',')
		}
		n++
		jsonIndent(&b, 1)
		writeJSONString(&b, f.Name)
		b.WriteString(": ")
		if err := writeJSON(&b, v.Field(i), 1); err != nil {
			return nil, fmt.Errorf("%s: %w", f.Name, err)
		}
	}
	jsonIndent(&b, 0)
	b.WriteString("}\n")
	return b.Bytes(), nil
}

// indexJSON writes index files with encoding/json field names, without HTML escaping.
func indexJSON(v any) []byte {
	var b bytes.Buffer
	enc := json.NewEncoder(&b)
	enc.SetEscapeHTML(false)
	enc.SetIndent("", "  ")
	_ = enc.Encode(v)
	return b.Bytes()
}

// namePath turns minecraft:apple into minecraft/apple, with characters Windows forbids in file names replaced.
func namePath(name string) string {
	ns, rest, found := strings.Cut(name, ":")
	if !found {
		return safeName(name)
	}
	return safeName(ns) + "/" + safeName(rest)
}

var reservedNames = map[string]bool{"con": true, "prn": true, "aux": true, "nul": true,
	"com1": true, "com2": true, "com3": true, "com4": true, "com5": true, "com6": true, "com7": true, "com8": true, "com9": true,
	"lpt1": true, "lpt2": true, "lpt3": true, "lpt4": true, "lpt5": true, "lpt6": true, "lpt7": true, "lpt8": true, "lpt9": true}

func safeName(s string) string {
	s = strings.Map(func(r rune) rune {
		if r < 0x20 || strings.ContainsRune(`<>:"/\|?*`, r) {
			return '_'
		}
		return r
	}, s)
	s = strings.TrimRight(s, ". ")
	if s == "" {
		s = "_"
	}
	if reservedNames[strings.ToLower(strings.SplitN(s, ".", 2)[0])] {
		s = "_" + s
	}
	return s
}

// snakeCase turns BiomeDefinitionList into biome_definition_list.
func snakeCase(s string) string {
	var b strings.Builder
	runes := []rune(s)
	for i, r := range runes {
		if unicode.IsUpper(r) {
			if i > 0 && (unicode.IsLower(runes[i-1]) || i+1 < len(runes) && unicode.IsLower(runes[i+1])) {
				b.WriteByte('_')
			}
			r = unicode.ToLower(r)
		}
		b.WriteRune(r)
	}
	return b.String()
}
