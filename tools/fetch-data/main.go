package main

import (
    "context"
    "encoding/json"
    "fmt"
    "os"
    "os/signal"
    "path/filepath"
    "sort"
    "strconv"
    "strings"
    "syscall"
    "time"

    "github.com/df-mc/go-nethernet/endpoint"
    "github.com/google/uuid"
    "github.com/sandertv/gophertunnel/minecraft"
    "github.com/sandertv/gophertunnel/minecraft/auth"
    "github.com/sandertv/gophertunnel/minecraft/nbt"
    "golang.org/x/oauth2"
)

func main() {
	dialer := minecraft.Dialer{
		TokenSource: tokenSource(),
		DownloadResourcePack: func(id uuid.UUID, version string, current, total int) bool {
			return false
		},
	}

	netherNetClient := endpoint.NewClient()

	ctx, cancel := context.WithTimeout(context.Background(), 10*time.Second)
	defer cancel()

	conn, err := dialer.DialContextNetwork(
		ctx,
		minecraft.NetherNet{Signaling: netherNetClient},
		"http://127.0.0.1:19132",
	)

	if err != nil {
		fmt.Println("❌ Connection failed:", err)
		panic(err)
	}
	// fmt.Println("Connecting to server: 127.0.0.1:19132")
	// conn, err := dialer.DialTimeout("raknet", "127.0.0.1:19132", 10*time.Second)
	// if err != nil {
	// 	fmt.Println("❌ Connection failed:", err)
	// 	panic(err)
	// }

	defer conn.Close()

	if err := conn.DoSpawn(); err != nil {
		fmt.Println("❌ Failed to spawn")
		panic(err)
	}
	fmt.Println("✅ Connected to Server!")

	saveComponents(conn.GameData())

	for _, item := range conn.GameData().Items {
		//if strings.HasPrefix(item.Name, "minecraft:") {
			//itemName := strings.TrimPrefix(item.Name, "minecraft:")
			// dirName := filepath.Join("Data_Items", "vanilla_items")
			// if err := os.MkdirAll(dirName, os.ModePerm); err != nil {
				// panic(err)
			// }
			// fileName := filepath.Join(dirName, itemName+"_data.json")
			// if err = saveAsJson(item.Data, fileName); err != nil {
				// panic(err)
			// }
			// dirNameNBT := filepath.Join("Data_Items", "vanilla_items_nbt")
			// dirNameSNBT := filepath.Join("Data_Items", "vanilla_items_snbt")
			// nbtFile  := filepath.Join(dirNameNBT, itemName+".nbt")
			// snbtFile := filepath.Join(dirNameSNBT, itemName+".snbt")
			// if err := saveAsNBT(item.Data, nbtFile); err != nil {
				// panic(err)
			// }
			// if err := saveAsSNBT(item.Data, snbtFile); err != nil {
				// panic(err)
			// }
		//}
		if strings.HasPrefix(item.Name, "nk:") {
			itemName := strings.TrimPrefix(item.Name, "nk:")
			dirName := filepath.Join("Data_Items", "custom_items")
			if err := os.MkdirAll(dirName, os.ModePerm); err != nil {
				panic(err)
			}
			fileName := filepath.Join(dirName, itemName+"_data.json")
			if err = saveAsJson(item.Data, fileName); err != nil {
				panic(err)
			}
			dirNameNBT := filepath.Join("Data_Items", "custom_items_nbt")
			dirNameSNBT := filepath.Join("Data_Items", "custom_items_snbt")
			nbtFile  := filepath.Join(dirNameNBT, itemName+".nbt")
			snbtFile := filepath.Join(dirNameSNBT, itemName+".snbt")
			if err := saveAsNBT(item.Data, nbtFile); err != nil {
				panic(err)
			}
			if err := saveAsSNBT(item.Data, snbtFile); err != nil {
				panic(err)
			}
		}
	}

	for _, item := range conn.GameData().CustomBlocks {
		if strings.HasPrefix(item.Name, "minecraft:") {
			itemName := strings.TrimPrefix(item.Name, "minecraft:")
			dirName := filepath.Join("Data_Blocks", "vanilla_blocks")
			if err := os.MkdirAll(dirName, os.ModePerm); err != nil {
				panic(err)
			}
			fileName := filepath.Join(dirName, itemName+"_data.json")
			if err = saveAsJson(item.Properties, fileName); err != nil {
				panic(err)
			}
			dirNameNBT := filepath.Join("Data_Blocks", "vanilla_blocks_nbt")
			dirNameSNBT := filepath.Join("Data_Blocks", "vanilla_blocks_snbt")
			nbtFile  := filepath.Join(dirNameNBT, itemName+".nbt")
			snbtFile := filepath.Join(dirNameSNBT, itemName+".snbt")
			if err := saveAsNBT(item.Properties, nbtFile); err != nil {
				panic(err)
			}
			if err := saveAsSNBT(item.Properties, snbtFile); err != nil {
				panic(err)
			}
		}
		if strings.HasPrefix(item.Name, "nk:") {
			itemName := strings.TrimPrefix(item.Name, "nk:")
			dirName := filepath.Join("Data_Blocks", "custom_blocks")
			if err := os.MkdirAll(dirName, os.ModePerm); err != nil {
				panic(err)
			}
			fileName := filepath.Join(dirName, itemName+"_data.json")
			if err = saveAsJson(item.Properties, fileName); err != nil {
				panic(err)
			}
			dirNameNBT := filepath.Join("Data_Blocks", "custom_blocks_nbt")
			dirNameSNBT := filepath.Join("Data_Blocks", "custom_blocks_snbt")
			nbtFile  := filepath.Join(dirNameNBT, itemName+".nbt")
			snbtFile := filepath.Join(dirNameSNBT, itemName+".snbt")
			if err := saveAsNBT(item.Properties, nbtFile); err != nil {
				panic(err)
			}
			if err := saveAsSNBT(item.Properties, snbtFile); err != nil {
				panic(err)
			}
		}
	}
}

