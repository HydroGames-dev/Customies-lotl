package main

import (
	"bytes"
	"encoding"
	"encoding/json"
	"errors"
	"fmt"
	"math"
	"reflect"
	"sort"
	"strconv"
	"strings"
	"unicode/utf8"
)

// marshalJSON writes v as indented JSON. Unlike encoding/json it:
//
//   - never escapes <, > and &, so Molang such as "query.max_durability * 0.25 > 1" stays readable;
//   - writes every Float and Double with a decimal point (1.0, not 1), so converting the JSON back to NBT
//     can tell a Float from an Int;
//   - writes NaN and infinities as the strings "NaN", "Infinity" and "-Infinity" instead of failing;
//   - writes NBT arrays and byte lists as number arrays instead of base64;
//   - keeps struct fields in declaration order and names the Go type of interface values in "$type".
func marshalJSON(v any) ([]byte, error) {
	var b bytes.Buffer
	if err := writeJSON(&b, reflect.ValueOf(v), 0); err != nil {
		return nil, err
	}
	b.WriteByte('\n')
	return b.Bytes(), nil
}

var textMarshalerType = reflect.TypeOf((*encoding.TextMarshaler)(nil)).Elem()

func writeJSON(b *bytes.Buffer, v reflect.Value, level int) error {
	if !v.IsValid() {
		b.WriteString("null")
		return nil
	}
	// UUIDs and similar types print as their text form.
	if v.Type().Implements(textMarshalerType) && v.Kind() != reflect.Interface && (v.Kind() != reflect.Pointer || !v.IsNil()) {
		text, err := v.Interface().(encoding.TextMarshaler).MarshalText()
		if err != nil {
			return err
		}
		writeJSONString(b, string(text))
		return nil
	}
	switch v.Kind() {
	case reflect.Bool:
		b.WriteString(strconv.FormatBool(v.Bool()))
	case reflect.Int, reflect.Int8, reflect.Int16, reflect.Int32, reflect.Int64:
		b.WriteString(strconv.FormatInt(v.Int(), 10))
	case reflect.Uint, reflect.Uint8, reflect.Uint16, reflect.Uint32, reflect.Uint64, reflect.Uintptr:
		b.WriteString(strconv.FormatUint(v.Uint(), 10))
	case reflect.Float32, reflect.Float64:
		bits := 64
		if v.Kind() == reflect.Float32 {
			bits = 32
		}
		f := v.Float()
		if math.IsNaN(f) || math.IsInf(f, 0) {
			writeJSONString(b, formatFloat(f, bits))
		} else {
			b.WriteString(jsonFloat(f, bits))
		}
	case reflect.String:
		writeJSONString(b, v.String())
	case reflect.Interface, reflect.Pointer:
		if v.IsNil() {
			b.WriteString("null")
			return nil
		}
		elem := v.Elem()
		// A struct behind an interface (a recipe, a camera instruction...) records its type.
		inner := elem
		if inner.Kind() == reflect.Pointer && !inner.IsNil() {
			inner = inner.Elem()
		}
		if v.Kind() == reflect.Interface && inner.Kind() == reflect.Struct && !inner.Type().Implements(textMarshalerType) {
			return writeJSONStruct(b, inner, level, typeLabel(inner.Type()))
		}
		return writeJSON(b, elem, level)
	case reflect.Struct:
		return writeJSONStruct(b, v, level, "")
	case reflect.Map:
		return writeJSONMap(b, v, level)
	case reflect.Slice, reflect.Array:
		if v.Kind() == reflect.Slice && v.IsNil() {
			b.WriteString("[]")
			return nil
		}
		return writeJSONArray(b, v, level)
	default:
		return fmt.Errorf("cannot write a %s as JSON", v.Type())
	}
	return nil
}

func typeLabel(t reflect.Type) string {
	if t.Name() == "" {
		return t.String()
	}
	return t.Name()
}

func jsonIndent(b *bytes.Buffer, level int) {
	b.WriteByte('\n')
	for i := 0; i < level; i++ {
		b.WriteString("  ")
	}
}

