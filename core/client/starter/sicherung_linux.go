package main

import (
	"os"
	"path/filepath"
	"strconv"
	"strings"
	"syscall"
)

// prozessNiedrig: Rechenzeit und Platte erst nach allen anderen (alle Fäden dieses Prozesses; das Leseprogramm erbt es).
func prozessNiedrig() {
	faeden, _ := os.ReadDir("/proc/self/task")
	for _, f := range faeden {
		if id, err := strconv.Atoi(f.Name()); err == nil {
			_ = syscall.Setpriority(syscall.PRIO_PROCESS, id, 10)
			_, _, _ = syscall.Syscall(syscall.SYS_IOPRIO_SET, 1, uintptr(id), 3<<13) // Klasse „idle“
		}
	}
}

func prozessNamen() []string {
	var namen []string
	dateien, _ := filepath.Glob("/proc/[0-9]*/comm")
	for _, d := range dateien {
		if b, err := os.ReadFile(d); err == nil {
			namen = append(namen, strings.TrimSpace(string(b)))
		}
	}
	return namen
}
