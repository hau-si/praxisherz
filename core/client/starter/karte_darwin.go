//go:build darwin

package main

import (
	"errors"
	"fmt"
	"sync"
	"unsafe"

	"github.com/ebitengine/purego"
)

// Kartenleser unter macOS: PC/SC über die Bibliothek des Systems (PCSC.framework). Der Agent wird ohne C gebaut; die Bibliothek lädt
// er deshalb über purego (Apache-Lizenz 2.0, im Ordner vendor; Hinweis im Anhang der LICENSE). Aufbau wie unter Windows
// (karte_windows.go). In der PCSC-Fassung von macOS sind DWORD und LONG 32 Bit breit, SCARD_READERSTATE ist dicht gepackt.
// Nur gebaut, nicht auf einem Mac ausgeführt.

const (
	pcscFramework     = "/System/Library/Frameworks/PCSC.framework/PCSC"
	scardScopeSystem  = 2
	scardShareShared  = 2
	scardProtocolT0   = 1
	scardProtocolT1   = 2
	scardLeaveCard    = 0
	scardStatePresent = 0x20
	scardStateMute    = 0x200
	scardAtrMax       = 33
)

// scardReaderState entspricht SCARD_READERSTATE von macOS (gepackt: 8 + 8 + 4 + 4 + 4 + 33 = 61 Byte). Go füllt am Ende auf 64 Byte
// auf; abgefragt wird deshalb immer nur ein Leser je Aufruf (bei mehreren stimmte der Abstand der Sätze nicht).
type scardReaderState struct {
	leser     *byte
	benutzer  uintptr
	aktuell   uint32
	ereignis  uint32
	atrLaenge uint32
	atr       [scardAtrMax]byte
}

// scardIoRequest entspricht SCARD_IO_REQUEST.
type scardIoRequest struct {
	protokoll uint32
	laenge    uint32
}

var (
	pcscEinmal sync.Once
	pcscLaden  error
	pcscFn     = map[string]uintptr{}
)

// pcscBibliothek lädt die Bibliothek beim ersten Zugriff; fehlt sie oder eine Funktion, gibt es keinen Kartenleser (kein Absturz).
func pcscBibliothek() error {
	pcscEinmal.Do(func() {
		lib, err := purego.Dlopen(pcscFramework, purego.RTLD_LAZY|purego.RTLD_GLOBAL)
		if err != nil {
			pcscLaden = errors.New("Kartendienst von macOS nicht ladbar")
			return
		}
		for _, name := range []string{"SCardEstablishContext", "SCardReleaseContext", "SCardListReaders", "SCardGetStatusChange", "SCardConnect", "SCardDisconnect", "SCardTransmit"} {
			fn, err := purego.Dlsym(lib, name)
			if err != nil || fn == 0 {
				pcscLaden = errors.New("Kartendienst von macOS: " + name + " fehlt")
				return
			}
			pcscFn[name] = fn
		}
	})
	return pcscLaden
}

// pcsc ruft eine Funktion der Bibliothek auf; das Ergebnis (LONG, 32 Bit) ist 0 bei Erfolg.
func pcsc(name string, args ...uintptr) uint32 {
	r, _, _ := purego.SyscallN(pcscFn[name], args...)
	return uint32(r)
}

func scardFehler(wo string, r uint32) error { return fmt.Errorf("%s: Fehler 0x%08X", wo, r) }

// cText: Zeichenkette mit abschließender 0 (für die Bibliothek).
func cText(s string) []byte { return append([]byte(s), 0) }

type macLeser struct{ ctx int32 }

func neuerKartenleser() Kartenleser { return &macLeser{} }

func (m *macLeser) kontext() error {
	if err := pcscBibliothek(); err != nil {
		return err
	}
	if m.ctx != 0 {
		return nil
	}
	if r := pcsc("SCardEstablishContext", scardScopeSystem, 0, 0, uintptr(unsafe.Pointer(&m.ctx))); r != 0 {
		m.ctx = 0
		return scardFehler("Kartendienst von macOS", r)
	}
	return nil
}

func (m *macLeser) verwerfen() {
	if m.ctx != 0 {
		pcsc("SCardReleaseContext", uintptr(m.ctx))
		m.ctx = 0
	}
}

