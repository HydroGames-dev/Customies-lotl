package main

import (
	"fmt"
	"io/fs"
	"os"
	"path/filepath"
	"strings"

	"github.com/sandertv/gophertunnel/minecraft/nbt"
)

func cmdRead(args []string) error {
	flags := newFlags("read", "read FILE [--to snbt|json] [--plain] [--encoding auto|little|network|big]")
	to := flags.String("to", formatSNBT, "output: snbt (NBT with a type comment on every value) or json")
	plain := flags.Bool("plain", false, "SNBT without the type comments")
	encoding := flags.String("encoding", "auto", "how a binary NBT file is encoded: auto, "+encodingNames())
	positional, err := parseArgs(flags, args)
	if err != nil {
		return err
	}
	if len(positional) != 1 {
		return usageErrorf("give one file to read")
	}
	if *to != formatSNBT && *to != formatJSON {
		return usageErrorf("--to must be snbt or json; use convert to write binary NBT")
	}
	path := positional[0]
	v, note, err := loadValue(path, *encoding)
	if err != nil {
		return fmt.Errorf("%s: %w", path, err)
	}
	var out []byte
	if *to == formatJSON {
		out, err = marshalJSON(v)
	} else {
		var s string
		s, err = encodeSNBT(v, SNBTOptions{Comments: !*plain, Header: headerFor(path, note, *plain)})
		out = []byte(s)
	}
	if err != nil {
		return err
	}
	_, err = os.Stdout.Write(out)
	return err
}

func headerFor(path, note string, plain bool) []string {
	if plain {
		return nil
	}
	return []string{fmt.Sprintf("%s (read as %s)", filepath.Base(path), note)}
}

func cmdConvert(args []string) error {
	flags := newFlags("convert", "convert INPUT [OUTPUT] [--to json|nbt|snbt] [--encoding little|network|big]")
	to := flags.String("to", "", "output format: json, nbt or snbt (default: from OUTPUT's extension)")
	encoding := flags.String("encoding", "little", "encoding of written .nbt files: "+encodingNames())
	inputEncoding := flags.String("input-encoding", "auto", "encoding of binary NBT input: auto, "+encodingNames())
	positional, err := parseArgs(flags, args)
	if err != nil {
		return err
	}
	if len(positional) < 1 || len(positional) > 2 {
		return usageErrorf("give INPUT and optionally OUTPUT")
	}
	enc, err := lookupEncoding(*encoding)
	if err != nil {
		return err
	}
	in := positional[0]
	out := ""
	if len(positional) == 2 {
		out = positional[1]
	}
	if *to != "" && *to != formatJSON && *to != formatNBT && *to != formatSNBT {
		return usageErrorf("--to must be json, nbt or snbt")
	}
	info, err := os.Stat(in)
	if err != nil {
		return err
	}

	if !info.IsDir() {
		format := *to
		if format == "" {
			if out == "" {
				return usageErrorf("give OUTPUT or --to")
			}
			f, ok := formatOfPath(out)
			if !ok {
				return usageErrorf("cannot tell the format of %s: end it in .json, .nbt or .snbt, or give --to", out)
			}
			format = f
		}
		if out == "" {
			out = strings.TrimSuffix(in, filepath.Ext(in)) + extensionOf(format)
		}
		if sameFile(in, out) {
			return usageErrorf("%s would overwrite the input", out)
		}
		if err := convertFile(in, out, format, *inputEncoding, enc); err != nil {
			return err
		}
		fmt.Printf("%s -> %s\n", in, out)
		return nil
	}

	// A folder: convert every .json, .nbt, .dat, .mcstructure and .snbt file below it.
	if *to == "" {
		return usageErrorf("converting a folder needs --to")
	}
	if out == "" {
		out = strings.TrimRight(in, `/\`) + "-" + *to
	}
	var converted, failed int
	err = filepath.WalkDir(in, func(path string, d fs.DirEntry, err error) error {
		if err != nil {
			return err
		}
		if d.IsDir() {
			if sameFile(path, out) {
				return filepath.SkipDir
			}
			return nil
		}
		format, ok := formatOfPath(path)
		if !ok || format == *to {
			return nil
		}
		rel, err := filepath.Rel(in, path)
		if err != nil {
			return err
		}
		target := filepath.Join(out, strings.TrimSuffix(rel, filepath.Ext(rel))+extensionOf(*to))
		if err := convertFile(path, target, *to, *inputEncoding, enc); err != nil {
			fmt.Fprintf(os.Stderr, "skipped %s: %v\n", path, err)
			failed++
			return nil
		}
		converted++
		return nil
	})
	if err != nil {
		return err
	}
	fmt.Printf("converted %d files into %s\n", converted, out)
	if failed > 0 {
		return fmt.Errorf("%d files could not be converted", failed)
	}
	return nil
}

func convertFile(in, out, format, inputEncoding string, enc nbt.Encoding) error {
	v, note, err := loadValue(in, inputEncoding)
	if err != nil {
		return fmt.Errorf("%s: %w", in, err)
	}
	data, err := renderValue(v, format, enc, []string{fmt.Sprintf("converted from %s (%s)", filepath.Base(in), note)})
	if err != nil {
		return fmt.Errorf("%s: %w", in, err)
	}
	return writeFile(out, data)
}

// sameFile reports whether two paths name the same file. Case is ignored, as on Windows.
func sameFile(a, b string) bool {
	x, err1 := filepath.Abs(a)
	y, err2 := filepath.Abs(b)
	return err1 == nil && err2 == nil && strings.EqualFold(filepath.Clean(x), filepath.Clean(y))
}
