//go:build linux

package main

import (
	"os"
	"strconv"
	"strings"
	"syscall"
)

func gegenstelleUid(fd int) (uint32, bool) {
	c, err := syscall.GetsockoptUcred(fd, syscall.SOL_SOCKET, syscall.SO_PEERCRED)
	if err != nil {
		return 0, false
	}
	return c.Uid, true
}

// personAmBildschirm: Benutzerkennung der aktiven Sitzung (systemd-logind); ohne Angabe oder root: niemand.
func personAmBildschirm() (uint32, bool) {
	roh, err := os.ReadFile(linuxPfad("/run/systemd/seats/seat0"))
	if err != nil {
		return 0, false
	}
	for _, z := range strings.Split(string(roh), "\n") {
		if wert, ok := strings.CutPrefix(z, "ACTIVE_UID="); ok {
			n, err := strconv.ParseUint(strings.TrimSpace(wert), 10, 32)
			return uint32(n), err == nil && n > 0
		}
	}
	return 0, false
}
