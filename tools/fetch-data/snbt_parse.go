package main

import (
	"fmt"
	"math"
	"reflect"
	"regexp"
	"strconv"
	"strings"
	"unicode/utf8"
)

// parseSNBT reads SNBT into the Go types gophertunnel's nbt package encodes (see snbt_write.go). It accepts
// what encodeSNBT writes and ordinary SNBT:
//
//   - "// ..." and "/* ... */" comments, so the type comments are ignored;
//   - bare or quoted ('...' or "...") keys and strings;
//   - number suffixes b, s, L, f, d in either case; a whole number without one is an Int and a decimal
//     number without one is a Double; true and false are Bytes;
//   - [B; ...], [I; ...] and [L; ...] arrays, and the [S; ...], [F; ...] and [D; ...] lists that earlier
//     versions of this tool wrote;
//   - a trailing comma after the last entry.
//
// A list must hold one tag type, as in NBT.
func parseSNBT(src string) (any, error) {
	p := &snbtParser{src: strings.TrimPrefix(src, "\uFEFF")}
	if err := p.skip(); err != nil {
		return nil, err
	}
	if p.pos >= len(p.src) {
		return nil, p.errorf("the file holds no value")
	}
	v, err := p.value()
	if err != nil {
		return nil, err
	}
	if err := p.skip(); err != nil {
		return nil, err
	}
	if p.pos < len(p.src) {
		return nil, p.errorf("unexpected %q after the end of the value", p.peekText())
	}
	return v, nil
}

type snbtParser struct {
	src string
	pos int
}

// errorf reports an error at the current position as line:column.
func (p *snbtParser) errorf(format string, args ...any) error {
	line, col := 1, 1
	for i := 0; i < p.pos && i < len(p.src); i++ {
		if p.src[i] == '\n' {
			line++
			col = 1
		} else {
			col++
		}
	}
	return fmt.Errorf("SNBT line %d, column %d: %s", line, col, fmt.Sprintf(format, args...))
}

func (p *snbtParser) peekText() string {
	end := p.pos + 12
	if end > len(p.src) {
		end = len(p.src)
	}
	return p.src[p.pos:end]
}

// skip passes whitespace and comments.
func (p *snbtParser) skip() error {
	for p.pos < len(p.src) {
		c := p.src[p.pos]
		switch {
		case c == ' ' || c == '\t' || c == '\n' || c == '\r':
			p.pos++
		case strings.HasPrefix(p.src[p.pos:], "//"):
			end := strings.IndexByte(p.src[p.pos:], '\n')
			if end < 0 {
				p.pos = len(p.src)
			} else {
				p.pos += end + 1
			}
		case strings.HasPrefix(p.src[p.pos:], "/*"):
			end := strings.Index(p.src[p.pos+2:], "*/")
			if end < 0 {
				return p.errorf("a /* comment is never closed")
			}
			p.pos += end + 4
		default:
			return nil
		}
	}
	return nil
}

func (p *snbtParser) value() (any, error) {
	if p.pos >= len(p.src) {
		return nil, p.errorf("the text ends where a value was expected")
	}
	switch c := p.src[p.pos]; c {
	case '{':
		return p.compound()
	case '[':
		return p.list()
	case '"', '\'':
		return p.quoted()
	default:
		start := p.pos
		token := p.bare()
		if token == "" {
			return nil, p.errorf("unexpected %q where a value was expected", p.peekText())
		}
		v, err := bareValue(token)
		if err != nil {
			p.pos = start
			return nil, p.errorf("%v", err)
		}
		return v, nil
	}
}

func (p *snbtParser) bare() string {
	start := p.pos
	for p.pos < len(p.src) && isBareChar(p.src[p.pos]) {
		p.pos++
	}
	return p.src[start:p.pos]
}

func (p *snbtParser) quoted() (string, error) {
	quote := p.src[p.pos]
	p.pos++
	var b strings.Builder
	for p.pos < len(p.src) {
		c := p.src[p.pos]
		switch {
		case c == quote:
			p.pos++
			return b.String(), nil
		case c == '\\':
			if p.pos+1 >= len(p.src) {
				return "", p.errorf("a string ends with a backslash")
			}
			e := p.src[p.pos+1]
			p.pos += 2
			switch e {
			case '\\', '"', '\'':
				b.WriteByte(e)
			case 'n':
				b.WriteByte('\n')
			case 'r':
				b.WriteByte('\r')
			case 't':
				b.WriteByte('\t')
			case 'b':
				b.WriteByte('\b')
			case 'f':
				b.WriteByte('\f')
			case 's':
				b.WriteByte(' ')
			case 'u', 'U', 'x':
				n := map[byte]int{'x': 2, 'u': 4, 'U': 8}[e]
				if p.pos+n > len(p.src) {
					return "", p.errorf(`\%c needs %d hex digits`, e, n)
				}
				r, err := strconv.ParseUint(p.src[p.pos:p.pos+n], 16, 32)
				if err != nil || !utf8.ValidRune(rune(r)) {
					return "", p.errorf(`\%c%s is not a character`, e, p.src[p.pos:p.pos+n])
				}
				b.WriteRune(rune(r))
				p.pos += n
			default:
				p.pos -= 2
				return "", p.errorf(`unknown escape \%c in a string`, e)
			}
		default:
			b.WriteByte(c)
			p.pos++
		}
	}
	return "", p.errorf("a string is never closed")
}

