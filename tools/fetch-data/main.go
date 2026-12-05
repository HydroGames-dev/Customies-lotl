// Command fetch-data sets up a Bedrock Dedicated Server (BDS), logs in to it with gophertunnel and saves the
// item, block and entity definitions the server sends, as JSON, binary NBT and annotated SNBT. It also reads
// and converts between those three formats.
//
// Run it through Composer from the repository root (composer bds:setup, composer bds:fetch, ...) or with
// go run . <command> from this folder. See README.md.
package main

import (
	"errors"
	"flag"
	"fmt"
	"io"
	"os"
	"path/filepath"
	"strings"

	"github.com/sandertv/gophertunnel/minecraft/protocol"
)

const usageText = `fetch-data: get item, block and entity data from Bedrock Dedicated Server

Usage: fetch-data <command> [arguments] [flags]

Commands:
  setup     Download and configure Bedrock Dedicated Server (BDS)
  run       Start the installed BDS in this console; type "stop" to shut it down
  fetch     Start BDS (or connect to --address), log in and save its data
  read      Print an .nbt, .snbt or .json file as annotated SNBT or JSON
  convert   Convert files or folders between .json, .nbt and .snbt
  version   Print the tool's protocol and BDS versions

Run "fetch-data <command> -h" for a command's flags.

Data is saved in three forms:
  json   JSON, as in behavior packs; Molang stays readable text
  nbt    binary NBT (little-endian, Bedrock's file format)
  snbt   NBT as text with the type of every value: count: 1b, // Byte

Folders: setup and fetch use bds/ and data/ under FETCH_DATA_HOME, or the
current folder when it is not set (Composer sets it to tools/fetch-data).
`

func main() {
	if len(os.Args) < 2 {
		fmt.Fprint(os.Stderr, usageText)
		os.Exit(2)
	}
	commands := map[string]func([]string) error{
		"setup":   cmdSetup,
		"run":     cmdRun,
		"fetch":   cmdFetch,
		"read":    cmdRead,
		"convert": cmdConvert,
		"version": cmdVersion,
	}
	name := os.Args[1]
	if name == "help" || name == "-h" || name == "--help" {
		fmt.Print(usageText)
		return
	}
	cmd, ok := commands[name]
	if !ok {
		fmt.Fprintf(os.Stderr, "fetch-data: unknown command %q\n\n%s", name, usageText)
		os.Exit(2)
	}
	err := cmd(os.Args[2:])
	switch {
	case err == nil:
	case errors.Is(err, flag.ErrHelp):
	case errors.As(err, new(usageError)):
		fmt.Fprintf(os.Stderr, "fetch-data %s: %v\n", name, err)
		os.Exit(2)
	default:
		fmt.Fprintf(os.Stderr, "fetch-data %s: %v\n", name, err)
		os.Exit(1)
	}
}

// usageError is a mistake in the command line; it exits with status 2.
type usageError struct{ msg string }

func (e usageError) Error() string { return e.msg }

func usageErrorf(format string, args ...any) error {
	return usageError{fmt.Sprintf(format, args...)}
}

// newFlags returns a FlagSet whose -h output starts with the command's usage line.
func newFlags(name, usage string) *flag.FlagSet {
	fs := flag.NewFlagSet(name, flag.ContinueOnError)
	fs.Usage = func() {
		fmt.Fprintf(fs.Output(), "Usage: fetch-data %s\n\nFlags:\n", usage)
		fs.PrintDefaults()
	}
	return fs
}

// parseArgs parses flags placed before, between or after positional arguments, so that
// "read FILE --to json" works as well as "read --to json FILE".
func parseArgs(fs *flag.FlagSet, args []string) ([]string, error) {
	var positional []string
	for {
		if err := fs.Parse(args); err != nil {
			if errors.Is(err, flag.ErrHelp) {
				return nil, err
			}
			return nil, usageError{err.Error()}
		}
		args = fs.Args()
		if len(args) == 0 {
			return positional, nil
		}
		positional = append(positional, args[0])
		args = args[1:]
	}
}

// homeDir is where bds/, data/ and the sign-in token live: $FETCH_DATA_HOME, or the current folder.
func homeDir() string {
	if h := os.Getenv("FETCH_DATA_HOME"); h != "" {
		return h
	}
	return "."
}

func defaultPath(name string) string {
	return filepath.Join(homeDir(), name)
}

func cmdVersion(args []string) error {
	fs := newFlags("version", "version")
	if _, err := parseArgs(fs, args); err != nil {
		return err
	}
	fmt.Printf("gophertunnel protocol: %d (Minecraft %s)\n", protocol.CurrentProtocol, protocol.CurrentVersion)
	fmt.Printf("default BDS version:   %s\n", defaultBDSVersion)
	if st, err := loadInstallState(defaultPath("bds")); err == nil {
		fmt.Printf("installed BDS:         %s (%s, %s transport, port %d)\n", st.Version, st.Platform, st.Transport, st.Port)
	} else {
		fmt.Println("installed BDS:         none (run setup)")
	}
	return nil
}

// stdinIsTerminal reports whether a person can answer a prompt.
func stdinIsTerminal() bool {
	fi, err := os.Stdin.Stat()
	return err == nil && fi.Mode()&os.ModeCharDevice != 0
}

// prompt prints a question and reads one line from standard input.
func prompt(question string) string {
	fmt.Print(question)
	var b strings.Builder
	buf := make([]byte, 1)
	for {
		n, err := os.Stdin.Read(buf)
		if n == 1 {
			if buf[0] == '\n' {
				break
			}
			b.WriteByte(buf[0])
		}
		if err == io.EOF || err != nil {
			break
		}
	}
	return strings.TrimSpace(b.String())
}
