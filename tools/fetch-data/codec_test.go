package main

import (
	"bytes"
	"compress/gzip"
	"encoding/binary"
	"math"
	"reflect"
	"strings"
	"testing"

	"github.com/sandertv/gophertunnel/minecraft/nbt"
)

// sample holds every NBT tag type in the Go form gophertunnel decodes it to.
func sample() map[string]any {
	return map[string]any{
		"byte":      uint8(200),
		"short":     int16(-12),
		"int":       int32(2147483647),
		"long":      int64(-9007199254740993),
		"float":     float32(0.3),
		"float_int": float32(1),
		"tiny":      float32(1e-7),
		"double":    0.1,
		"big":       1e300,
		"nan":       float32(math.NaN()),
		"inf":       math.Inf(-1),
		"string":    "say \"hi\" \\ // not a comment\n\ttab ünï 🧱",
		"molang":    "query.max_durability * 0.25 > 1 && v.x < 2",
		"minecraft:display_name": map[string]any{
			"value": "item.apple.name",
		},
		"empty_compound": map[string]any{},
		"empty_list":     []any{},
		"byte_list":      []byte{1, 2, 255},
		"int_list":       []int32{7, -8},
		"long_list":      []int64{1 << 40},
		"floats":         []any{float32(-8), float32(0), float32(8.5)},
		"strings":        []any{"minecraft:is_food", "minecraft:is_tool", "a much longer tag name that does not fit on one line"},
		"compounds": []any{
			map[string]any{"name": "minecraft:copper_ingot", "count": uint8(1)},
			map[string]any{"name": "minecraft:stick", "count": uint8(2)},
		},
		"lists":       []any{[]any{int16(1), int16(2)}, []any{"x"}},
		"byte_array":  [3]uint8{0, 127, 255},
		"int_array":   [2]int32{-1, 1},
		"long_array":  [1]int64{math.MaxInt64},
		"long_bytes":  [20]uint8{1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20},
		"empty_array": [0]int32{},
		"weird key!":  int32(1),
		"":            "empty key",
		"true":        uint8(1),
	}
}

func mustNBT(t *testing.T, v any) []byte {
	t.Helper()
	b, err := encodeNBT(v, nbt.LittleEndian)
	if err != nil {
		t.Fatalf("encode: %v", err)
	}
	return b
}

// sameNBT compares two values by their NBT encoding. Compound key order is not part of the comparison:
// gophertunnel writes map entries in Go's random map order, so the values are decoded and compared.
func sameNBT(t *testing.T, want, got any) {
	t.Helper()
	var a, b any
	if err := nbt.UnmarshalEncoding(mustNBT(t, want), &a, nbt.LittleEndian); err != nil {
		t.Fatal(err)
	}
	if err := nbt.UnmarshalEncoding(mustNBT(t, got), &b, nbt.LittleEndian); err != nil {
		t.Fatal(err)
	}
	if !equalNBT(a, b) {
		t.Fatalf("values differ:\nwant %#v\ngot  %#v", a, b)
	}
}

// equalNBT is reflect.DeepEqual with NaN equal to NaN.
func equalNBT(a, b any) bool {
	switch x := a.(type) {
	case float32:
		y, ok := b.(float32)
		return ok && (x == y || x != x && y != y)
	case float64:
		y, ok := b.(float64)
		return ok && (x == y || x != x && y != y)
	case map[string]any:
		y, ok := b.(map[string]any)
		if !ok || len(x) != len(y) {
			return false
		}
		for k, v := range x {
			if !equalNBT(v, y[k]) {
				return false
			}
		}
		return true
	case []any:
		y, ok := b.([]any)
		if !ok || len(x) != len(y) {
			return false
		}
		for i := range x {
			if !equalNBT(x[i], y[i]) {
				return false
			}
		}
		return true
	}
	return reflect.DeepEqual(a, b)
}