func (p *snbtParser) compound() (any, error) {
	p.pos++ // {
	m := map[string]any{}
	for {
		if err := p.skip(); err != nil {
			return nil, err
		}
		if p.pos >= len(p.src) {
			return nil, p.errorf("a compound is never closed with }")
		}
		if p.src[p.pos] == '}' {
			p.pos++
			return m, nil
		}
		keyPos := p.pos
		var key string
		if c := p.src[p.pos]; c == '"' || c == '\'' {
			k, err := p.quoted()
			if err != nil {
				return nil, err
			}
			key = k
		} else if key = p.bare(); key == "" {
			return nil, p.errorf("expected a key or }, found %q (quote keys that contain other characters than A-Z a-z 0-9 _ - . +)", p.peekText())
		}
		if err := p.skip(); err != nil {
			return nil, err
		}
		if p.pos >= len(p.src) || p.src[p.pos] != ':' {
			return nil, p.errorf("expected : after the key %q", key)
		}
		p.pos++
		if err := p.skip(); err != nil {
			return nil, err
		}
		v, err := p.value()
		if err != nil {
			return nil, err
		}
		if _, dup := m[key]; dup {
			p.pos = keyPos
			return nil, p.errorf("the key %q appears twice in one compound", key)
		}
		m[key] = v
		if err := p.skip(); err != nil {
			return nil, err
		}
		if p.pos < len(p.src) && p.src[p.pos] == ',' {
			p.pos++
			continue
		}
		if p.pos < len(p.src) && p.src[p.pos] == '}' {
			p.pos++
			return m, nil
		}
		switch {
		case p.pos >= len(p.src):
			return nil, p.errorf("a compound is never closed with }")
		case p.src[p.pos] == ':':
			return nil, p.errorf("unexpected : after %q: quote keys that contain a colon, such as \"minecraft:icon\"", key)
		}
		return nil, p.errorf("expected , or } after the value of %q", key)
	}
}

// typedPrefix reports the letter of a [X; prefix at the current position (just after '[').
func (p *snbtParser) typedPrefix() (byte, bool) {
	if p.pos >= len(p.src) || !strings.ContainsRune("BILSFDbilsfd", rune(p.src[p.pos])) {
		return 0, false
	}
	q := p.pos + 1
	for q < len(p.src) && (p.src[q] == ' ' || p.src[q] == '\t') {
		q++
	}
	if q >= len(p.src) || p.src[q] != ';' {
		return 0, false
	}
	letter := p.src[p.pos] &^ 0x20 // upper case
	p.pos = q + 1
	return letter, true
}

func (p *snbtParser) list() (any, error) {
	p.pos++ // [
	if err := p.skip(); err != nil {
		return nil, err
	}
	letter, typed := p.typedPrefix()
	var items []any
	var itemPos []int
	for {
		if err := p.skip(); err != nil {
			return nil, err
		}
		if p.pos >= len(p.src) {
			return nil, p.errorf("a list is never closed with ]")
		}
		if p.src[p.pos] == ']' {
			p.pos++
			break
		}
		itemPos = append(itemPos, p.pos)
		v, err := p.value()
		if err != nil {
			return nil, err
		}
		items = append(items, v)
		if err := p.skip(); err != nil {
			return nil, err
		}
		if p.pos < len(p.src) && p.src[p.pos] == ',' {
			p.pos++
			continue
		}
		if p.pos < len(p.src) && p.src[p.pos] == ']' {
			p.pos++
			break
		}
		if p.pos >= len(p.src) {
			return nil, p.errorf("a list is never closed with ]")
		}
		return nil, p.errorf("expected , or ] in a list")
	}
	if typed {
		return p.typedList(letter, items, itemPos)
	}
	if items == nil {
		return []any{}, nil
	}
	first := tagName(items[0])
	for i, v := range items[1:] {
		if t := tagName(v); t != first {
			p.pos = itemPos[i+1]
			return nil, p.errorf("this list holds %s and %s; every element of an NBT list has the same type", first, t)
		}
	}
	return items, nil
}

