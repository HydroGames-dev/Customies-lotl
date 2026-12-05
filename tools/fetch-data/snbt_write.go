package main

import (
	"fmt"
	"math"
	"reflect"
	"sort"
	"strconv"
	"strings"
)

// Values follow gophertunnel's nbt package, which decodes and encodes these Go types:
//
//	Byte uint8 (or bool)   Short int16    Int int32    Long int64
//	Float float32          Double float64 String string
//	ByteArray [N]uint8     IntArray [N]int32           LongArray [N]int64
//	List any slice ([]any, []uint8, []int32, ...)      Compound map[string]any
//
// A Go array is an NBT array tag and a Go slice is an NBT list. []byte is a List of Byte, not a ByteArray.

// tagName returns the NBT tag type of a value, or "" when the value has no NBT form.
func tagName(v any) string {
	switch v.(type) {
	case uint8, bool:
		return "Byte"
	case int16:
		return "Short"
	case int32:
		return "Int"
	case int64:
		return "Long"
	case float32:
		return "Float"
	case float64:
		return "Double"
	case string:
		return "String"
	case map[string]any:
		return "Compound"
	case nil:
		return ""
	}
	rv := reflect.ValueOf(v)
	switch rv.Kind() {
	case reflect.Array:
		switch rv.Type().Elem().Kind() {
		case reflect.Uint8:
			return "ByteArray"
		case reflect.Int32:
			return "IntArray"
		case reflect.Int64:
			return "LongArray"
		}
	case reflect.Slice:
		return "List"
	case reflect.Map:
		if rv.Type().Key().Kind() == reflect.String {
			return "Compound"
		}
	}
	return ""
}

// listElemTag returns the tag type of a list's elements, or "" for an empty []any.
func listElemTag(rv reflect.Value) string {
	if rv.Type().Elem().Kind() != reflect.Interface {
		return tagName(reflect.Zero(rv.Type().Elem()).Interface())
	}
	if rv.Len() == 0 {
		return ""
	}
	return tagName(rv.Index(0).Interface())
}

// listTypeLabel names a list for the type comment, e.g. List<Compound> or List<List<Float>>.
func listTypeLabel(rv reflect.Value) string {
	elem := listElemTag(rv)
	switch elem {
	case "":
		return "List"
	case "List":
		if rv.Len() > 0 {
			inner := reflect.ValueOf(rv.Index(0).Interface())
			return "List<" + listTypeLabel(inner) + ">"
		}
	}
	return "List<" + elem + ">"
}

// SNBTOptions controls encodeSNBT.
type SNBTOptions struct {
	// Comments adds "// Type" after every value. The text without comments is plain SNBT.
	Comments bool
	// Header lines are written first as "// " comments.
	Header []string
}

// encodeSNBT returns v as SNBT. With comments it is the "human readable" form: every compound entry ends
// with its NBT type (// Byte, // Short, // Compound...). parseSNBT reads both forms back to identical NBT.
func encodeSNBT(v any, opts SNBTOptions) (string, error) {
	w := &snbtWriter{comments: opts.Comments}
	for _, line := range opts.Header {
		w.b.WriteString("// ")
		w.b.WriteString(line)
		w.b.WriteByte('\n')
	}
	if err := w.value(v, 0, "", true); err != nil {
		return "", err
	}
	w.b.WriteByte('\n')
	return w.b.String(), nil
}

type snbtWriter struct {
	b        strings.Builder
	comments bool
}

func (w *snbtWriter) comment(tag string) {
	if w.comments && tag != "" {
		w.b.WriteString(" // ")
		w.b.WriteString(tag)
	}
}

func (w *snbtWriter) indent(level int) {
	for i := 0; i < level; i++ {
		w.b.WriteString("  ")
	}
}