// leserNamen: Liste der angeschlossenen Leser (Mehrfach-Zeichenkette, durch 0 getrennt, mit doppelter 0 am Ende).
func (m *macLeser) leserNamen() ([]string, error) {
	var laenge uint32
	if r := pcsc("SCardListReaders", uintptr(m.ctx), 0, 0, uintptr(unsafe.Pointer(&laenge))); r != 0 {
		if r == 0x8010002E { // SCARD_E_NO_READERS_AVAILABLE: kein Leser angeschlossen
			return nil, nil
		}
		return nil, scardFehler("Leser auflisten", r)
	}
	if laenge < 2 || laenge > 4096 {
		return nil, nil
	}
	puffer := make([]byte, laenge)
	if r := pcsc("SCardListReaders", uintptr(m.ctx), 0, uintptr(unsafe.Pointer(&puffer[0])), uintptr(unsafe.Pointer(&laenge))); r != 0 {
		return nil, scardFehler("Leser auflisten", r)
	}
	return mehrfachText(puffer, int(laenge)), nil
}

// mehrfachText zerlegt eine Mehrfach-Zeichenkette in ihre Teile.
func mehrfachText(puffer []byte, laenge int) []string {
	var namen []string
	start := 0
	for i := 0; i < laenge && i < len(puffer); i++ {
		if puffer[i] != 0 {
			continue
		}
		if i > start {
			namen = append(namen, string(puffer[start:i]))
		}
		start = i + 1
	}
	return namen
}

func (m *macLeser) Lesen() ([]Leserstand, error) {
	if err := m.kontext(); err != nil {
		return nil, err
	}
	namen, err := m.leserNamen()
	if err != nil {
		m.verwerfen() // z. B. Dienst neu gestartet: beim nächsten Mal neu verbinden
		return nil, err
	}
	if len(namen) > 8 {
		namen = namen[:8]
	}
	out := make([]Leserstand, 0, len(namen))
	for _, n := range namen {
		name := cText(n)
		stand := scardReaderState{leser: &name[0]}
		// Frist 0 und „Zustand unbekannt“: liefert sofort den jetzigen Zustand des Lesers.
		if r := pcsc("SCardGetStatusChange", uintptr(m.ctx), 0, uintptr(unsafe.Pointer(&stand)), 1); r != 0 {
			m.verwerfen()
			return nil, scardFehler("Leser abfragen", r)
		}
		// Obere 16 Bit: Zahl der Ereignisse (Auflegen, Abnehmen) des Lesers, soweit macOS sie meldet.
		l := Leserstand{Name: n, Zaehler: uint16(stand.ereignis >> 16)}
		if stand.ereignis&scardStatePresent != 0 && stand.ereignis&scardStateMute == 0 && stand.atrLaenge > 0 && stand.atrLaenge <= scardAtrMax {
			l.Karte = true
			l.ATR = append([]byte(nil), stand.atr[:stand.atrLaenge]...)
		}
		out = append(out, l)
	}
	return out, nil
}

type macKarte struct {
	karte     int32
	protokoll uint32
}

func (m *macLeser) Verbinden(leser string) (Kartenverbindung, error) {
	if err := m.kontext(); err != nil {
		return nil, err
	}
	if leser == "" {
		return nil, errors.New("Lesername unbrauchbar")
	}
	name := cText(leser)
	k := &macKarte{}
	if r := pcsc("SCardConnect", uintptr(m.ctx), uintptr(unsafe.Pointer(&name[0])), scardShareShared, scardProtocolT0|scardProtocolT1,
		uintptr(unsafe.Pointer(&k.karte)), uintptr(unsafe.Pointer(&k.protokoll))); r != 0 {
		return nil, scardFehler("Karte verbinden", r)
	}
	return k, nil
}

func (k *macKarte) Senden(apdu []byte) ([]byte, error) {
	if len(apdu) == 0 {
		return nil, errors.New("leerer Befehl")
	}
	sende := scardIoRequest{protokoll: k.protokoll, laenge: 8}
	antwort := make([]byte, 512)
	laenge := uint32(len(antwort))
	if r := pcsc("SCardTransmit", uintptr(k.karte), uintptr(unsafe.Pointer(&sende)), uintptr(unsafe.Pointer(&apdu[0])), uintptr(len(apdu)),
		0, uintptr(unsafe.Pointer(&antwort[0])), uintptr(unsafe.Pointer(&laenge))); r != 0 {
		return nil, scardFehler("Karte ansprechen", r)
	}
	if laenge > uint32(len(antwort)) {
		return nil, errors.New("Antwort der Karte zu lang")
	}
	return antwort[:laenge], nil
}

func (k *macKarte) Schliessen() {
	if k.karte != 0 {
		pcsc("SCardDisconnect", uintptr(k.karte), scardLeaveCard)
		k.karte = 0
	}
}