func nbtTypeName(v any) string {
	switch v.(type) {
	case map[string]any:
		return "Compound"
	case []any:
		return "List"
	case []byte:
		return "ByteArray"
	case []int32:
		return "IntArray"
	case []int64:
		return "LongArray"
	case string:
		return "String"
	case bool, int8, uint8:
		return "Byte"
	case int16, uint16:
		return "Short"
	case int32, uint32:
		return "Int"
	case int, int64, uint, uint64:
		return "Long"
	case float32:
		return "Float"
	case float64:
		return "Double"
	default:
		return "Unknown"
	}
}

func toSNBT(v any, indent int) string {
	pad := strings.Repeat("  ", indent)

	switch val := v.(type) {
	// ---------- Byte Array ----------
	case []byte:
		if len(val) == 0 {
			return "[B;] // ByteArray"
		}
		var b strings.Builder
		b.WriteString("[B; ")
		for i, v := range val {
			if i > 0 {
				b.WriteString(", ")
			}
			b.WriteString(fmt.Sprintf("%db", v))
		}
		b.WriteString("] // ByteArray")
		return b.String()

	// ---------- Int Array ----------
	case []int32:
		if len(val) == 0 {
			return "[I;] // IntArray"
		}
		var b strings.Builder
		b.WriteString("[I; ")
		for i, v := range val {
			if i > 0 {
				b.WriteString(", ")
			}
			b.WriteString(fmt.Sprintf("%d", v))
		}
		b.WriteString("] // IntArray")
		return b.String()

	// ---------- Long Array ----------
	case []int64:
		if len(val) == 0 {
			return "[L;] // LongArray"
		}
		var b strings.Builder
		b.WriteString("[L; ")
		for i, v := range val {
			if i > 0 {
				b.WriteString(", ")
			}
			b.WriteString(fmt.Sprintf("%dL", v))
		}
		b.WriteString("] // LongArray")
		return b.String()

	case []int16:
		if len(val) == 0 {
			return "[S;] // ShortArray"
		}
		var b strings.Builder
		b.WriteString("[S; ")
		for i, v := range val {
			if i > 0 {
				b.WriteString(", ")
			}
			b.WriteString(fmt.Sprintf("%ds", v))
		}
		b.WriteString("] // ShortArray")
		return b.String()

	// ---------- Float Array ----------
	case []float32:
		if len(val) == 0 {
			return "[F;] // FloatArray"
		}
		var b strings.Builder
		b.WriteString("[F; ")
		for i, v := range val {
			if i > 0 {
				b.WriteString(", ")
			}
			b.WriteString(fmt.Sprintf("%ff", v))
		}
		b.WriteString("] // FloatArray")
		return b.String()

	// ---------- Double Array ----------
	case []float64:
		if len(val) == 0 {
			return "[D;] // DoubleArray"
		}
		var b strings.Builder
		b.WriteString("[D; ")
		for i, v := range val {
			if i > 0 {
				b.WriteString(", ")
			}
			b.WriteString(fmt.Sprintf("%fd", v))
		}
		b.WriteString("] // DoubleArray")
		return b.String()

	// ---------- Compound ----------
	case map[string]any:
		if len(val) == 0 {
			return "{} // Compound"
		}
		var b strings.Builder
		b.WriteString("{ // Compound\n")

		keys := make([]string, 0, len(val))
		for k := range val {
			keys = append(keys, k)
		}
		sort.Strings(keys)

		for _, k := range keys {
			b.WriteString(pad)
			b.WriteString("  ")
			b.WriteString(k)
			b.WriteString(": ")
			b.WriteString(toSNBT(val[k], indent+1))
			b.WriteString(",\n")
		}
		b.WriteString(pad)
		b.WriteString("}")
		return b.String()

	// ---------- List ----------
	case []any:
		if len(val) == 0 {
			return "[] // List"
		}

		// Try to infer list element type
		elemType := "Unknown"
		if len(val) > 0 {
			elemType = nbtTypeName(val[0])
		}

		var b strings.Builder
		b.WriteString("[ // List<")
		b.WriteString(elemType)
		b.WriteString(">\n")
		for _, elem := range val {
			b.WriteString(pad)
			b.WriteString("  ")
			b.WriteString(toSNBT(elem, indent+1))
			b.WriteString(",\n")
		}
		b.WriteString(pad)
		b.WriteString("]")
		return b.String()

	// ---------- String ----------
	case string:
		return strconv.Quote(val) + " // String"

	// ---------- Boolean (Byte) ----------
	case bool:
		if val {
			return "1b // Byte"
		}
		return "0b // Byte"

	// ---------- Float ----------
	case float32:
		return fmt.Sprintf("%ff // Float", val)

	case float64:
		return fmt.Sprintf("%ff // Double", val)

	// ---------- Signed Integers ----------
	case int8:
		return fmt.Sprintf("%db // Byte", val)

	case int16:
		return fmt.Sprintf("%ds // Short", val)

	case int32:
		return fmt.Sprintf("%d // Int", val)

	case int, int64:
		return fmt.Sprintf("%dL // Long", val)

	// ---------- Unsigned (mapped to Int/Long) ----------
	case uint8:
		return fmt.Sprintf("%db // Byte", val)

	case uint16:
		return fmt.Sprintf("%ds // Short", val)

	case uint32:
		return fmt.Sprintf("%d // Int", val)

	case uint, uint64:
		return fmt.Sprintf("%dL // Long", val)

	default:
		return strconv.Quote(fmt.Sprintf("<unsupported %T>", val))
	}
}