// value writes v followed by sep ("," or ""). withComment adds the type comment after a scalar; compounds and
// lists that span several lines carry theirs after the opening bracket.
func (w *snbtWriter) value(v any, level int, sep string, withComment bool) error {
	if s, ok := scalarSNBT(v); ok {
		w.b.WriteString(s)
		w.b.WriteString(sep)
		if withComment {
			w.comment(tagName(v))
		}
		return nil
	}
	rv := reflect.ValueOf(v)
	switch tagName(v) {
	case "Compound":
		return w.compound(rv, level, sep)
	case "List":
		return w.list(rv, level, sep, withComment)
	case "ByteArray", "IntArray", "LongArray":
		return w.array(rv, level, sep, withComment)
	}
	return fmt.Errorf("%T has no NBT form", v)
}

func (w *snbtWriter) compound(rv reflect.Value, level int, sep string) error {
	if rv.Len() == 0 {
		w.b.WriteString("{}")
		w.b.WriteString(sep)
		w.comment("Compound")
		return nil
	}
	keys := make([]string, 0, rv.Len())
	for _, k := range rv.MapKeys() {
		keys = append(keys, k.String())
	}
	sort.Strings(keys)
	w.b.WriteByte('{')
	w.comment("Compound")
	w.b.WriteByte('\n')
	for i, k := range keys {
		w.indent(level + 1)
		w.b.WriteString(snbtKey(k))
		w.b.WriteString(": ")
		s := ","
		if i == len(keys)-1 {
			s = ""
		}
		if err := w.value(rv.MapIndex(reflect.ValueOf(k)).Interface(), level+1, s, true); err != nil {
			return fmt.Errorf("%s: %w", k, err)
		}
		w.b.WriteByte('\n')
	}
	w.indent(level)
	w.b.WriteByte('}')
	w.b.WriteString(sep)
	return nil
}

func (w *snbtWriter) list(rv reflect.Value, level int, sep string, withComment bool) error {
	label := listTypeLabel(rv)
	if rv.Len() == 0 {
		w.b.WriteString("[]")
		w.b.WriteString(sep)
		if withComment {
			w.comment(label)
		}
		return nil
	}
	// Short lists of numbers or strings fit on one line: origin: [-8.0f, 0.0f, -8.0f], // List<Float>
	if inline, ok := inlineScalars(rv, 8, 72); ok {
		w.b.WriteString(inline)
		w.b.WriteString(sep)
		if withComment {
			w.comment(label)
		}
		return nil
	}
	w.b.WriteByte('[')
	w.comment(label)
	w.b.WriteByte('\n')
	for i := 0; i < rv.Len(); i++ {
		w.indent(level + 1)
		s := ","
		if i == rv.Len()-1 {
			s = ""
		}
		// The list comment already names the element type, so scalar elements carry none.
		if err := w.value(rv.Index(i).Interface(), level+1, s, false); err != nil {
			return fmt.Errorf("[%d]: %w", i, err)
		}
		w.b.WriteByte('\n')
	}
	w.indent(level)
	w.b.WriteByte(']')
	w.b.WriteString(sep)
	return nil
}

func (w *snbtWriter) array(rv reflect.Value, level int, sep string, withComment bool) error {
	prefix, suffix, label := "B", "b", "ByteArray"
	switch rv.Type().Elem().Kind() {
	case reflect.Int32:
		prefix, suffix, label = "I", "", "IntArray"
	case reflect.Int64:
		prefix, suffix, label = "L", "L", "LongArray"
	}
	w.b.WriteString("[" + prefix + ";")
	const perLine = 16
	multiline := rv.Len() > perLine
	for i := 0; i < rv.Len(); i++ {
		if multiline && i%perLine == 0 {
			w.b.WriteByte('\n')
			w.indent(level + 1)
		} else {
			w.b.WriteByte(' ')
		}
		e := rv.Index(i)
		if e.Kind() == reflect.Uint8 {
			w.b.WriteString(strconv.FormatUint(e.Uint(), 10))
		} else {
			w.b.WriteString(strconv.FormatInt(e.Int(), 10))
		}
		w.b.WriteString(suffix)
		if i < rv.Len()-1 {
			w.b.WriteByte(',')
		}
	}
	if multiline {
		w.b.WriteByte('\n')
		w.indent(level)
	}
	w.b.WriteByte(']')
	w.b.WriteString(sep)
	if withComment {
		w.comment(label)
	}
	return nil
}