func TestSNBTRoundTrip(t *testing.T) {
	for _, comments := range []bool{true, false} {
		text, err := encodeSNBT(sample(), SNBTOptions{Comments: comments, Header: []string{"header line"}})
		if err != nil {
			t.Fatal(err)
		}
		got, err := parseSNBT(text)
		if err != nil {
			t.Fatalf("comments=%v: %v\n%s", comments, err, text)
		}
		sameNBT(t, sample(), got)
		if comments {
			for _, want := range []string{
				"byte: 200b, // Byte",
				"short: -12s, // Short",
				"int: 2147483647, // Int",
				"long: -9007199254740993L, // Long",
				"float: 0.3f, // Float",
				"float_int: 1.0f, // Float",
				"double: 0.1d, // Double",
				`"minecraft:display_name": { // Compound`,
				"byte_list: [1b, 2b, 255b], // List<Byte>",
				"int_list: [7, -8], // List<Int>",
				"floats: [-8.0f, 0.0f, 8.5f], // List<Float>",
				"compounds: [ // List<Compound>",
				"lists: [ // List<List<Short>>",
				"byte_array: [B; 0b, 127b, 255b], // ByteArray",
				"int_array: [I; -1, 1], // IntArray",
				"empty_list: [], // List",
				`molang: "query.max_durability * 0.25 > 1 && v.x < 2", // String`,
				`"weird key!": 1 // Int`,
				"\"\": \"empty key\",",
			} {
				if !strings.Contains(text, want) {
					t.Errorf("annotated SNBT lacks %q:\n%s", want, text)
				}
			}
		} else if strings.Contains(text, "// Byte") {
			t.Errorf("plain SNBT has type comments")
		}
	}
}

func TestSNBTReadsCommonForms(t *testing.T) {
	got, err := parseSNBT(`
	/* block comment */ {
		Name: 'single \'quoted\'', flag: true, off: false,
		count: 3B, s: 4S, l: 5l, f: 1.5F, d: 2, e: 2.5, x: 1e3f,
		ids: [B;1b,2b], legacy_shorts: [S; 1s, 2s], legacy_floats: [F; 1.0f],
		list: [1, 2, 3,],
	}`)
	if err != nil {
		t.Fatal(err)
	}
	want := map[string]any{
		"Name": "single 'quoted'", "flag": uint8(1), "off": uint8(0),
		"count": uint8(3), "s": int16(4), "l": int64(5), "f": float32(1.5), "d": int32(2), "e": 2.5, "x": float32(1000),
		"ids": [2]uint8{1, 2}, "legacy_shorts": []any{int16(1), int16(2)}, "legacy_floats": []any{float32(1)},
		"list": []any{int32(1), int32(2), int32(3)},
	}
	if !reflect.DeepEqual(got, want) {
		t.Fatalf("got %#v", got)
	}
}

func TestSNBTErrors(t *testing.T) {
	for src, want := range map[string]string{
		`{a: 1, a: 2}`:          `the key "a" appears twice`,
		`{a: [1, 2.5]}`:         "holds Int and Double",
		`{a: 1`:                 "never closed",
		`{a: "x}`:               "never closed",
		`{a: 3000000000}`:       "add the L suffix",
		`{a: 300b}`:             "out of range for a Byte",
		"{a: 1}\n{b: 2}":        "line 2, column 1",
		`{"a" 1}`:               `expected : after the key "a"`,
		`{a: [B; "x"]}`:         "is not a whole number",
		`{a: "\q"}`:             `unknown escape \q`,
		`{minecraft:icon: "x"}`: `quote keys that contain a colon`,
	} {
		if _, err := parseSNBT(src); err == nil || !strings.Contains(err.Error(), want) {
			t.Errorf("parseSNBT(%q) error = %v, want it to contain %q", src, err, want)
		}
	}
}

func TestDecodeNBTDetectsEncodings(t *testing.T) {
	for name, enc := range nbtEncodings {
		data, err := encodeNBT(sample(), enc)
		if err != nil {
			t.Fatal(err)
		}
		got, note, err := decodeNBT(data, "auto")
		if err != nil {
			t.Fatalf("%s: %v", name, err)
		}
		if !strings.HasPrefix(note, name) {
			t.Errorf("%s detected as %q", name, note)
		}
		sameNBT(t, sample(), got)
	}

	// Gzip, as Java Edition stores NBT.
	var gz bytes.Buffer
	w := gzip.NewWriter(&gz)
	big, _ := encodeNBT(sample(), nbt.BigEndian)
	_, _ = w.Write(big)
	_ = w.Close()
	if _, note, err := decodeNBT(gz.Bytes(), "auto"); err != nil || note != "big-endian NBT, gzip" {
		t.Errorf("gzip: note %q, error %v", note, err)
	}

	// Bedrock level.dat: storage version and length before little-endian NBT.
	body := mustNBT(t, map[string]any{"LevelName": "world"})
	header := make([]byte, 8)
	binary.LittleEndian.PutUint32(header, 10)
	binary.LittleEndian.PutUint32(header[4:], uint32(len(body)))
	v, note, err := decodeNBT(append(header, body...), "auto")
	if err != nil || note != "little-endian NBT, level.dat header, storage version 10" {
		t.Fatalf("level.dat: note %q, error %v", note, err)
	}
	if v.(map[string]any)["LevelName"] != "world" {
		t.Errorf("level.dat value %#v", v)
	}

	if _, _, err := decodeNBT([]byte("{}"), "auto"); err == nil {
		t.Error("text was read as NBT")
	}
}

