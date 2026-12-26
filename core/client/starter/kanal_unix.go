//go:build linux || darwin

package main

// Lokaler Kanal zwischen Dienst und Programm am Symbol (dienst_telefon.go): Unix-Socket im Datenordner, den nur root beschreiben darf.
// Verbinden darf jeder, geprüft wird die Benutzerkennung, die das System zur Verbindung nennt.

import (
	"errors"
	"net"
	"os"
)

var errKeinKanal = errors.New("Telefonieren im Agent gibt es auf diesem System nicht")

func kanalOeffnen(pfad string) (net.Listener, error) {
	_ = os.Remove(pfad)
	l, err := net.Listen("unix", pfad)
	if err != nil {
		return nil, err
	}
	if err := os.Chmod(pfad, 0o666); err != nil {
		l.Close()
		return nil, err
	}
	return l, nil
}

func kanalVerbinden(pfad string) (net.Conn, error) { return net.Dial("unix", pfad) }

// eigenePerson: Benutzerkennung dieses Programms, zu vergleichen mit personAmBildschirm.
func eigenePerson() uint32 { return uint32(os.Getuid()) }

// gegenstelle: Benutzerkennung des Programms am anderen Ende.
func gegenstelle(c net.Conn) (uint32, bool) {
	u, ok := c.(*net.UnixConn)
	if !ok {
		return 0, false
	}
	roh, err := u.SyscallConn()
	if err != nil {
		return 0, false
	}
	var uid uint32
	gut := false
	if roh.Control(func(fd uintptr) { uid, gut = gegenstelleUid(int(fd)) }) != nil {
		return 0, false
	}
	return uid, gut
}
