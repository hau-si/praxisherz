//go:build windows

package main

// Lokaler Kanal unter Windows (dienst_telefon.go, ton_skript.go): Named Pipe mit überlappter Ein- und Ausgabe als net.Listener und net.Conn.
//   - telefon.sock (Dienst, SYSTEM): verbinden darf, wer an diesem PC angemeldet ist; geprüft werden Programm und Sitzung am Bildschirm
//   - ton.sock (Programm am Symbol): nur die eigene Person
// Keine Zugriffe übers Netz. Wer sich verbindet, prüft auch die Gegenseite: Den Dienst gibt es nur in Sitzung 0, sonst ist es dieses Programm in dieser Sitzung.

import (
	"crypto/sha256"
	"encoding/hex"
	"errors"
	"fmt"
	"io"
	"net"
	"os"
	"path/filepath"
	"strings"
	"sync"
	"syscall"
	"time"
	"unsafe"
)

var errKeinKanal = errors.New("Telefonieren im Agent gibt es auf diesem System nicht")

var (
	pGetNamedPipeServerSessionId = k32.NewProc("GetNamedPipeServerSessionId")
	pCreateEventW                = k32.NewProc("CreateEventW")
	pSetEvent                    = k32.NewProc("SetEvent")
	pResetEvent                  = k32.NewProc("ResetEvent")
	pWaitForMultipleObjects      = k32.NewProc("WaitForMultipleObjects")
	pGetOverlappedResult         = k32.NewProc("GetOverlappedResult")
	pCancelIoEx                  = k32.NewProc("CancelIoEx")
)

const (
	pipeAccessDuplex    = 0x00000003
	pipeAnzahl          = 255 // PIPE_UNLIMITED_INSTANCES
	sqosIdentifikation  = 0x00110000
	errorBrokenPipe     = syscall.Errno(109)
	errorPipeBusy       = syscall.Errno(231)
	errorNoData         = syscall.Errno(232)
	errorNotConnected   = syscall.Errno(233)
	errorIoPending      = syscall.Errno(997)
	pipePuffer          = 64 << 10
	kanalRechteVerbinde = "0x12019b" // lesen und schreiben, aber keine eigene Pipe gleichen Namens anlegen (FILE_CREATE_PIPE_INSTANCE = 4 fehlt)
	kanalZugriff        = 0x12019b   // genau diese Rechte verlangt auch das Verbinden
)

func dienstKanal(pfad string) bool { return filepath.Base(pfad) == "telefon.sock" }

func kanalName(pfad string) string {
	s := sha256.Sum256([]byte(strings.ToLower(filepath.Clean(pfad))))
	return `\\.\pipe\PraxisherzTelefon-` + hex.EncodeToString(s[:12])
}

func ereignis(vonHand uintptr) (uintptr, error) {
	h, _, err := pCreateEventW.Call(0, vonHand, 0, 0)
	if h == 0 {
		return 0, err
	}
	return h, nil
}

// pipeSeite: eine Richtung einer Verbindung. Der Puffer gehört ihr selbst: Windows schreibt hinein, während andere Goroutinen laufen.
type pipeSeite struct {
	mu       sync.Mutex // ein Vorgang zur Zeit
	ov       syscall.Overlapped
	puffer   [pipePuffer]byte
	fertig   uintptr // Vorgang abgeschlossen
	wecken   uintptr // Frist geändert oder geschlossen
	fristMu  sync.Mutex
	frist    time.Time
	schluss  bool
	freigabe bool
}

func neueSeite() (*pipeSeite, error) {
	s := &pipeSeite{}
	var err error
	if s.fertig, err = ereignis(1); err != nil {
		return nil, err
	}
	if s.wecken, err = ereignis(0); err != nil {
		pCloseHandle.Call(s.fertig)
		return nil, err
	}
	return s, nil
}

func (s *pipeSeite) setzen(t time.Time, schluss bool) {
	s.fristMu.Lock()
	if schluss {
		s.schluss = true
	} else {
		s.frist = t
	}
	if !s.freigabe {
		pSetEvent.Call(s.wecken)
	}
	s.fristMu.Unlock()
}

// lage: Fehler, wenn die Seite geschlossen oder die Frist um ist; sonst die Wartezeit in Millisekunden.
func (s *pipeSeite) lage() (uint32, error) {
	s.fristMu.Lock()
	defer s.fristMu.Unlock()
	if s.schluss {
		return 0, net.ErrClosed
	}
	if s.frist.IsZero() {
		return 0xFFFFFFFF, nil
	}
	rest := time.Until(s.frist)
	if rest <= 0 {
		return 0, os.ErrDeadlineExceeded
	}
	return uint32(min(rest/time.Millisecond+1, 1<<30)), nil
}

