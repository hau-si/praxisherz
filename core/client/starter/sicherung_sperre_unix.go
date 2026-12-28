//go:build !windows

package main

import (
	"errors"
	"os"
	"syscall"
)

// sperreNehmen: errSperre = ein anderer hält sie gerade
func sperreNehmen(pfad string) (func(), error) {
	f, err := os.OpenFile(pfad, os.O_CREATE|os.O_RDWR|syscall.O_NOFOLLOW, 0o600)
	if err != nil {
		return nil, err
	}
	if err := syscall.Flock(int(f.Fd()), syscall.LOCK_EX|syscall.LOCK_NB); err != nil {
		_ = f.Close()
		if errors.Is(err, syscall.EWOULDBLOCK) || errors.Is(err, syscall.EINTR) {
			return nil, errSperre
		}
		return nil, err
	}
	return func() { _ = f.Close() }, nil
}