func TestJSON(t *testing.T) {
	out, err := marshalJSON(sample())
	if err != nil {
		t.Fatal(err)
	}
	text := string(out)
	for _, want := range []string{
		`"molang": "query.max_durability * 0.25 > 1 && v.x < 2"`,
		`"float_int": 1.0`,
		`"float": 0.3`,
		`"tiny": 1e-07`,
		`"nan": "NaN"`,
		`"inf": "-Infinity"`,
		`"byte_list": [1, 2, 255]`,
		`"byte_array": [0, 127, 255]`,
		`"floats": [-8.0, 0.0, 8.5]`,
	} {
		if !strings.Contains(text, want) {
			t.Errorf("JSON lacks %s:\n%s", want, text)
		}
	}

	back, err := parseJSONAsNBT([]byte(`{"i": 1, "f": 1.0, "d": 0.30000001192092896, "l": 3000000000,
		"b": true, "mixed": [0, 0.5], "s": "x", "c": {"n": []}}`))
	if err != nil {
		t.Fatal(err)
	}
	want := map[string]any{
		"i": int32(1), "f": float32(1), "d": 0.30000001192092896, "l": int64(3000000000),
		"b": uint8(1), "mixed": []any{float32(0), float32(0.5)}, "s": "x", "c": map[string]any{"n": []any{}},
	}
	if !reflect.DeepEqual(back, want) {
		t.Fatalf("JSON inference: %#v", back)
	}
	for src, msg := range map[string]string{
		`{"a": null}`:       "a is null",
		`{"a": [1, "x"]}`:   "mixes Int and String",
		`{"a": 1} {"b": 2}`: "more than one value",
	} {
		if _, err := parseJSONAsNBT([]byte(src)); err == nil || !strings.Contains(err.Error(), msg) {
			t.Errorf("%s: error %v, want %q", src, err, msg)
		}
	}
}

type jsonProbe struct {
	Name   string
	Recipe any
	Ptr    *int32
	hidden int
}

type shapedRecipe struct{ Width int32 }

func TestJSONStructs(t *testing.T) {
	out, err := marshalJSON(jsonProbe{Name: "a<b", Recipe: shapedRecipe{Width: 3}})
	if err != nil {
		t.Fatal(err)
	}
	want := "{\n  \"Name\": \"a<b\",\n  \"Recipe\": {\n    \"$type\": \"shapedRecipe\",\n    \"Width\": 3\n  },\n  \"Ptr\": null\n}\n"
	if string(out) != want {
		t.Fatalf("got\n%s\nwant\n%s", out, want)
	}
}

func TestNBTIsDeterministic(t *testing.T) {
	v := sample()
	delete(v, "") // a compound with an empty key keeps Go's map order; Bedrock data has none
	first := mustNBT(t, v)
	for i := 0; i < 20; i++ {
		if !bytes.Equal(first, mustNBT(t, v)) {
			t.Fatal("the same value gave different NBT bytes")
		}
	}
	var back any
	if err := nbt.UnmarshalEncoding(first, &back, nbt.LittleEndian); err != nil {
		t.Fatal(err)
	}
	var want any
	if err := nbt.UnmarshalEncoding(mustNBT(t, v), &want, nbt.LittleEndian); err != nil {
		t.Fatal(err)
	}
	if !equalNBT(want, back) {
		t.Fatalf("sorted NBT changed the value:\n%#v", back)
	}
	// Keys are written in sorted order: after the root header (compound type, empty name) comes the double
	// "big": tag type 6, name length 3, then the name.
	if first[3] != 6 || first[4] != 3 || string(first[6:9]) != "big" {
		t.Fatalf("the first key is not \"big\": % x", first[:12])
	}
	// SNBT read back gives the same bytes, so a committed .snbt converts to the committed .nbt.
	text, err := renderValue(v, formatSNBT, nbt.LittleEndian, nil)
	if err != nil {
		t.Fatal(err)
	}
	parsed, err := parseSNBT(string(text))
	if err != nil {
		t.Fatal(err)
	}
	if !bytes.Equal(first, mustNBT(t, parsed)) {
		t.Fatal("SNBT -> NBT does not give the bytes of the original value")
	}
}
