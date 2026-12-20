//go:build !windows && !linux && !darwin

package main

// Kartenleser gibt es unter Windows (karte_windows.go), Linux (karte_linux.go) und macOS (karte_darwin.go); auf anderen Systemen nicht.
func neuerKartenleser() Kartenleser { return nil }
