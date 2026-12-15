package main

import (
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"testing"

	"github.com/google/uuid"
	"github.com/sandertv/gophertunnel/minecraft"
	"github.com/sandertv/gophertunnel/minecraft/protocol"
	"github.com/sandertv/gophertunnel/minecraft/protocol/packet"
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

func TestTransportByVersion(t *testing.T) {
	for _, c := range []struct {
		version string
		raknet  bool
	}{
		{"1.26.60.5", true},
		{"1.26.66.1", true},
		{"1.26.70", false},
		{"1.26.70.3", false},
		{"1.27.0.22", false},
		{"1.100.0.1", false},
	} {
		if got := hasRakNet(c.version); got != c.raknet {
			t.Errorf("hasRakNet(%q) = %v, want %v", c.version, got, c.raknet)
		}
	}
	if !versionAtLeast("1.26.70", "1.26.70.0") || versionAtLeast("1.26.9", "1.26.70") {
		t.Error("versionAtLeast compares numbers, not text, and treats missing parts as 0")
	}
}

func TestStartGameMatchesMarshalJSONWithoutVoxelShapes(t *testing.T) {
	game := minecraft.GameData{WorldName: "w", Dimensions: []protocol.DimensionDefinition{{Name: "minecraft:overworld", MinimumY: -64, HeightRange: 384}}}
	want, err := marshalJSON(game)
	if err != nil {
		t.Fatal(err)
	}
	game.VoxelShapes.Shapes = make([]protocol.VoxelShape, 3)
	got, err := marshalStartGame(game)
	if err != nil {
		t.Fatal(err)
	}
	// marshalJSON writes the empty VoxelShapes field; marshalStartGame leaves the field out and is otherwise identical.
	trimmed := regexp.MustCompile(`,\n  "VoxelShapes": \{[^{}]*\}`).ReplaceAllString(string(want), "")
	if string(got) != trimmed || strings.Contains(string(got), "VoxelShapes") {
		t.Errorf("start_game.json differs from marshalJSON beyond VoxelShapes:\n%s", got)
	}
}

func TestVoxelShapesFromLoginBecomeAPacket(t *testing.T) {
	c := captured{packets: map[string]packet.Packet{}, packetOrder: []string{"trim_data"}}
	c.packets["trim_data"] = &packet.TrimData{}
	c.game.VoxelShapes = protocol.VoxelShapes{NameMap: []protocol.VoxelShapeNameEntry{{Name: "minecraft:unit_cube", ID: 1}}, CustomShapeCount: 2}
	c.moveLoginPackets()
	pk, ok := c.packets["voxel_shapes"].(*packet.VoxelShapes)
	if !ok || len(pk.NameMap) != 1 || pk.CustomShapeCount != 2 || c.packetOrder[0] != "voxel_shapes" {
		t.Fatalf("voxel shapes not saved as a packet: %+v %v", c.packets["voxel_shapes"], c.packetOrder)
	}
	if len(c.game.VoxelShapes.NameMap) != 0 {
		t.Error("voxel shapes still in GameData")
	}
}

func TestRunValuesAreDropped(t *testing.T) {
	id := uuid.MustParse("4cde6890-3584-4cd4-84e9-bccccc0fcfdc")
	c := captured{packets: map[string]packet.Packet{"crafting_data": &packet.CraftingData{
		ShapedRecipes:          []protocol.ShapedRecipe{{RecipeID: "a", UUID: id}},
		ShapelessRecipes:       []protocol.ShapelessRecipe{{RecipeID: "b", UUID: id}},
		ShapedChemistryRecipes: []protocol.ShapedChemistryRecipe{{ShapedRecipe: protocol.ShapedRecipe{RecipeID: "c", UUID: id}}},
		MultiRecipes:           []protocol.MultiRecipe{{UUID: id, RecipeNetworkID: 7}},
	}}}
	c.game.EntityUniqueID, c.game.Time, c.game.DayCycleLockTime, c.game.WorldName = -51539607551, 9528, 9528, "Bedrock level"
	c.dropRunValues()
	pk := c.packets["crafting_data"].(*packet.CraftingData)
	for _, got := range []uuid.UUID{pk.ShapedRecipes[0].UUID, pk.ShapelessRecipes[0].UUID, pk.ShapedChemistryRecipes[0].UUID, pk.MultiRecipes[0].UUID} {
		if got != uuid.Nil {
			t.Errorf("recipe UUID kept: %s", got)
		}
	}
	if pk.ShapedRecipes[0].RecipeID != "a" || pk.MultiRecipes[0].RecipeNetworkID != 7 {
		t.Error("recipe content changed")
	}
	if c.game.EntityUniqueID != 0 || c.game.Time != 0 || c.game.DayCycleLockTime != 0 || c.game.WorldName != "Bedrock level" {
		t.Errorf("start game values: %d %d %d %q", c.game.EntityUniqueID, c.game.Time, c.game.DayCycleLockTime, c.game.WorldName)
	}
}
