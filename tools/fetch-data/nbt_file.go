package main

import (
	"bytes"
	"compress/gzip"
	"encoding/binary"
	"errors"
	"fmt"
	"io"
	"os"
	"path/filepath"
	"reflect"
	"sort"
	"strconv"
	"strings"

	"github.com/sandertv/gophertunnel/minecraft/nbt"
)

// nbtEncodings are the binary NBT variants this tool reads and writes. "little" is Bedrock's file format
// (level.dat, .mcstructure) and the default for written .nbt files, so NBT editors open them. "network"
// is the varint form Bedrock sends over the network. "big" is Java Edition's format.
var nbtEncodings = map[string]nbt.Encoding{
	"little":  nbt.LittleEndian,
	"network": nbt.NetworkLittleEndian,
	"big":     nbt.BigEndian,
}

// detectOrder is the order "auto" tries the encodings in.
var detectOrder = []string{"little", "network", "big"}

func encodingNames() string {
	names := make([]string, 0, len(nbtEncodings))
	for n := range nbtEncodings {
		names = append(names, n)
	}
	sort.Strings(names)
	return strings.Join(names, ", ")
}

func lookupEncoding(name string) (nbt.Encoding, error) {
	enc, ok := nbtEncodings[name]
	if !ok {
		return nil, usageErrorf("unknown NBT encoding %q: use %s", name, encodingNames())
	}
	return enc, nil
}

// encodeNBT returns v as binary NBT with an unnamed root tag. Compound keys are written in sorted order, as
// in SNBT, so that the same value always gives the same bytes: gophertunnel writes a Go map in Go's random
// map order.
func encodeNBT(v any, enc nbt.Encoding) ([]byte, error) {
	if tagName(v) == "" {
		return nil, fmt.Errorf("a %T cannot be the root of an NBT file", v)
	}
	return nbt.MarshalEncoding(sortedCompounds(reflect.ValueOf(v)).Interface(), enc)
}

// sortedCompounds returns v with every map[string]any replaced by a struct whose fields are the map's keys in
// sorted order, each named by an nbt tag. gophertunnel writes struct fields in their order.
func sortedCompounds(v reflect.Value) reflect.Value {
	if v.Kind() == reflect.Interface && !v.IsNil() {
		v = v.Elem()
	}
	switch v.Kind() {
	case reflect.Map:
		keys := make([]string, 0, v.Len())
		for _, k := range v.MapKeys() {
			// gophertunnel reads "-", "" and a ",omitempty" suffix in a tag as instructions, so such a
			// compound keeps the map (rare in Bedrock data; only its order is then not fixed).
			if k.String() == "" || k.String() == "-" || strings.HasSuffix(k.String(), ",omitempty") {
				return v
			}
			keys = append(keys, k.String())
		}
		sort.Strings(keys)
		fields := make([]reflect.StructField, len(keys))
		values := make([]reflect.Value, len(keys))
		for i, k := range keys {
			values[i] = sortedCompounds(v.MapIndex(reflect.ValueOf(k)))
			fields[i] = reflect.StructField{Name: "F" + strconv.Itoa(i), Type: values[i].Type(), Tag: reflect.StructTag("nbt:" + strconv.Quote(k))}
		}
		out := reflect.New(reflect.StructOf(fields)).Elem()
		for i, value := range values {
			out.Field(i).Set(value)
		}
		return out
	case reflect.Slice:
		// Lists of compounds or lists become []any of sorted values. Empty lists keep their type, which
		// gives the list's element tag.
		if v.Len() == 0 {
			return v
		}
		switch v.Type().Elem().Kind() {
		case reflect.Map, reflect.Slice, reflect.Interface:
			out := make([]any, v.Len())
			for i := range out {
				out[i] = sortedCompounds(v.Index(i)).Interface()
			}
			return reflect.ValueOf(out)
		}
	}
	return v
}