// inlineScalars returns the list on one line when it holds at most maxItems scalars and fits in maxWidth.
func inlineScalars(rv reflect.Value, maxItems, maxWidth int) (string, bool) {
	if rv.Len() > maxItems {
		return "", false
	}
	parts := make([]string, rv.Len())
	width := 2
	for i := range parts {
		s, ok := scalarSNBT(rv.Index(i).Interface())
		if !ok {
			return "", false
		}
		parts[i] = s
		width += len(s) + 2
	}
	if width > maxWidth {
		return "", false
	}
	return "[" + strings.Join(parts, ", ") + "]", true
}

// scalarSNBT formats a number or string with its SNBT type suffix: 1b, 2s, 3, 4L, 5.0f, 6.0d, "text".
func scalarSNBT(v any) (string, bool) {
	switch x := v.(type) {
	case bool:
		if x {
			return "1b", true
		}
		return "0b", true
	case uint8:
		return strconv.FormatUint(uint64(x), 10) + "b", true
	case int16:
		return strconv.FormatInt(int64(x), 10) + "s", true
	case int32:
		return strconv.FormatInt(int64(x), 10), true
	case int64:
		return strconv.FormatInt(x, 10) + "L", true
	case float32:
		return formatFloat(float64(x), 32) + "f", true
	case float64:
		return formatFloat(x, 64) + "d", true
	case string:
		return quoteSNBT(x), true
	}
	return "", false
}

// formatFloat returns the shortest text that reads back as the same float, always with a decimal point or
// exponent so that it is never mistaken for an integer.
func formatFloat(f float64, bits int) string {
	switch {
	case math.IsNaN(f):
		return "NaN"
	case math.IsInf(f, 1):
		return "Infinity"
	case math.IsInf(f, -1):
		return "-Infinity"
	}
	s := strconv.FormatFloat(f, 'g', -1, bits)
	if !strings.ContainsAny(s, ".eE") {
		s += ".0"
	}
	return s
}

// snbtKey leaves keys made of [A-Za-z0-9_.+-] bare and quotes everything else, such as "minecraft:icon".
func snbtKey(k string) string {
	if k == "" {
		return `""`
	}
	for i := 0; i < len(k); i++ {
		if !isBareChar(k[i]) {
			return quoteSNBT(k)
		}
	}
	return k
}

func isBareChar(c byte) bool {
	return c >= 'a' && c <= 'z' || c >= 'A' && c <= 'Z' || c >= '0' && c <= '9' || c == '_' || c == '-' || c == '.' || c == '+'
}

// quoteSNBT double-quotes s, escaping quotes, backslashes and control characters. Other characters, Molang
// operators included, stay as they are.
func quoteSNBT(s string) string {
	var b strings.Builder
	b.Grow(len(s) + 2)
	b.WriteByte('"')
	for _, r := range s {
		switch r {
		case '"':
			b.WriteString(`\"`)
		case '\\':
			b.WriteString(`\\`)
		case '\n':
			b.WriteString(`\n`)
		case '\r':
			b.WriteString(`\r`)
		case '\t':
			b.WriteString(`\t`)
		case '\b':
			b.WriteString(`\b`)
		case '\f':
			b.WriteString(`\f`)
		default:
			if r < 0x20 || r == 0x7f {
				fmt.Fprintf(&b, `\u%04x`, r)
			} else {
				b.WriteRune(r)
			}
		}
	}
	b.WriteByte('"')
	return b.String()
}
