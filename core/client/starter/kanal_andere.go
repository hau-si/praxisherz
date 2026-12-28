//go:build !linux && !darwin && !windows

package main

import (
	"errors"
	"net"
)

// Übrige Systeme: kein Telefon im Agent.
var errKeinKanal = errors.New("Telefonieren im Agent gibt es auf diesem System nicht")

func kanalOeffnen(string) (net.Listener, error) { return nil, errKeinKanal }
func kanalVerbinden(string) (net.Conn, error)   { return nil, errKeinKanal }
func gegenstelle(net.Conn) (uint32, bool)       { return 0, false }
func personAmBildschirm() (uint32, bool)        { return 0, false }

func eigenePerson() uint32 { return 0 }