func writeJSONArray(b *bytes.Buffer, v reflect.Value, level int) error {
	if v.Len() == 0 {
		b.WriteString("[]")
		return nil
	}
	// Short arrays of numbers stay on one line: [-8.0, 0.0, -8.0]
	flat := v.Len() <= 16
	for i := 0; i < v.Len() && flat; i++ {
		e := v.Index(i)
		for e.Kind() == reflect.Interface && !e.IsNil() {
			e = e.Elem()
		}
		switch e.Kind() {
		case reflect.Int, reflect.Int8, reflect.Int16, reflect.Int32, reflect.Int64,
			reflect.Uint, reflect.Uint8, reflect.Uint16, reflect.Uint32, reflect.Uint64,
			reflect.Float32, reflect.Float64, reflect.Bool:
		default:
			flat = false
		}
	}
	b.WriteByte('[')
	for i := 0; i < v.Len(); i++ {
		if i > 0 {
			b.WriteByte(',')
			if flat {
				b.WriteByte(' ')
			}
		}
		if !flat {
			jsonIndent(b, level+1)
		}
		if err := writeJSON(b, v.Index(i), level+1); err != nil {
			return fmt.Errorf("[%d]: %w", i, err)
		}
	}
	if !flat {
		jsonIndent(b, level)
	}
	b.WriteByte(']')
	return nil
}

func writeJSONMap(b *bytes.Buffer, v reflect.Value, level int) error {
	if v.Len() == 0 {
		b.WriteString("{}")
		return nil
	}
	type entry struct {
		key string
		val reflect.Value
	}
	entries := make([]entry, 0, v.Len())
	iter := v.MapRange()
	for iter.Next() {
		entries = append(entries, entry{fmt.Sprint(iter.Key().Interface()), iter.Value()})
	}
	sort.Slice(entries, func(i, j int) bool { return entries[i].key < entries[j].key })
	b.WriteByte('{')
	for i, e := range entries {
		if i > 0 {
			b.WriteByte(',')
		}
		jsonIndent(b, level+1)
		writeJSONString(b, e.key)
		b.WriteString(": ")
		if err := writeJSON(b, e.val, level+1); err != nil {
			return fmt.Errorf("%s: %w", e.key, err)
		}
	}
	jsonIndent(b, level)
	b.WriteByte('}')
	return nil
}

func writeJSONStruct(b *bytes.Buffer, v reflect.Value, level int, typeName string) error {
	t := v.Type()
	b.WriteByte('{')
	n := 0
	if typeName != "" {
		jsonIndent(b, level+1)
		writeJSONString(b, "$type")
		b.WriteString(": ")
		writeJSONString(b, typeName)
		n++
	}
	for i := 0; i < t.NumField(); i++ {
		f := t.Field(i)
		if !f.IsExported() {
			continue
		}
		if n > 0 {
			b.WriteByte(',')
		}
		n++
		jsonIndent(b, level+1)
		writeJSONString(b, f.Name)
		b.WriteString(": ")
		if err := writeJSON(b, v.Field(i), level+1); err != nil {
			return fmt.Errorf("%s: %w", f.Name, err)
		}
	}
	if n > 0 {
		jsonIndent(b, level)
	}
	b.WriteByte('}')
	return nil
}

// jsonFloat writes a finite float with a decimal point or exponent.
func jsonFloat(f float64, bits int) string {
	abs := math.Abs(f)
	format := byte('f')
	if abs != 0 && (abs < 1e-6 || abs >= 1e21) {
		format = 'e'
	}
	s := strconv.FormatFloat(f, format, -1, bits)
	if format == 'f' && !strings.Contains(s, ".") {
		s += ".0"
	}
	return s
}

func writeJSONString(b *bytes.Buffer, s string) {
	b.WriteByte('"')
	for i := 0; i < len(s); {
		r, size := utf8.DecodeRuneInString(s[i:])
		i += size
		switch {
		case r == '"':
			b.WriteString(`\"`)
		case r == '\\':
			b.WriteString(`\\`)
		case r == '\n':
			b.WriteString(`\n`)
		case r == '\r':
			b.WriteString(`\r`)
		case r == '\t':
			b.WriteString(`\t`)
		case r < 0x20, r == utf8.RuneError && size == 1:
			if r == utf8.RuneError {
				r = 0xfffd
			}
			fmt.Fprintf(b, `\u%04x`, r)
		default:
			b.WriteRune(r)
		}
	}
	b.WriteByte('"')
}

