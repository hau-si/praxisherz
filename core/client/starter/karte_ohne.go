//go:build !windows && !linux

package main

// Kartenleser gibt es unter Windows (winscard.dll, karte_windows.go) und Linux (Kartendienst pcscd, karte_linux.go). Unter macOS
// bräuchte der Agent die Bibliothek des Systems (PCSC.framework), die ein ohne C gebautes Programm nicht laden kann.
func neuerKartenleser() Kartenleser { return nil }
