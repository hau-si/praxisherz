//go:build !windows

package main

import (
	"fmt"
	"os"
)

func main() {
	fmt.Fprintln(os.Stderr, "Dieses Programm hat nur unter Windows ein Fenster. Sonst: scripts/release-signieren (docs/SIGNIEREN.md).")
	os.Exit(2)
}
