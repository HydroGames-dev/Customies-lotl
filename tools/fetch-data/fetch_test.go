package main

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func TestSnapshotDirOnlyReplacesOwnSnapshots(t *testing.T) {
	root := t.TempDir()
	write := func(path, text string) {
		t.Helper()
		if err := writeFile(filepath.Join(root, path), []byte(text)); err != nil {
			t.Fatal(err)
		}
	}

	// Missing and empty folders are fine.
	if err := prepareSnapshotDir(filepath.Join(root, "missing")); err != nil {
		t.Fatal(err)
	}
	if err := os.Mkdir(filepath.Join(root, "empty"), 0o755); err != nil {
		t.Fatal(err)
	}
	if err := prepareSnapshotDir(filepath.Join(root, "empty")); err != nil {
		t.Fatal(err)
	}

	// Someone else's folder, even with a summary.json, is refused and kept.
	write("theirs/summary.json", `{"tool": "something else"}`)
	write("theirs/notes.txt", "keep me")
	write("plain/notes.txt", "keep me")
	for _, dir := range []string{"theirs", "plain"} {
		err := prepareSnapshotDir(filepath.Join(root, dir))
		if err == nil || !strings.Contains(err.Error(), "not a snapshot from this tool") {
			t.Errorf("%s: error %v", dir, err)
		}
		if _, err := os.Stat(filepath.Join(root, dir, "notes.txt")); err != nil {
			t.Errorf("%s: file removed", dir)
		}
	}

	// A previous snapshot is replaced.
	write("ours/summary.json", `{"tool": "`+toolName+`"}`)
	write("ours/json/items/minecraft/apple.json", "{}")
	if err := prepareSnapshotDir(filepath.Join(root, "ours")); err != nil {
		t.Fatal(err)
	}
	if _, err := os.Stat(filepath.Join(root, "ours")); !os.IsNotExist(err) {
		t.Errorf("previous snapshot kept: %v", err)
	}
}

func TestNames(t *testing.T) {
	for in, want := range map[string]string{
		"minecraft:apple":       "minecraft/apple",
		"nk:fancy:thing":        "nk/fancy_thing",
		"plain":                 "plain",
		"minecraft:con":         "minecraft/_con",
		"x:what?<>|\"*.":        "x/what______",
		"customies:Stone_Brick": "customies/Stone_Brick",
	} {
		if got := namePath(in); got != want {
			t.Errorf("namePath(%q) = %q, want %q", in, got, want)
		}
	}
	for in, want := range map[string]string{
		"BiomeDefinitionList":    "biome_definition_list",
		"CameraAimAssistPresets": "camera_aim_assist_presets",
		"AvailableCommands":      "available_commands",
	} {
		if got := snakeCase(in); got != want {
			t.Errorf("snakeCase(%q) = %q, want %q", in, got, want)
		}
	}
}