// vorgang startet eine überlappte Ein- oder Ausgabe und wartet auf Ende, Frist oder Schließen. s.mu ist gehalten.
func (s *pipeSeite) vorgang(h syscall.Handle, start func(*syscall.Overlapped) error) (int, error) {
	if _, err := s.lage(); err != nil {
		return 0, err
	}
	pResetEvent.Call(s.fertig)
	s.ov = syscall.Overlapped{HEvent: syscall.Handle(s.fertig)}
	if err := start(&s.ov); err != nil && err != errorIoPending {
		return 0, err
	}
	var abbruch error
	for abbruch == nil {
		ms, err := s.lage()
		if err != nil {
			abbruch = err
			pCancelIoEx.Call(uintptr(h), uintptr(unsafe.Pointer(&s.ov)))
			break
		}
		zwei := [2]uintptr{s.fertig, s.wecken}
		if r, _, _ := pWaitForMultipleObjects.Call(2, uintptr(unsafe.Pointer(&zwei[0])), 0, uintptr(ms)); r == 0 {
			break
		}
	}
	var n uint32
	r, _, err := pGetOverlappedResult.Call(uintptr(h), uintptr(unsafe.Pointer(&s.ov)), uintptr(unsafe.Pointer(&n)), 1)
	if n > 0 {
		return int(n), nil
	}
	if abbruch != nil {
		return 0, abbruch
	}
	if r == 0 {
		return 0, err
	}
	return 0, nil
}

func (s *pipeSeite) frei() {
	s.mu.Lock()
	defer s.mu.Unlock()
	s.fristMu.Lock()
	defer s.fristMu.Unlock()
	if !s.freigabe {
		s.freigabe = true
		pCloseHandle.Call(s.fertig)
		pCloseHandle.Call(s.wecken)
	}
}

type pipeAdresse string

func (a pipeAdresse) Network() string { return "pipe" }
func (a pipeAdresse) String() string  { return string(a) }

type pipeVerbindung struct {
	h                syscall.Handle
	lesen, schreiben *pipeSeite
	zu               sync.Once
	name             pipeAdresse
	sitzung          uint32 // Gegenstelle, vom Server geprüft
	erkannt          bool
}

func neueVerbindung(h syscall.Handle, name string) (*pipeVerbindung, error) {
	l, err := neueSeite()
	if err != nil {
		syscall.CloseHandle(h)
		return nil, err
	}
	s, err := neueSeite()
	if err != nil {
		l.frei()
		syscall.CloseHandle(h)
		return nil, err
	}
	return &pipeVerbindung{h: h, lesen: l, schreiben: s, name: pipeAdresse(name)}, nil
}

func (c *pipeVerbindung) Read(b []byte) (int, error) {
	if len(b) == 0 {
		return 0, nil
	}
	s := c.lesen
	s.mu.Lock()
	defer s.mu.Unlock()
	n, err := s.vorgang(c.h, func(ov *syscall.Overlapped) error {
		return syscall.ReadFile(c.h, s.puffer[:min(len(b), pipePuffer)], nil, ov)
	})
	switch err {
	case errorBrokenPipe, errorNoData, errorNotConnected:
		return 0, io.EOF
	}
	return copy(b, s.puffer[:n]), err
}

func (c *pipeVerbindung) Write(b []byte) (int, error) {
	s := c.schreiben
	s.mu.Lock()
	defer s.mu.Unlock()
	ganz := 0
	for ganz < len(b) {
		m := copy(s.puffer[:], b[ganz:])
		n, err := s.vorgang(c.h, func(ov *syscall.Overlapped) error { return syscall.WriteFile(c.h, s.puffer[:m], nil, ov) })
		ganz += n
		if err != nil {
			return ganz, err
		}
		if n == 0 {
			return ganz, io.ErrShortWrite
		}
	}
	return ganz, nil
}

func (c *pipeVerbindung) Close() error {
	c.zu.Do(func() {
		c.lesen.setzen(time.Time{}, true)
		c.schreiben.setzen(time.Time{}, true)
		c.lesen.frei() // wartet auf den laufenden Vorgang
		c.schreiben.frei()
		syscall.CloseHandle(c.h)
	})
	return nil
}

