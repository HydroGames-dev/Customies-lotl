//go:build !unix

package main

// portBindable reports whether a server can listen on the TCP port. Windows lets a server bind a port in
// TIME_WAIT, so only a running server makes it busy, and BDS reports that itself.
func portBindable(string) bool { return true }
