//go:build linux

package main

import (
	"bytes"
	"encoding/binary"
	"errors"
	"fmt"
	"io"
	"net"
	"os"
	"time"
)

// Kartenleser unter Linux: PC/SC über den Kartendienst pcscd (Paket „pcscd“ der Distribution, dazu der Treiber „libccid“).
// Der Agent spricht das Protokoll des Dienstes selbst über dessen Socket (Fassung 4:4 von pcsc-lite, winscard_msg.h) und braucht
// deshalb keine C-Bibliothek. Der Dienst startet beim ersten Zugriff von selbst (systemd-Socket). Der Agent läuft als root und
// darf den Dienst ohne Rückfrage nutzen. Geprüft mit pcscd 2.0 und einem nachgestellten Leser; nicht mit echtem Leser.

const (
	pcscSocket       = "/run/pcscd/pcscd.comm"
	pcscFrist        = 6 * time.Second
	pcscLeserName    = 128 // MAX_READERNAME
	pcscLeserPlaetze = 16  // PCSCLITE_MAX_READERS_CONTEXTS
	pcscLeserSatz    = 184 // sizeof(READER_STATE): Name 128, Zähler, Zustand, Freigabe je 4, ATR 33 (+3 Füllbytes), ATR-Länge 4, Protokoll 4
	pcscAtrMax       = 33

	pcscKontext     = 0x01
	pcscVerbinden   = 0x04
	pcscTrennen     = 0x06
	pcscSenden      = 0x09
	pcscFassung     = 0x11
	pcscLeserStand  = 0x12
	pcscKartePraes  = 0x0004 // SCARD_PRESENT
	pcscKarteStrom  = 0x0010 // SCARD_POWERED
	pcscScopeSystem = 2
	pcscGeteilt     = 2 // SCARD_SHARE_SHARED
	pcscT0          = 1
	pcscT1          = 2
	pcscAntwortMax  = 512
)

type linuxLeser struct {
	leitung net.Conn
	kontext uint32
}

func neuerKartenleser() Kartenleser { return &linuxLeser{} }

func pcscPfad() string {
	if p := os.Getenv("PCSCLITE_CSOCK_NAME"); p != "" {
		return p
	}
	return pcscSocket
}

func pcscFehler(wo string, rv uint32) error { return fmt.Errorf("%s: Fehler 0x%08X", wo, rv) }

// anfrage: Kopf (Länge des Satzes, Befehl), danach der Satz und – nur beim Senden an die Karte – die Daten dahinter (sie zählen
// nicht zur Länge im Kopf); die Antwort ist derselbe Satz mit den Ergebnissen (ohne Kopf).
func (l *linuxLeser) anfrage(befehl uint32, satz []byte, antwort []byte, daten ...byte) error {
	_ = l.leitung.SetDeadline(time.Now().Add(pcscFrist))
	kopf := make([]byte, 8, 8+len(satz)+len(daten))
	binary.LittleEndian.PutUint32(kopf[0:], uint32(len(satz)))
	binary.LittleEndian.PutUint32(kopf[4:], befehl)
	if _, err := l.leitung.Write(append(append(kopf, satz...), daten...)); err != nil {
		return err
	}
	_, err := io.ReadFull(l.leitung, antwort)
	return err
}

func (l *linuxLeser) verwerfen() {
	if l.leitung != nil {
		_ = l.leitung.Close()
		l.leitung = nil
	}
	l.kontext = 0
}

// verbinden: Leitung zum Dienst, Fassung abstimmen, Kontext anlegen. Ein Kontext gehört zu genau einer Leitung.
func (l *linuxLeser) verbinden() error {
	if l.leitung != nil {
		return nil
	}
	c, err := net.DialTimeout("unix", pcscPfad(), pcscFrist)
	if err != nil {
		return errors.New("Kartendienst pcscd nicht erreichbar (Paket pcscd installiert?)")
	}
	l.leitung = c
	// Fassung 4:4 kennen alle Dienste seit pcsc-lite 1.8.9; neuere (4:5) nehmen sie weiter an. Lehnt einer ab, mit 4:5 erneut.
	var letzter error
	for _, klein := range []int32{4, 5} {
		satz := make([]byte, 12)
		binary.LittleEndian.PutUint32(satz[0:], 4)
		binary.LittleEndian.PutUint32(satz[4:], uint32(klein))
		if err := l.anfrage(pcscFassung, satz, satz); err != nil {
			l.verwerfen()
			return err
		}
		if rv := binary.LittleEndian.Uint32(satz[8:]); rv != 0 {
			letzter = pcscFehler("Kartendienst (Fassung)", rv)
			continue
		}
		letzter = nil
		break
	}
	if letzter != nil {
		l.verwerfen()
		return letzter
	}
	satz := make([]byte, 12)
	binary.LittleEndian.PutUint32(satz[0:], pcscScopeSystem)
	if err := l.anfrage(pcscKontext, satz, satz); err != nil {
		l.verwerfen()
		return err
	}
	if rv := binary.LittleEndian.Uint32(satz[8:]); rv != 0 {
		l.verwerfen()
		return pcscFehler("Kartendienst", rv)
	}
	l.kontext = binary.LittleEndian.Uint32(satz[4:])
	return nil
}