// decodeNBT reads binary NBT. With encoding "auto" it unpacks gzip, skips a Bedrock level.dat header and
// tries little, network and big endian, keeping the first that reads the whole input. The returned note
// says what was found, e.g. "little-endian NBT".
func decodeNBT(data []byte, encoding string) (any, string, error) {
	var notes []string
	if len(data) >= 2 && data[0] == 0x1f && data[1] == 0x8b {
		r, err := gzip.NewReader(bytes.NewReader(data))
		if err != nil {
			return nil, "", fmt.Errorf("gzip: %w", err)
		}
		if data, err = io.ReadAll(r); err != nil {
			return nil, "", fmt.Errorf("gzip: %w", err)
		}
		notes = append(notes, "gzip")
	}
	// Bedrock's level.dat starts with two little-endian int32s: the storage version and the NBT length.
	if len(data) > 8 && int(binary.LittleEndian.Uint32(data[4:8])) == len(data)-8 && data[8] == 10 {
		notes = append(notes, fmt.Sprintf("level.dat header, storage version %d", binary.LittleEndian.Uint32(data[:4])))
		data = data[8:]
	}
	if len(data) == 0 {
		return nil, "", errors.New("the file is empty")
	}
	if data[0] != 10 && data[0] != 9 {
		return nil, "", fmt.Errorf("not NBT: the first byte is %#02x, not a compound (0x0a) or list (0x09) tag", data[0])
	}
	order := detectOrder
	if encoding != "auto" {
		if _, err := lookupEncoding(encoding); err != nil {
			return nil, "", err
		}
		order = []string{encoding}
	}
	var failures []string
	for _, name := range order {
		r := bytes.NewReader(data)
		var v any
		err := nbt.NewDecoderWithEncoding(r, nbtEncodings[name]).Decode(&v)
		if err == nil && r.Len() != 0 {
			err = fmt.Errorf("%d bytes left over after the root tag", r.Len())
		}
		if err == nil {
			notes = append([]string{name + "-endian NBT"}, notes...)
			if name == "network" {
				notes[0] = "network little-endian (varint) NBT"
			}
			return v, strings.Join(notes, ", "), nil
		}
		failures = append(failures, name+": "+err.Error())
	}
	return nil, "", fmt.Errorf("cannot read the NBT (%s)", strings.Join(failures, "; "))
}

// Format names used by read, convert and fetch.
const (
	formatJSON = "json"
	formatNBT  = "nbt"
	formatSNBT = "snbt"
)

// formatOfPath picks a format from a file extension: .snbt, .json, or binary NBT for .nbt, .dat and
// .mcstructure.
func formatOfPath(path string) (string, bool) {
	switch strings.ToLower(filepath.Ext(path)) {
	case ".snbt":
		return formatSNBT, true
	case ".json":
		return formatJSON, true
	case ".nbt", ".dat", ".mcstructure":
		return formatNBT, true
	}
	return "", false
}

func extensionOf(format string) string {
	return "." + format
}

// loadValue reads a .nbt, .snbt or .json file. The note describes how it was read.
func loadValue(path, encoding string) (any, string, error) {
	data, err := os.ReadFile(path)
	if err != nil {
		return nil, "", err
	}
	format, ok := formatOfPath(path)
	if !ok {
		// Unknown extension: binary NBT starts with a compound or list tag (or gzip), text does not.
		format = formatNBT
		trimmed := bytes.TrimLeft(data, " \t\r\n\uFEFF")
		if len(trimmed) > 0 && (trimmed[0] == '{' || trimmed[0] == '[' || trimmed[0] == '/') {
			format = formatSNBT
		}
	}
	switch format {
	case formatSNBT:
		v, err := parseSNBT(string(data))
		return v, "SNBT", err
	case formatJSON:
		v, err := parseJSONAsNBT(data)
		return v, "JSON (NBT types inferred)", err
	default:
		return decodeNBT(data, encoding)
	}
}

// renderValue returns v in a format: annotated SNBT, JSON or binary NBT in the given encoding.
func renderValue(v any, format string, enc nbt.Encoding, header []string) ([]byte, error) {
	switch format {
	case formatSNBT:
		s, err := encodeSNBT(v, SNBTOptions{Comments: true, Header: header})
		return []byte(s), err
	case formatJSON:
		return marshalJSON(v)
	case formatNBT:
		return encodeNBT(v, enc)
	}
	return nil, fmt.Errorf("unknown format %q", format)
}

// writeFile creates the parent folders and writes data.
func writeFile(path string, data []byte) error {
	if err := os.MkdirAll(filepath.Dir(path), 0o755); err != nil {
		return err
	}
	return os.WriteFile(path, data, 0o644)
}
