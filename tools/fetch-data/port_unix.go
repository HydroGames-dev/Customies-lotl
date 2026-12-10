//go:build unix

package main

import (
	"context"
	"net"
	"syscall"
)

// portBindable reports whether a server can listen on the TCP port right now. It binds without SO_REUSEADDR,
// as BDS 1.26.70 does: a port the previous server left in TIME_WAIT then reads as busy. Go's own listeners
// set SO_REUSEADDR and would not notice.
func portBindable(port string) bool {
	lc := net.ListenConfig{Control: func(_, _ string, c syscall.RawConn) error {
		var err error
		if cerr := c.Control(func(fd uintptr) {
			err = syscall.SetsockoptInt(int(fd), syscall.SOL_SOCKET, syscall.SO_REUSEADDR, 0)
		}); cerr != nil {
			return cerr
		}
		return err
	}}
	l, err := lc.Listen(context.Background(), "tcp4", net.JoinHostPort("0.0.0.0", port))
	if err != nil {
		return false
	}
	_ = l.Close()
	return true
}