func (c *pipeVerbindung) LocalAddr() net.Addr               { return c.name }
func (c *pipeVerbindung) RemoteAddr() net.Addr              { return c.name }
func (c *pipeVerbindung) SetReadDeadline(t time.Time) error { c.lesen.setzen(t, false); return nil }
func (c *pipeVerbindung) SetWriteDeadline(t time.Time) error {
	c.schreiben.setzen(t, false)
	return nil
}
func (c *pipeVerbindung) SetDeadline(t time.Time) error {
	c.lesen.setzen(t, false)
	c.schreiben.setzen(t, false)
	return nil
}

// ---- Server ----

type pipeHorcher struct {
	name   string
	sd     uintptr
	warten *pipeSeite // auf die nächste Verbindung
	mu     sync.Mutex
	h      syscall.Handle // freie Instanz für die nächste Verbindung
	zu     bool
}

func (l *pipeHorcher) instanz(erste bool) (syscall.Handle, error) {
	sa := securityAttributes{SecurityDescriptor: l.sd}
	sa.Length = uint32(unsafe.Sizeof(sa))
	art := uintptr(pipeAccessDuplex | syscall.FILE_FLAG_OVERLAPPED)
	if erste {
		art |= fileFlagFirstInstance // gibt es den Namen schon, hat ihn ein anderes Programm: nie dort mitmachen
	}
	h, _, err := pCreateNamedPipeW.Call(uintptr(unsafe.Pointer(w16(l.name))), art, pipeRejectRemoteClients, pipeAnzahl, pipePuffer, pipePuffer, 0, uintptr(unsafe.Pointer(&sa)))
	if syscall.Handle(h) == syscall.InvalidHandle {
		return syscall.InvalidHandle, err
	}
	return syscall.Handle(h), nil
}

func eigeneSID() (string, error) {
	t, err := syscall.OpenCurrentProcessToken()
	if err != nil {
		return "", err
	}
	defer t.Close()
	u, err := t.GetTokenUser()
	if err != nil {
		return "", err
	}
	return u.User.Sid.String()
}

func kanalOeffnen(pfad string) (net.Listener, error) {
	sid, err := eigeneSID()
	if err != nil {
		return nil, err
	}
	rechte := "D:P(A;;GA;;;" + sid + ")"
	if dienstKanal(pfad) {
		rechte += "(A;;" + kanalRechteVerbinde + ";;;IU)"
	}
	l := &pipeHorcher{name: kanalName(pfad)}
	if r, _, e := pConvertSddl.Call(uintptr(unsafe.Pointer(w16(rechte))), 1, uintptr(unsafe.Pointer(&l.sd)), 0); r == 0 {
		return nil, e
	}
	if l.warten, err = neueSeite(); err != nil {
		return nil, err
	}
	if l.h, err = l.instanz(true); err != nil {
		return nil, err
	}
	return l, nil
}

func (l *pipeHorcher) Accept() (net.Conn, error) {
	l.warten.mu.Lock()
	defer l.warten.mu.Unlock()
	for {
		l.mu.Lock()
		h, zu := l.h, l.zu
		l.mu.Unlock()
		if zu {
			return nil, net.ErrClosed
		}
		_, err := l.warten.vorgang(h, func(ov *syscall.Overlapped) error {
			if r, _, e := pConnectNamedPipe.Call(uintptr(h), uintptr(unsafe.Pointer(ov))); r == 0 {
				if e == syscall.Errno(errorPipeConnected) { // schon verbunden: nichts mehr abzuwarten
					ov.Internal = 0
					pSetEvent.Call(uintptr(ov.HEvent))
					return nil
				}
				return e
			}
			return nil
		})
		if err != nil && errors.Is(err, net.ErrClosed) {
			return nil, err
		}
		neu, err2 := l.instanz(false)
		for err2 != nil { // ohne freie Instanz fände das Programm am Symbol den Dienst nicht
			time.Sleep(time.Second)
			if _, zu := l.warten.lage(); zu != nil {
				syscall.CloseHandle(h)
				return nil, net.ErrClosed
			}
			neu, err2 = l.instanz(false)
		}
		l.mu.Lock()
		l.h = neu
		l.mu.Unlock()
		if err != nil { // Gegenstelle gleich wieder weg
			syscall.CloseHandle(h)
			continue
		}
		c, err := neueVerbindung(h, l.name)
		if err != nil {
			continue
		}
		c.sitzung, c.erkannt = pipePartner(pGetNamedPipeClientProcessId.Call, h)
		return c, nil
	}
}