// parseJSONAsNBT reads JSON into NBT types. JSON has no NBT types, so they are inferred:
//
//	true/false -> Byte          whole number -> Int (Long when it does not fit)
//	decimal    -> Float (Double when a Float would lose digits)
//	string     -> String        array -> List          object -> Compound
//
// A list mixing whole and decimal numbers becomes a list of the decimal type. null is an error, as NBT has
// no null. Use .snbt for exact types: Byte, Short and Long values come back as Int, and Double as Float when
// the value fits a Float.
func parseJSONAsNBT(data []byte) (any, error) {
	dec := json.NewDecoder(bytes.NewReader(bytes.TrimPrefix(data, []byte("\uFEFF"))))
	dec.UseNumber()
	var raw any
	if err := dec.Decode(&raw); err != nil {
		return nil, fmt.Errorf("JSON: %w", err)
	}
	if dec.More() {
		return nil, errors.New("JSON: more than one value in the file")
	}
	return jsonToNBT(raw, "")
}

func jsonToNBT(v any, path string) (any, error) {
	at := func() string {
		if path == "" {
			return "the root"
		}
		return path
	}
	switch x := v.(type) {
	case nil:
		return nil, fmt.Errorf("%s is null, which NBT cannot hold", at())
	case bool:
		if x {
			return uint8(1), nil
		}
		return uint8(0), nil
	case string:
		return x, nil
	case json.Number:
		return jsonNumber(x, at)
	case map[string]any:
		m := make(map[string]any, len(x))
		for k, e := range x {
			nv, err := jsonToNBT(e, joinPath(path, k))
			if err != nil {
				return nil, err
			}
			m[k] = nv
		}
		return m, nil
	case []any:
		out := make([]any, len(x))
		for i, e := range x {
			nv, err := jsonToNBT(e, fmt.Sprintf("%s[%d]", path, i))
			if err != nil {
				return nil, err
			}
			out[i] = nv
		}
		return unifyList(out, at)
	}
	return nil, fmt.Errorf("%s: unexpected JSON value %T", at(), v)
}

func joinPath(path, key string) string {
	if path == "" {
		return key
	}
	return path + "." + key
}

func jsonNumber(n json.Number, at func() string) (any, error) {
	s := n.String()
	if !strings.ContainsAny(s, ".eE") {
		if i, err := strconv.ParseInt(s, 10, 64); err == nil {
			if i >= math.MinInt32 && i <= math.MaxInt32 {
				return int32(i), nil
			}
			return i, nil
		}
		return nil, fmt.Errorf("%s: %s does not fit in a Long", at(), s)
	}
	f, err := strconv.ParseFloat(s, 64)
	if err != nil {
		return nil, fmt.Errorf("%s: %w", at(), err)
	}
	if strconv.FormatFloat(float64(float32(f)), 'g', -1, 32) == strconv.FormatFloat(f, 'g', -1, 64) {
		return float32(f), nil
	}
	return f, nil
}

// unifyList gives every element of a list one numeric type, or reports a list that mixes other types.
func unifyList(items []any, at func() string) (any, error) {
	if len(items) == 0 {
		return items, nil
	}
	rank := map[string]int{"Int": 1, "Long": 2, "Float": 3, "Double": 4}
	best, allNumbers := 0, true
	for _, e := range items {
		r, ok := rank[tagName(e)]
		if !ok {
			allNumbers = false
			break
		}
		if r > best {
			best = r
		}
	}
	if allNumbers {
		for i, e := range items {
			n, isInt := integerOf(e)
			var f float64
			if isInt {
				f = float64(n)
			} else if f32, ok := e.(float32); ok {
				f = float64(f32)
			} else {
				f = e.(float64)
			}
			switch best {
			case 1:
				items[i] = int32(n)
			case 2:
				items[i] = n
			case 3:
				items[i] = float32(f)
			case 4:
				items[i] = f
			}
		}
		return items, nil
	}
	first := tagName(items[0])
	for i, e := range items[1:] {
		if t := tagName(e); t != first {
			return nil, fmt.Errorf("%s mixes %s and %s (element %d); an NBT list holds one type", at(), first, t, i+1)
		}
	}
	return items, nil
}
