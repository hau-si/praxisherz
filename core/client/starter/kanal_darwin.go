//go:build darwin

package main

import (
	"os"
	"syscall"
	"unsafe"
)

// gegenstelleUid: getsockopt(SOL_LOCAL, LOCAL_PEERCRED) liefert struct xucred (sys/ucred.h).
func gegenstelleUid(fd int) (uint32, bool) {
	var x struct {
		Version uint32
		Uid     uint32
		Ngroups int16
		_       int16
		Groups  [16]uint32
	}
	laenge := uint32(unsafe.Sizeof(x))
	_, _, fehler := syscall.Syscall6(syscall.SYS_GETSOCKOPT, uintptr(fd), 0, 1, uintptr(unsafe.Pointer(&x)), uintptr(unsafe.Pointer(&laenge)), 0)
	return x.Uid, fehler == 0 && x.Version == 0 && laenge >= 8
}

// personAmBildschirm: Besitzer der Konsole; am Anmeldebildschirm ist das root und damit niemand.
func personAmBildschirm() (uint32, bool) {
	st, err := os.Stat("/dev/console")
	if err != nil {
		return 0, false
	}
	s, ok := st.Sys().(*syscall.Stat_t)
	return s.Uid, ok && s.Uid != 0
}