func (l *linuxLeser) Lesen() ([]Leserstand, error) {
	if err := l.verbinden(); err != nil {
		return nil, err
	}
	liste := make([]byte, pcscLeserPlaetze*pcscLeserSatz)
	if err := l.anfrage(pcscLeserStand, nil, liste); err != nil {
		l.verwerfen() // Dienst beendet oder neu gestartet: beim nächsten Mal neu verbinden
		return nil, err
	}
	return pcscLeserLesen(liste), nil
}

// pcscLeserLesen wertet die Liste der Leserplätze aus (leere Plätze haben keinen Namen).
func pcscLeserLesen(liste []byte) []Leserstand {
	var out []Leserstand
	for i := 0; i+pcscLeserSatz <= len(liste) && len(out) < 8; i += pcscLeserSatz {
		s := liste[i : i+pcscLeserSatz]
		ende := bytes.IndexByte(s[:pcscLeserName], 0)
		if ende <= 0 {
			continue
		}
		stand := Leserstand{Name: string(s[:ende]), Zaehler: uint16(binary.LittleEndian.Uint32(s[128:]))}
		zustand := binary.LittleEndian.Uint32(s[132:])
		laenge := binary.LittleEndian.Uint32(s[176:])
		if zustand&pcscKartePraes != 0 && zustand&pcscKarteStrom != 0 && laenge > 0 && laenge <= pcscAtrMax {
			stand.Karte = true
			stand.ATR = append([]byte(nil), s[140:140+laenge]...)
		}
		out = append(out, stand)
	}
	return out
}

type linuxKarte struct {
	leser     *linuxLeser
	karte     uint32
	protokoll uint32
}

func (l *linuxLeser) Verbinden(leser string) (Kartenverbindung, error) {
	if err := l.verbinden(); err != nil {
		return nil, err
	}
	if len(leser) == 0 || len(leser) >= pcscLeserName {
		return nil, errors.New("Lesername unbrauchbar")
	}
	// connect_struct: Kontext, Lesername (128), Freigabe, gewünschte Protokolle, Karte, aktives Protokoll, Ergebnis
	satz := make([]byte, 4+pcscLeserName+20)
	binary.LittleEndian.PutUint32(satz[0:], l.kontext)
	copy(satz[4:], leser)
	binary.LittleEndian.PutUint32(satz[132:], pcscGeteilt)
	binary.LittleEndian.PutUint32(satz[136:], pcscT0|pcscT1)
	if err := l.anfrage(pcscVerbinden, satz, satz); err != nil {
		l.verwerfen()
		return nil, err
	}
	if rv := binary.LittleEndian.Uint32(satz[148:]); rv != 0 {
		return nil, pcscFehler("Karte verbinden", rv)
	}
	return &linuxKarte{leser: l, karte: binary.LittleEndian.Uint32(satz[140:]), protokoll: binary.LittleEndian.Uint32(satz[144:])}, nil
}

func (k *linuxKarte) Senden(apdu []byte) ([]byte, error) {
	if len(apdu) == 0 {
		return nil, errors.New("leerer Befehl")
	}
	l := k.leser
	if l.leitung == nil || k.karte == 0 {
		return nil, errors.New("Verbindung zur Karte beendet")
	}
	// transmit_struct (32 Byte): Karte, Sende-Protokoll und -Länge, Länge des Befehls, Empfangs-Protokoll und -Länge, Platz für die
	// Antwort, Ergebnis; dahinter der Befehl. Antwort: derselbe Satz, dahinter die Antwort der Karte.
	satz := make([]byte, 32)
	binary.LittleEndian.PutUint32(satz[0:], k.karte)
	binary.LittleEndian.PutUint32(satz[4:], k.protokoll)
	binary.LittleEndian.PutUint32(satz[8:], 8)
	binary.LittleEndian.PutUint32(satz[12:], uint32(len(apdu)))
	binary.LittleEndian.PutUint32(satz[16:], k.protokoll)
	binary.LittleEndian.PutUint32(satz[20:], 8)
	binary.LittleEndian.PutUint32(satz[24:], pcscAntwortMax)
	kopf := make([]byte, 32)
	if err := l.anfrage(pcscSenden, satz, kopf, apdu...); err != nil {
		l.verwerfen()
		return nil, err
	}
	if rv := binary.LittleEndian.Uint32(kopf[28:]); rv != 0 {
		return nil, pcscFehler("Karte ansprechen", rv)
	}
	laenge := binary.LittleEndian.Uint32(kopf[24:])
	if laenge > pcscAntwortMax {
		l.verwerfen()
		return nil, errors.New("Antwort der Karte zu lang")
	}
	antwort := make([]byte, laenge)
	if _, err := io.ReadFull(l.leitung, antwort); err != nil {
		l.verwerfen()
		return nil, err
	}
	return antwort, nil
}

func (k *linuxKarte) Schliessen() {
	if k.karte == 0 || k.leser.leitung == nil {
		k.karte = 0
		return
	}
	satz := make([]byte, 12) // disconnect_struct: Karte, was mit ihr geschieht (0 = bleibt wie sie ist), Ergebnis
	binary.LittleEndian.PutUint32(satz[0:], k.karte)
	if err := k.leser.anfrage(pcscTrennen, satz, satz); err != nil {
		k.leser.verwerfen()
	}
	k.karte = 0
}
