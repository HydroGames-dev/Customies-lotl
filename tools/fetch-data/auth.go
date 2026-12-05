package main

import (
	"context"
	"encoding/json"
	"fmt"
	"os"

	"github.com/sandertv/gophertunnel/minecraft/auth"
	"golang.org/x/oauth2"
)

// microsoftTokenSource signs in with a Microsoft account. The refresh token is kept in path (keep that file
// private: it signs in as you), so the device-code sign-in is needed only the first time or after it expires.
// The returned save function writes the current token back; call it when done.
func microsoftTokenSource(ctx context.Context, path string) (oauth2.TokenSource, func(), error) {
	var tok *oauth2.Token
	if data, err := os.ReadFile(path); err == nil {
		tok = new(oauth2.Token)
		if json.Unmarshal(data, tok) != nil || tok.RefreshToken == "" {
			tok = nil
		}
	}
	src := oauth2.TokenSource(nil)
	if tok != nil {
		src = auth.RefreshTokenSource(tok)
		if _, err := src.Token(); err != nil {
			fmt.Printf("The saved sign-in in %s no longer works (%v); sign in again.\n", path, err)
			src = nil
		}
	}
	if src == nil {
		fmt.Println("Sign in with the Microsoft account that owns Minecraft:")
		t, err := auth.AndroidConfig.RequestLiveTokenContext(ctx, os.Stdout)
		if err != nil {
			return nil, nil, fmt.Errorf("Microsoft sign-in: %w", err)
		}
		src = auth.RefreshTokenSource(t)
	}
	save := func() {
		t, err := src.Token()
		if err != nil {
			return
		}
		data, _ := json.Marshal(t)
		if err := writeFile(path, data); err != nil {
			fmt.Fprintf(os.Stderr, "could not save the sign-in to %s: %v\n", path, err)
			return
		}
		_ = os.Chmod(path, 0o600)
	}
	save()
	return src, save, nil
}