func saveAsSNBT(v any, fileName string) error {
    dir := filepath.Dir(fileName)
	if err := os.MkdirAll(dir, os.ModePerm); err != nil {
		return err
	}

	snbt := toSNBT(v, 0)
	return os.WriteFile(fileName, []byte(snbt), 0666)
}

func saveAsNBT(v any, fileName string) error {
	dir := filepath.Dir(fileName)
	if err := os.MkdirAll(dir, os.ModePerm); err != nil {
		return err
	}

	f, err := os.Create(fileName)
	if err != nil {
		return err
	}
	defer f.Close()

	enc := nbt.NewEncoder(f)
	return enc.Encode(v)
}

func saveComponents(gameData minecraft.GameData) {
	if err := saveAsJson(gameData.CustomBlocks, filepath.Join("Extracted_Data", "blocks_data.json")); err != nil {
		fmt.Println("❌ Failed to save blocks data:", err)
	} else {
		fmt.Println("✅ Saved Blocks Data")
	}
	if err := saveAsJson(gameData.Items, filepath.Join("Extracted_Data", "items_data.json")); err != nil {
		fmt.Println("❌ Failed to save items data:", err)
	} else {
		fmt.Println("✅ Saved Item Data")
	}
}

func saveAsJson(v any, fileName string) error {
	rawJson, err := json.MarshalIndent(v, "", "  ")
	if err != nil {
		return err
	}
	dir := filepath.Dir(fileName)
	if err := os.MkdirAll(dir, os.ModePerm); err != nil {
		return err
	}
	return os.WriteFile(fileName, rawJson, 0666)
}

func tokenSource() oauth2.TokenSource {
	check := func(err error) {
		if err != nil {
			panic(err)
		}
	}
	token := new(oauth2.Token)
	tokenData, err := os.ReadFile("token.tok")
	if err == nil {
		_ = json.Unmarshal(tokenData, token)
	} else {
		token, err = auth.RequestLiveToken()
		check(err)
	}
	src := auth.RefreshTokenSource(token)
	_, err = src.Token()
	if err != nil {
		token, err = auth.RequestLiveToken()
		check(err)
		src = auth.RefreshTokenSource(token)
	}
	go func() {
		c := make(chan os.Signal, 3)
		signal.Notify(c, syscall.SIGTERM, syscall.SIGINT)
		<-c

		tok, _ := src.Token()
		b, _ := json.Marshal(tok)
		_ = os.WriteFile("token.tok", b, 0644)
		os.Exit(0)
	}()
	return src
}