func (l *pipeHorcher) Close() error {
	l.mu.Lock()
	if l.zu {
		l.mu.Unlock()
		return nil
	}
	l.zu = true
	l.mu.Unlock()
	l.warten.setzen(time.Time{}, true)
	l.warten.mu.Lock() // Accept ist fertig
	l.warten.mu.Unlock()
	l.mu.Lock()
	syscall.CloseHandle(l.h)
	l.mu.Unlock()
	return nil
}

func (l *pipeHorcher) Addr() net.Addr { return pipeAdresse(l.name) }

// ---- Prüfen der Gegenstelle ----

// pipePartner: Sitzung des Programms am anderen Ende; false, wenn es nicht dieses Programm ist. Nach einer Aktualisierung heißt das noch laufende „….alt“.
func pipePartner(frage func(...uintptr) (uintptr, uintptr, error), h syscall.Handle) (uint32, bool) {
	var pid, sitzung uint32
	if r, _, _ := frage(uintptr(h), uintptr(unsafe.Pointer(&pid))); r == 0 {
		return 0, false
	}
	if r, _, _ := pProcessIdToSessionId.Call(uintptr(pid), uintptr(unsafe.Pointer(&sitzung))); r == 0 {
		return 0, false
	}
	eigen, err := os.Executable()
	if err != nil {
		return sitzung, false
	}
	return sitzung, gleichesProgramm(eigen, programmPfad(pid))
}

func gegenstelle(c net.Conn) (uint32, bool) {
	p, ok := c.(*pipeVerbindung)
	if !ok {
		return 0, false
	}
	return p.sitzung, p.erkannt
}

// personAmBildschirm: Sitzung am Bildschirm (Fernzugriff wird nicht unterstützt).
func personAmBildschirm() (uint32, bool) {
	s, _, _ := pWTSGetActiveConsoleSessionId.Call()
	return uint32(s), uint32(s) != 0xFFFFFFFF && s != 0
}

// ---- Verbinden ----

// kanalServerSitzung: In dieser Sitzung läuft der Dienst (Tests: Ersatz).
var kanalServerSitzung = func() uint32 { return 0 }

func eigeneSitzung() uint32 {
	var s uint32
	pProcessIdToSessionId.Call(uintptr(os.Getpid()), uintptr(unsafe.Pointer(&s)))
	return s
}

// pipeOeffnen verlangt nur die Rechte aus kanalRechteVerbinde. GENERIC_WRITE enthielte auch das Anlegen weiterer Instanzen; das hat nur der Dienst,
// Windows lehnte das Verbinden dann mit „Zugriff verweigert“ ab (Meldung des Nutzers 23.12.2026: kein Kopfhörer am Symbol).
func pipeOeffnen(name string) (syscall.Handle, error) {
	return syscall.CreateFile(w16(name), kanalZugriff, 0, nil, syscall.OPEN_EXISTING, syscall.FILE_FLAG_OVERLAPPED|sqosIdentifikation, 0)
}

func kanalVerbinden(pfad string) (net.Conn, error) {
	name := w16(kanalName(pfad))
	ende := time.Now().Add(5 * time.Second)
	for {
		h, err := pipeOeffnen(kanalName(pfad))
		if err == nil {
			// Nur die Sitzung, direkt von der Pipe erfragt: Über den Prozess des Dienstes (SYSTEM) erfährt eine angemeldete Person nichts.
			// Sitzung 0 haben nur Dienste.
			var sitzung uint32
			r, _, grund := pGetNamedPipeServerSessionId.Call(uintptr(h), uintptr(unsafe.Pointer(&sitzung)))
			soll := eigeneSitzung()
			if dienstKanal(pfad) {
				soll = kanalServerSitzung()
			}
			if r == 0 {
				syscall.CloseHandle(h)
				return nil, fmt.Errorf("Sitzung der Gegenstelle unbekannt: %w", grund)
			}
			if sitzung != soll {
				syscall.CloseHandle(h)
				return nil, fmt.Errorf("unerwartete Gegenstelle (Sitzung %d statt %d)", sitzung, soll)
			}
			return neueVerbindung(h, kanalName(pfad))
		}
		if err != errorPipeBusy || time.Now().After(ende) {
			return nil, err
		}
		pWaitNamedPipeW.Call(uintptr(unsafe.Pointer(name)), 1000)
	}
}