// typedList builds a [B;]/[I;]/[L;] array, or a list for the legacy [S;]/[F;]/[D;] forms.
func (p *snbtParser) typedList(letter byte, items []any, itemPos []int) (any, error) {
	fail := func(i int, want string) (any, error) {
		p.pos = itemPos[i]
		return nil, p.errorf("[%c; ...] holds %s, which is not a %s", letter, tagName(items[i]), want)
	}
	switch letter {
	case 'B', 'I', 'L':
		var elem reflect.Type
		var lo, hi int64
		switch letter {
		case 'B':
			elem, lo, hi = reflect.TypeOf(uint8(0)), math.MinInt8, math.MaxUint8
		case 'I':
			elem, lo, hi = reflect.TypeOf(int32(0)), math.MinInt32, math.MaxInt32
		default:
			elem, lo, hi = reflect.TypeOf(int64(0)), math.MinInt64, math.MaxInt64
		}
		arr := reflect.New(reflect.ArrayOf(len(items), elem)).Elem()
		for i, v := range items {
			n, ok := integerOf(v)
			if !ok || n < lo || n > hi {
				return fail(i, "whole number in range")
			}
			if letter == 'B' {
				arr.Index(i).SetUint(uint64(uint8(n)))
			} else {
				arr.Index(i).SetInt(n)
			}
		}
		return arr.Interface(), nil
	case 'S':
		out := make([]any, len(items))
		for i, v := range items {
			n, ok := integerOf(v)
			if !ok || n < math.MinInt16 || n > math.MaxInt16 {
				return fail(i, "Short")
			}
			out[i] = int16(n)
		}
		return out, nil
	default: // F, D
		out := make([]any, len(items))
		for i, v := range items {
			var f float64
			switch x := v.(type) {
			case float32:
				f = float64(x)
			case float64:
				f = x
			default:
				n, ok := integerOf(v)
				if !ok {
					return fail(i, "number")
				}
				f = float64(n)
			}
			if letter == 'F' {
				out[i] = float32(f)
			} else {
				out[i] = f
			}
		}
		return out, nil
	}
}

func integerOf(v any) (int64, bool) {
	switch x := v.(type) {
	case uint8:
		return int64(x), true
	case int16:
		return int64(x), true
	case int32:
		return int64(x), true
	case int64:
		return x, true
	}
	return 0, false
}

var (
	intPattern   = regexp.MustCompile(`^[-+]?[0-9]+$`)
	floatPattern = regexp.MustCompile(`^[-+]?([0-9]+\.?[0-9]*|\.[0-9]+)([eE][-+]?[0-9]+)?$`)
)

// bareValue interprets an unquoted token: a number with or without a type suffix, true/false, or a string.
func bareValue(t string) (any, error) {
	switch t {
	case "true":
		return uint8(1), nil
	case "false":
		return uint8(0), nil
	}
	if len(t) > 1 {
		body := t[:len(t)-1]
		switch t[len(t)-1] {
		case 'b', 'B':
			if intPattern.MatchString(body) {
				n, err := strconv.ParseInt(body, 10, 64)
				if err != nil || n < math.MinInt8 || n > math.MaxUint8 {
					return nil, fmt.Errorf("%s is out of range for a Byte (-128 to 255)", t)
				}
				return uint8(n), nil
			}
		case 's', 'S':
			if intPattern.MatchString(body) {
				n, err := strconv.ParseInt(body, 10, 16)
				if err != nil {
					return nil, fmt.Errorf("%s is out of range for a Short", t)
				}
				return int16(n), nil
			}
		case 'l', 'L':
			if intPattern.MatchString(body) {
				n, err := strconv.ParseInt(body, 10, 64)
				if err != nil {
					return nil, fmt.Errorf("%s is out of range for a Long", t)
				}
				return n, nil
			}
		case 'f', 'F':
			if f, ok := floatToken(body, 32); ok {
				return float32(f), nil
			}
		case 'd', 'D':
			if f, ok := floatToken(body, 64); ok {
				return f, nil
			}
		}
	}
	if intPattern.MatchString(t) {
		n, err := strconv.ParseInt(t, 10, 32)
		if err != nil {
			return nil, fmt.Errorf("%s does not fit in an Int; add the L suffix for a Long", t)
		}
		return int32(n), nil
	}
	if floatPattern.MatchString(t) && strings.ContainsAny(t, ".eE") {
		f, _ := strconv.ParseFloat(t, 64)
		return f, nil
	}
	return t, nil
}

func floatToken(body string, bits int) (float64, bool) {
	switch body {
	case "NaN":
		return math.NaN(), true
	case "Infinity", "+Infinity":
		return math.Inf(1), true
	case "-Infinity":
		return math.Inf(-1), true
	}
	if !floatPattern.MatchString(body) {
		return 0, false
	}
	f, err := strconv.ParseFloat(body, bits)
	return f, err == nil
}
